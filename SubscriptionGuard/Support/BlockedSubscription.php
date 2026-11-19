<?php

declare(strict_types=1);

namespace Plugin\SubscriptionGuard\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

final class BlockedSubscription
{
    private const NOTICE = '请登录面板处理您的账户订阅';
    private const HOST = 'subscription-blocked.invalid';
    private const PORT = 443;
    private const CIPHER = 'aes-128-gcm';
    private const PASSWORD = 'subscription-disabled';
    private const HEADERS = [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Cache-Control' => 'private, no-store, no-cache, max-age=0, must-revalidate',
        'Vary' => 'Accept, User-Agent, Sec-Fetch-Dest, Sec-Fetch-Mode',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public static function make(Request $request, mixed $configuredUrl): Response
    {
        $landing = self::safeUrl($configuredUrl) ?? self::safeUrl(admin_setting('app_url', ''));
        $headers = self::HEADERS + ($landing === null ? [] : ['profile-web-page-url' => $landing]);
        $flag = $request->input('flag');
        if ($flag !== null && !is_string($flag)) return self::denied($headers);

        try {
            // Resolve the same native client format as Xboard, but never call its real node
            // lookup, templates, or protocol filters with either account or placeholder data.
            $protocol = app('protocols.manager')->matchProtocolClassName(($flag === '' ? null : $flag) ?? $request->userAgent() ?? '');
            if (self::isBrowserNavigation($request, $flag, $protocol)) {
                return $landing === null
                    ? self::denied($headers)
                    : new Response('', 302, ['Location' => $landing] + self::HEADERS);
            }

            $payload = match ($protocol) {
                'App\\Protocols\\Clash', 'App\\Protocols\\ClashMeta', 'App\\Protocols\\Stash' =>
                    [self::clashProfile($request, $landing), 'text/yaml; charset=UTF-8'],
                'App\\Protocols\\Shadowsocks' => [self::sip008(), 'application/json'],
                'App\\Protocols\\QuantumultX' => [base64_encode('shadowsocks=' . self::HOST . ':' . self::PORT
                    . ', method=' . self::CIPHER . ', password=' . self::PASSWORD . ', tag=' . self::NOTICE . "\r\n"), self::HEADERS['Content-Type']],
                'App\\Protocols\\Loon' => [self::NOTICE . '=Shadowsocks,' . self::HOST . ',' . self::PORT
                    . ',' . self::CIPHER . ',' . self::PASSWORD . "\r\n", self::HEADERS['Content-Type']],
                null, 'App\\Protocols\\General', 'App\\Protocols\\Shadowrocket' =>
                    [self::uriList(), self::HEADERS['Content-Type']],
                default => null,
            };
            if ($payload === null) return self::denied($headers);

            $headers['Content-Type'] = $payload[1];
            return new Response($payload[0], 200, $headers);
        } catch (\Throwable) {
            // A format/host error must never fall through to real subscription generation.
            return self::denied($headers);
        }
    }

    public static function denied(array $headers = self::HEADERS): Response
    {
        return new Response(self::NOTICE, 403, $headers);
    }

    private static function isBrowserNavigation(Request $request, ?string $flag, ?string $protocol): bool
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true) || ($flag !== null && $flag !== '') || $protocol !== null) {
            return false;
        }
        $raw = $request->input('raw');
        if (is_array($raw) || in_array($raw, [1, '1', true], true)) return false;

        $destination = $request->header('Sec-Fetch-Dest');
        $mode = $request->header('Sec-Fetch-Mode');
        if (($destination !== null && $destination !== 'document') || ($mode !== null && $mode !== 'navigate')) {
            return false;
        }

        $html = AcceptHeader::fromString($request->header('Accept', ''))->all()['text/html'] ?? null;
        return $html !== null && $html->getQuality() > 0;
    }

    private static function safeUrl(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) return null;
        if (!filter_var($value, FILTER_VALIDATE_URL)) return null;
        $parts = parse_url($value);
        if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        return $value;
    }

    private static function uriList(): string
    {
        $auth = rtrim(strtr(base64_encode(self::CIPHER . ':' . self::PASSWORD), '+/', '-_'), '=');
        return base64_encode('ss://' . $auth . '@' . self::HOST . ':' . self::PORT . '#' . rawurlencode(self::NOTICE) . "\r\n");
    }

    private static function sip008(): string
    {
        return json_encode(['version' => 1, 'servers' => [[
            'id' => '620eef0c-1847-40ad-ae4b-8e91cfcb65c1',
            'remarks' => self::NOTICE,
            'server' => self::HOST,
            'server_port' => self::PORT,
            'method' => self::CIPHER,
            'password' => self::PASSWORD,
        ]]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function clashProfile(Request $request, ?string $landing): string
    {
        // Let the active placeholder profile refresh itself and reach the recovery page.
        // Only exact, syntactically safe domains can become DIRECT rules, not rule expressions.
        $rules = [];
        foreach ([$request->getHost(), $landing === null ? null : parse_url($landing, PHP_URL_HOST)] as $host) {
            if (!is_string($host) || !preg_match('/\A[a-z0-9.-]+\z/i', $host)) continue;
            $host = strtolower(rtrim($host, '.'));
            if ($host === '') continue;
            $rules[$host] = "  - 'DOMAIN,{$host},DIRECT'\n";
        }

        return "mode: rule\nproxies:\n"
            . "  - name: '" . self::NOTICE . "'\n    type: ss\n    server: " . self::HOST . "\n    port: " . self::PORT
            . "\n    cipher: " . self::CIPHER . "\n    password: " . self::PASSWORD . "\n"
            . "proxy-groups:\n  - name: '账户订阅'\n    type: select\n    proxies:\n      - '" . self::NOTICE . "'\n"
            . "rules:\n" . implode('', $rules) . "  - 'MATCH,账户订阅'\n";
    }
}
