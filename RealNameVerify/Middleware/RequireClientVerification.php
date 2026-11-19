<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\VerificationException;
use Symfony\Component\HttpFoundation\Response;

final class RequireClientVerification
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $verification = Runtime::verification();
            if ($verification !== null) {
                // The ORIGINAL Xboard client middleware has already validated the subscription token.
                $user = $request->user();
                if (!$user instanceof User) throw new VerificationException('订阅凭据无效。', 401, 'AUTH_REQUIRED');
                if ($user->banned) throw new VerificationException('此账户暂时不可用。', 403, 'AUTH_ACCOUNT_UNAVAILABLE');
                $verification->assertAccess($user);
            }
        } catch (VerificationException $error) {
            if ($request->routeIs('client.subscribe', 'client.subscribe.legacy')
                || $request->route()?->getActionName() === 'App\\Http\\Controllers\\V1\\Client\\ClientController@subscribe') {
                return Responses::subscriptionError($request, $error);
            }
            return Responses::error($error);
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
        return $next($request);
    }
}
