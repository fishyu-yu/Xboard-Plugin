<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Models\Server;
use App\Services\Plugin\AbstractPlugin;
use App\Services\Plugin\HookManager;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Collection;

final class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        app('router')->pushMiddlewareToGroup('web', AdminBundle::class);
        $events = app('events');
        $listener = ProtectNodes::class . '@attach';
        if (!in_array($listener, $events->getRawListeners()[RouteMatched::class] ?? [], true)) {
            $events->listen(RouteMatched::class, $listener);
        }
        $this->filter('server.users.get', [self::class, 'users'], PHP_INT_MAX);
        $this->filter('client.subscribe.servers', [Subscription::class, 'select'], PHP_INT_MAX);
        $this->filter('surge_vless.servers', [Subscription::class, 'appendSurge']);
        $this->filter('snell_vless.servers', [Subscription::class, 'append']);
    }

    public static function users(Collection $users, Server $node): Collection
    {
        if ($node->type !== 'snell' || !str_starts_with((string) $node->code, 'snell-manager-')) return $users;
        $quota = (int) $node->transfer_enable;
        $available = $node->enabled && ($quota === 0 || $node->u + $node->d < $quota);
        return $available ? $users->values() : collect();
    }

    public function cleanup(): void
    {
        Nodes::pauseAll();
        HookManager::remove('server.users.get', [self::class, 'users']);
        HookManager::remove('client.subscribe.servers', [Subscription::class, 'select']);
        HookManager::remove('surge_vless.servers', [Subscription::class, 'appendSurge']);
        HookManager::remove('snell_vless.servers', [Subscription::class, 'append']);
    }
}
