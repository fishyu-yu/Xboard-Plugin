<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class BrowserRequest
{
    public static function restrictedBrowser(string $agent, string $list): ?string
    {
        // Missing Network Information API support is not a reliable 360 identifier.
        $browsers = [
            'wechat' => ['~micromessenger~i', '微信内置浏览器'],
            'qq' => ['~qqbrowser|\bqq/\d~i', 'QQ 浏览器'],
            '360' => ['~qihu|qihoo|360ee|360se|360browser|360 aphone~i', '360 浏览器'],
            'baidu' => ['~bidubrowser|baidubrowser|baiduboxapp~i', '百度浏览器'],
            'sogou' => ['~metasr|sogou~i', '搜狗浏览器'],
            'uc' => ['~ucbrowser|ucweb~i', 'UC 浏览器'],
            'maxthon' => ['~maxthon~i', '傲游浏览器'],
        ];
        $restricted = array_map('trim', explode(',', strtolower($list)));
        foreach ($browsers as $key => [$pattern, $name]) {
            if (preg_match($pattern, $agent)) {
                return in_array((string) $key, $restricted, true) ? $name : null;
            }
        }
        return null;
    }

    /** Explicit formats and native clients always retain Xboard's original response. */
    public static function matches(Request $request, array $clientFlags = []): bool
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        // Do not interpret malformed array inputs or override an explicit format.
        $raw = $request->input('raw');
        $flag = $request->input('flag');
        if (is_array($raw) || in_array($raw, [1, '1', true], true)
            || ($flag !== null && $flag !== '')) {
            return false;
        }

        // Sogou's MetaSr token is not a request from the Meta subscription client.
        $agent = str_replace('metasr', '', strtolower($request->userAgent() ?? ''));
        foreach ($clientFlags as $clientFlag) {
            if (is_string($clientFlag) && $clientFlag !== ''
                && str_contains($agent, strtolower($clientFlag))) {
                return false;
            }
        }

        $destination = $request->header('Sec-Fetch-Dest');
        $mode = $request->header('Sec-Fetch-Mode');
        if (($destination !== null && $destination !== 'document')
            || ($mode !== null && $mode !== 'navigate')) {
            return false;
        }

        // */* is common in subscription clients and must never select the webpage.
        $html = AcceptHeader::fromString($request->header('Accept', ''))->all()['text/html'] ?? null;

        return $html !== null && $html->getQuality() > 0;
    }
}
