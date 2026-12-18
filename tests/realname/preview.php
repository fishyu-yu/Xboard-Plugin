<?php

declare(strict_types=1);

// LOCAL DEMO ONLY. All users, credentials, provider responses and session IDs below are fictitious.
// Nothing here is packaged in the plugin or calls Didit. Start only through the app preview config.
$sessionPath = dirname(__DIR__) . '/output/realname-preview-sessions';
if (!is_dir($sessionPath)) mkdir($sessionPath, 0777, true);
session_save_path($sessionPath);
session_name('realname_preview');
session_start();
require __DIR__ . '/bootstrap.php';

use App\Models\User;
use App\Services\Plugin\PluginManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Plugin\RealNameVerify\Plugin;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\Verification;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$state = is_string($_GET['state'] ?? null) ? $_GET['state'] : 'unverified';
$workflow = '11111111-2222-3333-4444-555555555555';
$sessionId = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$demoToken = 'Bearer realname-preview-panel-token';
$demoUrl = 'https://verify.didit.me/session/realname-preview-session';
$themes = ['whale' => 'Whale-Network', 'default' => 'Xboard'];
if ($path === '/demo/login') {
    $_SESSION = ['state' => $state, 'theme' => $themes[$_GET['theme'] ?? 'whale'] ?? 'Whale-Network'];
}
$settings = [
    'api_key' => 'preview-not-a-live-key', 'webhook_secret' => 'preview-not-a-live-webhook-secret',
    'workflow_id' => $workflow, 'panel_url' => 'https://panel.example.test',
    'privacy_policy_url' => 'https://example.test/privacy',
];
app()->instance('settings', ['app_name' => 'Whale Network', 'app_url' => 'https://panel.example.test', 'frontend_theme' => $_SESSION['theme'] ?? 'Whale-Network']);
realnameMigrate();
$user = User::create(['id' => 1, 'email' => 'preview@example.test']);

function demoRecord(string $state, string $workflow, string $sessionId, string $url): ?array
{
    $statuses = ['pending' => 'In Progress', 'review' => 'In Review', 'approved' => 'Approved', 'stale' => 'Approved',
        'declined' => 'Declined', 'abandoned' => 'Abandoned', 'expired' => 'Expired', 'limit' => 'Declined', 'error' => 'In Progress',
        'refresh-forbidden-error' => 'In Progress'];
    if (!isset($statuses[$state])) return null;
    return [
        'user_id' => 1, 'session_id' => $sessionId, 'vendor_data' => str_repeat('a', 64), 'workflow_id' => $workflow,
        'status' => $statuses[$state], 'session_url' => Crypt::encryptString($url), 'consent_at' => time() - 600,
        'attempts_day' => gmdate('Y-m-d'), 'attempts' => $state === 'limit' ? 3 : 1,
        'verified_at' => in_array($state, ['approved', 'stale'], true) ? time() - 100000 : null,
        'last_checked_at' => $state === 'stale' ? time() - 90000 : time() - 60,
        'last_refresh_attempt_at' => null, 'created_at' => time() - 600, 'updated_at' => time(),
    ];
}
if (!array_key_exists('row', $_SESSION)) {
    $_SESSION['row'] = demoRecord($_SESSION['state'] ?? 'unverified', $workflow, $sessionId, $demoUrl);
}
if (is_array($_SESSION['row'])) DB::table(Verification::TABLE)->insert($_SESSION['row']);

if ($path === '/demo/login') {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    $anonymous = $state === 'anonymous';
    $defaultTheme = ($_SESSION['theme'] ?? '') === 'Xboard';
    $script = 'localStorage.removeItem("auth_data");localStorage.removeItem("cookie_auth_data");localStorage.removeItem("VUE_NAIVE_ACCESS_TOKEN");';
    if (!$anonymous) {
        $script .= $defaultTheme
            ? 'localStorage.setItem("VUE_NAIVE_ACCESS_TOKEN",JSON.stringify({value:' . json_encode($demoToken) . ',time:Date.now(),expire:Date.now()+3600000}));'
            : 'localStorage.setItem("auth_data",' . json_encode($demoToken) . ');localStorage.setItem("token","fictional-subscription-token-not-api-auth");';
    }
    $target = ($_GET['target'] ?? '') === 'theme' ? '/#/dashboard' : Runtime::PAGE;
    echo '<!doctype html><meta charset="utf-8"><title>本地演示登录</title><script>' . $script . 'location.replace(' . json_encode($target) . ');</script>';
    session_write_close();
    exit;
}
if ($path === '/demo/state') {
    // A local-only test control. This is never part of production routes/assets.
    $supported = ['unverified','pending','review','approved','stale','declined','abandoned','expired','limit','error'];
    if (!in_array($state, $supported, true)) { http_response_code(400); echo 'Unknown fixture state'; exit; }
    $_SESSION['state'] = $state;
    $_SESSION['provider_status'] = $state === 'approved' ? 'Approved' : ($state === 'review' ? 'In Review' : 'In Progress');
    if (isset($_GET['replace'])) $_SESSION['row'] = demoRecord($state, $workflow, $sessionId, $demoUrl);
    header('Content-Type: application/json');
    echo '{"fixture":true}';
    session_write_close();
    exit;
}

Http::preventStrayRequests();
Http::fake(function (\Illuminate\Http\Client\Request $request) use ($sessionId, $workflow, $demoUrl) {
    if ($request->method() === 'POST') {
        if (($_SESSION['state'] ?? '') === 'create-auth-error') return Http::response(['message' => 'DO_NOT_LEAK fictional key details'], 401);
        if (($_SESSION['state'] ?? '') === 'create-tls-error') {
            $inner = new \GuzzleHttp\Exception\ConnectException('DO_NOT_LEAK fictional transport details',
                new \GuzzleHttp\Psr7\Request('POST', 'https://verification.didit.me/v3/session/'), null, ['errno' => 60]);
            throw new \Illuminate\Http\Client\ConnectionException('DO_NOT_LEAK', 0, $inner);
        }
        return Http::response(['session_id' => $sessionId, 'vendor_data' => $request['vendor_data'],
            'workflow_id' => $workflow, 'url' => $demoUrl, 'status' => 'Not Started'], 201);
    }
    if (($_SESSION['state'] ?? '') === 'error') return Http::response(['message' => 'fictional provider outage'], 503);
    if (($_SESSION['state'] ?? '') === 'refresh-forbidden-error') return Http::response(['message' => 'DO_NOT_LEAK fictional permission details'], 403);
    $row = DB::table(Verification::TABLE)->where('user_id', 1)->first();
    return Http::response(['session_id' => $sessionId, 'vendor_data' => $row?->vendor_data, 'workflow_id' => $workflow,
        'environment' => 'live', 'status' => $_SESSION['provider_status'] ?? ($row?->status ?? 'In Progress'),
        'id_verifications' => [['status' => 'Approved']], 'liveness_checks' => [['status' => 'Approved']],
        'face_matches' => [['status' => 'Approved']]], 200);
});
$plugin = new Plugin(Runtime::CODE);
$plugin->setConfig($settings);
fixtureEnableRealname($plugin);
Runtime::verification()->setRequired($user->id, ($_SESSION['state'] ?? 'unverified') !== 'exempt', '本地演示账户');
$router = app('router');
$router->middlewareGroup('api', []);
$router->middlewareGroup('web', []);
// Router aliases use fixture class strings; all production authentication remains in the plugin.
class DemoUserMiddleware { public function handle(Request $request, Closure $next) { return $next($request); } }
class DemoThrottleMiddleware { public function handle(Request $request, Closure $next, string ...$parameters) { return $next($request); } }
$router->aliasMiddleware('user', DemoUserMiddleware::class);
$router->aliasMiddleware('throttle', DemoThrottleMiddleware::class);
$router->middleware('api')->group(dirname(__DIR__, 2) . '/RealNameVerify/routes/api.php');
$router->middleware('web')->group(dirname(__DIR__, 2) . '/RealNameVerify/routes/web.php');
$router->middleware('web')->get('/', fn () => response('<!doctype html><html><head><meta charset="utf-8"><title>本地主题门禁演示</title></head><body><main><h1>用户中心演示</h1><p>仅用于检查认证页自动引导，不是真实 Whale 或 Xboard 站点。</p><a href="/real-name-verify">查看实名认证</a></main></body></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']));
$router->getRoutes()->refreshNameLookups();
$plugin->boot();
$request = Request::createFromGlobals();
// This isolated fixture models a TLS-terminating proxy; production has no HTTP exception.
if (in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)) {
    $request->server->set('HTTPS', 'on');
}
$request->setUserResolver(static fn () => $request->header('Authorization') === $demoToken ? $user : null);
app()->instance('request', $request);
app('url')->setRequest($request);
try {
    $response = $router->dispatch($request);
} catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
    $response = response('Fixture route error', $error->getStatusCode());
} catch (\Throwable $error) {
    error_log('RealName preview error: ' . $error->getMessage());
    $response = response('Local fixture error', 500);
}
$row = DB::table(Verification::TABLE)->where('user_id', 1)->first();
$_SESSION['row'] = $row ? (array) $row : null;
session_write_close();
$response->send();
