<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Services\Plugin\AbstractPlugin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Plugin\RealNameVerify\Middleware\AdminAuth;
use Plugin\RealNameVerify\Middleware\BillingVerification;
use Plugin\RealNameVerify\Middleware\InjectThemeGuard;
use Plugin\RealNameVerify\Middleware\TelegramJoinGate;
use Plugin\RealNameVerify\Middleware\RequireVerification;
use Plugin\RealNameVerify\Support\AdminRoute;
use Plugin\RealNameVerify\Support\AttachClientGate;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\TelegramGate;
use Plugin\RealNameVerify\Support\VerificationException;

final class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        // InitializePlugins executes before route matching. Group names are expanded for each request.
        // Use class strings (deduplicated by Laravel), not closures that capture a user/config in Octane.
        $router = app('router');
        $router->pushMiddlewareToGroup('api', RequireVerification::class);
        $router->pushMiddlewareToGroup('api', TelegramJoinGate::class);
        $router->pushMiddlewareToGroup('web', RequireVerification::class);
        $router->pushMiddlewareToGroup('web', BillingVerification::class);
        $router->pushMiddlewareToGroup('web', InjectThemeGuard::class);
        $this->registerAdminRoutes();
        $events = app('events');
        if (!in_array(AttachClientGate::class, $events->getRawListeners()[RouteMatched::class] ?? [], true)) {
            $events->listen(RouteMatched::class, AttachClientGate::class);
        }

        // Also cover orders created through other plugins (e.g. RenewalBilling's signed invoice).
        $this->listen('order.create.before', function (array $payload): void {
            $user = $payload[0] ?? null;
            if (!$user instanceof User) throw new ApiException('无法确认购买账户，请重新登录。', 401);
            try {
                Runtime::verification()?->assertVerified($user);
            } catch (VerificationException $error) {
                throw new ApiException($error->getMessage(), $error->httpStatus);
            } catch (\Throwable) {
                throw new ApiException('暂时无法确认实名认证状态，请稍后重试。', 503);
            }
        }, 0);

        // Priority 0 must run before SubscriptionPage (20), for browsers AND subscription clients.
        $this->listen('client.subscribe.before', function (): void {
            try {
                $verification = Runtime::verification();
                if ($verification === null) return;
                $user = request()->user();
                if (!$user instanceof User) throw new VerificationException('订阅凭据无效。', 401, 'AUTH_REQUIRED');
                $verification->assertVerified($user);
            } catch (VerificationException $error) {
                $this->intercept(Responses::error($error));
            } catch (\Throwable $error) {
                $this->intercept(Responses::unavailable($error));
            }
        }, 0);

        $this->filter('server.users.get', [$this, 'verifiedNodeUsers'], 0);
        $this->filter('telegram.message.handle', [TelegramGate::class, 'handle'], 0);
    }

    public function verifiedNodeUsers(Collection $users): Collection
    {
        try {
            $verification = Runtime::verification();
            if ($verification === null || $users->isEmpty()) return $users;
            $allowed = array_fill_keys($verification->approvedUserIds($users->pluck('id')->all()), true);
            return $users->filter(static fn ($user): bool => isset($allowed[(int) data_get($user, 'id')]))->values();
        } catch (\Throwable) {
            // Fail closed if migrations/config/state are unavailable; never send unverified UUIDs.
            return collect();
        }
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('realname:sync', ['--limit' => 25])->everyMinute()
            ->name('real_name_verify:sync')->withoutOverlapping(10)->runInBackground();
    }

    /**
     * Xboard renders plugin admin pages only through its built-in `admin_menus`/`admin_crud`
     * declarations; those fetch endpoints live under the core admin prefix, which plugin route
     * files do not receive. Registering here keeps the same URL contract without core patches.
     */
    private function registerAdminRoutes(): void
    {
        try {
            $router = app('router');
            foreach ($router->getRoutes() as $route) {
                if ($route->getName() === 'real_name_verify.admin.users') {
                    return; // Repeated boot on the same router (tests/Octane) must not duplicate routes.
                }
            }
            $router->middleware(['api', AdminAuth::class])
                ->prefix(AdminRoute::prefix())
                ->group(__DIR__ . '/routes/admin.php');
            $router->getRoutes()->refreshNameLookups();
        } catch (\Throwable $error) {
            // Never take the whole site down because the admin panel could not be mounted.
            try {
                Log::error('RealNameVerify admin routes could not be registered', ['exception_type' => get_class($error)]);
            } catch (\Throwable) {
                // Logging is unavailable in minimal CLI/test containers.
            }
        }
    }

    // No cleanup() deletion: Xboard also calls cleanup on disable and during upgrades.
}
