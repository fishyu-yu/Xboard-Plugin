<?php

declare(strict_types=1);

// Admin management suite: identity snapshot, manual overrides, runtime settings, authorization.
require __DIR__ . '/bootstrap.php';

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Plugin\RealNameVerify\Plugin;
use Plugin\RealNameVerify\Support\IdentityVault;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\Verification;
use Plugin\RealNameVerify\Support\VerificationException;

final class AdminFixtureThrottle
{
    public function handle($request, Closure $next, string ...$parameters) { return $next($request); }
}

realnameMigrate();
Http::preventStrayRequests();
$checks = 0;
function adminCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    ++$checks;
}
function adminJson($response): array
{
    return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
}

$workflow = 'a1111111-1111-4111-8111-111111111111';
$settings = [
    'api_key' => 'fixture-admin-api-key', 'workflow_id' => $workflow,
    'webhook_secret' => 'fixture-admin-webhook-secret', 'panel_url' => 'https://panel.example.test',
];
$posts = 0;
$gets = 0;
$current = [];
$mode = 'Approved';
$environment = 'live';
$steps = true;
Http::fake(function ($request) use (&$posts, &$gets, &$current, &$mode, &$environment, &$steps, $workflow) {
    if ($request->method() === 'POST') {
        ++$posts;
        $id = sprintf('b1111111-1111-4111-8111-%012d', $posts);
        $current = ['session_id' => $id, 'vendor_data' => $request['vendor_data'], 'workflow_id' => $workflow];
        return Http::response($current + ['status' => 'Not Started', 'url' => 'https://verify.didit.me/session/' . $id], 201);
    }
    ++$gets;
    $data = $current + [
        'status' => $mode,
        'environment' => $environment,
        'id_verifications' => [[
            'status' => 'Approved',
            'full_name' => '张三 测试', 'first_name' => '三', 'last_name' => '张',
            'document_number' => 'ID-123456', 'document_type' => 'ID_CARD',
            'issuing_state' => 'CN', 'issuing_state_name' => '中国',
            'date_of_birth' => '1990-01-02',
            'portrait_image' => 'https://private.example/PRIVATE-IMAGE',
        ]],
        'liveness_checks' => [['status' => 'Approved']],
        'face_matches' => $steps ? [['status' => 'Approved']] : [],
    ];
    return Http::response($data, 200);
});

$plugin = new Plugin(Runtime::CODE);
$plugin->setConfig($settings);
fixtureEnableRealname($plugin);
$router = app('router');
$router->middlewareGroup('api', []);
$router->aliasMiddleware('throttle', AdminFixtureThrottle::class);
$router->middleware('api')->group(dirname(__DIR__, 2) . '/RealNameVerify/routes/api.php');
$router->getRoutes()->refreshNameLookups();
$plugin->boot();
$plugin->boot(); // Boot must stay idempotent; admin routes are registered by the loaded route file.

function adminDispatch(string $path, string $method = 'GET', ?User $user = null, array $data = [])
{
    return app('router')->dispatch(realnameRequest('/api/v2/fishyusty' . $path, $method, $data, $user));
}

$admin = User::create(['id' => 10, 'email' => 'admin@example.test', 'is_admin' => true]);
$normal = User::create(['id' => 11, 'email' => 'normal@example.test']);
$user = User::create(['id' => 12, 'email' => 'kyc@example.test']);

$service = Runtime::verification();
adminCheck($service instanceof Verification, 'runtime resolves enabled verification service');
$saveUser = static fn (array $payload) => adminDispatch('/plugin/real-name-verify/users/save', 'POST', $admin, $payload);
$untouched = adminJson(adminDispatch('/plugin/real-name-verify/users/fetch?search=normal%40example.test', 'GET', $admin));
adminCheck($untouched['total'] === 1 && $untouched['data'][0]['verification_required'] === 'exempt'
    && $untouched['data'][0]['effective'] === 'exempt', 'admin can find a user without any verification record');
adminCheck(adminDispatch('/plugin/real-name-verify/users/save', 'POST', $normal, [
    'user_id' => $user->id, 'action' => 'require', 'reason' => '越权操作',
])->getStatusCode() === 403 && !DB::table(Verification::TABLE)->where('user_id', $user->id)->exists(),
    'regular user cannot impose the requirement or create a record');
adminCheck($saveUser(['user_id' => $user->id, 'action' => 'require', 'reason' => '要求实名'])->getStatusCode() === 200,
    'admin can require verification on an account with no record');
adminCheck($service->status($user)['required'] && !$service->allowsAccess($user) && $service->allowsAccess($normal),
    'new requirement applies only to the selected account in the same service instance');
$service->start($user, true);
$service->refresh($user, true);
$row = (array) DB::table(Verification::TABLE)->where('user_id', $user->id)->first();
adminCheck(($row['status'] ?? null) === 'Approved' && $service->isVerified($user), 'live decision with all steps approves');
adminCheck(is_string($row['identity_ciphertext']) && $row['identity_ciphertext'] !== '', 'identity snapshot is stored as ciphertext');
adminCheck(!str_contains($row['identity_ciphertext'], '张三') && !str_contains($row['identity_ciphertext'], 'ID-123456'), 'plaintext identity never stored');
adminCheck(!str_contains(json_encode($row), 'PRIVATE-IMAGE'), 'provider images are not persisted');
$identity = IdentityVault::decrypt($row['identity_ciphertext']);
adminCheck(($identity['name'] ?? null) === '张三 测试' && ($identity['id_number'] ?? null) === 'ID-123456'
    && ($identity['country_code'] ?? null) === 'CN' && ($identity['birth_date'] ?? null) === '1990-01-02', 'identity snapshot round-trips');
adminCheck(($row['environment'] ?? null) === 'live', 'decision environment recorded');
$initialSession = $row['session_id'];
adminCheck($saveUser(['user_id' => $user->id, 'action' => 'exempt', 'reason' => '取消要求'])->getStatusCode() === 200
    && !$service->status($user)['required'] && $service->allowsAccess($user), 'exempt takes effect immediately');
$postsBefore = $posts;
adminCheck(!$service->start($user, true)['can_start'] && !$service->refresh($user, true)['can_resume']
    && $posts === $postsBefore, 'exemption stops user-initiated provider sessions');
adminCheck($saveUser(['user_id' => $user->id, 'action' => 'require', 'reason' => '恢复要求'])->getStatusCode() === 200
    && $service->status($user)['verified']
    && DB::table(Verification::TABLE)->where('user_id', $user->id)->value('session_id') === $initialSession,
    'restoring requirement retains the prior valid session and decision');
DB::table(Verification::TABLE)->where('user_id', $user->id)->update(['last_checked_at' => time() - Verification::APPROVAL_TTL - 1]);
$staleJson = adminJson(adminDispatch('/plugin/real-name-verify/users/fetch?search=' . $user->id, 'GET', $admin));
adminCheck($staleJson['data'][0]['effective'] === 'stale' && !$service->isVerified($user), 'expired confirmation reads as stale in the admin table');
$service->refresh($user, true);

// Authorization: anonymous and regular users cannot call admin APIs.
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch')->getStatusCode() === 403, 'anonymous admin list denied');
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch', 'GET', $normal)->getStatusCode() === 403, 'non-admin token denied');
$bannedAdmin = User::create(['id' => 14, 'email' => 'banned-admin@example.test', 'is_admin' => true, 'banned' => true]);
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch', 'GET', $bannedAdmin)->getStatusCode() === 403, 'banned administrator is denied');
adminCheck(adminDispatch('/plugin/real-name-verify/users/save', 'POST', $normal, ['user_id' => $user->id, 'action' => 'revoke', 'reason' => '越权操作'])->getStatusCode() === 403, 'non-admin mutation denied before any change');
adminCheck(DB::table(Verification::TABLE)->where('user_id', $user->id)->value('manual_status') === null, 'denied mutation is a no-op');

$response = adminDispatch('/plugin/real-name-verify/users/fetch', 'GET', $admin);
$json = adminJson($response);
adminCheck($response->getStatusCode() === 200 && ($json['total'] ?? 0) >= 1, 'admin list returns data and total');
$listRow = null;
foreach ($json['data'] as $candidate) if ((int) $candidate['user_id'] === (int) $user->id) $listRow = $candidate;
adminCheck($listRow !== null, 'admin list includes the verified user');
adminCheck($listRow['name'] === '张三 测试' && $listRow['id_number'] === 'ID-123456'
    && $listRow['id_summary'] === 'ID_CARD · 中国', 'admin list exposes name, identity number and summary');
adminCheck($listRow['effective'] === 'approved' && $listRow['manual'] === 'none', 'admin list shows effective state');
adminCheck(!str_contains((string) $response->getContent(), 'session_url') && !str_contains((string) $response->getContent(), 'vendor_data'), 'admin list never returns session or opaque vendor data');
adminCheck(!str_contains((string) $response->getContent(), 'fixture-admin-api-key') && !str_contains((string) $response->getContent(), 'fixture-admin-webhook-secret'), 'admin list never returns secrets');
adminCheck(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'admin list is not cacheable');

$encodedEmail = rawurlencode((string) $user->email);
$search = adminJson(adminDispatch('/plugin/real-name-verify/users/fetch?search=' . $encodedEmail, 'GET', $admin));
adminCheck(($search['total'] ?? 0) === 1 && (int) $search['data'][0]['user_id'] === (int) $user->id, 'email search filters the list');
$byId = adminJson(adminDispatch('/plugin/real-name-verify/users/fetch?search=' . $user->id, 'GET', $admin));
adminCheck(($byId['total'] ?? 0) === 1, 'numeric search matches user id');
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch?pageSize=101', 'GET', $admin)->getStatusCode() === 422, 'oversized page is rejected');
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch?current=0', 'GET', $admin)->getStatusCode() === 422, 'invalid page index is rejected');
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch?sort_field=email%20desc', 'GET', $admin)->getStatusCode() === 200, 'unknown sort field falls back safely');

adminCheck(adminJson($saveUser(['user_id' => $user->id, 'action' => 'approve']))['code'] === 'REALNAME_ADMIN_REASON_REQUIRED', 'manual approval requires a reason');
adminCheck(adminJson($saveUser(['user_id' => $user->id, 'action' => 'approve', 'reason' => 'x']))['code'] === 'REALNAME_ADMIN_REASON_REQUIRED', 'one-character reason is rejected');
adminCheck(adminJson($saveUser(['user_id' => $user->id, 'action' => 'unknown', 'reason' => '原因说明']))['code'] === 'REALNAME_ADMIN_INVALID', 'unknown action is rejected');
adminCheck($saveUser(['user_id' => 999999, 'action' => 'approve', 'reason' => '人工复核'])->getStatusCode() === 404, 'missing user cannot be approved');

adminCheck($saveUser(['user_id' => $user->id, 'action' => 'approve', 'reason' => '人工复核通过'])->getStatusCode() === 200, 'manual approval succeeds');
$row = (array) DB::table(Verification::TABLE)->where('user_id', $user->id)->first();
adminCheck($row['manual_status'] === 'approved' && (int) $row['manual_by'] === (int) $admin->id, 'manual override records operator');
adminCheck($row['status'] === 'Approved' && (int) $row['verified_at'] > 0, 'manual approval does not rewrite provider status');
$mode = 'Declined';
$service->refresh($user, true);
adminCheck($service->isVerified($user), 'manual approval survives a provider decline');
$postsBefore = $posts;
$service->start($user, true);
adminCheck($posts === $postsBefore, 'manual approval blocks new billable KYC sessions');
$status = $service->status($user);
adminCheck($status['state'] === 'approved' && $status['manual'] === 'approved' && !$status['can_start'], 'user status reflects manual approval');

adminCheck($saveUser(['user_id' => $user->id, 'action' => 'revoke', 'reason' => '风控撤销'])->getStatusCode() === 200, 'manual revocation succeeds');
adminCheck(!$service->isVerified($user), 'manual revocation overrides provider approval state');
try {
    $service->assertAccess($user);
    throw new RuntimeException('revoked user passed the access gate');
} catch (VerificationException $error) {
    adminCheck($error->httpStatus === 423 && $error->errorCode === 'REALNAME_REQUIRED', 'revoked user is denied by the access gate');
}
$status = $service->status($user);
adminCheck($status['state'] === 'declined' && $status['manual'] === 'revoked' && !$status['can_start']
    && str_contains($status['message'], '撤销'), 'revoked user sees a manual revocation message');
$postsBefore = $posts;
$service->start($user, true);
adminCheck($posts === $postsBefore, 'revoked user cannot start a new billable KYC session');

adminCheck($saveUser(['user_id' => $user->id, 'action' => 'restore', 'reason' => '申诉恢复'])->getStatusCode() === 200, 'restore automatic decision succeeds');
adminCheck(DB::table(Verification::TABLE)->where('user_id', $user->id)->value('manual_status') === null, 'restore clears the override');
adminCheck(!$service->isVerified($user), 'restored user falls back to the declined provider state');
$mode = 'Approved';
$service->refresh($user, true);
adminCheck($service->isVerified($user), 'restored user follows a fresh provider approval');

adminCheck($saveUser(['user_id' => $user->id, 'action' => 'reset', 'reason' => '要求重新认证'])->getStatusCode() === 200, 'admin reset succeeds');
$row = (array) DB::table(Verification::TABLE)->where('user_id', $user->id)->first();
adminCheck($row['session_id'] === null && $row['identity_ciphertext'] === null && $row['environment'] === null, 'reset clears session and identity snapshot');
adminCheck($row['last_admin_action'] === 'reset' && $row['last_admin_reason'] === '要求重新认证', 'reset is audited');
adminCheck(!$service->isVerified($user), 'reset revokes local access');

// Sandbox control: default refuses simulated approvals; the runtime switch opts in explicitly.
$service->start($user, true);
$environment = 'sandbox';
$service->refresh($user, true);
adminCheck(!$service->isVerified($user), 'sandbox approval is refused by default');
$saveRuntime = static fn (array $payload) => adminDispatch('/plugin/real-name-verify/runtime/save', 'POST', $admin, $payload);
$response = $saveRuntime(['accept_sandbox_approvals' => true]);
adminCheck($response->getStatusCode() === 200 && in_array('accept_sandbox_approvals', adminJson($response)['data']['changed'], true), 'runtime switch enables sandbox acceptance');
$service = Runtime::verification();
$service->refresh($user, true);
adminCheck($service->isVerified($user), 'sandbox approval unlocks when the operator opts in');
adminCheck(DB::table(Verification::TABLE)->where('user_id', $user->id)->value('environment') === 'sandbox', 'sandbox environment is recorded');
$saveRuntime(['accept_sandbox_approvals' => false]);
$service = Runtime::verification();
$service->refresh($user, true);
adminCheck(!$service->isVerified($user), 'disabling sandbox acceptance revokes the simulated approval');

$runtime = adminJson(adminDispatch('/plugin/real-name-verify/runtime/fetch', 'GET', $admin));
adminCheck(($runtime['total'] ?? 0) === count($runtime['data'] ?? []) && count($runtime['data'] ?? []) >= 10, 'runtime page returns status rows');
$runtimeJson = json_encode($runtime, JSON_UNESCAPED_UNICODE);
adminCheck(!str_contains($runtimeJson, 'fixture-admin-api-key') && !str_contains($runtimeJson, 'fixture-admin-webhook-secret'), 'runtime page never returns secrets');
adminCheck(str_contains($runtimeJson, 'accept_sandbox_approvals') && str_contains($runtimeJson, 'max_attempts_per_day'), 'runtime rows carry editable config values');

adminCheck($saveRuntime(['theme_guard_enabled' => false, 'max_attempts_per_day' => 5])->getStatusCode() === 200, 'runtime settings save succeeds');
$stored = json_decode((string) DB::table('v2_plugins')->where('code', Runtime::CODE)->value('config'), true, 512, JSON_THROW_ON_ERROR);
adminCheck($stored['theme_guard_enabled'] === false && (int) $stored['max_attempts_per_day'] === 5, 'runtime settings persist in plugin config');
adminCheck(($stored['api_key'] ?? null) === 'fixture-admin-api-key' && ($stored['webhook_secret'] ?? null) === 'fixture-admin-webhook-secret', 'runtime save preserves credentials');
adminCheck(adminJson($saveRuntime(['max_attempts_per_day' => 11]))['code'] === 'REALNAME_ADMIN_INVALID', 'invalid daily limit is rejected');
adminCheck(adminJson($saveRuntime(['theme_guard_enabled' => 'maybe']))['code'] === 'REALNAME_ADMIN_INVALID', 'invalid boolean is rejected');

$queued = adminJson($saveRuntime(['sync_now' => true]));
adminCheck(($queued['data']['queued'] ?? 0) >= 1, 'sync_now queues existing sessions');
adminCheck((int) DB::table(Verification::TABLE)->where('user_id', $user->id)->value('next_sync_at') <= time(), 'queued session is due immediately');

// A manual approval can be issued before a user ever created a session.
$manualOnly = User::create(['id' => 13, 'email' => 'manual-only@example.test']);
adminCheck($saveUser(['user_id' => $manualOnly->id, 'action' => 'approve', 'reason' => '外部资料核验'])->getStatusCode() === 200, 'manual approval creates a record when none exists');
$service->setRequired($manualOnly->id, true, '设置实名要求');
adminCheck($service->isVerified($manualOnly), 'manual-only approval grants access');
adminCheck(in_array((int) $manualOnly->id, $service->allowedUserIds([(int) $manualOnly->id, (int) $user->id]), true), 'node export batch honours manual approval');
$manualList = adminJson(adminDispatch('/plugin/real-name-verify/users/fetch?search=manual-only', 'GET', $admin));
adminCheck(($manualList['total'] ?? 0) === 1 && $manualList['data'][0]['effective'] === 'manual_approved', 'manual-only approval is visible in the list');

// A rotated APP_KEY or damaged ciphertext must not break the list.
DB::table(Verification::TABLE)->where('user_id', $user->id)->update(['identity_ciphertext' => 'corrupted-ciphertext']);
$response = adminDispatch('/plugin/real-name-verify/users/fetch', 'GET', $admin);
$damaged = null;
foreach (adminJson($response)['data'] as $candidate) if ((int) $candidate['user_id'] === (int) $user->id) $damaged = $candidate;
adminCheck($response->getStatusCode() === 200 && $damaged !== null && $damaged['name'] === null, 'undecryptable identity degrades to empty fields');

// Declarations drive Xboard's built-in admin UI and must match the registered routes.
$config = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/RealNameVerify/config.json'), true, 512, JSON_THROW_ON_ERROR);
adminCheck(isset($config['admin_menus']) && count($config['admin_menus']) === 2, 'config declares two admin menu entries');
foreach ($config['admin_menus'] as $menu) {
    adminCheck(isset($config['admin_crud'][$menu['path']]), 'each menu has a matching admin_crud schema: ' . $menu['path']);
}
adminCheck($config['admin_crud']['users']['api']['list'] === '/plugin/real-name-verify/users/fetch'
    && $config['admin_crud']['runtime']['api']['save'] === '/plugin/real-name-verify/runtime/save', 'CRUD paths match the plugin endpoints');
$route = $router->getRoutes()->getByName('real_name_verify.admin.users');
adminCheck($route !== null && $route->uri() === 'api/v2/{realNameSecurePath}/plugin/real-name-verify/users/fetch', 'admin route matches the dynamic secure path segment');
$route = $router->getRoutes()->getByName('real_name_verify.admin.runtime.save');
adminCheck($route !== null && in_array('POST', $route->methods(), true), 'runtime save route is registered');
adminCheck(count(array_keys($router->getRoutes()->getRoutes(), $route, true)) === 1, 'admin routes are not duplicated');
$multiSegment = app('router')->dispatch(realnameRequest('/api/v2/team/admin/plugin/real-name-verify/runtime/fetch', 'GET', [], $admin));
adminCheck($multiSegment->getStatusCode() === 200, 'multi-segment secure path reaches the admin API');
try {
    app('router')->dispatch(realnameRequest('/api/v2/fishyusty/plugin/real-name-verify/users/other', 'GET', [], $admin));
    adminCheck(false, 'unknown admin suffix is not captured by the wildcard');
} catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
    adminCheck(true, 'unknown admin suffix is not captured by the wildcard');
}

// Disabling the plugin invalidates retained admin routes immediately.
fixtureEnableRealname(null);
adminCheck(adminDispatch('/plugin/real-name-verify/users/fetch', 'GET', $admin)->getStatusCode() === 404, 'disabled plugin rejects admin API');

// The 1.0.4 additive migration must roll back and re-apply cleanly, including every audit column.
$migration = require dirname(__DIR__, 2) . '/RealNameVerify/database/migrations/2026_11_14_000001_add_admin_fields_to_real_name_verifications.php';
$migration->down();
adminCheck(!Schema::hasColumn(Verification::TABLE, 'manual_status'), 'rollback removes manual override columns');
adminCheck(!Schema::hasColumn(Verification::TABLE, 'last_admin_reason'), 'rollback removes the audit reason column');
adminCheck(Schema::hasColumn(Verification::TABLE, 'session_id'), 'rollback preserves the base table');
$migration->up();
adminCheck(Schema::hasColumn(Verification::TABLE, 'identity_ciphertext')
    && Schema::hasColumn(Verification::TABLE, 'last_admin_reason'), 'migration re-applies all additive columns');

$requirementMigration = require dirname(__DIR__, 2) . '/RealNameVerify/database/migrations/2026_11_16_000001_add_verification_required_to_real_name_verifications.php';
$legacy = DB::table(Verification::TABLE)->where('user_id', $user->id);
$sessionBefore = $legacy->value('session_id');
$requirementMigration->down();
$requirementMigration->up();
adminCheck($sessionBefore !== null && $legacy->value('session_id') === $sessionBefore
    && !(bool) $legacy->value('verification_required'), 'upgrade retains existing sessions and makes legacy accounts exempt');

echo PHP_EOL . $checks . ' admin management checks passed.' . PHP_EOL;
