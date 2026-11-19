<?php

declare(strict_types=1);

namespace Plugin\SubscriptionGuard;

use App\Models\User;
use App\Services\Plugin\AbstractPlugin;
use App\Services\Plugin\HookManager;
use App\Services\UserService;
use Illuminate\Http\Request;
use Plugin\SubscriptionGuard\Support\BlockedSubscription;
use Symfony\Component\HttpFoundation\Response;

final class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        // Run after the RealNameVerify safety hook (0), before SubscriptionPage (20).
        $this->listen('client.subscribe.before', [$this, 'checkSubscription'], 10);
        $this->filter('real_name_verify.subscribe.denied', [$this, 'replaceRealNameDenial']);
    }

    public function cleanup(): void
    {
        HookManager::remove('client.subscribe.before', [$this, 'checkSubscription']);
        HookManager::remove('real_name_verify.subscribe.denied', [$this, 'replaceRealNameDenial']);
    }

    public function checkSubscription(): void
    {
        $request = request();
        $user = $request->user();
        if (!$user instanceof User) return; // Do not replace Xboard's token authentication.

        if ($user->banned) {
            $this->intercept(BlockedSubscription::denied());
        }

        // Xboard's download check handles expiry/zero quota; node authorization also
        // requires traffic remaining. Keep entitlement rules (e.g. lifetime expiry) native.
        if (!(new UserService())->isAvailable($user) || $user->u + $user->d >= $user->transfer_enable) {
            $this->intercept($this->blocked($request));
        }
    }

    public function replaceRealNameDenial(Response $denial, Request $request): Response
    {
        return $this->blocked($request);
    }

    private function blocked(Request $request): Response
    {
        return BlockedSubscription::make($request, $this->getConfig('landing_url'));
    }
}
