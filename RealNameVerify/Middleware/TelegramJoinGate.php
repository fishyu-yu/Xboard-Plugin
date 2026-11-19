<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Middleware;

use App\Models\User;
use App\Services\TelegramService;
use Closure;
use Illuminate\Http\Request;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Symfony\Component\HttpFoundation\Response;

/** Core approves chat_join_request before command hooks; reject here BEFORE its controller. */
final class TelegramJoinGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ltrim((string) $request->route()?->getActionName(), '\\') !== 'App\\Http\\Controllers\\V1\\Guest\\TelegramController@webhook') return $next($request);
        $join = $request->json('chat_join_request');
        if ($join === null) return $next($request);
        $botToken = admin_setting('telegram_bot_token', '');
        $accessToken = $request->input('access_token');
        // Preserve the original webhook authentication and do not act on unauthenticated updates.
        if (!is_string($botToken) || $botToken === '' || !is_string($accessToken)
            || !hash_equals(md5($botToken), $accessToken)) return $next($request);
        try {
            $verification = Runtime::verification();
            $allow = $verification === null;
            if (!$allow) {
                $chatId = is_array($join) ? filter_var(data_get($join, 'chat.id'), FILTER_VALIDATE_INT) : false;
                $userId = is_array($join) ? filter_var(data_get($join, 'from.id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
                if ($chatId === false || $chatId === 0 || $userId === false) return Responses::data(['accepted' => true]);
                $users = User::where('telegram_id', $userId)->limit(2)->get();
                $allow = $users->count() === 1 && !$users->first()->banned && $verification->allowsAccess($users->first());
            }
        } catch (\Throwable $error) {
            return Responses::unavailable($error); // No core approval on a state-store failure.
        }
        if ($allow) return $next($request); // Core still checks paid-plan availability.
        try {
            app(TelegramService::class)->declineChatJoinRequest($chatId, $userId);
        } catch (\Throwable) {
            // Whether decline succeeds or not, do not call a controller which would approve it.
        }
        return Responses::data(['accepted' => true]);
    }
}
