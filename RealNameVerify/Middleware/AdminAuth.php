<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\VerificationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mirrors Xboard's own admin middleware (Sanctum token + `is_admin`) without depending on the
 * core admin route prefix, which plugin routes do not receive. Every response is no-store.
 */
final class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if (Runtime::settings() === null) {
                return Responses::error(new VerificationException('实名认证插件未启用。', 404, 'REALNAME_DISABLED'));
            }
            $user = $this->resolveUser($request);
            // Xboard core treats any non-admin as 401/403 for admin APIs; do not disclose details.
            if (!$user instanceof User || !$user->is_admin || !empty($user->banned)) {
                return Responses::error(new VerificationException('需要实名认证插件管理员权限。', 403, 'REALNAME_ADMIN_REQUIRED'));
            }
            $request->setUserResolver(static fn (): User => $user);
        } catch (VerificationException $error) {
            return Responses::error($error);
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
        return $next($request);
    }

    private function resolveUser(Request $request): ?User
    {
        // Exact guard used by App\Http\Middleware\Admin. Requests that already authenticated
        // through another guard or a test resolver are accepted as a fallback only.
        try {
            $user = Auth::guard('sanctum')->user();
            if ($user instanceof User) {
                return $user;
            }
        } catch (\Throwable) {
            // No auth manager (CLI/tests) or guard not configured; fall through.
        }
        $user = $request->user();
        if ($user instanceof User) {
            return $user;
        }
        try {
            $user = Auth::user();
            return $user instanceof User ? $user : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
