<?php

declare(strict_types=1);

use App\Exceptions\ApiException;
use App\Http\Middleware\InitializePlugins;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\User as UserMiddleware;
use App\Http\Routes\V1\PassportRoute;
use App\Http\Routes\V1\UserRoute;
use App\Http\Routes\V2\PassportRoute as PassportRouteV2;
use App\Models\User;
use App\Services\Plugin\PluginManager;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Http\Kernel as KernelContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

// Run with unpatched official Xboard source, locked Composer dependencies and pdo_sqlite.
$source = isset($argv[1]) ? realpath($argv[1]) : false;
$autoload = isset($argv[2]) ? realpath($argv[2]) : false;
$archive = isset($argv[3]) ? realpath($argv[3]) : false;
if ($argc !== 4 || $source === false || !is_file("$source/app/Services/AuthService.php")
    || $autoload === false || !is_file($autoload) || $archive === false || !is_file($archive)
    || !extension_loaded('pdo_sqlite') || !extension_loaded('zip')) {
    fwrite(STDERR, "Usage: php {$argv[0]} <unpatched-Xboard> <vendor/autoload.php> <plugin.zip> (pdo_sqlite and zip required)\n");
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
        'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true, 'prefix' => $sqlitePrefix ?? 'test_',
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
