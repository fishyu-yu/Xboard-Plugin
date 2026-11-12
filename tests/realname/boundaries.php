<?php

declare(strict_types=1);

namespace App\Services {
    final class TelegramService
    {
        public array $messages = [];
        public array $declines = [];
        public bool $fail = false;
        public function declineChatJoinRequest(int $chatId, int $userId): void
        {
            if ($this->fail) throw new \RuntimeException('Fictional Telegram outage');
            $this->declines[] = [$chatId, $userId];
        }
        public function sendMessage(int $chatId, string $text): void
        {
            if ($this->fail) throw new \RuntimeException('Fictional Telegram outage');
            $this->messages[] = [$chatId, $text];
        }
    }
}
namespace {
    require __DIR__ . '/bootstrap.php';
    use App\Models\User;
    use App\Services\Plugin\PluginManager;
    use App\Services\TelegramService;
    use Illuminate\Cache\RateLimiter;
    use Illuminate\Routing\Middleware\ThrottleRequests;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Http;
    use Plugin\RealNameVerify\Plugin;
    use Plugin\RealNameVerify\Support\Runtime;
    use Plugin\RealNameVerify\Support\TelegramGate;
    use Plugin\RealNameVerify\Support\Verification;

    (require dirname(__DIR__, 2) . '/RealNameVerify/database/migrations/2026_11_13_000001_create_real_name_verifications.php')->up();
    $settings = ['api_key' => 'fictional', 'webhook_secret' => 'fictional', 'workflow_id' => '11111111-2222-3333-4444-555555555555', 'panel_url' => 'https://panel.example.test'];
    $plugin = new Plugin(Runtime::CODE); $plugin->setConfig($settings);
    fixtureEnableRealname($plugin);
    app()->instance(TelegramService::class, new TelegramService());
    $checks = 0;
    function boundaryCheck(bool $value, string $message): void {
        global $checks;
        if (!$value) throw new \RuntimeException($message);
        $checks++; echo 'PASS: ' . $message . PHP_EOL;
    }
    $user = User::create(['id' => 1, 'token' => 'fictional-subscription-token', 'telegram_id' => 123]);
    $approved = User::create(['id' => 2, 'token' => 'approved-subscription-token', 'telegram_id' => 456]);
    DB::table(Verification::TABLE)->insert(['user_id' => 2, 'session_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'vendor_data' => str_repeat('a', 64), 'workflow_id' => $settings['workflow_id'], 'status' => 'Approved',
        'verified_at' => time(), 'last_checked_at' => time(), 'created_at' => time(), 'updated_at' => time()]);
    function telegramMessage(string $command, int $chatId = 123, array $args = []): object {
        return (object) ['message_type' => 'message', 'command' => $command, 'is_private' => true, 'chat_id' => $chatId, 'args' => $args];
    }
    foreach (['/account', '/checkin', '/traffic', '/getlatesturl'] as $command) {
        boundaryCheck(TelegramGate::handle(false, [telegramMessage($command)]), 'unverified bound account is intercepted before ' . $command);
        boundaryCheck(!TelegramGate::handle(false, [telegramMessage($command, 456)]), 'verified bound account keeps ' . $command);
    }
    boundaryCheck(TelegramGate::handle(false, [telegramMessage('/bind', args: ['https://panel.example.test/s/fictional-subscription-token'])]), 'ordinary /bind does not associate an unverified account');
    $oversized = 'https://panel.example.test/' . str_repeat('汉', 1400) . '/fictional-subscription-token';
    boundaryCheck(strlen($oversized) > 4096 && mb_strlen($oversized) < 4096, 'UTF-8 bypass fixture fits Telegram character limit but exceeds byte limit');
    boundaryCheck(TelegramGate::handle(false, [telegramMessage('/bind', args: [$oversized])]), 'oversized /bind never falls through to a permissive downstream parser');
    boundaryCheck(TelegramGate::handle(false, [telegramMessage('/bind', args: [['token' => 'nested']])]), 'malformed /bind is handled instead of passed to core');
    boundaryCheck(!TelegramGate::handle(false, [telegramMessage('/bind', args: ['https://panel.example.test/s/approved-subscription-token'])]), 'verified subscription can bind normally');
    boundaryCheck(!TelegramGate::handle(false, [telegramMessage('/unbind')]) && !TelegramGate::handle(false, [telegramMessage('/help')]), 'help and account-unbinding safety exits remain usable');
    app(TelegramService::class)->fail = true;
    boundaryCheck(TelegramGate::handle(false, [telegramMessage('/checkin')]), 'Telegram send failure cannot release an unverified reward command');
    app(TelegramService::class)->fail = false;
    fixtureEnableRealname(null);
    boundaryCheck(!TelegramGate::handle(false, [telegramMessage('/checkin')]), 'disabled plugin does not retain a stale Telegram gate');
    fixtureEnableRealname($plugin);

    Http::preventStrayRequests(); Http::fake();
    $router = app('router'); $router->middlewareGroup('api', []);
    $router->aliasMiddleware('user', PassUserMiddleware::class);
    $router->aliasMiddleware('throttle', ThrottleRequests::class);
    app()->instance(RateLimiter::class, new RateLimiter(app('cache')->store()));
    $router->middleware('api')->group(dirname(__DIR__, 2) . '/RealNameVerify/routes/api.php');
    $router->getRoutes()->refreshNameLookups(); $plugin->boot();
    for ($index = 0; $index < 6; $index++) {
        $response = $router->dispatch(realnameRequest(Runtime::API . '/status', user: $user));
        boundaryCheck($response->getStatusCode() === 200, 'actual Laravel status throttle permits read ' . ($index + 1));
    }
    $response = $router->dispatch(realnameRequest(Runtime::API . '/session', 'POST', ['consent' => false], $user));
    boundaryCheck($response->getStatusCode() === 422, 'six status reads do not consume the first session mutation allowance');
    $response = $router->dispatch(realnameRequest(Runtime::API . '/refresh', 'POST', [], $user));
    boundaryCheck($response->getStatusCode() === 200, 'status and session counters do not consume the independent refresh allowance');
    for ($index = 0; $index < 5; $index++) {
        $router->dispatch(realnameRequest(Runtime::API . '/session', 'POST', ['consent' => false], $user));
    }
    try {
        $router->dispatch(realnameRequest(Runtime::API . '/session', 'POST', ['consent' => false], $user));
        throw new \RuntimeException('Session mutation limiter was bypassed');
    } catch (\Illuminate\Http\Exceptions\ThrottleRequestsException $error) {
        boundaryCheck($error->getStatusCode() === 429, 'seventh session request is still rate limited');
    }
    boundaryCheck($router->dispatch(realnameRequest(Runtime::API . '/status', user: $user))->getStatusCode() === 200, 'exhausted mutation limiter does not block local status reads');
    boundaryCheck(Http::recorded()->isEmpty(), 'boundary rejections and local reads perform no Didit requests');
    // Simulate a worker retaining a loaded W1 instance while the admin edits the primary DB.
    $changed = $settings;
    $changed['workflow_id'] = '22222222-2222-3333-4444-555555555555';
    \App\Models\Plugin::where('code', Runtime::CODE)->update(['config' => json_encode($changed)]);
    boundaryCheck(Runtime::settings()->workflowId() === $changed['workflow_id'], 'long-lived callbacks read current DB configuration instead of a loaded plugin snapshot');
    boundaryCheck(!Runtime::verification()->isVerified($approved), 'workflow change immediately invalidates an old-workflow approval in the same process');
    \App\Models\Plugin::where('code', Runtime::CODE)->update(['is_enabled' => false]);
    boundaryCheck(Runtime::settings() === null && isset(app(PluginManager::class)->enabled[Runtime::CODE]), 'DB disable takes effect even while PluginManager retains a cached enabled instance');
    \App\Models\Plugin::where('code', Runtime::CODE)->update(['is_enabled' => true, 'config' => '{broken']);
    try { Runtime::settings(); throw new \RuntimeException('Corrupt settings bypassed gating'); }
    catch (\Plugin\RealNameVerify\Support\VerificationException $error) {
        boundaryCheck($error->httpStatus === 503, 'corrupt enabled settings cannot masquerade as a disabled plugin');
    }
    fixtureEnableRealname($plugin);

    $originalSettings = app('settings');
    app()->instance('settings', $originalSettings + ['telegram_bot_token' => 'fictional-bot-token']);
    function joinRequest(int $telegramId, string $access = ''): \Illuminate\Http\Request {
        $body = json_encode(['chat_join_request' => ['chat' => ['id' => -1001234567890], 'from' => ['id' => $telegramId]]]);
        $request = realnameRequest('/api/v1/guest/telegram/webhook?access_token=' . ($access ?: md5('fictional-bot-token')), 'POST', [], null, ['Content-Type' => 'application/json'], $body);
        $action = 'App\\Http\\Controllers\\V1\\Guest\\TelegramController@webhook';
        $route = new \Illuminate\Routing\Route('POST', 'api/v1/guest/telegram/webhook', ['uses' => $action, 'controller' => $action]);
        $request->setRouteResolver(fn () => $route);
        return $request;
    }
    $joinGate = new \Plugin\RealNameVerify\Middleware\TelegramJoinGate();
    $coreJoins = 0;
    $core = function () use (&$coreJoins) { $coreJoins++; return response()->json(['core' => true]); };
    $result = $joinGate->handle(joinRequest(123), $core);
    boundaryCheck($result->getStatusCode() === 200 && $coreJoins === 0 && app(TelegramService::class)->declines === [[-1001234567890, 123]], 'unverified Telegram join is declined before the core can approve it');
    $joinGate->handle(joinRequest(456), $core);
    boundaryCheck($coreJoins === 1, 'verified join still reaches core paid-plan validation');
    app(TelegramService::class)->fail = true;
    $joinGate->handle(joinRequest(123), $core);
    boundaryCheck($coreJoins === 1, 'failed decline delivery never falls through to an approval');
    app(TelegramService::class)->fail = false;
    $declines = count(app(TelegramService::class)->declines);
    $joinGate->handle(joinRequest(123, 'wrong-secret'), $core);
    boundaryCheck($coreJoins === 2 && count(app(TelegramService::class)->declines) === $declines, 'invalid webhook credentials are left to core rejection without Telegram actions');
    fixtureEnableRealname(null);
    $joinGate->handle(joinRequest(123), $core);
    boundaryCheck($coreJoins === 3, 'join middleware becomes inert after DB disable');
    fixtureEnableRealname($plugin);
    app()->instance('settings', $originalSettings);

    // A valid relative billing signature authorizes lookup, but is not a KYC exemption.
    foreach (['renewal_billing_invoices', 'renewal_billing_receipts'] as $tableName) {
        DB::getSchemaBuilder()->create($tableName, function (\Illuminate\Database\Schema\Blueprint $table) { $table->increments('id'); $table->unsignedBigInteger('user_id'); });
        DB::table($tableName)->insert([['id' => 1, 'user_id' => 1], ['id' => 2, 'user_id' => 2]]);
    }
    $router->get('billing/invoices/{invoice}', fn () => response('core'))->name('renewal_billing.invoice');
    $router->post('billing/invoices/{invoice}', fn () => response('core'))->name('renewal_billing.checkout');
    $router->get('billing/receipts/{receipt}', fn () => response('core'))->name('renewal_billing.receipt');
    $router->getRoutes()->refreshNameLookups();
    app('url')->setKeyResolver(fn () => config('app.key'));
    $billingGate = new \Plugin\RealNameVerify\Middleware\BillingVerification();
    function billingRequest(string $name, int $id, string $accept = 'application/json', bool $signed = true): \Illuminate\Http\Request {
        $parameter = $name === 'renewal_billing.receipt' ? 'receipt' : 'invoice';
        $url = $signed ? app('url')->signedRoute($name, [$parameter => $id], null, false) : '/billing/invoices/' . $id;
        $request = realnameRequest($url, $name === 'renewal_billing.checkout' ? 'POST' : 'GET', [], null, ['Accept' => $accept]);
        $route = app('router')->getRoutes()->getByName($name);
        $route->bind($request); $request->setRouteResolver(fn () => $route);
        return $request;
    }
    $billingCore = 0;
    $billingNext = function ($request) use (&$billingCore) {
        if (!app('url')->hasValidRelativeSignature($request)) return response('invalid signature', 403);
        $billingCore++; return response('core billing');
    };
    foreach (['renewal_billing.invoice', 'renewal_billing.checkout', 'renewal_billing.receipt'] as $name) {
        $result = $billingGate->handle(billingRequest($name, 1), $billingNext);
        boundaryCheck($result->getStatusCode() === 423 && $billingCore === 0, 'unverified signed owner is blocked before ' . $name);
        $result = $billingGate->handle(billingRequest($name, 2), $billingNext);
        boundaryCheck($result->getStatusCode() === 200, 'verified signed owner retains ' . $name);
        $billingCore = 0;
    }
    $result = $billingGate->handle(billingRequest('renewal_billing.invoice', 1, 'text/html'), $billingNext);
    boundaryCheck($result->getStatusCode() === 302 && str_ends_with($result->headers->get('Location'), Runtime::PAGE), 'unverified HTML invoice redirects only to the local certification page');
    $unsigned = billingRequest('renewal_billing.invoice', 1, signed: false);
    DB::enableQueryLog(); DB::flushQueryLog();
    $result = $billingGate->handle($unsigned, $billingNext);
    $lookups = DB::getQueryLog(); DB::disableQueryLog();
    boundaryCheck($result->getStatusCode() === 403 && $lookups === [], 'unsigned invoice requests never look up owner or KYC state before signature rejection');
    echo PHP_EOL . $checks . ' boundary/throttle checks passed.' . PHP_EOL;
}
namespace {
    class PassUserMiddleware {
        public function handle(\Illuminate\Http\Request $request, \Closure $next) { return $next($request); }
    }
}
