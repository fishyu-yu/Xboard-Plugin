<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

final class XrayOptions
{
    public static function make(string $type, string $password, array $settings, string $host): ?array
    {
        $network = $settings['network'] ?? 'tcp';
        $network = in_array($network, ['', 'raw'], true) ? 'tcp' : $network;
        $transport = $settings['network_settings'] ?? [];
        $security = (int) ($settings['tls'] ?? ($type === 'trojan' ? 1 : 0));
        $utls = $settings['utls'] ?? [];
        if (!in_array($security, [0, 1, 2], true) || ($type === 'trojan' && $security !== 1)
            || ($security === 2 && ($type !== 'vless' || in_array($network, ['ws', 'httpupgrade'], true)))) {
            return null;
        }

        $tls = match ($security) {
            1 => SurgeProxy::tls($settings['tls_settings'] ?? [], $utls),
            2 => self::reality($settings['reality_settings'] ?? [], $utls),
            default => [],
        };
        $options = match ($network) {
            'tcp' => in_array($transport['header']['type'] ?? 'none', ['', 'none'], true) ? [] : null,
            'ws', 'httpupgrade' => self::webSocket($network, $transport, $host),
            'grpc' => $type === 'vless' && $security !== 0 ? self::grpc($transport) : null,
            'xhttp' => $type === 'vless' ? self::xhttp($transport) : null,
            default => null,
        };
        if ($tls === null || $options === null) {
            return null;
        }

        $auth = match ($type) {
            'trojan' => ['password' => $password, 'tfo' => true],
            'vmess' => ['username' => $password, 'vmess-aead' => true, 'tfo' => true],
            'vless' => self::vless($password, $settings, $network, $security),
        };
        if ($auth === null) {
            return null;
        }

        if ($security === 1 && $type !== 'trojan') {
            $options['tls'] = true;
        } elseif ($type === 'vless' && $security === 0) {
            $options['tls'] = false;
        }

        return [$type, $auth + $options + $tls];
    }

    private static function vless(string $password, array $settings, string $network, int $security): ?array
    {
        $encryption = null;
        if (!empty($settings['encryption']['enabled'])) {
            $encryption = $settings['encryption']['encryption'] ?? '';
            if (!is_string($encryption) || !preg_match('/\Amlkem768x25519plus\.(native|xorpub|random)\.(1rtt|0rtt)(\.[A-Za-z0-9_-]+)+\z/', $encryption)) {
                return null;
            }
        }
        $flow = $settings['flow'] ?? '';
        if ($flow === '' || $flow === 'none') {
            $flow = null;
        } elseif (!in_array($flow, ['xtls-rprx-vision', 'xtls-rprx-vision-udp443'], true) || $network === 'grpc'
            || ($encryption === null && ($network !== 'tcp' || $security === 0))) {
            return null;
        }

        return ['username' => $password, 'flow' => $flow, 'encryption' => $encryption];
    }

    private static function reality(array $settings, array $utls): ?array
    {
        $key = $settings['public_key'] ?? '';
        $shortId = $settings['short_id'] ?? '';
        $sni = $settings['server_name'] ?? '';
        if (!is_string($key) || !preg_match('/\A[A-Za-z0-9+\/_-]{43}=?\z/', $key)
            || !is_string($shortId) || !preg_match('/\A(?:[a-fA-F0-9]{2}){0,8}\z/', $shortId)
            || !is_string($sni) || !preg_match('/\A[A-Za-z0-9.-]+\z/', $sni) || strtolower($sni) === 'off') {
            return null;
        }

        return [
            'sni' => $sni,
            'reality-public-key' => $key,
            'reality-short-id' => $shortId === '' ? null : $shortId,
            'client-fingerprint' => empty($utls['enabled']) ? null : SurgeProxy::fingerprint($utls['fingerprint'] ?? 'chrome'),
        ];
    }

    private static function webSocket(string $network, array $transport, string $host): ?array
    {
        $path = ($transport['path'] ?? '') ?: '/';
        $headers = $transport['headers'] ?? [];
        if (!is_string($path) || !str_starts_with($path, '/') || !is_array($headers)) {
            return null;
        }
        if ($network === 'httpupgrade' && empty(array_change_key_case($headers, CASE_LOWER)['host'])) {
            $headers['Host'] = ($transport['host'] ?? '') ?: $host;
        }
        $pairs = self::headers($headers);
        if ($pairs === null) {
            return null;
        }

        return [
            'ws' => true,
            'ws-http-upgrade' => $network === 'httpupgrade' ? true : null,
            'ws-path' => $path,
            'ws-headers' => $pairs === '' ? null : $pairs,
        ];
    }

    private static function grpc(array $transport): ?array
    {
        $mode = $transport['mode'] ?? (!empty($transport['multiMode']) ? 'multi' : null);
        if ($mode !== null && !in_array($mode, ['gun', 'multi'], true)) {
            return null;
        }

        return [
            'grpc' => true,
            'grpc-service-name' => ($transport['serviceName'] ?? '') ?: null,
            'grpc-mode' => $mode,
            'grpc-authority' => ($transport['authority'] ?? '') ?: null,
        ];
    }

    private static function xhttp(array $transport): ?array
    {
        $path = ($transport['path'] ?? '') ?: '/';
        $mode = ($transport['mode'] ?? '') ?: 'auto';
        $extra = $transport['extra'] ?? [];
        $headers = $extra['headers'] ?? $transport['headers'] ?? [];
        if (!is_string($path) || !str_starts_with($path, '/')
            || !in_array($mode, ['auto', 'packet-up', 'stream-up', 'stream-one'], true)
            || !is_array($extra) || !is_array($headers)) {
            return null;
        }

        $xhttpHost = $transport['host'] ?? null;
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'host') {
                $xhttpHost = $xhttpHost ?: $value;
                unset($headers[$name]);
            }
        }
        $pairs = self::headers($headers);
        $advanced = self::xhttpExtra($extra);
        if ($pairs === null || $advanced === null) {
            return null;
        }

        return [
            'xhttp' => true,
            'xhttp-path' => $path,
            'xhttp-host' => $xhttpHost ?: null,
            'xhttp-mode' => $mode,
            'xhttp-headers' => $pairs === '' ? null : $pairs,
        ] + $advanced;
    }

    private static function xhttpExtra(array $extra): ?array
    {
        $mapping = [
            'xPaddingBytes' => 'padding-bytes', 'xPaddingObfsMode' => 'padding-obfs', 'xPaddingKey' => 'padding-key',
            'xPaddingHeader' => 'padding-header', 'xPaddingPlacement' => 'padding-placement', 'xPaddingMethod' => 'padding-method',
            'uplinkHTTPMethod' => 'uplink-method', 'sessionIDPlacement' => 'session-placement', 'sessionIDKey' => 'session-key',
            'sessionIDTable' => 'session-table', 'sessionIDLength' => 'session-length', 'seqPlacement' => 'seq-placement',
            'seqKey' => 'seq-key', 'uplinkDataPlacement' => 'uplink-data-placement', 'uplinkDataKey' => 'uplink-data-key',
            'uplinkChunkSize' => 'uplink-chunk-size', 'noGRPCHeader' => 'no-grpc-header',
            'scMaxEachPostBytes' => 'max-each-post-bytes', 'scMinPostsIntervalMs' => 'min-posts-interval',
        ];
        $xmuxMapping = [
            'maxConcurrency' => 'xmux-max-concurrency', 'maxConnections' => 'xmux-max-connections',
            'cMaxReuseTimes' => 'xmux-max-reuse-times', 'hMaxRequestTimes' => 'xmux-max-request-times',
            'hMaxReusableSecs' => 'xmux-max-reusable-secs', 'hKeepAlivePeriod' => 'xmux-keep-alive',
        ];
        $xmux = $extra['xmux'] ?? [];
        unset($extra['xmux'], $extra['headers']);
        if (!is_array($xmux) || array_diff_key($extra, $mapping) || array_diff_key($xmux, $xmuxMapping)) {
            return null;
        }

        $options = [];
        foreach ([$mapping, $xmuxMapping] as $index => $keys) {
            foreach ($index === 0 ? $extra : $xmux as $key => $value) {
                $options['xhttp-' . $keys[$key]] = $value;
            }
        }

        return $options;
    }

    private static function headers(array $headers): ?string
    {
        $pairs = [];
        foreach ($headers as $name => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            if (!is_string($name) || !preg_match('/\A[A-Za-z0-9!#$%&\x27*+.^_`~-]+\z/', $name)
                || !is_string($value) || str_contains($value, '|')) {
                return null;
            }
            $pairs[] = $name . ':' . $value;
        }

        return implode('|', $pairs);
    }
}
