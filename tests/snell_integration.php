<?php

declare(strict_types=1);

use App\Http\Controllers\V1\Client\ClientController;
use App\Http\Middleware\Admin;
use App\Http\Middleware\Client;
use App\Http\Middleware\ServerV2;
use App\Http\Routes\V2\AdminRoute;
use App\Http\Routes\V2\ServerRoute;
use App\Jobs\StatServerJob;
use App\Jobs\TrafficFetchJob;
use App\Models\Server;
use App\Models\SubscribeTemplate;
use App\Services\Plugin\HookManager;
use App\Services\Plugin\PluginManager;
use App\Services\UserService;
use App\Support\ProtocolManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Plugin\SubscriptionPage\Support\NodeTypes;
use Symfony\Component\HttpKernel\Exception\HttpException;

$sqlitePrefix = '';
require __DIR__ . '/support/whale_xboard.php';
$loader->setPsr4('Plugin\\', ["$dir/plugins"]);
$app->useAppPath("$source/app");
$app->register(Illuminate\Bus\BusServiceProvider::class);
$app->register(Illuminate\Foundation\Providers\FoundationServiceProvider::class);
$app->register(Illuminate\Encryption\EncryptionServiceProvider::class);
config(['app.key' => random_bytes(32), 'app.cipher' => 'AES-256-CBC', 'v2board.secure_path' => 'admin/test', 'v2board.server_token' => 'test-node-token', 'v2board.server_ws_enable' => 0]);
foreach (['2025_01_05_131425_create_v2_server_table', '2025_01_10_152139_add_device_limit_column',
    '2025_07_13_224539_add_column_rate_time_ranges_to_v2_server_table', '2025_07_27_000001_create_v2_subscribe_templates_table',
    '2026_03_28_161536_add_traffic_fields_to_servers', '2026_04_11_000001_add_machine_support'] as $migration) {
    (require "$source/database/migrations/$migration.php")->up();
}
Schema::table('v2_user', static fn ($table) => $table->integer('next_reset_at')->nullable());
SubscribeTemplate::setContent('surge', '#!MANAGED-CONFIG $subs_link' . "\n[Proxy]\n" . '$proxies' . "\n[Proxy Group]\n" . 'Auto = select, $proxy_group');
$protocols = new ProtocolManager($app);
$app->instance('protocols.manager', $protocols);
$app->instance('protocols.flags', $protocols->getAllFlags());
$router->aliasMiddleware('admin', Admin::class);
$router->aliasMiddleware('server.v2', ServerV2::class);
(require "$source/database/migrations/2026_03_11_000001_replace_v2_log_with_admin_audit_log.php")->up();
$router->aliasMiddleware('log', App\Http\Middleware\RequestLog::class);
$router->middlewareGroup('api', []);
$router->group(['prefix' => 'api/v2'], function ($router) {
    (new AdminRoute())->map($router);
    (new ServerRoute())->map($router);
});
$router->get('api/s/{token}', [ClientController::class, 'subscribe'])->middleware(Client::class)->name('client.subscribe');
$router->getRoutes()->refreshNameLookups();
$manager = new PluginManager();
$tables = Schema::getTableListing();
$pageVersion = json_decode(file_get_contents(__DIR__ . '/../SubscriptionPage/config.json'), true, flags: JSON_THROW_ON_ERROR)['version'];
foreach (['snell_manager' => $archive, 'surge_vless' => dirname($archive) . '/SnellVless-2.1.0.zip',
    'subscription_page' => dirname($archive) . "/SubscriptionPage-{$pageVersion}.zip"] as $code => $zip) {
    must($manager->upload(new UploadedFile($zip, basename($zip), test: true)), "upload $code");
    must($manager->install($code) && $manager->enable($code), "install and enable $code");
}
must($tables === Schema::getTableListing(), 'no new tables');
DB::table('v2_server_group')->insert(['id' => 8, 'name' => 'Test', 'created_at' => time(), 'updated_at' => time()]);
foreach (['admin' => 9, 'owner' => 8, 'second' => 8, 'excluded' => 9] as $key => $group) {
    $user = app(UserService::class)->createUser(['email' => "$key@example.test", 'group_id' => $group, 'transfer_enable' => 1048576]);
    $user->is_admin = $key === 'admin';
    $user->save();
    $users[$key] = $user;
}
$owner = $users['owner'];
$headers = ['HTTP_AUTHORIZATION' => 'Bearer ' . $users['admin']->createToken('test')->plainTextToken];
$root = 'v2/admin/test/plugin/snell-manager/';
$native = 'v2/admin/test/server/manage/';
$save = $root . 'nodes/save';
$fetch = $root . 'nodes/fetch';
$input = ['host' => 'hk.example.test', 'name' => 'Snell HK', 'port' => 443, 'server_port' => 6160, 'rate' => '1.50',
    'group_ids' => '8, 8', 'tags' => '香港，Asia', 'show' => true, 'enabled' => true, 'schedule' => ''];
must(hit($fetch)->getStatusCode() === 403, 'anonymous rejected');
must(hit($save, 'POST', $input, ['HTTP_AUTHORIZATION' => 'Bearer ' . $owner->createToken('member')->plainTextToken])->getStatusCode() === 403, 'member rejected');
must(body(hit($root . 'groups/fetch', headers: $headers))[0]['id'] === 8, 'group lookup');
foreach (['host' => 'hk.test, psk=bad', 'port' => 65536, 'server_port' => 0, 'name' => "x\ny", 'group_ids' => '9', 'rate' => '-1',
    'type' => 'trojan', 'mode' => 'unsafe-raw', 'version' => 5, 'psk' => 'bad', 'schedule' => "01:00-02:00=2\n02:00-03:00=3"] as $field => $bad) {
    try {
        hit($save, 'POST', [$field => $bad] + $input, $headers);
        throw new RuntimeException("Invalid $field accepted");
    } catch (ValidationException $e) {
        must(isset($e->errors()[$field]), "reject $field");
    }
}
$row = body(hit($save, 'POST', $input, $headers));
$id = $row['id'];
$input['id'] = $id;
$node = Server::findOrFail($id);
must($node->type === 'snell' && $node->group_ids === ['8'] && $node->tags === ['香港', 'Asia'], 'real snell row, string groups, tag normalization');
must(body(hit($fetch, input: ['search' => 'hk', 'current' => 1, 'pageSize' => 20], headers: $headers))[0]['group_ids'] === '8', 'edit form data');
must(body(hit($native . 'getNodes', headers: $headers))[0]['type'] === 'snell', 'native node list');
must(hit($native . 'save', 'POST', ['id' => $id, 'type' => 'trojan'], $headers)->getStatusCode() === 409, 'no conversion');
must(hit($native . 'drop', 'POST', ['id' => $id], $headers)->getStatusCode() === 409, 'native delete guard');
must(hit($root . 'nodes/delete', 'POST', ['id' => $id], $headers)->getStatusCode() === 409, 'active delete rejected');
$other = Server::create(['type' => 'trojan', 'group_ids' => ['8'], 'name' => 'Normal', 'host' => 't.example.test', 'rate' => 1,
    'port' => '443', 'server_port' => 443, 'show' => true, 'protocol_settings' => ['network' => 'tcp']]);
try {
    hit($save, 'POST', ['id' => $other->id] + $input, $headers);
    throw new RuntimeException('foreign update allowed');
} catch (ModelNotFoundException) {}
must($other->fresh()->type === 'trojan', 'foreign row intact');
fwrite(STDOUT, "PASS ZIPs, admin permissions, validation, real snell node, native list and write guards\n");

$nodeAuth = ['node_id' => $id, 'token' => 'test-node-token'];
$pull = static fn () => json_decode(hit('v2/server/user', input: $nodeAuth)->getContent(), true, flags: JSON_THROW_ON_ERROR)['users'];
must(hit('v2/server/handshake', 'POST', $nodeAuth)->isSuccessful(), 'V2 handshake');
$allowed = $pull();
must(count($allowed) === 2 && array_column($allowed, 'uuid', 'id')[$owner->id] === $owner->uuid, 'V2 users by group');
$profile = static fn ($user, $params = []) => hit('s/' . $user->token, input: $params + ['flag' => 'surge']);
foreach ([$owner, $users['second']] as $user) {
    $conf = $profile($user)->getContent();
    must(str_contains($conf, "Snell HK = snell, hk.example.test, 443, psk={$user->uuid}, version=6")
        && str_contains($conf, 'Auto = select, Normal, Snell HK') && substr_count($conf, 'psk=') === 1, 'own PSK and group');
}
must($profile($users['excluded'])->getStatusCode() === 422, 'excluded group has no nodes');
must(str_contains(hit('s/' . $owner->token, headers: ['HTTP_USER_AGENT' => 'Surge/6.12.0'])->getContent(), 'Snell HK = snell,'), 'UA selection');
$only = $profile($owner, ['types' => 'snell', 'filter' => 'Asia'])->getContent();
must(!str_contains($only, 'Normal') && str_contains($only, 'Snell HK = snell,') && str_contains($only, 'types=snell&filter=Asia'), 'Snell-only filter and managed refresh');
must($profile($owner, ['types' => 'snell', 'filter' => 'Absent'])->getStatusCode() === 422, 'unknown keyword');
must(!str_contains($profile($owner, ['types' => 'trojan'])->getContent(), 'Snell HK'), 'native types only');
must(!str_contains(base64_decode($profile($owner, ['flag' => 'general'])->getContent()), 'hk.example.test'), 'non-Surge formats excluded');
must(in_array('Snell', NodeTypes::forUser($owner, Request::create('https://panel.test/')), true), 'browser label');
try {
    $landing = hit('s/' . $owner->token, headers: ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130.0', 'HTTP_ACCEPT' => 'text/html']);
} catch (App\Services\Plugin\InterceptResponseException $intercept) {
    $landing = $intercept->getResponse();
}
$pageHtml = $landing->getContent();
must($landing->isSuccessful() && str_contains($pageHtml, 'class="type-tag">Snell</span>')
    && str_contains($pageHtml, 'id="subscription-url"') && str_contains($pageHtml, 'id="qr-dialog"')
    && str_contains($pageHtml, 'data-client="surge"') && !str_contains($pageHtml, 'hk.example.test'), 'installed subscription views and authorized protocol labels');
fwrite(STDOUT, "PASS installed SubscriptionPage browser landing and native import links\n");
$deny = static fn ($nodes) => array_filter($nodes, fn ($n) => $n['type'] !== 'snell');
HookManager::registerFilter('client.subscribe.servers', $deny);
must(!str_contains($profile($owner)->getContent(), 'Snell HK'), 'other filters honored');
HookManager::remove('client.subscribe.servers', $deny);
$owner->update(['u' => $owner->transfer_enable]);
must(count($pull()) === 1 && !str_contains($profile($owner)->getContent(), 'Snell HK'), 'quota exhausted');
$owner->update(['u' => 0, 'banned' => 1]);
must(count($pull()) === 1 && $profile($owner)->getStatusCode() === 403, 'ban enforced');
$owner->update(['banned' => 0, 'expired_at' => time() - 60]);
must(count($pull()) === 1 && $profile($owner)->getStatusCode() === 403, 'expiry enforced');
$owner->update(['expired_at' => null]);
fwrite(STDOUT, "PASS V2 user snapshot, Surge UUID separation, types, tags, other formats, limits and bans\n");

require __DIR__ . '/snell_native.php';
require __DIR__ . '/snell_clients.php';
require __DIR__ . '/snell_shadow_tls.php';
Bus::fake();
Redis::swap(new class { public function sadd(...$values): void {} });
must(hit('v2/server/report', 'POST', $nodeAuth + ['traffic' => [$owner->id => [20, 40]]])->isSuccessful(), 'V2 traffic report');
foreach ([TrafficFetchJob::class, StatServerJob::class, App\Jobs\StatUserJob::class] as $job) {
    $jobs = Bus::dispatched($job);
    must($jobs->count() === 1, "one $job");
    $jobs->first()->handle();
}
must((int) $owner->fresh()->u === 30 && (int) $owner->fresh()->d === 60 && (int) $node->fresh()->u === 20, 'real user multiplier, raw node counters');
$hide = ['show' => false, 'schedule' => '00:00-23:59=0.5'] + $input;
body(hit($save, 'POST', $hide, $headers));
must($node->fresh()->getCurrentRate() === 0.5 && count($pull()) === 2 && !str_contains($profile($owner)->getContent(), 'Snell HK'), 'time multiplier, hidden sync');
body(hit($save, 'POST', ['enabled' => false] + $input, $headers));
must($pull() === [] && $node->fresh()->group_ids === [] && !$node->fresh()->show, 'pause revokes');
must(body(hit($fetch, headers: $headers))[0]['group_ids'] === '8', 'paused groups retained in form');
body(hit($save, 'POST', $input, $headers));
must(count($pull()) === 2, 'resume');
$manager->disable('snell_manager');
must($pull() === [] && !$node->fresh()->show && $other->fresh()->show, 'disable revokes only managed nodes');
try {
    hit($save, 'POST', $input, $headers);
    throw new RuntimeException('stale admin route accepted');
} catch (HttpException $e) { must($e->getStatusCode() === 404, 'disabled admin denied'); }
$manager->enable('snell_manager');
must(body(hit($root . 'nodes/delete', 'POST', ['id' => $id], $headers)) && !Server::find($id), 'delete paused node');
must($manager->uninstall('snell_manager') && $other->fresh()->show, 'uninstall');
fwrite(STDOUT, "PASS V2 accounting, scheduled rate, hiding, pause, disable, delete and uninstall\n");
