<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\Surge;
use App\Utils\Helper;
use GuzzleHttp\Psr7\Uri;

// Template fields follow Xboard's Surge exporter.
// See THIRD_PARTY_NOTICES.md for the upstream MIT license.
class SurgeProtocol extends Surge
{
    public $allowedProtocols = SurgeProxy::TYPES;

    // Xboard's native Hysteria 2 rule compares semantic versions against an iOS build number.
    // The supported Surge versions for this exporter already include Hysteria 2.
    protected $protocolRequirements = [];

    protected string $format = 'surge';

    public function handle()
    {
        $template = subscribe_template($this->format);
        if ($template === null) {
            $defaultTemplate = base_path($this->format === 'surfboard' ? \App\Protocols\Surfboard::DEFAULT_TEMPLATE_FILE : self::DEFAULT_TEMPLATE_FILE);
            $template = is_readable($defaultTemplate) ? file_get_contents($defaultTemplate) : null;
        }
        if (!is_string($template) || !str_contains($template, '$proxies')) {
            if ($this->format === 'surfboard') {
                return response('Surfboard template must contain $proxies.', 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
            return parent::handle();
        }

        $lines = [];
        $names = [];
        $occupied = self::policyNames($template);
        foreach ($this->servers as $server) {
            $line = $this->renderProxy($server);
            if ($line === null) {
                continue;
            }
            $name = str_replace(['//', '\\'], ' ', $server['name']);
            $name = trim(preg_replace('/[=,;"#\x00-\x1f\x7f]+/', ' ', $name));
            $name = $name === '' ? strtoupper($server['type']) : $name;
            $candidate = $name;
            for ($suffix = 2; isset($occupied[strtolower($candidate)]); $suffix++) {
                $candidate = $name . ' (' . $suffix . ')';
            }
            $occupied[strtolower($candidate)] = true;
            $names[] = $candidate;
            $lines[] = $candidate . ' = ' . $line . "\r\n";
        }
        if ($lines === []) {
            return response('No compatible nodes are available.', 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $request = request();
        $domain = $request->header('Host');
        $url = Helper::getSubscribeUrl($this->user['token'], $domain ? 'https://' . $domain : null);
        $query = ['flag' => $this->format];
        foreach (['types', 'filter', 'snell'] as $key) {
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
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => "attachment;filename*=UTF-8''" . rawurlencode($appName) . '.conf',
        ]);
    }

    protected function renderProxy(array $server): ?string
    {
        return SurgeProxy::render($server);
    }

    private static function policyNames(string $template): array
    {
        $names = ['DIRECT', 'REJECT', 'REJECT-DROP', 'REJECT-NO-DROP', 'REJECT-TINYGIF'];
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
