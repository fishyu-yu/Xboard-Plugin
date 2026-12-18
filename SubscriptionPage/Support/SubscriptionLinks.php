<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use GuzzleHttp\Psr7\Uri;
use Illuminate\Http\Request;

final class SubscriptionLinks
{
    public static function make(Request $request): array
    {
        // Keep custom subscription paths, path tokens, query tokens, and node filters.
        $query = $request->query();
        unset($query['raw'], $query['flag']);
        $query['raw'] = '1';
        $formats = [
            'auto' => ['通用订阅', null, '自动识别客户端，适合大多数应用'],
            'clash' => ['Clash / Mihomo', 'meta', '适用于 Clash Meta、Mihomo 等客户端'],
            'sing-box' => ['sing-box', 'sing-box', '适用于 sing-box 客户端'],
            'surge' => ['Surge', 'surge', '适用于 Surge 客户端'],
            'stash' => ['Stash', 'stash', '适用于 Stash 客户端'],
            'quantumult-x' => ['Quantumult X', 'quantumult-x', '适用于 Quantumult X 客户端'],
        ];

        $result = [];
        foreach ($formats as $key => [$label, $flag, $description]) {
            $parameters = $query;
            if ($flag !== null) {
                $parameters['flag'] = $flag;
            }
            $result[$key] = [
                'label' => $label,
                'description' => $description,
                'url' => $request->url() . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986),
            ];
        }

        return $result;
    }

    public static function androidDownload(string $setting, string $panel): ?string
    {
        $value = trim($setting) ?: trim((string) admin_setting('android_download_url', ''));
        if ($value === '') return 'https://app.shenzhenluluuniversity.tech/#platforms';
        if (preg_match('~[\x00-\x20\x7f\\\\]~', $value) || str_starts_with($value, '//')) return null;
        if (str_starts_with($value, '/') && self::panelUrl($panel)) {
            $value = (string) (new Uri($panel))->withPath('')->withQuery('')->withFragment('') . $value;
        }
        $url = self::panelUrl($value);
        return $url && str_starts_with(strtolower($url), 'https://') ? $url : null;
    }

    public static function panelUrl(string $url): ?string
    {
        return filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true)
            && parse_url($url, PHP_URL_USER) === null
            ? $url : null;
    }
}
