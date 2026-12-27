<?php

declare(strict_types=1);

use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Plugin\SnellManager\ShadowTls;

$generate = $root . 'nodes/generate-password';
$editTls = $root . 'nodes/shadow-tls';
must(hit($generate, 'POST')->getStatusCode() === 403 && hit($editTls, input: ['id' => $id])->getStatusCode() === 403, 'admin only');
$memberHeaders = ['HTTP_AUTHORIZATION' => 'Bearer ' . $owner->createToken('test-list')->plainTextToken];
must(hit($generate, 'POST', [], $memberHeaders)->getStatusCode() === 403
    && hit($editTls, input: ['id' => $id], headers: $memberHeaders)->getStatusCode() === 403, 'ordinary subscriber denied');
$generated = hit($generate, 'POST', [], $headers);
$secret = body($generated);
must($generated->headers->hasCacheControlDirective('no-store') && preg_match('/\A[A-Za-z0-9_-]{32}\z/', $secret)
    && $secret !== body(hit($generate, 'POST', [], $headers)), 'random non-cacheable 32-character secret');
$before = $profile($owner)->getContent();
must(str_contains($before, "Snell HK = snell, hk.example.test, 443, psk={$owner->uuid}, version=6\r\n"), 'original Surge line');
$plainWhale = $whale($owner);
$base = ['id' => $id, 'host' => $input['host'], 'name' => $input['name'], 'port' => '443', 'server_port' => 6160,
    'type' => 'snell', 'enabled' => true, 'show' => true, 'tags' => ['香港', 'Asia'], 'group_ids' => ['8'], 'rate' => '1.50'];
$saveTls = static function (array $settings) use ($native, $base, $headers, $router) {
    $request = Illuminate\Http\Request::create('https://panel.test/api/' . $native . 'save', 'POST', server: $headers + [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
    ], content: json_encode($base + ['protocol_settings' => $settings + ['version' => 6, 'mode' => 'default']]));
    app('auth')->forgetGuards();
    app()->instance('request', $request);
    return (new App\Http\Middleware\TrimStrings())->handle($request, static fn ($r) =>
        (new Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull())->handle($r, [$router, 'dispatch'](...)));
};
$tls = ['shadow_tls_enabled' => true, 'shadow_tls_sni' => 'captive.apple.com', 'shadow_tls_password' => $secret];
$reject = static function (array $settings) use ($saveTls, $secret): void {
    try {
        $saveTls($settings);
        throw new RuntimeException('accepted invalid ShadowTLS settings');
    } catch (ValidationException $e) {
        must(str_contains($e->getMessage(), 'ShadowTLS') && !str_contains($e->getMessage(), $secret)
            && !str_contains(json_encode($e->errors()), 'shadow_tls_password'), 'safe Chinese validation error');
    }
};
$reject(array_diff_key($tls, ['shadow_tls_sni' => true]));
$reject(array_diff_key($tls, ['shadow_tls_password' => true]));
foreach (['', 'https://a.test', 'a.test:443', 'b.test/a', 'a .test', ' a.test', '*.test', '中文.test', 'x_.test',
    '127.0.0.1', '-abc.test', 'a..b', str_repeat('x', 64) . '.test', 'a.test.', ['x']] as $bad) {
    $reject(['shadow_tls_sni' => $bad] + $tls);
}
foreach (['', null, str_repeat('x', 15), str_repeat('x', 65), $secret . ',', $secret . ' ', $secret . '"', "\n" . $secret, ['x']] as $bad) {
    $reject(['shadow_tls_password' => $bad] + $tls);
}
body($saveTls(['shadow_tls_enabled' => false]));
must($profile($owner)->getContent() === $before, 'explicitly disabled byte-identical');
body($saveTls($tls));
$stored = static fn () => json_decode($node->fresh()->getRawOriginal('protocol_settings'), true, flags: JSON_THROW_ON_ERROR);
$encrypted = $stored()['shadow_tls_password'];
must(!str_contains($encrypted, $secret) && ShadowTls::password($stored()) === $secret, 'encrypted at rest');
$noSecret = static function (string $content) use ($secret, $encrypted): void {
    foreach ([$secret, $encrypted, 'shadow_tls_password', 'shadow-tls-password'] as $value) {
        must(!str_contains($content, $value), 'secret or field leaked');
    }
};
$audit = DB::table('v2_admin_audit_log')->where('uri', 'like', '%server/manage/save')->latest('id')->first();
must($audit && str_contains($audit->request_data, 'shadow_tls_enabled'), 'Xboard audit middleware actually recorded the save');
$noSecret(json_encode($audit));
foreach ([$fetch, $native . 'getNodes'] as $path) {
    $response = hit($path, headers: $headers);
    $noSecret($response->getContent());
    $item = array_column(body($response), null, 'id')[$id];
    must(!str_contains($response->getContent(), 'shadow_tls_sni') && ($item['shadow_tls_enabled'] ?? $item['protocol_settings']['shadow_tls_enabled']), 'list shows only TLS state');
}
$detail = hit($editTls, input: ['id' => $id], headers: $headers);
$noSecret($detail->getContent());
must(body($detail) === ['shadow_tls_enabled' => true, 'shadow_tls_sni' => 'captive.apple.com', 'has_password' => true], 'edit never echoes password');
foreach (['config', 'handshake', 'user'] as $endpoint) {
    $response = hit('v2/server/' . $endpoint, input: $nodeAuth);
    must($response->isSuccessful(), 'V2 ' . $endpoint);
    $noSecret($response->getContent());
}
$noSecret(json_encode(App\Services\ServerService::getAvailableServers($owner)));
$publicList = hit('v1/user/server/fetch', headers: $memberHeaders);
must($publicList->isSuccessful() && str_contains($publicList->getContent(), 'Snell HK'), 'authorized user node list');
$noSecret($publicList->getContent());
DB::statement("CREATE TEMP TRIGGER fail_save BEFORE UPDATE ON v2_server BEGIN SELECT RAISE(ABORT, 'test'); END");
try {
    $saveTls($tls);
    throw new RuntimeException('expected database failure');
} catch (ValidationException $e) {
    $noSecret((string) $e);
    must($e->getPrevious() === null && str_contains($e->getMessage(), '保存失败'), 'SQL bindings not propagated');
} finally {
    DB::statement('DROP TRIGGER fail_save');
}
foreach ([$owner, $users['second']] as $member) {
    $line = "Snell HK = snell, hk.example.test, 443, psk={$member->uuid}, version=6, mode=default, shadow-tls-password=$secret, shadow-tls-version=3, shadow-tls-sni=captive.apple.com\r\n";
    $conf = $profile($member)->getContent();
    must(str_contains($conf, $line) && str_contains($conf, 'Auto = select, Normal, Snell HK') && substr_count($conf, 'psk=') === 1, 'per-user PSK, shared password, group and exact order');
    must(str_contains($profile($member, ['types' => 'snell', 'filter' => 'Asia'])->getContent(), $line), 'types and tag match');
}
must($owner->uuid !== $users['second']->uuid && $profile($users['excluded'])->getStatusCode() === 422, 'group isolation');
foreach ([['types' => 'trojan'], ['filter' => 'absent'], ['snell' => '0']] as $query) {
    must(!str_contains($profile($owner, $query)->getContent(), 'Snell HK'), 'no reintroduction after filtering');
}
foreach (['Surge iOS/5.22.0' => false, 'Surge Mac/6.11.0' => false, 'Surge iOS/6.0.0' => true, 'Surge Mac/6.12.0' => true] as $ua => $allowed) {
    must(str_contains($download('surge', $ua), $secret) === $allowed, 'ShadowTLS Surge version floor');
}
foreach (['flclash', 'sing-box', 'stash', 'surfboard', 'shadowrocket', 'smproxy', 'egern', 'corduit'] as $flag) {
    $content = $download($flag);
    if (in_array($flag, ['shadowrocket', 'smproxy'], true)) $content = base64_decode($content);
    $noSecret($content);
    must(!str_contains($content, 'Snell HK') && !str_contains($content, 'snell://'), "no bare $flag downgrade");
}
foreach (['', null] as $blank) body($saveTls(['shadow_tls_password' => $blank] + $tls));
body($saveTls(['shadow_tls_enabled' => true, 'shadow_tls_sni' => 'captive.apple.com']));
$reject(['shadow_tls_password' => '********'] + $tls);
$reject(['shadow_tls_sni' => ''] + $tls);
must($stored()['shadow_tls_password'] === $encrypted, 'empty, missing and placeholder never replace password');
body($post('copy', ['id' => $id]));
$clone = Server::latest('id')->firstOrFail();
$cloned = ShadowTls::stored($clone);
$newSecret = ShadowTls::password($cloned);
must(!$clone->enabled && $cloned['shadow_tls_enabled'] && $cloned['shadow_tls_sni'] === $tls['shadow_tls_sni']
    && $newSecret !== $secret && preg_match('/\A[A-Za-z0-9_-]{32}\z/', $newSecret), 'paused copy rotates secret');
body($post('drop', ['id' => $clone->id]));
foreach (['show', 'enabled'] as $key) {
    body($post('update', ['id' => $id, $key => false]));
    must(!str_contains($profile($owner)->getContent(), 'Snell HK') && $stored()['shadow_tls_password'] === $encrypted, 'hide/pause preserves secret');
    body($post('batchUpdate', ['ids' => [$id], 'enabled' => true, 'show' => true]));
}
$warnings = [];
Log::listen(static function ($event) use (&$warnings): void {
    if ($event->level === 'warning') $warnings[] = [$event->message, $event->context];
});
$good = $stored();
foreach ([['shadow_tls_sni' => null], ['shadow_tls_sni' => 'x,host'], ['shadow_tls_password' => null], ['shadow_tls_password' => $secret]] as $dirty) {
    DB::table('v2_server')->where('id', $id)->update(['protocol_settings' => json_encode($dirty + $good)]);
    $conf = $profile($owner)->getContent();
    must(!str_contains($conf, 'Snell HK') && str_contains($conf, 'Auto = select, Normal'), 'dirty config skipped in policies and groups');
    $noSecret($conf);
}
must(count($warnings) === 4 && str_contains(json_encode($warnings), 'ShadowTLS'), 'one warning per dirty row');
$noSecret(json_encode($warnings));
DB::table('v2_server')->where('id', $id)->update(['protocol_settings' => json_encode($good)]);
foreach ([16, 64] as $length) {
    $rotation = str_repeat('a_9-', $length / 4);
    body($saveTls(['shadow_tls_password' => $rotation] + $tls));
    must(str_contains($profile($owner)->getContent(), "shadow-tls-password=$rotation,"), 'explicit rotation at length boundary');
}
body($saveTls(['shadow_tls_enabled' => false]));
must($profile($owner)->getContent() === $before && $whale($owner) === $plainWhale, 'rollback exactly restores Surge and Whale');
fwrite(STDOUT, "PASS ShadowTLS v3 validation, encryption, audit, V2, Surge order, filters, copy, rotation, fail-closed and rollback\n");
