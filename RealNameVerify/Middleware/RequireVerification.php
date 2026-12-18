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

final class RequireVerification
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();
        // Trust only the framework's TLS/proxy configuration; never replay credentials via redirects.
        if (is_string($routeName) && str_starts_with($routeName, 'real_name_verify.') && !$request->isSecure()) {
            return Responses::error(new VerificationException('实名认证仅支持 HTTPS，请检查站点地址及反向代理设置。', 400, 'REALNAME_HTTPS_REQUIRED'));
        }
        // Plugin administration runs through the core admin route prefix, not a user route.
        // Skip it even when a site's secure_path happens to start with `user`.
        if (in_array($routeName, [
            'real_name_verify.status', 'real_name_verify.session', 'real_name_verify.refresh',
        ], true) || (is_string($routeName) && str_starts_with($routeName, 'real_name_verify.admin.'))) {
            return $next($request);
        }
        if (!$this->isUserRoute($request)) return $next($request);

        $user = null;
        try {
            // Resolve identity before reading plugin state, so a configuration-store failure does
            // not make supported themes mistake the minimal info bootstrap for an expired login.
            $user = $request->user();
            $verification = Runtime::verification();
            if ($verification !== null) {
                // Xboard's default api guard is Sanctum, including token expiry checks.
                if (!$user instanceof User) {
                    return Responses::error(new VerificationException('请先登录后再完成实名认证。', 401, 'AUTH_REQUIRED'));
                }
                if ($user->banned) {
                    return Responses::error(new VerificationException('此账户暂时不可用，请联系站点管理员。', 403, 'AUTH_ACCOUNT_UNAVAILABLE'));
                }
                $verification->assertAccess($user);
            }
        } catch (VerificationException $error) {
            if ($user instanceof User && !$user->banned && $this->isIdentityBootstrap($request)) {
                return $this->minimalIdentity($user, $error->errorCode === 'REALNAME_REQUIRED');
            }
            return Responses::error($error);
        } catch (\Throwable $error) {
            if ($user instanceof User && !$user->banned && $this->isIdentityBootstrap($request)) return $this->minimalIdentity($user, false);
            return Responses::unavailable($error);
        }
        // Do not convert exceptions from the core controller into KYC/service failures.
        return $next($request);
    }

    private function isIdentityBootstrap(Request $request): bool
    {
        return in_array($request->route()?->uri(), ['api/v1/user/info', 'api/v2/user/info'], true)
            && in_array($request->method(), ['GET', 'HEAD'], true);
    }

    private function minimalIdentity(User $user, bool $required): Response
    {
        // Keep theme login checks working, without exposing UUID, balance, plan or subscription.
        return Responses::data([
            'id' => (int) $user->id, 'email' => (string) $user->email,
            'banned' => (bool) $user->banned, 'real_name_required' => $required,
        ]);
    }

    private function isUserRoute(Request $request): bool
    {
        $route = $request->route();
        if ($route === null) return false;
        if (preg_match('~^api/v[0-9]+/user(?:/|$)~', $route->uri())) return true;
        foreach ($route->gatherMiddleware() as $middleware) {
            if (in_array(explode(':', (string) $middleware, 2)[0], ['user', 'App\\Http\\Middleware\\User'], true)) return true;
        }
        return false;
    }
}
