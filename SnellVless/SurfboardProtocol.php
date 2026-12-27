<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Surfboard;

final class SurfboardProtocol extends SurgeProtocol
{
    protected string $format = 'surfboard';
    public $allowedProtocols = ['snell', 'shadowsocks', 'trojan', 'vmess', 'anytls'];

    protected function renderProxy(array $server): ?string
    {
        if ($server['type'] === 'snell') return SurgeProxy::render($server);
        if ($server['type'] === 'shadowsocks' && !in_array($server['protocol_settings']['cipher'] ?? '', [
            'aes-128-gcm', 'aes-192-gcm', 'aes-256-gcm', 'chacha20-ietf-poly1305',
            '2022-blake3-aes-128-gcm', '2022-blake3-aes-256-gcm', '2022-blake3-chacha20-poly1305',
        ], true)) return null;
        $method = match ($server['type']) {
            'trojan' => 'buildTrojan', 'vmess' => 'buildVmess', 'anytls' => 'buildAnyTLS',
            'shadowsocks' => 'buildShadowsocks', default => null,
        };
        if (!$method) return null;
        $server['name'] = 'node';
        $line = trim(Surfboard::$method($server['password'], $server));
        return str_contains($line, '=') ? trim(explode('=', $line, 2)[1]) : null;
    }
}
