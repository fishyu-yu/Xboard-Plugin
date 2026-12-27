<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\ClashMeta;
use App\Protocols\General;
use App\Protocols\Shadowrocket;
use App\Protocols\Stash;
use App\Protocols\Surfboard;
use App\Protocols\SingBox;
use App\Protocols\Surge;
use App\Services\Plugin\AbstractPlugin;
use App\Services\Plugin\HookManager;

final class Plugin extends AbstractPlugin
{
    private array $bindings = [];

    public function boot(): void
    {
        $this->listen('client.subscribe.before', [Clients::class, 'aliases'], 15);
        foreach ([Surge::class => SurgeProtocol::class, ClashMeta::class => MetaProtocol::class,
            SingBox::class => SingBoxProtocol::class, Stash::class => StashProtocol::class,
            Surfboard::class => SurfboardProtocol::class, Shadowrocket::class => RocketProtocol::class,
            General::class => ProviderProtocol::class] as $native => $exporter) {
            if (app()->bound($native) || !class_exists($native)) continue;
            $binding = static function ($app, array $parameters) use ($native, $exporter) {
                if (isset($parameters['servers'], $parameters['user']) && Clients::supports($native, request())) {
                    $hook = $native === Surge::class ? 'surge_vless.servers' : 'snell_vless.servers';
                    $parameters['servers'] = HookManager::filter($hook, $parameters['servers'], $parameters['user'], request());
                }
                $provider = $native === General::class && in_array(request()->attributes->get('snell_vless.format'), ['egern', 'corduit'], true);
                if (!$provider && $native !== Surge::class
                    && !in_array('snell', array_column($parameters['servers'] ?? [], 'type'), true)) {
                    return new $native(...$parameters);
                }
                return $app->make($exporter, $parameters);
            };
            $this->bindings[$native] = $binding;
            app()->bind($native, $binding);
        }
    }

    public function cleanup(): void
    {
        HookManager::remove('client.subscribe.before', [Clients::class, 'aliases']);
        $app = app();
        foreach ($this->bindings as $native => $binding) {
            if (($app->getBindings()[$native]['concrete'] ?? null) === $binding) unset($app[$native]);
        }
        $this->bindings = [];
    }
}
