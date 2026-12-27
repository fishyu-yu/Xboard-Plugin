<?php

declare(strict_types=1);

use App\Models\Server;
use App\Models\SubscribeTemplate;
use App\Services\Plugin\HookManager;
use Symfony\Component\Yaml\Yaml;

SubscribeTemplate::setContent('clashmeta', <<<'YAML'
proxies: []
proxy-groups:
  - {name: Auto, type: select, proxies: []}
  - {name: HK, type: select, proxies: ['/Snell/']}
rules: ['MATCH,Auto']
YAML);
SubscribeTemplate::setContent('singbox', json_encode(['outbounds' => [
    ['type' => 'selector', 'tag' => 'auto', 'outbounds' => []],
    ['type' => 'urltest', 'tag' => 'asia', 'include' => 'HK', 'fallback' => 'direct', 'outbounds' => []],
    ['type' => 'selector', 'tag' => 'other', 'exclude' => 'HK', 'outbounds' => ['direct']],
    ['type' => 'direct', 'tag' => 'direct'],
], 'route' => ['rules' => []]], JSON_THROW_ON_ERROR));
$whale = static function ($user, array $query = [], string $ua = 'flclash/1.0') {
    $res = hit('s/' . $user->token, input: $query + ['flag' => 'flclash'], headers: ['HTTP_USER_AGENT' => $ua]);
    must($res->isSuccessful() && str_contains($res->headers->get('Content-Type'), 'yaml'), 'Whale receives YAML');
    if (str_contains($res->getContent(), 'type: snell')) {
        must($res->headers->hasCacheControlDirective('no-store'), 'private profile is not cached');
    }
    return Yaml::parse($res->getContent());
};
$store = static function (string $name, $user, array $query = [], string $ua = 'flclash/1.0'): void {
    if ($out = getenv('SNELL_TEST_OUTPUT')) {
        must(is_dir($out) && !file_exists("$out/$name.yaml"), 'use a fresh output directory');
        $response = hit('s/' . $user->token, input: $query + ['flag' => 'flclash'], headers: ['HTTP_USER_AGENT' => $ua]);
        must($response->isSuccessful() && str_contains($response->getContent(), 'type: snell'), 'save exact Snell response');
        file_put_contents("$out/$name.yaml", $response->getContent());
    }
};
foreach ([$owner, $users['second']] as $member) {
    $only = $whale($member, ['types' => 'snell']);
    must(count($only['proxies']) === 1 && $only['proxies'][0] === [
        'type' => 'snell', 'server' => 'hk.example.test', 'version' => 6, 'psk' => $member->uuid,
        'mode' => 'default', 'name' => 'Snell HK', 'port' => 443, 'udp' => true,
    ], 'Whale Snell v6 with per-user PSK');
    must(array_column($only['proxy-groups'], 'proxies') === [['Snell HK'], ['Snell HK']], 'Snell only and regex groups');
}
$store('snell-only', $owner, ['types' => 'snell']);
$other->update(['show' => false]);
must(array_column($whale($owner)['proxies'], 'type') === ['snell'], 'Whale account with no other protocols, no types parameter');
$store('whale-default-snell', $owner);
$other->update(['show' => true]);
$vless = Server::create(['type' => 'vless', 'name' => 'Normal WS', 'group_ids' => ['8'], 'show' => true,
    'host' => 'ws.example.test', 'port' => '443', 'server_port' => 443, 'rate' => 1,
    'protocol_settings' => ['network' => 'ws', 'network_settings' => ['path' => '/test'], 'tls' => 1]]);
$mix = $whale($owner);
$byType = array_column($mix['proxies'], null, 'type');
must($byType['snell']['psk'] === $owner->uuid && $byType['vless']['uuid'] === $owner->uuid
    && $byType['vless']['ws-opts']['path'] === '/test' && isset($byType['trojan']), 'Whale mixed Snell + VLESS WS + Trojan');
$store('whale-mixed', $owner);
$refresh = $whale($owner, [], 'clash-verge/v2.4.2');
must($mix === $refresh, 'Whale refresh keeps Snell');
$store('whale-refresh', $owner, [], 'clash-verge/v2.4.2');
must(!in_array('snell', array_column($whale($owner, ['snell' => '0'])['proxies'], 'type'), true), 'explicit legacy opt-out');
foreach (['flclash/1.0', 'WhaleNetwork/3.4.4', 'Mihomo/1.19.35'] as $agent) {
    $auto = hit('s/' . $owner->token, headers: ['HTTP_USER_AGENT' => $agent]);
    must(in_array('snell', array_column(Yaml::parse($auto->getContent())['proxies'], 'type'), true), "UA auto-detection: $agent");
}
$original = $owner->uuid;
$owner->update(['uuid' => App\Utils\Helper::guid(true)]);
$rotated = $whale($owner, ['types' => 'snell']);
must($rotated['proxies'][0]['psk'] === $owner->uuid && $owner->uuid !== $original, 'Whale refresh follows UUID rotation');
$owner->update(['uuid' => $original]);
foreach (['mihomo', 'meta', 'verge'] as $flag) {
    $yaml = $whale($owner, ['flag' => $flag, 'types' => 'snell,vless'], 'mihomo/1.19.34');
    must(array_column($yaml['proxies'], 'type') === ['vless', 'snell'], "$flag type filter");
}
must(!in_array('snell', array_column($whale($owner, [], 'mihomo/1.19.33')['proxies'], 'type'), true), 'old core excluded');
must(array_unique(array_column($whale($owner, ['types' => 'vless'])['proxies'], 'type')) === ['vless'], 'VLESS-only filter including native filter notices');
$denySnell = static fn ($nodes) => array_filter($nodes, static fn ($node) => $node['type'] !== 'snell');
HookManager::registerFilter('client.subscribe.servers', $denySnell);
must(!in_array('snell', array_column($whale($owner)['proxies'], 'type'), true), 'cannot re-add filtered rows');
HookManager::remove('client.subscribe.servers', $denySnell);
$sing = static fn ($version) => json_decode(hit('s/' . $owner->token, input: ['flag' => 'sing-box'],
    headers: ['HTTP_USER_AGENT' => 'sing-box/' . $version])->getContent(), true, flags: JSON_THROW_ON_ERROR)['outbounds'];
$boxes = array_column($sing('1.14.0'), null, 'tag');
must($boxes['Snell HK']['psk'] === $owner->uuid && $boxes['Snell HK']['server_port'] === 443
    && $boxes['asia']['outbounds'] === ['Snell HK'] && !in_array('Snell HK', $boxes['other']['outbounds'], true), 'sing-box include/exclude');
must(!in_array('snell', array_column($sing('1.13.9'), 'type'), true), 'old sing-box excluded');
SubscribeTemplate::setContent('stash', subscribe_template('clashmeta'));
SubscribeTemplate::setContent('surfboard', subscribe_template('surge'));
$download = static fn ($flag, $ua = '') => hit('s/' . $owner->token, input: ['flag' => $flag], headers: ['HTTP_USER_AGENT' => $ua])->getContent();
$stash = Yaml::parse($download('stash', 'Stash/3.6.0'));
must(in_array('snell', array_column($stash['proxies'], 'type'), true) && in_array('Snell HK', $stash['proxy-groups'][0]['proxies'], true), 'Stash Snell and groups');
must(!str_contains($download('stash', 'Stash/3.5.2'), 'psk:'), 'Stash legacy');
$surf = $download('surfboard', 'Surfboard/2.38.0');
must(str_contains($surf, 'Snell HK = snell,') && str_contains($surf, 'flag=surfboard') && str_contains($surf, 'Normal = trojan'), 'Surfboard managed profile');
$rocket = base64_decode($download('shadowrocket'));
must(str_contains($rocket, 'snell://' . base64_encode('chacha20-ietf-poly1305:' . $owner->uuid . '@hk.example.test:443') . '?version=6') && str_contains($rocket, 'vless://'), 'Shadowrocket base64');
must(str_contains(base64_decode($download('smproxy')), 'snell://' . $owner->uuid . '@hk.example.test:443?version=6'), 'SMProxy link');
must(Yaml::parse($download('egern'))['proxies'][0]['snell']['psk'] === $owner->uuid, 'Egern provider');
must(Yaml::parse($download('corduit'))['outbounds'][0]['tag'] === 'Snell HK', 'Corduit provider');
must(hit('s/' . $users['excluded']->token, input: ['flag' => 'egern'])->getStatusCode() === 422, 'no Base64 fallback for an empty YAML-only subscription');
must(hit('s/' . $owner->token, input: ['flag' => 'egern'], headers: ['HTTP_USER_AGENT' => 'Egern/2.21.0'])->getStatusCode() === 422, 'legacy Egern excluded');
$vless->delete();
fwrite(STDOUT, "PASS Whale first load, Snell-only, mixed YAML, updates, Mihomo and sing-box\n");
