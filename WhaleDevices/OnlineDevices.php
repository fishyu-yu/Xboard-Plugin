<?php

declare(strict_types=1);

namespace Plugin\WhaleDevices;

use Throwable;

final class OnlineDevices
{
    private const WINDOW = 300;
    private const LIMIT = 100;

    /** @param callable(list<int>): array<int,string> $visibleNames */
    public static function snapshot(array $records, int $now, bool $detail, callable $visibleNames): ?array
    {
        $latest = [];
        $nodes = [];
        $recognized = false;
        foreach ($records as $field => $timestamp) {
            if (!is_string($field) || !str_contains($field, ':')
                || !(is_int($timestamp) || (is_string($timestamp) && ctype_digit($timestamp)))) {
                continue;
            }
            [$node, $address] = explode(':', $field, 2);
            $seen = (int) $timestamp;
            if ((int) $node <= 0 || (string) (int) $node !== $node || $seen <= 0 || $seen > $now) {
                continue;
            }
            $ip = self::normalizeIp($address);
            if ($ip === null) {
                continue;
            }
            $recognized = true;
            if ($now - $seen > self::WINDOW) {
                continue;
            }
            $latest[$ip] = max($latest[$ip] ?? 0, $seen);
            if ($detail) {
                $nodes[$ip][(int) $node] = true;
            }
        }
        // An incompatible hash must not be shown as a successful zero-device reading.
        if ($records !== [] && !$recognized) {
            return null;
        }
        $online = ['window_seconds' => self::WINDOW, 'updated_at' => $now, 'count' => count($latest)];
        if (!$detail) {
            return $online;
        }

        $online['items'] = [];
        if ($latest === []) {
            return $online;
        }
        // Redis hash order is undefined; break timestamp ties consistently at the limit.
        ksort($latest, SORT_STRING);
        arsort($latest, SORT_NUMERIC);
        $page = array_slice($latest, 0, self::LIMIT, true);
        $ids = [];
        foreach ($page as $ip => $seen) {
            $ids += $nodes[$ip];
        }
        try {
            $names = $visibleNames(array_keys($ids));
        } catch (Throwable) {
            $names = [];
        }
        foreach ($page as $ip => $seen) {
            $labels = [];
            foreach ($nodes[$ip] as $id => $_) {
                $name = $names[$id] ?? null;
                if (is_string($name) && trim($name) !== '' && preg_match('//u', $name)) {
                    $labels[$name] = $name;
                }
            }
            sort($labels, SORT_STRING);
            $online['items'][] = ['ip' => $ip, 'nodes' => $labels, 'last_seen_at' => $seen, 'location' => null];
        }
        return $online;
    }

    private static function normalizeIp(string $address): ?string
    {
        // A bare IPv6 tail is part of the address, never an inferred port.
        if (preg_match('/^\[([0-9a-f:.]+)\](?::[0-9]{1,5})?$/iD', $address, $match)
            || preg_match('/^([0-9.]+):[0-9]{1,5}$/D', $address, $match)) {
            $address = $match[1];
        }
        if (!filter_var($address, FILTER_VALIDATE_IP)) {
            return null;
        }
        $bytes = inet_pton($address);
        if (strlen($bytes) === 16 && str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")) {
            $bytes = substr($bytes, 12);
        }
        return inet_ntop($bytes) ?: null;
    }
}
