<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use App\Models\User;
use App\Services\TelegramService;

/** Run before the official Telegram plugin and TelegramCheckin; do not throw intercepted responses. */
final class TelegramGate
{
    public static function handle(bool $handled, array $payload): bool
    {
        if ($handled || !isset($payload[0]) || !is_object($payload[0])) return $handled;
        $message = $payload[0];
        if (($message->message_type ?? '') !== 'message' || !($message->is_private ?? false)
            || !in_array($message->command ?? '', ['/bind', '/account', '/checkin', '/traffic', '/getlatesturl'], true)) return $handled;
        try {
            $verification = Runtime::verification();
            if ($verification === null) return $handled;
            if ($message->command === '/bind') {
                $token = self::subscriptionToken($message->args[0] ?? null);
                if ($token === null) {
                    // Never fall through to a more permissive downstream /bind parser.
                    $reply = '订阅地址无法安全识别，请从用户中心复制完整订阅地址后重试。';
                    self::reply($message, $reply);
                    return true;
                }
                $users = User::where('token', $token)->limit(2)->get();
            } else {
                $users = User::where('telegram_id', $message->chat_id)->limit(2)->get();
            }
            if ($users->isEmpty()) return $handled; // Official handler gives the binding instructions.
            if ($users->count() === 1 && !$users->first()->banned && $verification->allowsAccess($users->first())) return $handled;
            $reply = '请先登录用户中心完成实名认证，再使用账户和签到功能。';
        } catch (\Throwable) {
            $reply = '暂时无法确认实名认证状态，请登录用户中心重试。';
        }
        self::reply($message, $reply);
        return true;
    }

    private static function reply(object $message, string $text): void
    {
        try {
            app(TelegramService::class)->sendMessage((int) $message->chat_id, $text);
        } catch (\Throwable) {
            // A Telegram outage must not allow a later reward or account command to run.
        }
    }

    private static function subscriptionToken(mixed $url): ?string
    {
        if (!is_string($url) || strlen($url) > 4096) return null;
        $parts = parse_url($url);
        if (!is_array($parts)) return null;
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
            if (isset($query['token']) && is_string($query['token']) && $query['token'] !== '') return $query['token'];
        }
        if (isset($parts['path'])) {
            $path = explode('/', trim($parts['path'], '/'));
            $last = end($path);
            return is_string($last) && $last !== '' ? $last : null;
        }
        return null;
    }
}
