<?php

declare(strict_types=1);

namespace App\Http\Controllers {
    class Controller {}
}

namespace App\Services {
    final class UserService
    {
        public function isAvailable(array $user): bool
        {
            return !$user['banned'];
        }
    }

    final class ServerService
    {
        public static function getAvailableServers(array $user): array
        {
            return $user['servers'];
        }
    }
}

namespace {
    use App\Http\Controllers\V1\Client\ClientController;
    use App\Protocols\Surge;
    use App\Services\Plugin\HookManager;
    use App\Support\ProtocolManager;
    use Illuminate\Container\Container;
    use Illuminate\Http\Request;
    use Illuminate\Http\Response;
    use Illuminate\Support\Facades\Facade;
    use Plugin\SurgeVless\Plugin;

    define('TEST_XBOARD', realpath($argv[1] ?? '') ?: '');
    if (!is_file(TEST_XBOARD . '/app/Protocols/Surge.php')) {
        throw new InvalidArgumentException('Pass the path to the Xboard source checkout.');
    }

    $autoload = require __DIR__ . '/../vendor/autoload.php';
    $autoload->addPsr4('App\\', TEST_XBOARD . '/app/');
    $autoload->addPsr4('Plugin\\SurgeVless\\', __DIR__ . '/../SurgeVless/');
    $app = new Container();
    Container::setInstance($app);
    Facade::setFacadeApplication($app);
    $app->instance('app', $app);
    $manager = new ProtocolManager($app);
    $app->instance('protocols.manager', $manager);
    $app->instance('protocols.flags', $manager->getAllFlags());
    $app->instance('test.surge.template', file_get_contents(TEST_XBOARD . '/resources/rules/default.surge.conf'));
    Request::macro('validate', function (array $rules): array { return []; });

    function app(?string $key = null): mixed { return $key === null ? Container::getInstance() : Container::getInstance()->make($key); }
    function app_path(string $path): string { return TEST_XBOARD . '/app/' . $path; }
    function request(): Request { return app('request'); }
    function admin_setting(string $key, mixed $default = null): mixed { return $default; }
    function subscribe_template(string $name): string { return app('test.surge.template'); }
    function route(string $name, array $params, bool $absolute): string { return '/subscribe?token=' . rawurlencode($params['token']); }
    function response(string $body, int $status = 200, array $headers = []): Response { return new Response($body, $status, $headers); }

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    function subscribe(array $user, string $query, string $ua = ''): Response
    {
        $request = Request::create('https://sub.example.test/subscribe?' . $query, 'GET', [], [], [], ['HTTP_USER_AGENT' => $ua]);
        $request->setUserResolver(static fn () => $user);
        app()->instance('request', $request);

        return (new ClientController())->subscribe($request);
    }

    $uuid = '12345678-1111-4444-8888-aaaaaaaaaaaa';
    $vless = [
        'type' => 'vless',
        'name' => 'TLS',
        'host' => 'origin.example.test',
        'port' => 443,
        'password' => $uuid,
        'protocol_settings' => [
            'tls' => 1,
            'tls_settings' => ['server_name' => 'sni.example.test', 'allow_insecure' => false],
            'network' => 'ws',
            'network_settings' => ['path' => '/ws?k=v,x', 'headers' => ['Host' => 'ws.example.test']],
        ],
    ];
    $plain = [
        'type' => 'vless',
        'name' => 'Plain-WS',
        'host' => '192.0.2.42',
        'port' => '80',
        'password' => $uuid,
        'protocol_settings' => ['network' => 'ws', 'tls' => 0],
    ];
    $ss = [
        'type' => 'shadowsocks',
        'name' => 'SS-1',
        'host' => '192.0.2.1',
        'port' => 8388,
        'password' => 'synthetic-password',
        'protocol_settings' => ['cipher' => 'aes-128-gcm'],
    ];
    $servers = [];
    for ($i = 1; $i <= 10; $i++) {
        $servers[] = array_replace($vless, ['name' => 'TLS-WS-' . $i]);
    }
    $servers[] = $plain;
    for ($i = 1; $i <= 4; $i++) {
        $servers[] = array_replace($ss, ['name' => 'SS-' . $i]);
    }
    $user = ['u' => 0, 'd' => 0, 'expired_at' => null, 'transfer_enable' => 1073741824,
        'banned' => false, 'token' => 'synthetic-token', 'servers' => $servers];
    $query = 'token=synthetic-token&flag=surge';

    $native = subscribe($user, $query)->getContent();
    check(substr_count($native, ' = ss,') === 4 && !str_contains($native, ' = vless,'), 'Native Surge regression reproduced.');

    $plugin = new Plugin('surge_vless');
    $plugin->boot();
    $plugin->boot();
    $result = subscribe($user, $query);
    $profile = $result->getContent();
    check($result->getStatusCode() === 200 && str_contains($result->headers->get('Content-Disposition'), '.conf'), 'Preserve profile download headers.');
    check(substr_count($profile, ' = vless,') === 11 && substr_count($profile, ', tls=true') === 10
        && substr_count($profile, ', tls=false') === 1, 'Export all eleven WebSocket nodes with correct TLS values.');
    preg_match_all('/^.+ = ss,.*\r?$/m', $profile, $after);
    preg_match_all('/^.+ = ss,.*\r?$/m', $native, $before);
    check(count($after[0]) === 4 && $before[0] === $after[0], 'Preserve all four SS definitions byte for byte.');
    check(str_contains($profile, 'username=' . $uuid . ', ws=true, ws-path="/ws?k=v,x", tls=true, ws-headers=Host:ws.example.test, sni=sni.example.test'), 'Pass VLESS ID, quoted path, Host and independent SNI.');
    check(!str_contains($profile, 'skip-cert-verify=true'), 'Verify certificates by default.');
    check(str_contains($profile, 'Proxy = select, auto, fallback, TLS-WS-1, TLS-WS-2')
        && str_contains($profile, 'TLS-WS-10, Plain-WS, SS-1, SS-2, SS-3, SS-4'), 'List exported proxies in subscription order in the selector.');
    check(str_contains($profile, '?token=synthetic-token&flag=surge interval='), 'Keep Surge format on managed refresh.');
    check($profile === subscribe($user, 'token=synthetic-token', 'Surge/6.12.0')->getContent(), 'Honor native User-Agent detection.');

    $filtered = subscribe($user, $query . '&types=vless&filter=TLS-WS')->getContent();
    check(substr_count($filtered, ' = vless,') === 11 && !str_contains($filtered, 'Plain-WS') && !str_contains($filtered, ' = ss,')
        && str_contains($filtered, '&types=vless&filter=TLS-WS'), 'Retain Xboard type and keyword filters, including its filter notice.');
    check(subscribe(array_replace($user, ['banned' => true]), $query)->getStatusCode() === 403, 'Retain Xboard account eligibility gate.');

    $hookCalls = 0;
    HookManager::registerFilter('client.subscribe.servers', static function (array $nodes) use (&$hookCalls): array {
        $hookCalls++;
        return array_values(array_filter($nodes, static fn (array $node): bool => $node['type'] === 'shadowsocks'));
    });
    check(subscribe($user, $query)->getContent() === $native && $hookCalls === 1, 'Never re-query or restore nodes removed by a subscription hook.');
    HookManager::reset();
    HookManager::register('client.subscribe.before', static fn () => HookManager::intercept(response('blocked', 403)));
    try {
        subscribe($user, $query);
        throw new RuntimeException('Expected subscription interception.');
    } catch (\App\Services\Plugin\InterceptResponseException $e) {
        check($e->getResponse()->getStatusCode() === 403, 'Keep early subscription plugin denial.');
    }
    HookManager::reset();

    $invalid = array_replace_recursive($vless, ['name' => 'Invalid', 'protocol_settings' => ['network_settings' => ['path' => "/bad\n[Rule]"]]]);
    $reality = array_replace_recursive($vless, ['name' => 'Reality', 'protocol_settings' => ['tls' => 2]]);
    $insecure = array_replace_recursive($vless, ['name' => 'Proxy', 'protocol_settings' => ['tls_settings' => ['allow_insecure' => true]]]);
    $variants = subscribe(array_replace($user, ['servers' => [$invalid, $reality, $insecure, $insecure]]), $query)->getContent();
    check(substr_count($variants, ' = vless,') === 2 && !str_contains($variants, 'Invalid =') && !str_contains($variants, 'Reality =')
        && str_contains($variants, 'Proxy (2) =') && str_contains($variants, 'Proxy (3) =')
        && substr_count($variants, ', skip-cert-verify=true') === 2, 'Skip invalid and unsupported nodes, resolve name collisions and honor explicit certificate policy.');

    $genericUser = array_replace($user, ['servers' => [$plain, $ss]]);
    $beforeCleanup = subscribe($genericUser, 'token=synthetic-token', 'v2rayng/1.9.6')->getContent();
    $plugin->cleanup();
    check(!app()->bound(Surge::class) && subscribe($user, $query)->getContent() === $native, 'Restore the native binding on plugin disable.');
    check($beforeCleanup === subscribe($genericUser, 'token=synthetic-token', 'v2rayng/1.9.6')->getContent()
        && str_contains(base64_decode($beforeCleanup), 'vless://'), 'Other client formats stay on the original exporter.');

    echo "Surge subscription regressions passed.\n";
}
