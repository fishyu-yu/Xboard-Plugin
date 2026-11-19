<?php

declare(strict_types=1);

namespace {
    require __DIR__ . '/realname/bootstrap.php';
}

namespace App\Services {
    final class UserService
    {
        // Match the current upstream download entitlement check (does not check used traffic).
        public function isAvailable(\App\Models\User $user): bool
        {
            return !$user->banned && $user->transfer_enable && ($user->expired_at > time() || $user->expired_at === null);
        }
    }
}

namespace {
    use App\Exceptions\ApiException;
    use App\Models\User;
    use App\Services\Plugin\HookManager;
    use App\Services\Plugin\InterceptResponseException;
    use App\Services\UserService;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Schema;
    use Plugin\RealNameVerify\Plugin as RealName;
    use Plugin\RealNameVerify\Support\Runtime;
    use Plugin\SubscriptionGuard\Plugin as Guard;
    use Symfony\Component\HttpFoundation\Response;

    final class GuardClientAuth
    {
        public function handle(Request $request, Closure $next): Response
        {
            $token = $request->route('token') ?? $request->query('token');
            $user = is_string($token) ? User::query()->where('token', $token)->first() : null;
            if ($user === null) throw new ApiException('token is error', 403);
            $request->setUserResolver(fn () => $user);
            return $next($request);
        }
    }

    realnameMigrate();
    Http::preventStrayRequests();
    Http::fake();
    Schema::table('v2_user', function (Blueprint $table): void {
        $table->bigInteger('expired_at')->nullable();
        foreach (['u', 'd', 'transfer_enable'] as $column) $table->bigInteger($column)->default(0);
    });
    app()->instance('protocols.manager', new class {
        public function matchProtocolClassName(string $flag): ?string
        {
            foreach (['verge' => 'ClashMeta', 'clash' => 'Clash', 'stash' => 'Stash', 'shadowrocket' => 'Shadowrocket',
                'v2rayng' => 'General', 'shadowsocks' => 'Shadowsocks', 'quantumult-x' => 'QuantumultX', 'loon' => 'Loon',
                'sing-box' => 'SingBox', 'surge' => 'Surge'] as $label => $protocol) {
                if (stripos($flag, $label) !== false) return 'App\\Protocols\\' . $protocol;
            }
            return null;
        }
    });
    $router = app('router');
    $router->middlewareGroup('api', []);
    $router->middlewareGroup('web', []);
    $router->aliasMiddleware('client', GuardClientAuth::class);
    $checks = $coreCalls = $displayCalls = 0;
    $controller = function (Request $request) use (&$coreCalls): Response {
        ++$coreCalls;
        HookManager::call('client.subscribe.before');
        return (new UserService())->isAvailable($request->user())
            ? response('fixture-original-nodes') : response('', 403);
    };
    $router->middleware(['web', 'client'])->get('custom-sub/{token}', $controller)->name('client.subscribe');
    $router->middleware(['api', 'client'])->get('api/v1/client/subscribe', $controller)->name('client.subscribe.legacy');
    $router->middleware(['api', 'client'])->get('api/v1/client/app/getConfig', fn () => 'fixture-app-config');
    HookManager::register('client.subscribe.before', function () use (&$displayCalls): void { ++$displayCalls; }, 20);
    $guard = new Guard('subscription_guard');
    $guard->boot();
    $browser = ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document', 'Sec-Fetch-Mode' => 'navigate'];
    $healthy = User::create(['token' => 'fixture-healthy', 'transfer_enable' => 1024]);
    User::create(['token' => 'fixture-expired', 'expired_at' => time() - 60, 'transfer_enable' => 1024]);
    $exhausted = User::create(['token' => 'fixture-exhausted', 'expired_at' => time() + 3600, 'transfer_enable' => 100, 'u' => 30, 'd' => 70]);
    User::create(['token' => 'fixture-no-quota']);
    User::create(['token' => 'fixture-banned', 'transfer_enable' => 1024, 'banned' => true]);

    function guardRequest(string $path, array $headers = [], string $method = 'GET'): Response
    {
        try {
            return app('router')->dispatch(realnameRequest($path, $method, [], null, $headers));
        } catch (InterceptResponseException $intercept) {
            return $intercept->getResponse()->prepare(request());
        }
    }
    function checkGuard(bool $result, string $label): void
    {
        global $checks;
        if (!$result) throw new RuntimeException('FAIL: ' . $label);
        ++$checks;
    }

    checkGuard(guardRequest('/custom-sub/fixture-healthy', $browser)->getContent() === 'fixture-original-nodes'
        && $coreCalls === 1 && $displayCalls === 1, 'healthy, lifetime accounts retain downstream hooks and generation');
    foreach (['fixture-expired', 'fixture-exhausted', 'fixture-no-quota'] as $token) {
        foreach (["/custom-sub/{$token}", "/api/v1/client/subscribe?token={$token}"] as $url) {
            $response = guardRequest($url);
            $decoded = base64_decode($response->getContent(), true);
            $lines = $decoded === false ? [] : explode("\r\n", rtrim($decoded, "\r\n"));
            checkGuard($response->getStatusCode() === 200 && count($lines) === 1 && str_starts_with($lines[0], 'ss://')
                && str_contains($decoded, '@subscription-blocked.invalid:443#') && str_ends_with(rawurldecode(trim($decoded)), '请登录面板处理您的账户订阅')
                && !$response->headers->has('subscription-userinfo'), "$url only returns one synthetic SS node, with no quota metadata");
        }
    }
    checkGuard($displayCalls === 1, 'blocked accounts cannot reach the subscription page hook');
    $exhausted->update(['transfer_enable' => 200]);
    checkGuard(guardRequest('/custom-sub/fixture-exhausted')->getContent() === 'fixture-original-nodes' && $displayCalls === 2,
        'adding quota restores the original subscription on the next refresh');
    $response = guardRequest('/custom-sub/fixture-expired?next=https://untrusted.test/', $browser);
    checkGuard($response->getStatusCode() === 302 && $response->headers->get('Location') === 'https://panel.example.test'
        && $response->headers->get('Referrer-Policy') === 'no-referrer' && $response->headers->hasCacheControlDirective('no-store'), 'browser redirect uses the panel setting without request data');
    $guard->setConfig(['landing_url' => 'https://help.example.test/account?from=subscription#next']);
    $response = guardRequest('/api/v1/client/subscribe?token=fixture-expired', $browser, 'HEAD');
    checkGuard($response->getStatusCode() === 302 && $response->headers->get('Location') === 'https://help.example.test/account?from=subscription#next'
        && $response->getContent() === '', 'HEAD uses the configured destination with no body');
    foreach (['?raw=1', '?flag=clash', '?types=vless&filter=excluded'] as $suffix) {
        $response = guardRequest('/custom-sub/fixture-expired' . $suffix, $browser + ['User-Agent' => 'Clash/1.0']);
        $yaml = $response->getContent();
        checkGuard($response->getStatusCode() === 200 && str_contains($response->headers->get('content-type'), 'text/yaml')
            && substr_count($yaml, 'type: ss') === 1 && str_contains($yaml, 'subscription-blocked.invalid')
            && str_contains($yaml, 'DOMAIN,panel.example.test,DIRECT') && str_contains($yaml, 'DOMAIN,help.example.test,DIRECT')
            && str_contains($yaml, 'MATCH,账户订阅') && $response->headers->get('profile-web-page-url') === 'https://help.example.test/account?from=subscription#next'
            && $response->headers->hasCacheControlDirective('no-store') && !str_contains($yaml, 'fixture-expired'), 'Clash format stays intact even when HTML is accepted or filters exclude SS');
    }
    $response = guardRequest('/custom-sub/fixture-expired?raw=1', $browser);
    checkGuard($response->getStatusCode() === 200 && str_starts_with(base64_decode($response->getContent()), 'ss://'), 'raw=1 disables browser redirect without a client UA');
    $response = guardRequest('/custom-sub/fixture-expired', ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors']);
    checkGuard($response->getStatusCode() === 200 && str_starts_with(base64_decode($response->getContent()), 'ss://'), 'browser fetch is not a document navigation');
    $response = guardRequest('/custom-sub/fixture-expired?flag=shadowsocks', $browser);
    $sip008 = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    checkGuard($response->getStatusCode() === 200 && $sip008['version'] === 1 && count($sip008['servers']) === 1
        && $sip008['servers'][0]['server'] === 'subscription-blocked.invalid', 'SIP008 receives exactly one placeholder with no account data');
    checkGuard(str_starts_with(base64_decode(guardRequest('/custom-sub/fixture-expired?flag=quantumult-x')->getContent()), 'shadowsocks=subscription-blocked.invalid:443')
        && str_contains(guardRequest('/custom-sub/fixture-expired?flag=loon')->getContent(), '=Shadowsocks,subscription-blocked.invalid'), 'Quantumult X and Loon receive their native node format');
    foreach (['?flag=sing-box', '?flag=surge', '?flag[]=clash'] as $suffix) {
        $response = guardRequest('/custom-sub/fixture-expired' . $suffix, $browser);
        checkGuard($response->getStatusCode() === 403 && !$response->headers->has('Location'), 'unsupported and malformed formats fail closed');
    }
    foreach (['javascript:alert(1)', 'https://user:pass@outside.test', "https://outside.test/\r\nSet-Cookie:a", '//outside.test/', 'https:\\outside.test'] as $invalid) {
        $guard->setConfig(['landing_url' => $invalid]);
        checkGuard(guardRequest('/custom-sub/fixture-expired', $browser)->headers->get('Location') === 'https://panel.example.test', 'invalid destination falls back to trusted panel config');
    }
    $savedSettings = app('settings');
    app()->instance('settings', []);
    $response = guardRequest('/custom-sub/fixture-expired', $browser);
    checkGuard($response->getStatusCode() === 403 && !$response->headers->has('Location'), 'do not guess the panel URL from the request host');
    app()->instance('settings', $savedSettings);
    try {
        guardRequest('/custom-sub/fixture-revoked-token', $browser);
        throw new RuntimeException('invalid token reached the subscription controller');
    } catch (ApiException $error) {
        checkGuard($error->getMessage() === 'token is error', 'original authentication rejects invalid tokens');
    }
    $response = guardRequest('/custom-sub/fixture-banned', $browser);
    checkGuard($response->getStatusCode() === 403 && !$response->headers->has('Location'), 'banned account gets no placeholder or redirect');

    $settings = [
        'api_key' => 'fixture-only', 'webhook_secret' => 'fixture-only',
        'workflow_id' => '11111111-2222-3333-4444-555555555555', 'panel_url' => 'https://panel.example.test',
    ];
    $realname = new RealName(Runtime::CODE);
    $realname->setConfig($settings);
    fixtureEnableRealname($realname);
    $realname->boot();
    Runtime::verification()->setRequired($healthy->id, true, 'fixture required');
    $callsBefore = $coreCalls;
    $response = guardRequest('/api/v1/client/subscribe?token=fixture-healthy', ['User-Agent' => 'v2rayNG/1.0']);
    checkGuard($response->getStatusCode() === 200 && str_starts_with(base64_decode($response->getContent()), 'ss://')
        && $coreCalls === $callsBefore, 'the pre-controller KYC denial only returns a placeholder');
    checkGuard(guardRequest('/custom-sub/fixture-healthy', $browser)->getStatusCode() === 302
        && $coreCalls === $callsBefore, 'the realname browser response runs before the controller');
    $response = guardRequest('/api/v1/client/app/getConfig?token=fixture-healthy', $browser);
    checkGuard($response->getStatusCode() === 423 && json_decode($response->getContent(), true)['code'] === 'REALNAME_REQUIRED', 'non-subscription APIs retain the KYC JSON denial');
    $response = guardRequest('/custom-sub/fixture-banned', $browser);
    checkGuard($response->getStatusCode() === 403 && !$response->headers->has('Location'), 'KYC does not convert a ban to a redirect');

    // Exercise the compatibility hook on a host controller before route middleware can check KYC.
    realnameRequest('/custom-sub/fixture-healthy?raw=1', 'GET', [], $healthy);
    try {
        HookManager::call('client.subscribe.before');
        throw new RuntimeException('Denied realname request reached subscribe generation');
    } catch (InterceptResponseException $error) {
        checkGuard($error->getResponse()->getStatusCode() === 200 && $displayCalls === 2, 'KYC compatibility hook replaces only the denial and stops later listeners');
    }
    $realname->setConfig([]);
    fixtureEnableRealname($realname);
    $response = guardRequest('/custom-sub/fixture-healthy', $browser);
    checkGuard($response->getStatusCode() === 503 && json_decode($response->getContent(), true)['code'] === 'REALNAME_NOT_CONFIGURED', 'KYC configuration errors retain the service error');
    $realname->setConfig($settings);
    fixtureEnableRealname($realname);
    $admin = User::create(['is_admin' => true]);
    Runtime::verification()->setManualStatus($healthy->id, 'approved', 'fixture approved', $admin->id);
    checkGuard(guardRequest('/custom-sub/fixture-healthy')->getContent() === 'fixture-original-nodes' && $displayCalls === 3, 'realname approval restores original nodes when refreshing');
    Runtime::verification()->setManualStatus($healthy->id, 'revoked', 'fixture revoked', $admin->id);
    HookManager::registerFilter('real_name_verify.subscribe.denied', static function (): never { throw new LogicException('fixture'); }, 0);
    checkGuard(guardRequest('/custom-sub/fixture-healthy')->getStatusCode() === 423, 'a broken presentation filter cannot open the KYC gate');
    HookManager::remove('real_name_verify.subscribe.denied');
    $guard->boot();
    $guard->cleanup();
    checkGuard(guardRequest('/custom-sub/fixture-healthy')->getStatusCode() === 423
        && guardRequest('/custom-sub/fixture-expired')->getContent() === '' && $displayCalls === 4, 'disable restores normal core and KYC responses without removing other hooks');
    checkGuard(Http::recorded()->isEmpty(), 'subscription checks do not call Didit');
    echo 'Subscription guard: ' . $checks . ' checks passed.' . PHP_EOL;
}
