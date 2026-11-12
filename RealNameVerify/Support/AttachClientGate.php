<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use Illuminate\Routing\Events\RouteMatched;
use Plugin\RealNameVerify\Middleware\RequireClientVerification;

/** Attach AFTER the host's client authentication, without replacing its alias or token validator. */
final class AttachClientGate
{
    public function handle(RouteMatched $event): void
    {
        $middleware = $event->route->gatherMiddleware();
        if (in_array(RequireClientVerification::class, $middleware, true)) return;
        foreach ($middleware as $entry) {
            $name = explode(':', (string) $entry, 2)[0];
            if (!in_array($name, ['client', 'App\\Http\\Middleware\\Client'], true)) continue;
            $event->route->middleware(RequireClientVerification::class);
            // A long-lived route can already have cached its middleware names.
            $event->route->computedMiddleware = null;
            return;
        }
    }
}
