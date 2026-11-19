<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Http\Middleware\InitializePlugins;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\User as UserMiddleware;
use App\Http\Routes\V1\PassportRoute;
use App\Http\Routes\V1\UserRoute;
use App\Http\Routes\V2\PassportRoute as PassportRouteV2;
use App\Models\Plugin as StoredPlugin;
use App\Models\User;
use App\Services\Plugin\PluginManager;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Http\Kernel as KernelContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

// Run with unpatched official Xboard source, locked Composer dependencies and pdo_sqlite.
$source = isset($argv[1]) ? realpath($argv[1]) : false;
$autoload = isset($argv[2]) ? realpath($argv[2]) : false;
$archive = isset($argv[3]) ? realpath($argv[3]) : false;
if ($argc !== 4 || $source === false || !is_file("$source/app/Services/AuthService.php")
    || $autoload === false || !is_file($autoload) || $archive === false || !is_file($archive)
    || !extension_loaded('pdo_sqlite') || !extension_loaded('zip')) {
    fwrite(STDERR, "Usage: php tests/whale_login_devices.php <unpatched-Xboard> <vendor/autoload.php> <plugin.zip> (pdo_sqlite and zip required)\n");
    exit(2);
}
$loader = require $autoload;
$loader->setPsr4('App\\', ["$source/app"]);
$loader->setClassMapAuthoritative(false);
require_once "$source/app/Helpers/Functions.php";
foreach ([PluginManager::class, User::class, App\Services\AuthService::class] as $class) {
    $file = (new ReflectionClass($class))->getFileName();
    if (!str_starts_with(str_replace('\\', '/', $file), str_replace('\\', '/', "$source/app/"))) {
        throw new RuntimeException("Unexpected upstream class path for $class");
    }
}

$dir = sys_get_temp_dir() . '/whale-plugin-test-' . bin2hex(random_bytes(6));
mkdir($dir);
$app = new Application($dir);
Facade::setFacadeApplication($app);
$app->instance('config', new Repository([
    'app' => ['locale' => 'en'],
    'view' => ['paths' => [], 'compiled' => "$dir/storage/framework/views"],
    'auth' => require "$source/config/auth.php",
    'database' => ['default' => 'sqlite', 'migrations' => ['table' => 'migrations'], 'connections' => ['sqlite' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true, 'prefix' => 'test_',
    ]]],
    'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array'], 'redis' => ['driver' => 'array']]],
    'logging' => ['default' => 'errorlog', 'channels' => ['errorlog' => ['driver' => 'errorlog']]],
    'hashing' => ['driver' => 'bcrypt', 'bcrypt' => ['rounds' => 4]],
    'session' => ['driver' => 'array', 'lifetime' => 10, 'cookie' => 'local_test', 'path' => '/', 'domain' => null, 'secure' => true],
    'sanctum' => ['routes' => false],
    'v2board' => ['app_url' => 'https://panel.test', 'password_limit_enable' => false],
]));
$app->bind(KernelContract::class, Kernel::class);
$app->instance('request', Request::create('https://panel.test/'));
foreach ([
    Illuminate\Auth\AuthServiceProvider::class,
    Illuminate\Cache\CacheServiceProvider::class,
    Illuminate\Cookie\CookieServiceProvider::class,
    Illuminate\Database\DatabaseServiceProvider::class,
    Illuminate\Database\MigrationServiceProvider::class,
    Illuminate\Filesystem\FilesystemServiceProvider::class,
    Illuminate\Foundation\Providers\FormRequestServiceProvider::class,
    Illuminate\Hashing\HashServiceProvider::class,
    Illuminate\Session\SessionServiceProvider::class,
    Illuminate\Translation\TranslationServiceProvider::class,
    Illuminate\Validation\ValidationServiceProvider::class,
    Illuminate\View\ViewServiceProvider::class,
    Laravel\Sanctum\SanctumServiceProvider::class,
] as $provider) {
    $app->register($provider);
}
$app->boot();
class_alias(Illuminate\Support\Facades\Auth::class, 'Auth');
register_shutdown_function(static fn () => File::deleteDirectory($dir));
date_default_timezone_set('Asia/Shanghai');
Date::setTestNow('2026-11-20 12:00:00');

$router = $app['router'];
$router->aliasMiddleware('user', UserMiddleware::class);
$router->group(['prefix' => 'api/v1'], function ($router) {
    (new PassportRoute())->map($router);
    (new UserRoute())->map($router);
});
$router->group(['prefix' => 'api/v2'], fn ($router) => (new PassportRouteV2())->map($router));
foreach (['2019_12_14_000001_create_personal_access_tokens_table', '2023_03_19_000000_create_v2_tables',
    '2025_01_18_140511_create_plugins_table', '2025_07_26_000001_add_type_to_plugins_table'] as $migration) {
    (require "$source/database/migrations/$migration.php")->up();
}
require "$source/database/migrations/2023_08_14_221234_create_v2_settings_table.php";
(new CreateV2SettingsTable())->up();

function must(bool $ok, string $name): void
{
    if (!$ok) throw new RuntimeException($name);
}
function hit(string $path, string $method = 'GET', array $input = [], array $headers = [], ?User $cookieUser = null): Response
{
    $req = Request::create('https://panel.test/api/' . $path, $method, $input, [], [], $headers + [
        'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '198.51.100.2',
    ]);
    app('auth')->forgetGuards();
    app()->instance('request', $req);
    if ($cookieUser !== null) app('auth')->guard('web')->setUser($cookieUser);
    try {
        return (new TrustProxies())->handle($req, fn (Request $r) => (new InitializePlugins(new PluginManager()))
            ->handle($r, fn (Request $r) => app('router')->dispatch($r)));
    } catch (ApiException $e) {
        return response()->json(['message' => $e->getMessage()], $e->getCode());
    }
}
function body(Response $r, int $status = 200): mixed
{
    must($r->getStatusCode() === $status, 'Expected HTTP ' . $status . ', got ' . $r->getStatusCode());
    return json_decode($r->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
}
function issued(Response $r): array
{
    $auth = body($r)['auth_data'];
    $token = PersonalAccessToken::findToken(substr($auth, 7));
    return [['HTTP_AUTHORIZATION' => $auth], $token->id];
}

$code = 'whale_login_devices';
$metadata = 'whale_login_devices';
$list = 'v1/user/getActiveSession';
$remove = 'v1/user/removeActiveSession';
$login = 'v1/passport/auth/login';
$quick = 'v1/passport/auth/getQuickLoginUrl';
$oldUa = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
$appUa = "$oldUa WhaleNetworkApp/1.0 (android)";
$credentials = ['email' => 'owner@example.test', 'password' => 'local-only password'];
$owner = app(App\Services\UserService::class)->createUser($credentials);
$owner->save();
$other = app(App\Services\UserService::class)->createUser(['email' => 'second@example.test']);
$other->save();
$legacy = $owner->createToken('legacy')->accessToken;
$foreign = $other->createToken('other account')->accessToken;
$expired = $owner->createToken('expired', ['*'], now()->subSecond());

$hostColumns = Schema::getColumnListing('personal_access_tokens');
$manager = new PluginManager();
must($manager->upload(new UploadedFile($archive, 'WhaleLoginDevices.zip', test: true)), 'official ZIP upload');
must($manager->install($code), 'official install runs migration');
must(Schema::hasTable($metadata) && Schema::getColumnListing('personal_access_tokens') === $hostColumns, 'own metadata table, no host columns changed');
issued(hit($login, 'POST', $credentials));
must(DB::table($metadata)->count() === 0, 'disable by default');
must($manager->enable($code), 'enable plugin');
[$native, $nativeId] = issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $appUa]));
$first = array_column(body(hit($list, headers: $native)), null, 'id');
must($first[$nativeId]['client_type'] === 'app' && $first[$nativeId]['ip'] === null, 'IP opt-in and App type');
must($first[$nativeId]['login_at'] === now()->getTimestamp() && $first[$nativeId]['created_at'] === now()->toISOString(), 'login time as Unix seconds and creation time in UTC');
must($first[$legacy->id]['client_type'] === 'unknown' && $first[$legacy->id]['ip'] === null && $first[$legacy->id]['login_at'] === null, 'no historical backfill');
must(!isset($first[$foreign->id]) && !isset($first[$expired->accessToken->id]), 'owner-only and explicit expiry');
fwrite(STDOUT, "PASS plugin upload/install/enable, default IP opt-out, and historic sessions\n");

StoredPlugin::where('code', $code)->update(['config' => '{"record_ip":true}']);
$wkWebView = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';
[$web, $webId] = issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $wkWebView, 'HTTP_X_FORWARDED_FOR' => '203.0.113.99']));
[$legacyApp, $legacyAppId] = issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $oldUa]));
[$secondApp, $secondAppId] = issued(hit($login, 'POST', $credentials, [
    'HTTP_USER_AGENT' => $appUa, 'REMOTE_ADDR' => '10.0.0.7', 'HTTP_X_FORWARDED_FOR' => '2001:db8::6, 10.0.0.8',
]));
$ok = hit($list, headers: $secondApp + ['HTTP_USER_AGENT' => $wkWebView, 'REMOTE_ADDR' => '203.0.113.9']);
$rows = array_column(body($ok), null, 'id');
must($ok->headers->hasCacheControlDirective('no-store'), 'private caching');
must(array_keys($rows[$secondAppId]) === ['id', 'ip', 'ua', 'client_type', 'created_at', 'login_at', 'expires_at', 'is_current'], 'display field whitelist');
must($rows[$webId]['client_type'] === 'web' && $rows[$webId]['ip'] === '198.51.100.2', 'WKWebView and untrusted peer headers ignored');
must($rows[$legacyAppId]['client_type'] === 'unknown', 'ambiguous older App stays unknown');
must($rows[$secondAppId]['is_current'] && !$rows[$webId]['is_current'] && $rows[$secondAppId]['ip'] === '2001:db8::6', 'current bearer and trusted multi-hop IPv6');
must(hit($list)->getStatusCode() === 403, 'anonymous access denied');
must(hit($login, 'POST', array_replace($credentials, ['password' => 'invalid password']))->getStatusCode() === 400, 'native invalid login unchanged');
fwrite(STDOUT, "PASS WebView/App/unknown, trusted proxies, response scope, and current bearer\n");

[$reg, $regId] = issued(hit('v2/passport/auth/register', 'POST', [
    'email' => 'reg@example.test', 'password' => 'local registration password',
], ['HTTP_USER_AGENT' => $appUa]));
must(body(hit($list, headers: $reg))[0]['id'] === $regId && body(hit($list, headers: $reg))[0]['client_type'] === 'app', 'registration issued and recorded');
$url = body(hit($quick, 'POST', ['auth_data' => $native['HTTP_AUTHORIZATION'], 'redirect' => 'dashboard']));
parse_str(explode('?', $url, 2)[1], $verify);
[$redeemed, $redeemedId] = issued(hit('v2/passport/auth/token2Login', 'GET', ['verify' => $verify['verify']], ['HTTP_USER_AGENT' => $wkWebView]));
must(array_column(body(hit($list, headers: $redeemed)), null, 'id')[$redeemedId]['client_type'] === 'web', 'quick login redemption recorded');
must(hit($quick, 'POST', ['auth_data' => 'Bearer ' . $expired->plainTextToken])->getStatusCode() === 401, 'quick login rejects explicit expired token');
config(['sanctum.expiration' => 30]);
$oldGlobal = $owner->createToken('global expiration');
$oldGlobal->accessToken->forceFill(['created_at' => now()->subMinutes(30)])->save();
must(hit('v2/passport/auth/getQuickLoginUrl', 'POST', headers: ['HTTP_AUTHORIZATION' => 'Bearer ' . $oldGlobal->plainTextToken])->getStatusCode() === 401, 'quick login rejects global expiry');
must(!isset(array_column(body(hit($list, headers: $native)), null, 'id')[$oldGlobal->accessToken->id]), 'same global expiry in list');
config(['sanctum.expiration' => null]);
fwrite(STDOUT, "PASS native registration, quick login, and both expiration sources\n");

must(hit($remove, 'POST', ['session_id' => 'current'], $secondApp, User::findOrFail($owner->id))->getStatusCode() === 403, 'cookie session cannot revoke another bearer');
body(hit($remove, 'POST', ['session_id' => $foreign->id], $native));
must(PersonalAccessToken::find($foreign->id) !== null, 'explicit revoke cannot cross account');
body(hit($remove, 'POST', ['session_id' => 'current', 'id' => $nativeId], $secondApp));
must(PersonalAccessToken::find($secondAppId) === null && PersonalAccessToken::find($nativeId) !== null, 'current revocation only affects same bearer');
must(!DB::table($metadata)->where('token_id', $secondAppId)->exists(), 'revoke cascades only metadata');
StoredPlugin::where('code', $code)->update(['config' => '{"record_ip":false}']);
must(array_column(body(hit($list, headers: $web)), null, 'id')[$webId]['ip'] === null, 'turning off IP also hides stored IP');
must($manager->disable($code), 'disable');
$records = DB::table($metadata)->count();
issued(hit($login, 'POST', $credentials, ['HTTP_USER_AGENT' => $appUa]));
must(DB::table($metadata)->count() === $records, 'disable does not record even with retained route middleware');
must(!array_key_exists('client_type', body(hit($list, headers: $native))[0]), 'disable restores stock API');
$tokens = PersonalAccessToken::count();
must($manager->uninstall($code) && !Schema::hasTable($metadata), 'official uninstall removes plugin table');
must(PersonalAccessToken::count() === $tokens, 'uninstall preserves all user tokens');
fwrite(STDOUT, "PASS native owner-scoped revocation, metadata cascade, disable and uninstall\n");
