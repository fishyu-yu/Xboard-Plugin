<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Surge;
use App\Services\Plugin\AbstractPlugin;
use App\Services\Plugin\HookManager;
use Closure;

final class Plugin extends AbstractPlugin
{
    private ?Closure $binding = null;

    public function boot(): void
    {
        $app = app();
        if ($app->bound(Surge::class) || !class_exists(Surge::class)) {
            return;
        }

        // ClientController resolves the selected exporter after access and node filtering.
        $this->binding = static function ($app, array $parameters) {
            if (isset($parameters['servers'], $parameters['user'])) {
                $parameters['servers'] = HookManager::filter('surge_vless.servers', $parameters['servers'], $parameters['user'], request());
            }
            return $app->make(SurgeProtocol::class, $parameters);
        };
        $app->bind(Surge::class, $this->binding);
    }

    public function cleanup(): void
    {
        $app = app();
        if ($this->binding !== null && ($app->getBindings()[Surge::class]['concrete'] ?? null) === $this->binding) {
            unset($app[Surge::class]);
        }
    }
}
