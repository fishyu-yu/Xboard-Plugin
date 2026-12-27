<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\SingBox;

final class SingBoxProtocol extends SingBox
{
    protected function filterServersByVersion()
    {
        $this->allowedProtocols[] = 'snell';
        return parent::filterServersByVersion();
    }

    protected function loadConfig()
    {
        $config = parent::loadConfig();
        if (!in_array('snell', array_column($this->servers, 'type'), true)) return $config;
        $others = array_filter($this->servers, static fn ($node) => $node['type'] !== 'snell');
        $entries = Snell::entries($this->servers, array_merge(array_column($others, 'name'),
            array_column($config['outbounds'], 'tag')), true);
        foreach ($config['outbounds'] as &$group) {
            if (!in_array($group['type'], ['selector', 'urltest'], true)) continue;
            foreach (array_column($entries, 'tag') as $tag) {
                if (!empty($group['include']) && !$this->matchesPattern($group['include'], $tag)) continue;
                if (!empty($group['exclude']) && $this->matchesPattern($group['exclude'], $tag)) continue;
                $group['outbounds'][] = $tag;
                unset($group['fallback']);
            }
        }
        unset($group);
        $config['outbounds'] = array_merge($config['outbounds'], $entries);
        return $config;
    }

    public function handle()
    {
        return parent::handle()->header('Cache-Control', 'private, no-store');
    }
}
