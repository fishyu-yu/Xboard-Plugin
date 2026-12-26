<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use App\Services\Plugin\HookManager;
use App\Services\ServerService;
use Illuminate\Http\Request;

final class NodeTypes
{
    private const LABELS = [
        'shadowsocks' => 'Shadowsocks', 'vmess' => 'VMess', 'vless' => 'VLESS',
        'trojan' => 'Trojan', 'hysteria' => 'Hysteria', 'hysteria2' => 'Hysteria 2',
        'tuic' => 'TUIC', 'anytls' => 'AnyTLS', 'socks' => 'SOCKS5',
        'http' => 'HTTP', 'naive' => 'Naive', 'mieru' => 'Mieru', 'snell' => 'Snell',
    ];

    public static function forUser($user, Request $request): array
    {
        try {
            // Use the same permission-aware source and plugin filter as Xboard's subscription.
            $servers = ServerService::getAvailableServers($user);
            $request->attributes->set('subscription_page.labels', true);
            try {
                $servers = HookManager::filter('client.subscribe.servers', $servers, $user, $request);
            } finally {
                $request->attributes->remove('subscription_page.labels');
            }

            return is_iterable($servers) ? self::fromServers($servers, $request) : [];
        } catch (\Throwable $exception) {
            // This optional information must never prevent the subscription page from loading.
            return [];
        }
    }

    public static function fromServers(iterable $servers, Request $request): array
    {
        $types = $request->input('types');
        $allowed = is_string($types) && $types !== '' && $types !== 'all'
            ? array_intersect(self::split($types), array_keys(self::LABELS)) : [];
        $filter = $request->input('filter');
        $keywords = is_string($filter) && mb_strlen($filter) <= 20 ? self::split($filter) : [];
        $labels = [];

        foreach ($servers as $server) {
            if (!is_array($server)) {
                continue;
            }
            $type = $server['type'] ?? null;
            if (!is_string($type) || !isset(self::LABELS[$type]) || ($allowed && !in_array($type, $allowed, true))) {
                continue;
            }
            if ($keywords && !self::matchesKeywords($server, $keywords)) {
                continue;
            }
            $label = $type === 'hysteria' && (int) ($server['protocol_settings']['version'] ?? 1) === 2
                ? 'Hysteria 2' : self::LABELS[$type];
            $labels[$label] = true;
        }

        return array_keys($labels);
    }

    private static function split(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[|,｜]+/', $value)), static fn ($item) => $item !== ''));
    }

    private static function matchesKeywords(array $server, array $keywords): bool
    {
        $name = is_string($server['name'] ?? null) ? $server['name'] : '';
        $tags = is_array($server['tags'] ?? null) ? $server['tags'] : [];
        foreach ($keywords as $keyword) {
            if (stripos($name, $keyword) !== false || in_array($keyword, $tags)) {
                return true;
            }
        }

        return false;
    }
}
