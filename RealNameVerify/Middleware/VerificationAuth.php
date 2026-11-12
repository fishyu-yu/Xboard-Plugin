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

final class VerificationAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if (Runtime::settings() === null) {
                return Responses::error(new VerificationException('实名认证插件未启用。', 404, 'REALNAME_DISABLED'));
            }
            // Do not resolve users with AuthService::findUserByBearerToken: it ignores expires_at.
            $user = $request->user();
            if (!$user instanceof User) {
                return Responses::error(new VerificationException('登录状态已失效，请重新登录。', 401, 'AUTH_REQUIRED'));
            }
            if ($user->banned) {
                return Responses::error(new VerificationException('此账户暂时不可用，请联系站点管理员。', 403, 'AUTH_ACCOUNT_UNAVAILABLE'));
            }
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
        return $next($request);
    }
}
