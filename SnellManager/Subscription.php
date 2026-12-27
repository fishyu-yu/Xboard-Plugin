<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Plugin\SurgeVless\SurgeProxy;

final class Subscription
{
    private const PENDING = 'snell_manager.pending';

    public static function select(array $servers, $user, Request $request): array
    {
        $request->attributes->remove(self::PENDING);
        $types = self::split($request->input('types'));
        $explicit = in_array('snell', $types, true);
        if (!in_array('snell', array_column($servers, 'type'), true) && !$explicit) return $servers;
        $include = (!$types || $types === ['all'] || $explicit)
            && data_get($user, 'u', 0) + data_get($user, 'd', 0) < data_get($user, 'transfer_enable', 0);
        $filter = $request->input('filter');
        $keywords = is_string($filter) && mb_strlen($filter) <= 20 ? self::split($filter) : [];
        $remaining = $pending = [];
        foreach ($servers as $server) {
            if ($server['type'] !== 'snell') {
                // Xboard treats an empty intersection with VALID_TYPES as no restriction.
                if (!$explicit || in_array($server['type'], $types, true)) $remaining[] = $server;
                continue;
            }
            if (!$include || empty($server['enabled']) || empty($server['show'])
                || !str_starts_with((string) ($server['code'] ?? ''), 'snell-manager-')) continue;
            $server['protocol_settings'] = ['version' => 6, 'mode' => 'default'];
            if ($request->attributes->get('subscription_page.labels') === true) {
                $remaining[] = $server;
            } elseif (self::matches($server, $keywords)) {
                $server['password'] = data_get($user, 'uuid');
                $pending[] = $server;
            }
        }
        // Only a compatible exporter consumes these rows, after the host's native type whitelist.
        if ($pending) $request->attributes->set(self::PENDING, [$user, $pending]);
        return $remaining;
    }

    public static function appendSurge(array $servers, $user, Request $request): array
    {
        $supported = defined(SurgeProxy::class . '::SNELL_SHADOW_TLS') && SurgeProxy::SNELL_SHADOW_TLS === 3;
        if (preg_match('~surge(?:[ /]+(ios|mac))?[/ ]+v?(\d+\.\d+(?:\.\d+)?)~i', $request->userAgent() ?? '', $m)) {
            $supported = $supported && version_compare($m[2], strtolower($m[1]) === 'mac' ? '6.12' : '6.0', '>=');
        }
        return self::append($servers, $user, $request, $supported);
    }

    public static function append(array $servers, $user, Request $request, bool $shadowTls = false): array
    {
        $pending = $request->attributes->get(self::PENDING);
        $request->attributes->remove(self::PENDING);
        if (!$pending || $pending[0] !== $user) return $servers;
        // Only reload the already authorized rows. Xboard's serialized Server omits Snell settings.
        $nodes = Nodes::managed()->useWritePdo()->whereIn('id', array_column($pending[1], 'id'))
            ->where('enabled', true)->where('show', true)->whereJsonContains('group_ids', (string) data_get($user, 'group_id'))
            ->get(['id', 'host', 'port', 'protocol_settings'])->keyBy('id');
        foreach ($pending[1] as $server) {
            $node = $nodes->get($server['id']);
            if (!$node || $node->host !== $server['host'] || (int) $node->port !== (int) $server['port']) continue;
            $settings = ShadowTls::stored($node);
            if (!empty($settings['shadow_tls_enabled'])) {
                if (!$shadowTls) continue;
                $password = ShadowTls::password($settings);
                if ($password === null || !ShadowTls::validSni($settings['shadow_tls_sni'] ?? null)) {
                    Log::warning('ShadowTLS 配置无效，已跳过 Snell 节点。', ['node_id' => $node->id]);
                    continue;
                }
                $server['protocol_settings'] += ['shadow_tls_enabled' => true, 'shadow_tls_sni' => $settings['shadow_tls_sni'],
                    'shadow_tls_password' => $password];
            }
            $servers[] = $server;
        }
        return $servers;
    }

    private static function split(mixed $input): array
    {
        if (!is_string($input)) return [];
        return array_values(array_filter(array_map('trim', preg_split('/[|,｜]+/', $input)), static fn ($s) => $s !== ''));
    }

    private static function matches(array $server, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (stripos($server['name'], $keyword) !== false || in_array($keyword, $server['tags'] ?? [], true)) return true;
        }
        return !$keywords;
    }
}
