<?php

declare(strict_types=1);

use App\Http\Controllers\V1\Client\ClientController;
use App\Models\User;
use App\Services\AuthService;
use App\Services\DeviceStateService;
use App\Services\Plugin\HookManager;
use App\Services\Plugin\PluginManager;
use App\Services\ServerService;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

function matchesSubscription(array $actual, array $original, array $expected): bool
{
    $extension = $actual['whale_devices'] ?? null;
    unset($actual['whale_devices']);
    return $actual === $original && $extension === $expected;
}

// Laravel's SQLite grammar otherwise also prefixes the json_each virtual table.
$sqlitePrefix = '';
require __DIR__ . '/support/whale_xboard.php';
// DeviceStateService compares against time(), not the Laravel clock.
Illuminate\Support\Facades\Date::setTestNow(new DateTimeImmutable());

$router->get('/s/{token}', [ClientController::class, 'subscribe'])->name('client.subscribe');
$router->getRoutes()->refreshNameLookups();
foreach (['2025_01_05_131425_create_v2_server_table', '2025_01_10_152139_add_device_limit_column',
    '2026_03_28_161536_add_traffic_fields_to_servers'] as $migration) {
    (require "$source/database/migrations/$migration.php")->up();
}
// The reset migration also runs a console backfill outside the HTTP test harness.
Schema::table('v2_user', static fn ($table) => $table->integer('next_reset_at')->nullable());

$owner = app(UserService::class)->createUser(['email' => 'owner@example.test', 'group_id' => 8, 'transfer_enable' => 1024]);
$owner->save();
$other = app(UserService::class)->createUser(['email' => 'other@example.test', 'group_id' => 9, 'transfer_enable' => 1024]);
$other->save();
foreach ([
    ['id' => 1, 'name' => '香港 01'],
    ['id' => 2, 'name' => 'other group', 'group_ids' => '["9"]'],
    ['id' => 3, 'name' => 'hidden', 'show' => false],
    ['id' => 4, 'name' => 'exhausted', 'transfer_enable' => 30, 'u' => 20, 'd' => 10],
    ['id' => 5, 'name' => 'Tokyo', 'transfer_enable' => 0],
    ['id' => 6, 'name' => '香港 01', 'transfer_enable' => 100, 'd' => 10],
] as $row) {
    DB::table('v2_server')->insert($row + [
        'type' => 'vless', 'host' => 'never-return.test', 'port' => '443', 'server_port' => 443,
        'rate' => 1, 'group_ids' => '["8"]', 'show' => true, 'protocol_settings' => '{}',
    ]);
}
$visible = array_column(ServerService::getAvailableServers($owner), 'name');
sort($visible);
must($visible === ['Tokyo', '香港 01', '香港 01'], 'official node visibility fixture');

$auth = (new AuthService($owner))->generateAuthData()['auth_data'];
$first = ['HTTP_AUTHORIZATION' => $auth];
$primary = PersonalAccessToken::findToken(substr($auth, 7));
$next = $owner->createToken('another session');
$second = ['HTTP_AUTHORIZATION' => 'Bearer ' . $next->plainTextToken];
$foreign = $other->createToken('other account');
$foreignHeader = ['HTTP_AUTHORIZATION' => 'Bearer ' . $foreign->plainTextToken];
$expired = $owner->createToken('expired', ['*'], now()->subMinute());
$tokenCount = PersonalAccessToken::count();
must(!str_contains($auth, '|') && $primary !== null, 'stock Xboard bearer without numeric prefix');

$now = now()->getTimestamp();
$key = 'user_devices:' . $owner->id;
$otherKey = 'user_devices:' . $other->id;
$redis = new class {
    public array $hashes = [];
    public array $reads = [];
    public array $unexpected = [];

    public function hgetall(string $key): mixed
    {
        $this->reads[] = $key;
        $value = $this->hashes[$key];
        if ($value instanceof Throwable) {
            throw $value;
        }
        return $value;
    }

    public function __call(string $name, array $args): never
    {
        $this->unexpected[] = $name;
        throw new LogicException("Unexpected Redis command: $name");
    }
};
Redis::swap($redis);
$redis->hashes = [
    $key => ['1:203.0.113.8' => (string) ($now - 10), '6:203.0.113.8' => $now - 30,
        '5:203.0.113.8' => $now - 40, '2:203.0.113.8' => $now - 10, '3:203.0.113.8' => $now - 30,
        '4:203.0.113.8' => $now - 60, '77:203.0.113.8' => $now - 20],
    $otherKey => ['2:2001:db8::7' => $now],
];
must(app(DeviceStateService::class)->getDeviceCount($owner->id) === 1 && $redis->reads === [$key], 'stock device key and hash layout');
$redis->reads = [];
$code = 'whale_devices';
$hook = 'user.subscribe.response';
$path = 'v1/user/getSubscribe';
$detail = ['whale_devices' => 'detail'];
$summary = ['whale_devices' => 'summary'];
$manager = new PluginManager();
$tables = Schema::getTableListing();
must($manager->upload(new UploadedFile($archive, 'WhaleDevices.zip', test: true)), 'upload actual ZIP');
must($manager->install($code) && $tables === Schema::getTableListing(), 'install without a migration');
$plain = body(hit($path, input: $detail, headers: $first));
must(!array_key_exists($code, $plain) && isset($plain['subscribe_url']), 'disabled by default');
must($manager->enable($code), 'enable plugin');
$entry = (new ReflectionClass(Plugin\WhaleDevices\Plugin::class))->getFileName();
must(realpath($entry) === realpath($manager->getUserPluginPath($code) . '/Plugin.php'), 'loaded from installed ZIP');
foreach ([[], ['whale_devices' => ['detail']], ['whale_devices' => 'DETAIL'], ['whale_devices' => '1']] as $input) {
    must(body(hit($path, input: $input, headers: $first)) === $plain, 'other queries unchanged');
}
must(hit($path, input: $detail)->getStatusCode() === 403, 'anonymous denied');
must(hit($path, input: $detail, headers: ['HTTP_AUTHORIZATION' => 'Bearer ' . $expired->plainTextToken])->getStatusCode() === 403, 'expired token denied');
$stockList = body(hit('v1/user/getActiveSession', input: $detail, headers: $first));
must(in_array($primary->id, array_column($stockList, 'id'), true) && !isset($stockList[0]['is_current']), 'stock session endpoint unchanged');
must($redis->reads === [], 'no device reads outside successful opt-in requests');
fwrite(STDOUT, "PASS installed ZIP, stock bearer, authenticated GET opt-in and unchanged subscriptions\n");

DB::enableQueryLog();
$info = body(hit($path, input: $summary + ['uid' => $other->id], headers: $first));
$report = ['window_seconds' => 300, 'updated_at' => $now, 'count' => 1];
must(matchesSubscription($info, $plain, ['version' => 1, 'online' => $report]), 'exact summary contract');
must(!str_contains(implode(' ', array_column(DB::getQueryLog(), 'query')), 'v2_server'), 'no summary node lookup');
DB::flushQueryLog();
$expected = ['version' => 1, 'current_session_id' => (string) $primary->id, 'online' => $report + ['items' => [[
    'ip' => '203.0.113.8', 'nodes' => ['Tokyo', '香港 01'], 'last_seen_at' => $now - 10, 'location' => null,
]]]];
$info = body(hit($path, input: $detail + ['uid' => $other->id, 'user_id' => $other->id, 'session_id' => $next->accessToken->id], headers: $first));
must(matchesSubscription($info, $plain, $expected), 'exact detail; no unrelated fields, secrets or hidden names');
$queries = array_column(DB::getQueryLog(), 'query');
DB::disableQueryLog();
must(count(array_filter($queries, static fn ($q) => str_contains($q, 'v2_server'))) === 1, 'one batched node projection');
must($redis->reads === [$key, $key], 'one owner-only read per request even after repeated boots');
$otherData = body(hit($path, input: $detail + ['uid' => $owner->id], headers: $foreignHeader))[$code];
must($otherData['current_session_id'] === (string) $foreign->accessToken->id
    && $otherData['online']['items'] === [['ip' => '2001:db8::7', 'nodes' => ['other group'], 'last_seen_at' => $now, 'location' => null]], 'switch users in same process');
$again = body(hit($path, input: $detail, headers: $second))[$code];
must($again === array_replace($expected, ['current_session_id' => (string) $next->accessToken->id]), 'same user, different token');
$cookie = body(hit($path, input: $detail, headers: $foreignHeader, cookieUser: $owner->fresh()))[$code];
must($cookie === array_replace($expected, ['current_session_id' => null]), 'cookie wins over unrelated bearer');
must($redis->reads === [$key, $key, $otherKey, $key, $key], 'request isolation');
$owner->update(['banned' => true]);
must(body(hit($path, input: $detail, headers: $first))[$code]['online']['items'][0]['nodes'] === [], 'unavailable account cannot see node names');
$owner->update(['banned' => false]);
fwrite(STDOUT, "PASS summary/detail contract, node visibility, deduplication, account and token isolation\n");

$redis->reads = [];
foreach ([new RuntimeException('redis failure'), false, ['wrong format' => $now]] as $fault) {
    $redis->hashes[$key] = $fault;
    must(matchesSubscription(body(hit($path, input: $detail, headers: $first)), $plain, array_replace($expected, ['online' => null])), 'fault preserves session and subscription');
}
must(matchesSubscription(body(hit($path, input: $summary, headers: $first)), $plain,
    ['version' => 1, 'online' => null]), 'unavailable summary still omits session and items');
$redis->hashes[$key] = [];
$zero = array_replace($report, ['count' => 0, 'items' => []]);
must(body(hit($path, input: $detail, headers: $first))[$code]['online'] === $zero, 'recovered empty list');
$redis->reads = [];
foreach ([['POST', '/api/' . $path], ['HEAD', '/api/' . $path], ['GET', '/api/v2/user/getSubscribe'], ['GET', '/api/' . $path . '/']] as [$method, $url]) {
    $req = Request::create($url . '?whale_devices=detail', $method);
    app()->instance('request', $req);
    $req->setUserResolver(static fn () => $owner);
    must(HookManager::filter($hook, $plain) === $plain, 'exact path and GET method only');
}
$req = Request::create('/api/' . $path);
app()->instance('request', $req);
$req->setUserResolver(static fn () => $owner);
$req->request->add($detail);
must(HookManager::filter($hook, $plain) === $plain && $redis->reads === [], 'body parameter ignored');
$req->query->add($detail);
$req->setUserResolver(static fn () => null);
must(HookManager::filter($hook, $plain) === $plain && $redis->reads === [], 'missing principal');
$req->setUserResolver(static fn () => $owner->withAccessToken($foreign->accessToken));
$extension = HookManager::filter($hook, $plain)[$code];
must($extension['current_session_id'] === null && $extension['online'] === $zero, 'foreign personal token never accepted');
$projection = new User();
$projection->email = 'test@example.test';
$projection->setRelation('plan', null);
$extended = HookManager::filter($hook, $projection);
must($extended !== $projection && !isset($projection[$code]) && matchesSubscription($extended->toArray(), $projection->toArray(), $extension), 'model clone preserves relations');
$req->setUserResolver(static fn () => throw new Error('resolver unavailable'));
must(HookManager::filter($hook, $projection) === $projection, 'filter error leaves original intact');
HookManager::registerFilter($hook, static fn ($value) => $value, 50);
must($manager->disable($code) && HookManager::hasHook($hook), 'remove only our callback');
must(body(hit($path, input: $detail, headers: $first)) === $plain, 'disable restores stock response');
must($manager->uninstall($code) && $tables === Schema::getTableListing(), 'uninstall without schema changes');
must(PersonalAccessToken::count() === $tokenCount && $redis->unexpected === [], 'no session removal, writes or key scans');
fwrite(STDOUT, "PASS Redis recovery, filter scope, mismatched tokens, nonmutation, disable and uninstall\n");
