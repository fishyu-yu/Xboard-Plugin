<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Surge;
use App\Utils\Helper;
use GuzzleHttp\Psr7\Uri;

// Template fields and supported native builders follow Xboard's Surge exporter.
// See THIRD_PARTY_NOTICES.md for the upstream MIT license.
final class SurgeProtocol extends Surge
{
    protected function filterServersByVersion()
    {
        $this->allowedProtocols[] = 'vless';

        return parent::filterServersByVersion();
    }

    public function handle()
    {
        $servers = array_values($this->servers);
        $vless = [];
        foreach ($servers as $index => $server) {
            if ($server['type'] === 'vless' && ($line = VlessWebSocket::render($server)) !== null) {
                $vless[$index] = $line;
            }
        }
        if ($vless === []) {
            return parent::handle();
        }

        $template = subscribe_template('surge');
        if (!is_string($template) || !str_contains($template, '$proxies')) {
            return parent::handle();
        }

        $lines = [];
        $names = [];
        foreach ($servers as $index => $server) {
            if ($server['type'] === 'vless') {
                continue;
            }
            $line = self::nativeLine($server);
            if ($line !== '') {
                $lines[$index] = $line;
                $names[$index] = $server['name'];
            }
        }

        $occupied = self::policyNames($template, $names);
        foreach ($vless as $index => $line) {
            $name = str_replace(['//', '\\'], ' ', $servers[$index]['name']);
            $name = trim(preg_replace('/[=,;"#\x00-\x1f\x7f]+/', ' ', $name));
            $name = $name === '' ? 'VLESS' : $name;
            $candidate = $name;
            for ($suffix = 2; isset($occupied[strtolower($candidate)]); $suffix++) {
                $candidate = $name . ' (' . $suffix . ')';
            }
            $occupied[strtolower($candidate)] = true;
            $names[$index] = $candidate;
            $lines[$index] = $candidate . ' = ' . $line . "\r\n";
        }

        ksort($lines);
        ksort($names);
        $request = request();
        $domain = $request->header('Host');
        $url = Helper::getSubscribeUrl($this->user['token'], $domain ? 'https://' . $domain : null);
        $query = ['flag' => 'surge'];
        foreach (['types', 'filter'] as $key) {
            $value = $request->input($key);
            if (is_string($value) && $value !== '') {
                $query[$key] = $value;
            }
        }
        $appName = admin_setting('app_name', 'XBoard');

        $profile = strtr($template, [
            '$subs_link' => (string) Uri::withQueryValues(new Uri($url), $query),
            '$subs_domain' => $domain ?? '',
            '$proxies' => implode('', $lines),
            '$proxy_group' => implode(', ', $names),
            '$subscribe_info' => $this->subscriptionInfo($appName),
        ]);

        return response($profile, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => "attachment;filename*=UTF-8''" . rawurlencode($appName) . '.conf',
        ]);
    }

    private static function nativeLine(array $server): string
    {
        $password = $server['password'];

        return match ($server['type']) {
            'shadowsocks' => in_array($server['protocol_settings']['cipher'] ?? null, [
                'aes-128-gcm', 'aes-192-gcm', 'aes-256-gcm', 'chacha20-ietf-poly1305',
                '2022-blake3-aes-128-gcm', '2022-blake3-aes-256-gcm',
            ], true) ? parent::buildShadowsocks($password, $server) : '',
            'vmess' => parent::buildVmess($password, $server),
            'trojan' => parent::buildTrojan($password, $server),
            'hysteria' => parent::buildHysteria($password, $server),
            'anytls' => parent::buildAnyTLS($password, $server),
            'socks' => parent::buildSocks($password, $server),
            'http' => parent::buildHttp($password, $server),
            default => '',
        };
    }

    private static function policyNames(string $template, array $names): array
    {
        $names = array_merge($names, ['DIRECT', 'REJECT', 'REJECT-DROP', 'REJECT-NO-DROP', 'REJECT-TINYGIF']);
        $sections = preg_split('/^\h*\[([^\]\r\n]+)\]\h*\r?$/m', $template, -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($index = 1, $count = count($sections); $index < $count; $index += 2) {
            if (in_array(strtolower($sections[$index]), ['proxy', 'proxy group'], true)) {
                preg_match_all('/^\h*([^#;\s=][^=\r\n]*)=/m', $sections[$index + 1], $keys);
                $names = array_merge($names, array_map('trim', $keys[1]));
            }
        }

        return array_fill_keys(array_map('strtolower', $names), true);
    }

    private function subscriptionInfo(string $appName): string
    {
        $user = $this->user;
        $upload = round($user['u'] / 1073741824, 2);
        $download = round($user['d'] / 1073741824, 2);
        $total = round($user['transfer_enable'] / 1073741824, 2);
        $remaining = $total - $upload - $download;
        $expiry = $user['expired_at'] === null ? '长期有效' : date('Y-m-d H:i:s', $user['expired_at']);

        return "title={$appName}订阅信息, content=上传流量：{$upload}GB\\n下载流量：{$download}GB\\n剩余流量：{$remaining}GB\\n套餐流量：{$total}GB\\n到期时间：{$expiry}";
    }
}
