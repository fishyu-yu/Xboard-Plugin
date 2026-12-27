<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

final class Snell
{
    public static function valid(array $server): bool
    {
        $settings = $server['protocol_settings'] ?? [];
        return ($server['type'] ?? '') === 'snell' && ($settings['version'] ?? null) === 6
            && ($settings['mode'] ?? null) === 'default' && is_string($server['password'] ?? null)
            && preg_match('/\A[a-zA-Z0-9_-]{12,255}\z/', $server['password']) === 1
            && is_string($server['host'] ?? null) && (filter_var($server['host'], FILTER_VALIDATE_IP)
                || filter_var($server['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
            && filter_var($server['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false;
    }

    public static function entries(array $servers, array $used, bool $singBox = false): array
    {
        $occupied = array_fill_keys($used, true);
        $entries = [];
        foreach ($servers as $server) {
            if (!self::valid($server)) continue;
            $name = $server['name'];
            for ($i = 2; isset($occupied[$name]); $i++) $name = $server['name'] . " ($i)";
            $occupied[$name] = true;
            $base = ['type' => 'snell', 'server' => $server['host'], 'version' => 6, 'psk' => $server['password'], 'mode' => 'default'];
            $entries[] = $base + ($singBox ? ['tag' => $name, 'server_port' => (int) $server['port']]
                : ['name' => $name, 'port' => (int) $server['port'], 'udp' => true]);
        }
        return $entries;
    }
}
