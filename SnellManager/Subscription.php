<?php

declare(strict_types=1);

namespace Plugin\SnellManager;

use App\Protocols\Surge;
use Illuminate\Http\Request;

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
        $flag = $request->input('flag') ?? $request->userAgent() ?? '';
        $surge = is_string($flag) && app('protocols.manager')->matchProtocolClassName(strtolower($flag)) === Surge::class;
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
            if ($request->attributes->get('subscription_page.labels') === true) {
                $remaining[] = $server;
            } elseif ($surge && self::matches($server, $keywords)) {
                $server['password'] = data_get($user, 'uuid');
                $server['protocol_settings'] = ['version' => 6, 'mode' => 'default'];
                $pending[] = $server;
            }
        }
        // Keep only the authorized, filtered rows on this request until the Surge exporter is resolved.
        if ($pending) $request->attributes->set(self::PENDING, [$user, $pending]);
        return $remaining;
    }

    public static function append(array $servers, $user, Request $request): array
    {
        $pending = $request->attributes->get(self::PENDING);
        $request->attributes->remove(self::PENDING);
        if (!$pending || $pending[0] !== $user) return $servers;
        return array_merge($servers, $pending[1]);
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
