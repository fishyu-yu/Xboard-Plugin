<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Surge;
use App\Services\Plugin\AbstractPlugin;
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

        // Leave Xboard or another plugin in charge if it already provides a VLESS exporter.
        if (in_array('vless', (new \ReflectionClass(Surge::class))->getDefaultProperties()['allowedProtocols'] ?? [], true)) {
            return;
        }

        // ClientController resolves the selected exporter after access and node filtering.
        $this->binding = static fn ($app, array $parameters) => $app->make(SurgeProtocol::class, $parameters);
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
