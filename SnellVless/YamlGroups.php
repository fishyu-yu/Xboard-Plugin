<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

final class YamlGroups
{
    public static function merge(array $servers, array $config, array $template): array
    {
        $entries = Snell::entries($servers, array_merge(['DIRECT', 'REJECT'],
            array_column($config['proxies'], 'name'), array_column($template['proxy-groups'], 'name')));
        if (!$entries) return $config;
        $config['proxies'] = array_merge($config['proxies'], $entries);
        // Native generation already discarded empty groups, including those matching only Snell.
        $names = array_column(array_slice($config['proxies'], count($template['proxies'] ?? [])), 'name');
        $config['proxy-groups'] = [];
        foreach ($template['proxy-groups'] as $group) {
            $members = $patterns = [];
            foreach ($group['proxies'] ?? [] as $item) {
                if (is_string($item) && @preg_match($item, '') !== false) $patterns[] = $item;
                else $members[] = $item;
            }
            foreach ($names as $name) {
                if (!$patterns || array_filter($patterns, static fn ($pattern) => @preg_match($pattern, $name) === 1)) {
                    $members[] = $name;
                }
            }
            $group['proxies'] = array_values(array_unique($members));
            if ($group['proxies']) $config['proxy-groups'][] = $group;
        }
        return $config;
    }
}
