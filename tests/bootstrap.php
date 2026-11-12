<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/fixtures/xboard/AbstractPlugin.php';
require __DIR__ . '/fixtures/xboard/HookManager.php';
require __DIR__ . '/fixtures/xboard/InterceptResponseException.php';
require __DIR__ . '/support/UserService.php';
require __DIR__ . '/support/ServerService.php';

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;

$container = new Container();
Container::setInstance($container);
$container->instance('app', $container);
Facade::setFacadeApplication($container);
$container->instance('protocols.flags', ['clash', 'meta', 'verge', 'flclash', 'sing-box', 'hiddify', 'surge', 'stash', 'shadowrocket', 'loon', 'v2rayn']);
$fixtureLogo = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 32 32"><rect width="32" height="32" rx="7" fill="#355cc2"/><path d="M10 23V9l12 14V9" fill="none" stroke="white" stroke-width="2.5" stroke-linejoin="round"/></svg>');
$container->instance('settings', ['app_name' => 'NEXUS', 'app_url' => 'https://example.com', 'logo' => $fixtureLogo]);
$container->instance('test.config', ['app' => ['timezone' => 'Asia/Shanghai']]);

$cachePath = __DIR__ . '/output/views';
if (!is_dir($cachePath)) mkdir($cachePath, 0777, true);
$filesystem = new Filesystem();
$compiler = new BladeCompiler($filesystem, $cachePath);
$engines = new EngineResolver();
$engines->register('blade', fn () => new CompilerEngine($compiler, $filesystem));
$finder = new FileViewFinder($filesystem, []);
$finder->addNamespace('SubscriptionPage', __DIR__ . '/../SubscriptionPage/resources/views');
$finder->addNamespace('RenewalBilling', __DIR__ . '/../RenewalBilling/resources/views');
$factory = new Factory($engines, $finder, new Dispatcher($container));
$factory->setContainer($container);
$factory->share('__env', $factory);
$container->instance('view', $factory);

function app(?string $key = null): mixed
{
    return $key === null ? Container::getInstance() : Container::getInstance()->make($key);
}

function request(): Request { return app('request'); }
function response(string $content = '', int $status = 200, array $headers = []): Response { return new Response($content, $status, $headers); }
function view(string $name, array $data = [], array $mergeData = []): \Illuminate\Contracts\View\View { return app('view')->make($name, $data, $mergeData); }
function admin_setting(string $key, mixed $default = null): mixed { return app('settings')[$key] ?? $default; }
function config(string $key, mixed $default = null): mixed { return data_get(app('test.config'), $key, $default); }

final class FixtureUser
{
    public object $plan;
    public ?int $resetDays = 12;
    public array $attributes;
    public bool $serverLookupFails = false;
    public array $servers = [
        ['type' => 'vless', 'name' => '香港 01', 'tags' => ['HK']],
        ['type' => 'trojan', 'name' => '日本 01', 'tags' => ['JP']],
        ['type' => 'hysteria', 'name' => '香港 02', 'protocol_settings' => ['version' => 2]],
    ];

    public function __construct(array $overrides = [], string $planName = '星际漫游 · 标准套餐')
    {
        $this->attributes = array_replace([
            'u' => (int) (5.2 * 1073741824), 'd' => (int) (62.8 * 1073741824),
            'transfer_enable' => 300 * 1073741824, 'expired_at' => time() + 26 * 86400,
            'plan_id' => 1, 'banned' => false, 'speed_limit' => 500, 'device_limit' => 5,
        ], $overrides);
        $this->plan = (object) ['name' => $planName];
    }

    public function only(array $keys): array { return array_intersect_key($this->attributes, array_flip($keys)); }
}

function browserRequest(string $url = 'https://sub.example.com/s/demo-token', array $headers = []): Request
{
    $request = Request::create($url);
    $request->headers->add(array_replace([
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'User-Agent' => 'Mozilla/5.0 Chrome/130.0.0.0 Safari/537.36',
        'Sec-Fetch-Dest' => 'document', 'Sec-Fetch-Mode' => 'navigate',
    ], $headers));
    return $request;
}

function subscriptionResponse(Request $request, ?FixtureUser $user = null, array $settings = []): ?\Symfony\Component\HttpFoundation\Response
{
    app()->instance('request', $request);
    $request->setUserResolver(fn () => $user);
    \App\Services\Plugin\HookManager::reset();
    $plugin = new \Plugin\SubscriptionPage\Plugin('subscription_page');
    $defaults = array_map(fn ($value) => $value['default'], json_decode(file_get_contents(__DIR__ . '/../SubscriptionPage/config.json'), true)['config']);
    $plugin->setConfig(array_replace($defaults, $settings));
    $plugin->boot();
    try {
        \App\Services\Plugin\HookManager::call('client.subscribe.before');
    } catch (\App\Services\Plugin\InterceptResponseException $exception) {
        return $exception->getResponse();
    }
    return null;
}
