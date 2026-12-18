<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

/** Reads the small public appearance preference shared with Whale-Theme. */
final class ThemePage
{
    public static function settings(): array
    {
        $theme = admin_setting('frontend_theme', 'Xboard');
        $theme = is_string($theme) ? $theme : 'Xboard';
        $isWhale = str_contains(strtolower($theme), 'whale') || str_contains(strtolower($theme), 'ez-theme');
        $saved = $isWhale ? admin_setting('theme_' . $theme, []) : [];
        if (is_string($saved)) {
            try {
                $saved = json_decode($saved, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $saved = [];
            }
        }
        if (!is_array($saved)) $saved = [];
        $appearance = $saved['appearance'] ?? ($isWhale ? 'dark' : 'system');
        return [
            'brand' => is_string($saved['brand_name'] ?? null) ? trim($saved['brand_name']) : '',
            'logo' => is_string($saved['logo_url'] ?? null) ? trim($saved['logo_url']) : '',
            'appearance' => in_array($appearance, ['system', 'light', 'dark'], true) ? $appearance : 'system',
        ];
    }
}
