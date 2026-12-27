<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Shadowrocket;

final class RocketProtocol extends Shadowrocket
{
    protected function filterServersByVersion()
    {
        $this->allowedProtocols[] = 'snell';
        return parent::filterServersByVersion();
    }

    public function handle()
    {
        return Links::render(parent::handle(), $this->servers, 'shadowrocket');
    }
}
