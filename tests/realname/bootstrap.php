<?php

declare(strict_types=1);

namespace {
    require dirname(__DIR__, 2) . '/vendor/autoload.php';
    require dirname(__DIR__) . '/fixtures/xboard/ApiException.php';
    require dirname(__DIR__) . '/fixtures/xboard/AbstractPlugin.php';
    require dirname(__DIR__) . '/fixtures/xboard/HookManager.php';
    require dirname(__DIR__) . '/fixtures/xboard/InterceptResponseException.php';
}

namespace App\Models {
    class User extends \Illuminate\Database\Eloquent\Model
    {
        protected $table = 'v2_user';
        protected $guarded = [];
        public $timestamps = false;
        protected $casts = ['is_admin' => 'boolean', 'is_staff' => 'boolean', 'banned' => 'boolean'];
        public function getAuthIdentifier(): mixed { return $this->getKey(); }
    }

    class Plugin extends \Illuminate\Database\Eloquent\Model
    {
        protected $table = 'v2_plugins';
        protected $guarded = [];
        public $timestamps = false;
        protected $casts = ['is_enabled' => 'boolean'];
    }
    class Order extends \Illuminate\Database\Eloquent\Model
    {
        protected $table = 'v2_order';
        protected $guarded = [];
        public $timestamps = false;
    }
}

namespace App\Http\Controllers {
    class Controller extends \Illuminate\Routing\Controller {}
}

namespace App\Services\Plugin {
    final class PluginManager
    {
        public array $enabled = [];
        public function getEnabledPlugins(): array { return $this->enabled; }
    }
}

namespace {
    use Illuminate\Cache\CacheManager;
    use Illuminate\Config\Repository;
    use Illuminate\Container\Container;
    use Illuminate\Database\Capsule\Manager;
    use Illuminate\Encryption\Encrypter;
    use Illuminate\Events\Dispatcher;
    use Illuminate\Filesystem\Filesystem;
    use Illuminate\Http\Client\Factory as HttpFactory;
    use Illuminate\Http\Request;
    use Illuminate\Routing\Redirector;
    use Illuminate\Routing\ResponseFactory;
    use Illuminate\Routing\Router;
    use Illuminate\Routing\UrlGenerator;
    use Illuminate\Support\Facades\Facade;
    use Illuminate\View\Compilers\BladeCompiler;
    use Illuminate\View\Engines\CompilerEngine;
    use Illuminate\View\Engines\EngineResolver;
    use Illuminate\View\Factory;
    use Illuminate\View\FileViewFinder;
    use Symfony\Component\HttpKernel\Exception\HttpException;

    if (!extension_loaded('pdo_sqlite')) {
        throw new \RuntimeException('Run this test with PHP option -d extension=pdo_sqlite.');
    }

    $container = new Container();
    Container::setInstance($container);
    Facade::setFacadeApplication($container);
    $container->instance('app', $container);
    $container->instance(Container::class, $container);
    $container->instance(\Illuminate\Contracts\Container\Container::class, $container);
    $key = str_repeat('r', 32); // Fictional test key; never used in an installation.
    $container->instance('config', new Repository([
        'app' => ['key' => 'base64:' . base64_encode($key), 'cipher' => 'AES-256-CBC', 'timezone' => 'UTC', 'url' => 'https://panel.example.test'],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array', 'serialize' => false]], 'prefix' => 'realname-tests'],
        'database' => ['default' => 'default', 'connections' => []],
    ]));
    $container->instance('events', new Dispatcher($container));
    $database = new Manager($container);
    $database->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
    $database->setEventDispatcher($container->make('events'));
    $database->setAsGlobal();
    $database->bootEloquent();
    $container->instance('db', $database->getDatabaseManager());
    $container->instance('db.schema', $database->schema());
    $container->instance('cache', new CacheManager($container));
    $container->instance('encrypter', new Encrypter($key, 'AES-256-CBC'));
    $container->instance(HttpFactory::class, new HttpFactory($container->make('events')));
    $container->instance('settings', ['app_name' => 'NEXUS', 'app_url' => 'https://panel.example.test', 'logo' => '']);
    $container->instance(\App\Services\Plugin\PluginManager::class, new \App\Services\Plugin\PluginManager());

    $request = Request::create('https://panel.example.test/');
    $container->instance('request', $request);
    $container->alias('request', Request::class);
    $router = new Router($container->make('events'), $container);
    $container->instance('router', $router);
    $container->bind(\Illuminate\Routing\Contracts\CallableDispatcher::class, \Illuminate\Routing\CallableDispatcher::class);
    $container->bind(\Illuminate\Routing\Contracts\ControllerDispatcher::class, \Illuminate\Routing\ControllerDispatcher::class);
    $url = new UrlGenerator($router->getRoutes(), $request);
    $container->instance('url', $url);
    $redirector = new Redirector($url);
    $container->instance('redirect', $redirector);

    $output = dirname(__DIR__) . '/output/realname-views';
    if (!is_dir($output)) mkdir($output, 0777, true);
    $filesystem = new Filesystem();
    $compiler = new BladeCompiler($filesystem, $output);
    $engines = new EngineResolver();
    $engines->register('blade', fn () => new CompilerEngine($compiler, $filesystem));
    $finder = new FileViewFinder($filesystem, []);
    $finder->addNamespace('RealNameVerify', dirname(__DIR__, 2) . '/RealNameVerify/resources/views');
    $views = new Factory($engines, $finder, $container->make('events'));
    $views->setContainer($container);
    $views->share('__env', $views);
    $container->instance('view', $views);
    $container->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, new ResponseFactory($views, $redirector));

    $database->schema()->create('v2_plugins', function (\Illuminate\Database\Schema\Blueprint $table): void {
        $table->bigIncrements('id');
        $table->string('code')->unique();
        $table->boolean('is_enabled')->default(false);
        $table->text('config')->nullable();
    });
    $database->schema()->create('v2_user', function (\Illuminate\Database\Schema\Blueprint $table): void {
        $table->bigIncrements('id');
        $table->string('email')->default('fixture@example.test');
        $table->string('token')->nullable()->unique();
        $table->bigInteger('telegram_id')->nullable();
        $table->boolean('is_admin')->default(false);
        $table->boolean('is_staff')->default(false);
        $table->boolean('banned')->default(false);
    });
    $database->schema()->create('v2_order', function (\Illuminate\Database\Schema\Blueprint $table): void {
        $table->bigIncrements('id');
        $table->unsignedBigInteger('user_id');
        $table->unsignedInteger('total_amount')->default(0);
    });

    function app(?string $abstract = null, array $parameters = []): mixed
    {
        return $abstract === null ? Container::getInstance() : Container::getInstance()->make($abstract, $parameters);
    }
    function request(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? app('request') : app('request')->input($key, $default);
    }
    function config(string|array|null $key = null, mixed $default = null): mixed
    {
        if (is_array($key)) { app('config')->set($key); return null; }
        return $key === null ? app('config') : app('config')->get($key, $default);
    }
    function admin_setting(string $key, mixed $default = null): mixed { return app('settings')[$key] ?? $default; }
    function response(mixed $content = null, int $status = 200, array $headers = []): mixed
    {
        $factory = app(\Illuminate\Contracts\Routing\ResponseFactory::class);
        return $content === null ? $factory : $factory->make($content, $status, $headers);
    }
    function redirect(?string $to = null, int $status = 302, array $headers = [], ?bool $secure = null): mixed
    {
        return $to === null ? app('redirect') : app('redirect')->to($to, $status, $headers, $secure);
    }
    function view(?string $view = null, array $data = [], array $mergeData = []): mixed
    {
        return $view === null ? app('view') : app('view')->make($view, $data, $mergeData);
    }
    function url(?string $path = null, array $parameters = [], ?bool $secure = null): mixed
    {
        return $path === null ? app('url') : app('url')->to($path, $parameters, $secure);
    }
    function route(string $name, array $parameters = [], bool $absolute = true): string
    {
        return app('url')->route($name, $parameters, $absolute);
    }
    function abort(int $code, string $message = '', array $headers = []): never { throw new HttpException($code, $message, null, $headers); }
    function abort_if(bool $condition, int $code, string $message = '', array $headers = []): void
    {
        if ($condition) abort($code, $message, $headers);
    }
    function abort_unless(bool $condition, int $code, string $message = '', array $headers = []): void
    {
        if (!$condition) abort($code, $message, $headers);
    }
    function realnameMigrate(): void
    {
        static $done = false;
        if ($done) return;
        $files = glob(dirname(__DIR__, 2) . '/RealNameVerify/database/migrations/*.php') ?: [];
        sort($files, SORT_STRING);
        foreach ($files as $file) {
            $migration = require $file;
            if (is_object($migration) && method_exists($migration, 'up')) $migration->up();
        }
        $done = true;
    }
    function fixtureEnableRealname(?\App\Services\Plugin\AbstractPlugin $plugin): void
    {
        \App\Models\Plugin::updateOrCreate(['code' => 'real_name_verify'], [
            'is_enabled' => $plugin !== null,
            'config' => $plugin === null ? '{}' : json_encode($plugin->getConfig(), JSON_THROW_ON_ERROR),
        ]);
        // Deliberately retain the manager's loaded object: Runtime must not depend on this cache.
        app(\App\Services\Plugin\PluginManager::class)->enabled = $plugin ? ['real_name_verify' => $plugin] : [];
    }
    function realnameRequest(string $path, string $method = 'GET', array $data = [], ?\App\Models\User $user = null, array $headers = [], ?string $body = null): Request
    {
        $request = Request::create('https://panel.example.test' . $path, $method, $data, [], [], [], $body);
        $request->headers->add(array_replace(['Accept' => 'application/json'], $headers));
        $request->setUserResolver(fn () => $user);
        app()->instance('request', $request);
        app('url')->setRequest($request);
        return $request;
    }
}
