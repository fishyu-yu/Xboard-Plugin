<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Protocols\ClashMeta;
use App\Protocols\General;
use App\Protocols\Shadowrocket;
use App\Protocols\Stash;
use App\Protocols\Surfboard;
use App\Protocols\SingBox;
use App\Protocols\Surge;
use Illuminate\Http\Request;

final class Clients
{
    public static function aliases(): void
    {
        $request = request();
        $agent = $request->input('flag') ?: $request->userAgent();
        if (!is_string($agent)) return;
        if (preg_match('~^(egern|smproxy|corduit)(?:[/\s]|$)~i', $agent, $m)) {
            $request->attributes->set('snell_vless.format', strtolower($m[1]));
            $request->merge(['flag' => 'general']);
        } elseif (preg_match('~^(?:mihomo|clash[ .-]?meta|whale[ -]?network(?:app)?)(?:[/\s]|$)~i', $agent)) {
            $request->merge(['flag' => 'meta']);
        } elseif (preg_match('~^(?:singbox|sfa|sfi|sft)(?:[/\s]|$)~i', $agent)) {
            $request->merge(['flag' => 'sing-box']);
        }
    }

    public static function supports(string $native, Request $request): bool
    {
        $ua = $request->userAgent() ?? '';
        $flag = strtolower((string) $request->input('flag', ''));
        if ($request->input('snell') === '0') return false;
        if ($native === General::class) {
            if (preg_match('~^egern[/ ]+v?(\d+\.\d+(?:\.\d+)?)~i', $ua, $m) && version_compare($m[1], '2.22', '<')) return false;
            return $request->attributes->has('snell_vless.format');
        }
        if ($native === Shadowrocket::class) return true;
        if ($native === Stash::class || $native === Surfboard::class) {
            if (!preg_match('~^(?:stash|surfboard)(?:[ /]+(mac|tv))?[/ ]+v?(\d+\.\d+(?:\.\d+)?)~i', $ua, $m)) return true;
            $platform = strtolower($m[1]);
            $min = $native === Stash::class ? ($platform === 'mac' ? '4.3' : '3.6') : ($platform === 'tv' ? '1.3' : '2.38');
            return version_compare($m[2], $min, '>=');
        }
        if ($native === Surge::class) {
            if (preg_match('~surge(?:[ /]+(ios|mac))?[/ ]+v?(\d+\.\d+(?:\.\d+)?)~i', $ua, $m)) {
                return version_compare($m[2], strtolower($m[1]) === 'mac' ? '6.7.0' : '5.20.0', '>=');
            }
            return true;
        }
        if ($native === ClashMeta::class) {
            // Whale sends flclash/1.0, not the version of its embedded Mihomo core.
            if (preg_match('~(?:mihomo|clash[ .-]?meta)[/ ]+v?(\d+\.\d+\.\d+)~i', $ua, $m)) {
                return version_compare($m[1], '1.19.34', '>=');
            }
            return in_array($flag, ['meta', 'flclash', 'verge'], true)
                || preg_match('~^(?:flclash|clash-verge|verge|mihomo|meta|clash[ .-]?meta)(?:[/\s]|$)~i', $ua) === 1
                || $request->input('snell') === '1';
        }
        if ($native === SingBox::class) {
            if (preg_match('~(?:sing-box|singbox|sfa|sfi|sfm|sft)[/ ]+v?(\d+\.\d+\.\d+)~i', $ua, $m)) {
                return version_compare($m[1], '1.14.0', '>=');
            }
            return in_array($flag, ['sing-box', 'sfm'], true) || $request->input('snell') === '1';
        }
        return false;
    }
}
