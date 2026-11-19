<?php

declare(strict_types=1);

namespace Plugin\WhaleLoginDevices;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Laravel\Sanctum\Guard;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Exception\ConflictingHeadersException;

final class Sessions
{
    private const TABLE = 'whale_login_devices';
    private const OLD_APP_UA = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';

    /** Find a token without changing the current guard or recording any credential. */
    public static function findToken(mixed $auth): ?PersonalAccessToken
    {
        if (!is_string($auth) || $auth === '' || strlen($auth) > 1024) {
            return null;
        }
        $raw = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : $auth;
        $token = Sanctum::$personalAccessTokenModel::findToken($raw);
        return $token instanceof PersonalAccessToken ? $token : null;
    }

    public static function mayGenerateLink(mixed $auth): bool
    {
        $token = self::findToken($auth);
        if ($token === null || !$token->tokenable instanceof User) {
            return false;
        }
        $expiration = config('sanctum.expiration');
        if ($expiration && $token->created_at === null) {
            return false;
        }
        $guard = new class(app(AuthFactory::class), $expiration, config('auth.guards.api.provider')) extends Guard {
            public function accepts(PersonalAccessToken $token): bool
            {
                return $this->supportsTokens($token->tokenable) && $this->isValidAccessToken($token);
            }
        };
        // Do not let a configured custom authentication callback extend expiry
        // past what the session list can represent. Normal callbacks can narrow it.
        $expiry = self::effectiveExpiry($token, $expiration ? (int) $expiration : null);
        return ($expiry === null || $expiry->isFuture()) && $guard->accepts($token);
    }

    public static function record(Request $request, PersonalAccessToken $token, bool $recordIp): void
    {
        $ua = (string) $request->userAgent();
        $ua = mb_check_encoding($ua, 'UTF-8') && !preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $ua)
            ? trim(mb_strcut($ua, 0, 512, 'UTF-8')) : '';
        $ip = null;
        if ($recordIp) {
            try {
                $candidate = $request->ip(); // Only Laravel's configured trusted-proxy chain.
                $ip = filter_var($candidate, FILTER_VALIDATE_IP) ?: null;
            } catch (ConflictingHeadersException) {
                // Ambiguous proxy headers must never become a recorded IP.
            }
        }
        // Capture at issuance only. Never refill metadata from a browsing/API request.
        $token->getConnection()->table(self::TABLE)->insert([
            'token_id' => $token->getKey(),
            'login_ip' => $ip,
            'user_agent' => $ua !== '' ? $ua : null,
            'client_type' => self::clientType($request, $ua),
        ]);
    }

    private static function clientType(Request $request, string $ua): string
    {
        if (preg_match('~(?:^|[ \t])WhaleNetworkApp/\d+(?:\.\d+)*(?=[ \t]|$)~i', $ua)) {
            return 'app';
        }
        $fetch = in_array($request->header('Sec-Fetch-Mode'), ['cors', 'same-origin', 'no-cors', 'navigate'], true)
            && in_array($request->header('Sec-Fetch-Site'), ['same-origin', 'same-site', 'cross-site', 'none'], true);
        if ($ua === self::OLD_APP_UA) {
            return $fetch ? 'web' : 'unknown';
        }
        $browser = preg_match('~^Mozilla/\d.*(?<!\S)(?:Chrome|CriOS|Chromium|Edg|EdgA|EdgiOS|Edge|Firefox|FxiOS|Safari|OPR|Opera|SamsungBrowser)/\d~i', $ua);
        $appleWebView = preg_match('~^Mozilla/\d.*\b(?:iPhone|iPad|iPod)\b.*\bAppleWebKit/\d.*\bMobile/\w~i', $ua);
        return $browser || $appleWebView ? 'web' : 'unknown';
    }

    public static function list(User $user, bool $showIp): array
    {
        $related = $user->tokens()->getRelated();
        $table = $related->getTable();
        $now = now();
        $minutes = config('sanctum.expiration');
        $minutes = $minutes ? (int) $minutes : null;
        $current = self::currentId($user);
        $rows = $user->tokens()->useWritePdo()
            ->leftJoin(self::TABLE, self::TABLE . '.token_id', '=', "$table.id")
            ->where(fn ($query) => $query->whereNull("$table.expires_at")->orWhere("$table.expires_at", '>', $now));
        if ($minutes) {
            $rows->where("$table.created_at", '>', $now->copy()->subMinutes($minutes));
        }
        return $rows->orderByDesc("$table.created_at")->orderByDesc("$table.id")
            ->get(["$table.id", "$table.created_at", "$table.expires_at", self::TABLE . '.login_ip', self::TABLE . '.user_agent', self::TABLE . '.client_type'])
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->getKey(),
                'ip' => $showIp ? $token->login_ip : null,
                'ua' => $token->user_agent,
                'client_type' => $token->client_type ?? 'unknown',
                'created_at' => $token->created_at?->toISOString(),
                'login_at' => $token->client_type !== null ? $token->created_at?->getTimestamp() : null,
                'expires_at' => self::effectiveExpiry($token, $minutes)?->toISOString(),
                'is_current' => $current !== null && $token->getKey() === $current,
            ])->all();
    }

    private static function effectiveExpiry(PersonalAccessToken $token, ?int $minutes): ?CarbonInterface
    {
        $expires = $token->expires_at;
        $global = $minutes ? $token->created_at?->copy()->addMinutes($minutes) : null;
        return $global !== null && ($expires === null || $global->lt($expires)) ? $global : $expires;
    }

    public static function currentId(User $user): int|string|null
    {
        $token = $user->currentAccessToken();
        return $token instanceof PersonalAccessToken && $token->exists ? $token->getKey() : null;
    }
}
