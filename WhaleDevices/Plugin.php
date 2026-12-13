<?php

declare(strict_types=1);

namespace Plugin\WhaleDevices;

use App\Models\Server;
use App\Models\User;
use App\Services\DeviceStateService;
use App\Services\Plugin\AbstractPlugin;
use App\Services\Plugin\HookManager;
use App\Services\UserService;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

require_once __DIR__ . '/OnlineDevices.php';

final class Plugin extends AbstractPlugin
{
    private const HOOK = 'user.subscribe.response';

    public function boot(): void
    {
        $this->filter(self::HOOK, [self::class, 'extendSubscription']);
    }

    public function cleanup(): void
    {
        HookManager::remove(self::HOOK, [self::class, 'extendSubscription']);
    }

    public static function extendSubscription(mixed $subscription): mixed
    {
        try {
            $request = request();
            if ($request->getRealMethod() !== 'GET' || !$request->isMethod('GET')
                || $request->getPathInfo() !== '/api/v1/user/getSubscribe') {
                return $subscription;
            }
            $mode = $request->query('whale_devices');
            if (!in_array($mode, ['summary', 'detail'], true)
                || !($subscription instanceof User || is_array($subscription))) {
                return $subscription;
            }

            // The controller passes a projection without id or the authenticated token.
            $user = $request->user();
            if (!$user instanceof User || !$user->exists || !preg_match('/^[1-9]\d*$/D', (string) $user->getKey())) {
                return $subscription;
            }
            $detail = $mode === 'detail';
            $data = ['version' => 1];
            if ($detail) {
                $data['current_session_id'] = self::currentSessionId($user);
            }
            $data['online'] = self::online($user, $detail);

            $result = $subscription instanceof User ? clone $subscription : $subscription;
            $result['whale_devices'] = $data;
            return $result;
        } catch (Throwable) {
            return $subscription;
        }
    }

    private static function currentSessionId(User $user): ?string
    {
        try {
            // Sanctum may prefer a cookie even when a valid Bearer was also sent.
            $token = $user->currentAccessToken();
            if (!$token instanceof PersonalAccessToken || !$token->exists
                || $token->tokenable_type !== $user->getMorphClass()
                || (string) $token->tokenable_id !== (string) $user->getKey()) {
                return null;
            }
            $id = (string) $token->getKey();
            return preg_match('/^[1-9]\d*$/D', $id) ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function online(User $user, bool $detail): ?array
    {
        try {
            if (!class_exists(DeviceStateService::class)) {
                return null;
            }
            // DeviceStateService's public per-user methods discard node IDs and timestamps.
            $records = Redis::hgetall('user_devices:' . $user->getKey());
            if (!is_array($records)) {
                return null;
            }
            return OnlineDevices::snapshot($records, now()->getTimestamp(), $detail,
                static fn (array $ids): array => self::visibleNames($user, $ids));
        } catch (Throwable) {
            return null;
        }
    }

    private static function visibleNames(User $user, array $ids): array
    {
        // Match ServerController::fetch / ServerService::getAvailableServers without
        // generating passwords or loading connection settings for the entire subscription.
        if (!app(UserService::class)->isAvailable($user) || $user->group_id === null) {
            return [];
        }
        return Server::query()->whereIntegerInRaw('id', $ids)
            ->whereJsonContains('group_ids', (string) $user->group_id)
            ->where('show', true)
            ->where(static function ($query) {
                $query->whereNull('transfer_enable')->orWhere('transfer_enable', 0)
                    ->orWhereRaw('u + d < transfer_enable');
            })
            ->pluck('name', 'id')->all();
    }
}
