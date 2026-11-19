<?php

declare(strict_types=1);

namespace Plugin\WhaleLoginDevices;

use App\Services\Plugin\AbstractPlugin;
use Illuminate\Routing\Events\RouteMatched;

require_once __DIR__ . '/RouteScope.php';
require_once __DIR__ . '/Sessions.php';
require_once __DIR__ . '/SessionMiddleware.php';

final class Plugin extends AbstractPlugin
{
    public const CODE = 'whale_login_devices';

    public function boot(): void
    {
        $events = app('events');
        if (!in_array(RouteScope::class, $events->getRawListeners()[RouteMatched::class] ?? [], true)) {
            $events->listen(RouteMatched::class, RouteScope::class);
        }
    }
}
