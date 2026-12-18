<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

/** Public appearance metadata and fixed user-center routes for the authentication shell. */
final class ThemePage
{
    public static function make(): array
    {
        $theme = admin_setting('frontend_theme', 'Xboard');
        $theme = is_string($theme) ? $theme : 'Xboard';
        $saved = [];
        $isWhale = str_contains(strtolower($theme), 'whale') || str_contains(strtolower($theme), 'ez-theme');
        if ($isWhale) {
            $value = admin_setting('theme_' . $theme, []);
            if (is_string($value)) {
                try { $value = json_decode($value, true, 64, JSON_THROW_ON_ERROR); }
                catch (\JsonException) { $value = []; }
            }
            if (is_array($value)) $saved = $value;
        }
        $brand = self::text($saved['brand_name'] ?? null) ?: (self::text(admin_setting('app_name', 'Xboard')) ?: 'Xboard');
        $logo = self::logo(self::text($saved['logo_url'] ?? null)) ?? self::logo(self::text(admin_setting('logo', '')));
        $appearance = $saved['appearance'] ?? 'system';
        return [
            'brand' => strcasecmp($brand, 'Whale Network') === 0 ? 'Whale Network Inc.' : $brand,
            'logo' => $logo,
            'appearance' => in_array($appearance, ['light', 'dark'], true) ? $appearance : 'system',
            'imageSources' => self::imageSources($logo),
            'navigation' => ['/#/dashboard' => '仪表盘'] + ($isWhale ? [
                '/#/shop' => '套餐订阅',
                '/#/docs' => '使用文档',
                '/#/orders' => '我的订单',
                '/#/nodes' => '节点状态',
                '/#/tickets' => '客户支持',
                '/#/invite' => '邀请有礼',
                '/#/profile' => '账户设置',
            ] : []),
        ];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function logo(string $value): ?string
    {
        if ($value === '' || strlen($value) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) return null;
        $parts = parse_url($value);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])) return null;
        if (str_starts_with($value, '/') && !str_starts_with($value, '//') && !isset($parts['host']) && !isset($parts['scheme'])) return $value;
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])
            || !preg_match('/\A[A-Za-z0-9.\-\[\]:]+\z/', $parts['host']) || filter_var($value, FILTER_VALIDATE_URL) === false) return null;
        return $value;
    }

    private static function imageSources(?string $logo): string
    {
        if ($logo === null || str_starts_with($logo, '/')) return "'self'";
        $parts = parse_url($logo);
        return "'self' https://" . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
