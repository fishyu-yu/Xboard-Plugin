<?php

declare(strict_types=1);

use Plugin\WhaleDevices\OnlineDevices;

require __DIR__ . '/../WhaleDevices/OnlineDevices.php';

function check(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}

$now = 1795168800;
$reads = [];
$lookup = static function (array $ids) use (&$reads): array {
    $reads[] = $ids;
    return [1 => '香港 01', 2 => '香港 01', 3 => 'London', 4 => 'stale', 5 => "bad\xff", 6 => '0'];
};
$base = ['window_seconds' => 300, 'updated_at' => $now];
$empty = $base + ['count' => 0, 'items' => []];
check(OnlineDevices::snapshot([], $now, true, $lookup) === $empty, 'empty hash');
check(OnlineDevices::snapshot(['1:192.0.2.2' => $now - 301], $now, true, $lookup) === $empty, 'all expired');
check(OnlineDevices::snapshot(['old layout' => 'not a timestamp'], $now, true, $lookup) === null, 'incompatible hash');
$records = [
    '1:203.0.113.8:443' => (string) ($now - 198),
    '2:::ffff:203.0.113.8' => $now - 10,
    '3:::FFFF:CB00:7108' => $now - 35,
    '4:203.0.113.8' => $now - 301,
    '5:203.0.113.8' => $now - 240,
    '6:[2001:0DB8:0000:0:0:0:0:1]:80' => $now - 12,
    '2:2001:db8::1' => $now,
    '7:2001:db8::1:443' => $now - 300,
    '8:192.0.2.255' => $now + 1,
    '9:192.0.2.107' => $now * 1000,
    '1:192.0.2.108' => $now . 'x',
    '1:192.0.2.109' => [$now],
    '1:192.0.2.110' => (float) $now,
    'abc:192.0.2.1' => $now,
    '0:192.0.2.2' => $now,
    '9223372036854775808:192.0.2.3' => $now,
    '1:192.0.2.4:bad' => $now,
    '1:fe80::1%eth0' => $now,
    '1:999.2.3.4' => $now,
    '1:secret.test' => $now,
    '1:192.0.2.9' . "\0x" => $now,
    100 => $now,
];
$summary = $base + ['count' => 3];
check(OnlineDevices::snapshot($records, $now, false, $lookup) === $summary && $reads === [], 'exact summary, no lookups');
$detail = OnlineDevices::snapshot($records, $now, true, $lookup);
check($detail === $summary + ['items' => [
    ['ip' => '2001:db8::1', 'nodes' => ['0', '香港 01'], 'last_seen_at' => $now, 'location' => null],
    ['ip' => '203.0.113.8', 'nodes' => ['London', '香港 01'], 'last_seen_at' => $now - 10, 'location' => null],
    ['ip' => '2001:db8::1:443', 'nodes' => [], 'last_seen_at' => $now - 300, 'location' => null],
]], 'normalized IPs, names, inclusive cutoff, timestamps and schema');
check(count($reads) === 1 && !in_array(4, $reads[0], true), 'one lookup without stale nodes');
check(OnlineDevices::snapshot(array_reverse($records, true), $now, true, $lookup) === $detail, 'independent of hash order');
json_encode($detail, JSON_THROW_ON_ERROR);
$withoutNames = OnlineDevices::snapshot($records, $now, true, static fn () => throw new Error('offline'));
check(array_column($withoutNames['items'], 'nodes') === [[], [], []], 'failed node lookup keeps valid online data');

$many = [];
for ($i = 1; $i <= 105; $i++) {
    $many["$i:198.51.100.$i"] = $now - $i;
}
$many['106:198.51.100.105'] = $now;
$reads = [];
$page = OnlineDevices::snapshot($many, $now, true, $lookup);
check($page['count'] === 105 && count($page['items']) === 100, 'count before truncation');
check($page['items'][0]['ip'] === '198.51.100.105' && $page['items'][99]['ip'] === '198.51.100.99', 'latest 100 after deduplication');
check(count($reads) === 1 && count($reads[0]) === 101 && !in_array(100, $reads[0], true), 'only look up nodes on the page');
$ties = array_fill_keys(array_keys($many), $now);
check(OnlineDevices::snapshot($ties, $now, true, $lookup) === OnlineDevices::snapshot(array_reverse($ties), $now, true, $lookup), 'stable ties across cutoff');
check(OnlineDevices::snapshot($many, $now, false, $lookup) === $base + ['count' => 105], 'full summary count');
fwrite(STDOUT, "PASS WhaleDevices snapshots, IP normalization, window, name privacy and truncation\n");
