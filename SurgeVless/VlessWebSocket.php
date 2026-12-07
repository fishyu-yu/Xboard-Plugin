<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

final class VlessWebSocket
{
    public static function render(array $server): ?string
    {
        $settings = $server['protocol_settings'] ?? [];
        $tls = $settings['tls'] ?? 0;
        if (($settings['network'] ?? null) !== 'ws'
            || !in_array($tls, [0, 1, '0', '1', false, true], true)
            || !in_array($settings['flow'] ?? '', ['', 'none'], true)
            || filter_var($settings['encryption']['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        $username = $server['password'] ?? null;
        $host = $server['host'] ?? null;
        $port = filter_var($server['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if (!is_string($username) || $username === '' || self::hasControlCharacters($username)
            || !is_string($host) || !self::isAddress($host) || $port === false) {
            return null;
        }

        $ws = $settings['network_settings'] ?? [];
        $path = $ws['path'] ?? '/';
        $path = $path === '' ? '/' : $path;
        if (!is_string($path) || !str_starts_with($path, '/') || self::hasControlCharacters($path)) {
            return null;
        }

        $options = ['vless', $host, (string) $port, 'username=' . self::quote($username), 'ws=true',
            'ws-path=' . self::quote($path), 'tls=' . ($tls ? 'true' : 'false')];

        $headers = $ws['headers'] ?? [];
        if (!is_array($headers)) {
            return null;
        }
        $handshakeHeaders = [];
        foreach ($headers as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            if (!is_string($key) || !preg_match('/\A[A-Za-z0-9!#$%&\x27*+.^_`~-]+\z/', $key)
                || !is_string($value) || str_contains($value, '|') || self::hasControlCharacters($value)) {
                return null;
            }
            $handshakeHeaders[] = $key . ':' . $value;
        }
        if ($handshakeHeaders !== []) {
            $options[] = 'ws-headers=' . self::quote(implode('|', $handshakeHeaders));
        }

        if ($tls) {
            $tlsSettings = $settings['tls_settings'] ?? [];
            $sni = $tlsSettings['server_name'] ?? '';
            if ($sni !== '') {
                if (!is_string($sni) || !preg_match('/\A[A-Za-z0-9._-]+\z/', $sni)) {
                    return null;
                }
                $options[] = 'sni=' . $sni;
            }
            if (filter_var($tlsSettings['allow_insecure'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $options[] = 'skip-cert-verify=true';
            }
        }

        return implode(', ', $options);
    }

    private static function isAddress(string $value): bool
    {
        $ip = str_starts_with($value, '[') && str_ends_with($value, ']') ? substr($value, 1, -1) : $value;

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            || preg_match('/\A[A-Za-z0-9._-]+\z/', $value) === 1;
    }

    private static function hasControlCharacters(string $value): bool
    {
        return preg_match('/[\x00-\x1f\x7f]/', $value) === 1;
    }

    private static function quote(string $value): string
    {
        return strpbrk($value, " ,;#\"\\") === false ? $value : '"' . addcslashes($value, '"\\') . '"';
    }
}
