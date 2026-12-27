<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Utils\Helper;

final class SurgeProxy
{
    public const SNELL_SHADOW_TLS = 3;
    public const TYPES = ['vless', 'vmess', 'trojan', 'tuic', 'hysteria', 'shadowsocks', 'anytls', 'socks', 'http', 'snell'];

    private const SS_CIPHERS = [
        '2022-blake3-aes-128-gcm', '2022-blake3-aes-256-gcm',
        'aes-128-gcm', 'aes-192-gcm', 'aes-256-gcm', 'chacha20-ietf-poly1305', 'xchacha20-ietf-poly1305',
        'rc4', 'rc4-md5', 'aes-128-cfb', 'aes-192-cfb', 'aes-256-cfb',
        'aes-128-ctr', 'aes-192-ctr', 'aes-256-ctr', 'salsa20', 'chacha20', 'chacha20-ietf', 'none',
    ];

    public static function render(array $server): ?string
    {
        $host = $server['host'] ?? '';
        $port = $server['port'] ?? null;
        $password = $server['password'] ?? '';
        $settings = $server['protocol_settings'] ?? [];
        $type = $server['type'];
        if (!is_string($host) || !self::isAddress($host) || !self::isPort($port) || !is_string($password)
            || ($password === '' && !($type === 'shadowsocks' && ($settings['cipher'] ?? '') === 'none'))) {
            return null;
        }

        $policy = match ($type) {
            'vless', 'vmess', 'trojan' => XrayOptions::make($type, $password, $settings, $host),
            'snell' => Snell::valid($server)
                ? ['snell', ['psk' => $password, 'version' => 6]] : null,
            'shadowsocks' => self::shadowsocks($password, $settings),
            'hysteria', 'tuic' => self::quic($type, $password, $settings, $server['ports'] ?? null),
            'anytls', 'socks', 'http' => self::standard($type, $password, $settings),
            default => null,
        };
        if ($policy === null) {
            return null;
        }

        [$keyword, $options] = $policy;
        if ($type === 'snell' && !empty($settings['shadow_tls_enabled'])) {
            $secret = $settings['shadow_tls_password'] ?? null;
            $sni = $settings['shadow_tls_sni'] ?? null;
            if (!is_string($secret) || !preg_match('/\A[A-Za-z0-9_-]{16,64}\z/', $secret)
                || !is_string($sni) || !str_contains($sni, '.') || str_ends_with($sni, '.') || filter_var($sni, FILTER_VALIDATE_IP)
                || !filter_var($sni, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return null;
            $options += ['mode' => 'default', 'shadow-tls-password' => $secret,
                'shadow-tls-version' => self::SNELL_SHADOW_TLS, 'shadow-tls-sni' => $sni];
        }
        $parts = [$keyword, $host, $port];
        foreach ($options as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            if ((!is_string($value) && !is_int($value)) || preg_match('/[\x00-\x1f\x7f]/', (string) $value)) {
                return null;
            }
            $value = (string) $value;
            if (strpbrk($value, " ,;#\"\\") !== false) {
                $value = '"' . addcslashes($value, '"\\') . '"';
            }
            $parts[] = $key . '=' . $value;
        }

        return implode($type === 'shadowsocks' ? ',' : ', ', $parts);
    }

    public static function tls(array $settings, array $utls = [], bool $quic = false): ?array
    {
        $options = [
            'sni' => ($settings['server_name'] ?? '') ?: null,
            'skip-cert-verify' => filter_var($settings['allow_insecure'] ?? false, FILTER_VALIDATE_BOOLEAN) ? true : null,
        ];
        if (!empty($settings['ech']['enabled'])) {
            // Only the inline public ECHConfigList belongs in a subscription.
            $config = Helper::toMihomoEchConfig($settings['ech']['config'] ?? null);
            if ($config === null || !preg_match('/\A[A-Za-z0-9+\/_-]+={0,2}\z/', $config)) {
                return null;
            }
            $options['ech-config'] = $config;
        }
        if (!$quic && !empty($utls['enabled'])) {
            $options['client-fingerprint'] = self::fingerprint($utls['fingerprint'] ?? 'chrome');
        }

        return $options;
    }

    public static function fingerprint(string $fingerprint): string
    {
        $name = preg_replace('/\Ahello([a-z0-9]+)(?:_.*)?\z/', '$1', strtolower($fingerprint));
        return match ($name) {
            'chrome', 'edge', 'android', '360', 'qq', 'chromium-155' => 'chromium-155',
            'safari', 'ios', 'apple-26' => 'apple-26',
            'none' => 'none',
            default => 'auto',
        };
    }

    private static function shadowsocks(string $password, array $settings): ?array
    {
        $cipher = $settings['cipher'] ?? null;
        if (!in_array($cipher, self::SS_CIPHERS, true)) {
            return null;
        }
        $options = ['encrypt-method' => $cipher, 'password' => $password === '' ? null : $password, 'tfo' => true, 'udp-relay' => true];
        $plugin = $settings['plugin'] ?? '';
        if ($plugin === '' || $plugin === 'none') {
            return ['ss', $options];
        }

        $pluginOptions = [];
        foreach (explode(';', $settings['plugin_opts'] ?? '') as $setting) {
            if (str_contains($setting, '=')) {
                [$key, $value] = explode('=', $setting, 2);
                $pluginOptions[trim($key)] = trim($value);
            }
        }

        if (in_array($plugin, ['obfs', 'obfs-local', 'simple-obfs'], true)) {
            $mode = $pluginOptions['obfs'] ?? $pluginOptions['mode'] ?? 'http';
            if (!in_array($mode, ['http', 'tls'], true)) {
                return null;
            }
            return ['ss', $options + [
                'obfs' => $mode,
                'obfs-host' => $pluginOptions['obfs-host'] ?? $pluginOptions['host'] ?? null,
                'obfs-uri' => $mode === 'http' ? ($pluginOptions['path'] ?? null) : null,
            ]];
        }

        if ($plugin === 'shadow-tls') {
            $version = $pluginOptions['version'] ?? '2';
            $sni = $pluginOptions['host'] ?? '';
            if (!in_array($version, ['2', '3'], true) || empty($pluginOptions['password']) || ($version === '3' && $sni === '')) {
                return null;
            }
            return ['ss', $options + [
                'shadow-tls-version' => $version,
                'shadow-tls-password' => $pluginOptions['password'],
                'shadow-tls-sni' => $sni ?: null,
            ]];
        }

        return null;
    }

    private static function quic(string $type, string $password, array $settings, mixed $ports): ?array
    {
        $tls = self::tls($settings['tls'] ?? [], quic: true);
        $hopping = self::portHopping($ports, $settings['hop_interval'] ?? null);
        if ($tls === null || $hopping === null) {
            return null;
        }
        if ($type === 'tuic') {
            $alpn = $settings['alpn'] ?? null;
            $version = (int) ($settings['version'] ?? 5);
            $auth = match ($version) {
                4 => ['token' => $password],
                5 => ['uuid' => $password, 'password' => $password],
                default => null,
            };
            return $auth === null ? null : [
                $version === 5 ? 'tuic-v5' : 'tuic',
                $auth + ['alpn' => is_array($alpn) ? (implode(',', $alpn) ?: null) : $alpn] + $tls + $hopping,
            ];
        }
        if ((int) ($settings['version'] ?? 2) !== 2) {
            return null;
        }
        $obfs = $settings['obfs'] ?? [];
        $options = [
            'password' => $password,
            'download-bandwidth' => ($settings['bandwidth']['down'] ?? 0) ?: null,
        ];
        if (!empty($obfs['open'])) {
            $mode = $obfs['type'] ?? 'salamander';
            if (!in_array($mode, ['salamander', 'gecko'], true) || empty($obfs['password'])) {
                return null;
            }
            $options[$mode . '-password'] = $obfs['password'];
        }

        return ['hysteria2', $options + $tls + $hopping];
    }

    private static function portHopping(mixed $ports, mixed $interval): ?array
    {
        if ($ports === null || $ports === '') {
            return [];
        }
        if (!is_string($ports)) {
            return null;
        }
        $ranges = preg_split('/\s*[,;]\s*/', $ports);
        foreach ($ranges as $range) {
            $bounds = explode('-', $range, 2);
            $lower = $bounds[0];
            $upper = $bounds[1] ?? $lower;
            if (!self::isPort($lower) || !self::isPort($upper) || (int) $lower > (int) $upper) {
                return null;
            }
        }

        return ['port-hopping' => implode(';', $ranges), 'port-hopping-interval' => (int) $interval > 0 ? (int) $interval : null];
    }

    private static function standard(string $type, string $password, array $settings): ?array
    {
        if ($type === 'anytls') {
            $tls = self::tls($settings['tls'] ?? []);
            return $tls === null ? null : ['anytls', ['password' => $password] + $tls];
        }

        $enabled = !empty($settings['tls']);
        $tls = $enabled ? self::tls($settings['tls_settings'] ?? []) : [];
        if ($tls === null) {
            return null;
        }
        $options = ['username' => $password, 'password' => $password] + $tls;
        if ($type === 'socks') {
            return [$enabled ? 'socks5-tls' : 'socks5', $options + ['udp-relay' => true]];
        }

        return [$enabled ? 'https' : 'http', $options];
    }

    private static function isPort(mixed $value): bool
    {
        return (is_int($value) || is_string($value))
            && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) !== false;
    }

    private static function isAddress(string $value): bool
    {
        $ip = str_starts_with($value, '[') && str_ends_with($value, ']') ? substr($value, 1, -1) : $value;
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            || preg_match('/\A[A-Za-z0-9._-]+\z/', $value) === 1;
    }
}
