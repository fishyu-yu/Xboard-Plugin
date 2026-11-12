<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Providers;

use App\Console\Commands\NodeWebSocketServer;
use Illuminate\Support\ServiceProvider;
use Plugin\RealNameVerify\Support\WebSocketMode;

final class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Console commands execute through Container::call. Keep the real command for stop/status,
        // but do not allow the unhooked WS delta authorization path while this plugin is enabled.
        // The callback is a class string pair, not an enabled/config snapshot retained by a worker.
        $this->app->bindMethod([NodeWebSocketServer::class, 'handle'], [WebSocketMode::class, 'handle']);
    }
}
