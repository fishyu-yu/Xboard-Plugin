<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Models\User;
use App\Services\Plugin\HookManager;
use App\Services\Plugin\InterceptResponseException;
use App\Services\Plugin\PluginManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Plugin\RealNameVerify\Controllers\VerificationController;
use Plugin\RealNameVerify\Middleware\InjectThemeGuard;
use Plugin\RealNameVerify\Middleware\RequireVerification;
use Plugin\RealNameVerify\Plugin;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\Settings;
use Plugin\RealNameVerify\Support\Verification;

realnameMigrate();
Http::preventStrayRequests();
Http::fake();
app()->instance('log', new class {
    public function error(string $message, array $context = []): void { fwrite(STDERR, $message . ' ' . json_encode($context) . PHP_EOL); }
});
$checks = 0;
function expectRealname(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    ++$checks;
    echo 'PASS: ' . $message . PHP_EOL;
}
final class FixtureUserMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->user()) throw new \App\Exceptions\ApiException('未登录或登陆已过期', 403);
        return $next($request);
    }
}
final class FixtureClientMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->route('token') ?? $request->query('token');
        $user = is_string($token) ? User::where('token', $token)->first() : null;
        if (!$user) throw new \App\Exceptions\ApiException('token is error', 403);
        $request->setUserResolver(fn () => $user);
        return $next($request);
    }
}
final class FixtureThrottle
{
    public function handle(Request $request, Closure $next, string ...$parameters) { return $next($request); }
}

$settings = [
    'api_key' => 'fixture-key-not-a-live-secret',
    'webhook_secret' => 'fixture-webhook-secret-not-live',
    'workflow_id' => '11111111-2222-3333-4444-555555555555',
    'panel_url' => 'https://panel.example.test',
    'privacy_policy_url' => 'https://panel.example.test/privacy',
];
$plugin = new Plugin(Runtime::CODE);
$plugin->setConfig($settings);
fixtureEnableRealname($plugin);
$router = app('router');
$router->middlewareGroup('api', []);
$router->middlewareGroup('web', []);
$router->aliasMiddleware('user', FixtureUserMiddleware::class);
$router->aliasMiddleware('client', FixtureClientMiddleware::class);
$router->aliasMiddleware('throttle', FixtureThrottle::class);
$effects = 0;
$routes = [
    'GET' => ['resetSecurity','info','getSubscribe','getStat','checkLogin','getActiveSession',
        'order/check','order/detail','order/fetch','order/getPaymentMethod','plan/fetch',
        'invite/save','invite/fetch','invite/details','notice/fetch','ticket/fetch',
        'server/fetch','gift-card/history','gift-card/detail','gift-card/types',
        'telegram/getBotInfo','comm/config','knowledge/fetch','knowledge/getCategory','stat/getTrafficLog'],
    'POST' => ['changePassword','update','transfer','getQuickLoginUrl','removeActiveSession',
        'order/save','order/checkout','order/cancel','ticket/reply','ticket/close','ticket/save',
        'ticket/withdraw','coupon/check','gift-card/check','gift-card/redeem','comm/getStripePublicKey'],
];
$coreRoutes = [];
$handler = function () use (&$effects) {
    ++$effects;
    return response()->json(['data' => ['core_reached' => true, 'uuid' => 'sensitive-core-uuid', 'balance' => 1000]]);
};
$router->middleware(['api', 'user'])->prefix('api/v1/user')->group(function () use ($router, $routes, $handler, &$coreRoutes): void {
    foreach ($routes as $method => $paths) foreach ($paths as $path) $coreRoutes[] = $router->match([$method], $path, $handler);
});
$router->middleware(['api', 'user'])->prefix('api/v2/user')->group(function () use ($router, $handler, &$coreRoutes): void {
    foreach (['info', 'resetSecurity'] as $path) $coreRoutes[] = $router->get($path, $handler);
});
$router->middleware(['web', 'user'])->get('custom-user-page', $handler);
foreach (['api/v1/client/app/getConfig', 'api/v2/client/app/getConfig', 'api/v1/client/app/getVersion'] as $path) {
    $coreRoutes[] = $router->middleware(['api', 'client'])->get($path, $handler);
}
$coreRoutes[] = $router->middleware(['web', 'client'])->get('s/{token}', $handler);
$router->middleware('api')->post('api/v1/passport/auth/login', $handler);
$router->middleware('api')->post('api/v1/guest/payment/notify/test/uuid', $handler);
$router->middleware('api')->get('api/v2/admin/dashboard', $handler);
$router->middleware('web')->get('/', fn () => response('<!doctype html><html><head><title>Fixture theme</title></head><body><div id="app">Theme</div><script>window.fixtureTheme=true;</script></body></html>', 200, ['Content-Type' => 'text/html']));
$router->middleware('web')->get('unrelated', fn () => response('<html><head></head><body>Other page</body></html>', 200, ['Content-Type' => 'text/html']));
$router->middleware('api')->group(dirname(__DIR__, 2) . '/RealNameVerify/routes/api.php');
$router->middleware('web')->group(dirname(__DIR__, 2) . '/RealNameVerify/routes/web.php');
$router->getRoutes()->refreshNameLookups();
// Cache route middleware names before plugin boot: group expansion must still protect them.
foreach ($coreRoutes as $route) $route->gatherMiddleware();
$plugin->boot();
$plugin->boot(); // Repeated init must not grow the long-lived router middleware lists.
foreach (['api', 'web'] as $group) {
    expectRealname(count(array_keys($router->getMiddlewareGroups()[$group], RequireVerification::class, true)) === 1, $group . ' group registration is idempotent');
}
$unverified = User::create(['id' => 1, 'email' => 'pending@example.test', 'token' => 'pending-subscription-token']);
$verified = User::create(['id' => 2, 'email' => 'approved@example.test', 'token' => 'approved-subscription-token']);
$admin = User::create(['id' => 3, 'email' => 'admin@example.test', 'is_admin' => true]);
function dispatchRealname(string $path, string $method = 'GET', ?User $user = null, array $data = [], array $headers = [])
{
    return app('router')->dispatch(realnameRequest($path, $method, $data, $user, $headers));
}

$service = Runtime::verification();
foreach ([
    Runtime::PAGE => 'GET', Runtime::API . '/status' => 'GET', Runtime::API . '/session' => 'POST',
    Runtime::API . '/refresh' => 'POST', Runtime::API . '/webhook' => 'POST',
    '/api/v2/private/plugin/real-name-verify/users/fetch' => 'GET',
] as $path => $method) {
    $plain = Request::create('http://panel.example.test' . $path, $method, ['consent' => true]);
    $plain->headers->set('X-Forwarded-Proto', 'https');
    $plain->setUserResolver(fn () => $unverified);
    $denied = $router->dispatch($plain);
    expectRealname($denied->getStatusCode() === 400 && !$denied->headers->has('Location')
        && json_decode($denied->getContent(), true)['code'] === 'REALNAME_HTTPS_REQUIRED',
        'HTTP and spoofed proxy headers cannot access ' . $path);
}
Request::setTrustedProxies(['192.0.2.10'], Request::HEADER_X_FORWARDED_PROTO);
try {
    $proxy = Request::create('http://panel.example.test' . Runtime::API . '/status', 'GET', [], [], [], [
        'REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_PROTO' => 'https',
    ]);
    $proxy->setUserResolver(fn () => $unverified);
    app()->instance('request', $proxy);
    app('url')->setRequest($proxy);
    expectRealname($router->dispatch($proxy)->getStatusCode() === 200, 'trusted TLS terminator can forward the status request');
} finally {
    Request::setTrustedProxies([], 0);
}
$plainPage = $router->dispatch(Request::create('http://panel.example.test/'));
expectRealname(!str_contains($plainPage->getContent(), 'data-realname-guard'), 'plain HTTP root never gets the token-reading bridge');
$exempt = json_decode(dispatchRealname(Runtime::API . '/status', 'GET', $unverified)->getContent(), true)['data'];
expectRealname($exempt === [
    'required' => false, 'verified' => false, 'state' => 'unverified', 'provider_status' => null,
    'manual' => null, 'can_start' => false, 'can_resume' => false, 'verification_url' => null,
    'attempts_remaining' => 0, 'retry_after' => null, 'message' => '',
], 'exempt status is explicit, unverified, and carries no session or attempts');
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST', $unverified)->getStatusCode() === 200
    && dispatchRealname('/api/v1/client/app/getConfig?token=pending-subscription-token')->getStatusCode() === 200,
    'account without a record starts with ordinary user and client access');
$response = dispatchRealname(Runtime::API . '/session', 'POST', $unverified, ['consent' => true]);
expectRealname($response->getStatusCode() === 200 && json_decode($response->getContent(), true)['data']['required'] === false
    && !DB::table(Verification::TABLE)->where('user_id', $unverified->id)->exists(),
    'exempt account cannot create a Didit session or a local record');
$service->setRequired($unverified->id, true, '测试要求实名');
$service->setRequired($admin->id, true, '测试要求实名');

foreach ($routes as $method => $paths) {
    foreach ($paths as $path) {
        $before = $effects;
        $response = dispatchRealname('/api/v1/user/' . $path, $method, $unverified);
        $json = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        if ($path === 'info' && $method === 'GET') {
            expectRealname($response->getStatusCode() === 200 && ($json['data']['real_name_required'] ?? false)
                && isset($json['data']['email']) && !isset($json['data']['uuid'], $json['data']['balance']) && $effects === $before,
                'v1/info returns only identity bootstrap, not core account/subscription data');
        } else {
            expectRealname($response->getStatusCode() === 423 && $json['code'] === 'REALNAME_REQUIRED' && $effects === $before,
                'unverified ' . $method . ' user/' . $path . ' has no core side effects');
        }
        expectRealname(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'user/' . $path . ' KYC response cannot be cached');
    }
}
$response = dispatchRealname('/api/v2/user/info', 'GET', $unverified);
expectRealname($response->getStatusCode() === 200 && str_contains($response->getContent(), 'real_name_required') && !str_contains($response->getContent(), 'sensitive-core-uuid'), 'v2/info preserves minimal identity bootstrap');
expectRealname(dispatchRealname('/api/v2/user/resetSecurity', 'GET', $unverified)->getStatusCode() === 423, 'v2 security reset cannot bypass verification');
expectRealname(dispatchRealname('/custom-user-page', 'GET', $unverified)->getStatusCode() === 423, 'a web route using user middleware is also protected');
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST', $admin)->getStatusCode() === 423, 'admin privilege does not bypass KYC for personal purchases');
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST')->getStatusCode() === 401, 'anonymous user operations are denied');
foreach (['/api/v1/passport/auth/login', '/api/v1/guest/payment/notify/test/uuid'] as $path) {
    expectRealname(dispatchRealname($path, 'POST')->getStatusCode() === 200, $path . ' remains outside the KYC gate');
}
expectRealname(dispatchRealname('/api/v2/admin/dashboard')->getStatusCode() === 200, 'admin console remains available for configuration/recovery');
foreach (['/api/v1/client/app/getConfig?token=pending-subscription-token', '/api/v2/client/app/getConfig?token=pending-subscription-token', '/api/v1/client/app/getVersion?token=pending-subscription-token', '/s/pending-subscription-token?raw=1'] as $path) {
    $before = $effects;
    expectRealname(dispatchRealname($path)->getStatusCode() === 423 && $effects === $before, 'client-authenticated route cannot export data before KYC: ' . $path);
}
expectRealname($router->getMiddleware()['client'] === FixtureClientMiddleware::class, 'client gate preserves the original token-authentication middleware alias');
expectRealname(count(array_keys(app('events')->getRawListeners()[\Illuminate\Routing\Events\RouteMatched::class], \Plugin\RealNameVerify\Support\AttachClientGate::class, true)) === 1, 'route listener is deduplicated across repeated plugin initialization');

DB::table(Verification::TABLE)->insert([
    'user_id' => $verified->id, 'verification_required' => true, 'session_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
    'vendor_data' => str_repeat('a', 64), 'workflow_id' => $settings['workflow_id'], 'status' => 'Approved',
    'session_url' => Crypt::encryptString('https://verify.didit.me/session/fixture-session'),
    'verified_at' => time() - 20, 'last_checked_at' => time() - 10,
    'attempts' => 1, 'attempts_day' => gmdate('Y-m-d'), 'created_at' => time(), 'updated_at' => time(),
]);
expectRealname(dispatchRealname('/api/v1/client/app/getConfig?token=approved-subscription-token')->getStatusCode() === 200, 'verified client app export remains available after original client authentication');
expectRealname(dispatchRealname('/s/approved-subscription-token')->getStatusCode() === 200, 'verified web subscription route still passes through');
foreach (['order/save', 'order/checkout', 'gift-card/redeem'] as $path) {
    expectRealname(dispatchRealname('/api/v1/user/' . $path, 'POST', $verified)->getStatusCode() === 200, 'fresh verified account can use ' . $path);
}
$response = dispatchRealname('/api/v1/user/info', 'GET', $verified);
expectRealname(str_contains($response->getContent(), 'sensitive-core-uuid'), 'verified info continues the original core response');
$response = dispatchRealname(Runtime::API . '/status', 'GET', $unverified);
expectRealname($response->getStatusCode() === 200 && json_decode($response->getContent(), true)['data']['state'] === 'unverified', 'unverified account can read its own status');
$response = dispatchRealname(Runtime::API . '/status?user_id=2&session_id=aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'GET', $unverified);
expectRealname(json_decode($response->getContent(), true)['data']['verified'] === false, 'client-supplied account/session selectors do not disclose another identity');
expectRealname(dispatchRealname(Runtime::API . '/status')->getStatusCode() === 401, 'status API requires panel authentication');
expectRealname(dispatchRealname(Runtime::API . '/session', 'POST', $unverified, ['consent' => 'true'])->getStatusCode() === 422, 'string consent does not count as explicit JSON boolean consent');
expectRealname(Http::recorded()->isEmpty(), 'read-only routes and denied operations make no provider calls');

HookManager::reset();
$plugin->boot();
$hookUser = $unverified;
realnameRequest('/api/v1/user/order/save', 'POST', [], $hookUser);
try {
    HookManager::call('order.create.before', [$hookUser, new stdClass(), 'monthly', null]);
    throw new RuntimeException('Order hook allowed unverified user');
} catch (\App\Exceptions\ApiException $error) {
    expectRealname($error->getCode() === 423, 'service-level order creation is denied before insert/debit');
}
HookManager::call('order.create.before', [$verified, new stdClass(), 'monthly', null]);
expectRealname(true, 'service-level order creation permits confirmed user');
$lateHookReached = false;
HookManager::register('client.subscribe.before', function () use (&$lateHookReached): void { $lateHookReached = true; }, 20);
realnameRequest('/s/fixture-token?raw=1', 'GET', [], $unverified, ['Accept' => '*/*', 'User-Agent' => 'Clash/1.0']);
try {
    HookManager::call('client.subscribe.before');
    throw new RuntimeException('Subscription hook allowed unverified user');
} catch (InterceptResponseException $error) {
    expectRealname($error->getResponse()->getStatusCode() === 423 && !$lateHookReached, 'raw/client subscriptions are stopped before SubscriptionPage priority20');
}
realnameRequest('/s/fixture-token', 'GET', [], $verified);
HookManager::call('client.subscribe.before');
expectRealname($lateHookReached, 'verified subscriptions retain their original generation flow');
$nodes = collect([(object) ['id' => 1, 'uuid' => 'pending-uuid'], (object) ['id' => 2, 'uuid' => 'approved-uuid']]);
expectRealname($plugin->verifiedNodeUsers($nodes)->pluck('id')->all() === [2], 'node synchronization excludes unverified UUIDs with a batch check');
$service->setRequired($unverified->id, false, '测试取消要求');
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST', $unverified)->getStatusCode() === 200
    && dispatchRealname('/s/pending-subscription-token')->getStatusCode() === 200
    && $plugin->verifiedNodeUsers($nodes)->pluck('id')->all() === [1, 2], 'cancelled requirement restores purchase, subscription and node authorization');
$service->setRequired($unverified->id, true, '测试恢复要求');

$response = dispatchRealname('/');
$html = $response->getContent();
expectRealname(strpos($html, 'data-realname-guard') < strpos($html, 'window.fixtureTheme'), 'theme bridge loads before theme bootstrap');
expectRealname(substr_count($html, 'data-realname-guard') === 1 && str_contains($html, '/guard.css'), 'theme bridge and notice stylesheet are injected once');
expectRealname(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'injected user-center root is not publicly cacheable');
expectRealname(!str_contains(dispatchRealname('/unrelated')->getContent(), 'data-realname-guard'), 'unrelated web pages are not rewritten');
$response = dispatchRealname(Runtime::PAGE . '?status=Approved&verificationSessionId=attacker-chosen');
$html = $response->getContent();
expectRealname($response->getStatusCode() === 200 && str_contains($html, 'id="realname-boot"'), 'public verification shell renders without a navigation Authorization header');
expectRealname(!str_contains($html, 'fixture-key-not-a-live-secret') && !str_contains($html, 'fixture-webhook-secret-not-live') && !str_contains($html, 'attacker-chosen'), 'shell exposes neither secrets nor callback query data');
expectRealname(str_contains($response->headers->get('Content-Security-Policy'), "connect-src 'self'") && $response->headers->get('X-Frame-Options') === 'DENY', 'verification shell restricts connections and embedding');
preg_match('/<script nonce="([^"]+)"/', $html, $nonce);
expectRealname(isset($nonce[1]) && str_contains($response->headers->get('Content-Security-Policy'), "'nonce-{$nonce[1]}'"), 'actual shell script uses the CSP nonce');
expectRealname(!str_contains(dispatchRealname(Runtime::PAGE . '/guard.js')->getContent(), 'fixture-key-not-a-live-secret'), 'public guidance asset contains no API credentials');

$originalSettings = app('settings');
app()->instance('settings', ['app_name' => '</script><img src=x onerror=alert(1)>', 'app_url' => 'https://panel.example.test', 'frontend_theme' => 'Whale-Network']);
$html = dispatchRealname(Runtime::PAGE)->getContent();
expectRealname(!str_contains($html, '<img src=x') && str_contains($html, '&lt;/script&gt;'), 'branding is safely escaped in title and visible text');
expectRealname(str_contains($html, '\\u003C/script\\u003E') && str_contains($html, 'cookie_auth_data'), 'boot JSON is HTML-safe and supports Whale authentication keys');
app()->instance('settings', $originalSettings);
expectRealname((new Settings())->authOptions()['tokenKeys'] === ['VUE_NAIVE_ACCESS_TOKEN'], 'default Xboard theme uses its exact credential storage format');

$plugin->setConfig([]);
fixtureEnableRealname($plugin);
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST', $unverified)->getStatusCode() === 503, 'missing credentials fail closed for purchases');
$response = dispatchRealname('/api/v1/user/info', 'GET', $unverified);
expectRealname($response->getStatusCode() === 200 && json_decode($response->getContent(), true)['data']['real_name_required'] === false,
    'misconfiguration preserves the valid identity bootstrap without declaring a KYC failure');
$service->setRequired($unverified->id, false, '测试取消要求');
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST', $unverified)->getStatusCode() === 200,
    'exempt purchase does not depend on Didit credentials');
$plugin->setConfig($settings);
fixtureEnableRealname($plugin);
$router->middleware(['api', 'user'])->post('api/v1/user/core-error', function () { throw new LogicException('fixture core error'); });
try {
    dispatchRealname('/api/v1/user/core-error', 'POST', $verified);
    throw new RuntimeException('Core exception swallowed');
} catch (LogicException $error) {
    expectRealname($error->getMessage() === 'fixture core error', 'gate does not mislabel downstream core exceptions as KYC errors');
}
fixtureEnableRealname(null);
expectRealname(dispatchRealname('/api/v1/user/order/save', 'POST', $unverified)->getStatusCode() === 200, 'stale Octane middleware becomes inert immediately when plugin disabled');
expectRealname(dispatchRealname('/api/v1/client/app/getConfig?token=pending-subscription-token')->getStatusCode() === 200, 'retained client gate is inert after plugin disable without replacing core auth');
expectRealname($plugin->verifiedNodeUsers($nodes)->count() === 2, 'node hook respects plugin disable without a stale approval cache');
expectRealname(!str_contains(dispatchRealname('/')->getContent(), 'data-realname-guard'), 'disabled plugin stops HTML guidance injection');
expectRealname(dispatchRealname(Runtime::API . '/status', 'GET', $unverified)->getStatusCode() === 404, 'stale plugin API reports disabled instead of calling provider');
expectRealname(Http::recorded()->isEmpty(), 'read-only routes and denied operations make no provider calls');

echo PHP_EOL . $checks . ' integration checks passed.' . PHP_EOL;
