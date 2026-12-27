<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\ClashMeta;
use Symfony\Component\Yaml\Yaml;

final class MetaProtocol extends ClashMeta
{
    protected function filterServersByVersion()
    {
        $this->allowedProtocols[] = 'snell';
        foreach ($this->servers as &$server) {
            if ($server['type'] !== 'vless') continue;
            $network = strtolower(trim((string) ($server['protocol_settings']['network'] ?? '')));
            $server['protocol_settings']['network'] = $network === '' ? 'tcp' : $network;
        }
        unset($server);
        return parent::filterServersByVersion();
    }

    public function buildRules($config)
    {
        $config = parent::buildRules($config);
        if (!in_array('snell', array_column($this->servers, 'type'), true)) return $config;
        $template = Yaml::parse(subscribe_template('clashmeta'));
        return YamlGroups::merge($this->servers, $config, $template);
    }

    public function handle()
    {
        return parent::handle()->header('Cache-Control', 'private, no-store');
    }
}
