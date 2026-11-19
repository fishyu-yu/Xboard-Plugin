<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use App\Models\Plugin as StoredPlugin;

/** Resolve current request-scoped state; never retain a user or enabled flag in an Octane worker. */
final class Runtime
{
    public const CODE = 'real_name_verify';
    public const PAGE = '/real-name-verify';
    public const API = '/api/v1/real-name-verify';
    public const VERSION = '1.2.0';

    public static function settings(): ?Settings
    {
        // PluginManager retains loaded instances in queue/Workerman processes. Read the primary
        // database at every operation boundary so disable/workflow/key changes cannot stay stale.
        $plugin = StoredPlugin::query()->useWritePdo()->where('code', self::CODE)->first(['is_enabled', 'config']);
        if ($plugin === null || !$plugin->is_enabled) return null;
        $raw = $plugin->config;
        if ($raw === null || $raw === '') return new Settings();
        if (!is_string($raw)) throw new VerificationException('实名认证配置格式无效，请联系站点管理员。', 503, 'REALNAME_NOT_CONFIGURED');
        try {
            $values = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new VerificationException('实名认证配置格式无效，请联系站点管理员。', 503, 'REALNAME_NOT_CONFIGURED');
        }
        if (!$values instanceof \stdClass && $values !== []) {
            throw new VerificationException('实名认证配置格式无效，请联系站点管理员。', 503, 'REALNAME_NOT_CONFIGURED');
        }
        return new Settings((array) $values);
    }

    public static function verification(): ?Verification
    {
        $settings = self::settings();
        return $settings === null ? null : new Verification($settings);
    }
}
