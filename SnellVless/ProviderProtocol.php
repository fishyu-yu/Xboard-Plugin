<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\General;

final class ProviderProtocol extends General
{
    protected function filterServersByVersion()
    {
        $this->allowedProtocols[] = 'snell';
        return parent::filterServersByVersion();
    }

    public function handle()
    {
        return Links::render(parent::handle(), $this->servers, request()->attributes->get('snell_vless.format', ''));
    }
}
