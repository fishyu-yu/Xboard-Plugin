<?php

declare(strict_types=1);

namespace { require dirname(__DIR__, 2) . '/vendor/autoload.php'; }
namespace App\Console\Commands {
    // The real command's signature/void handle shape, without starting Workerman in a test.
    class NodeWebSocketServer extends \Illuminate\Console\Command
    {
        protected $signature = 'ws-server {action=start} {--d} {--host=0.0.0.0} {--port=8076}';
        public int $called = 0;
        public function handle(): void { $this->called++; }
    }
}
namespace {
require __DIR__ . '/bootstrap.php';

use App\Models\User;
use App\Services\Plugin\PluginManager;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Plugin\RealNameVerify\Commands\ResetVerification;
use Plugin\RealNameVerify\Commands\SyncVerifications;
use Plugin\RealNameVerify\Plugin;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\Verification;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

(require dirname(__DIR__, 2) . '/RealNameVerify/database/migrations/2026_11_13_000001_create_real_name_verifications.php')->up();
$checks = 0;
function commandCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
    echo 'PASS: ' . $message . PHP_EOL;
}
function exerciseCommand(Command $command, array $arguments = [], array $answers = []): array
{
    // Use the command's real parsed definition and IO, without a full Foundation application.
    $input = new ArrayInput($arguments, $command->getDefinition());
    $input->setInteractive($answers !== []);
    $buffer = new BufferedOutput();
    $output = new OutputStyle($input, $buffer);
    if ($answers !== []) $output->setInputs($answers);
    $command->setLaravel(app());
    $command->setInput($input);
    $command->setOutput($output);
    return [$command->handle(), $buffer->fetch()];
}
$settings = [
    'api_key' => 'fixture-api-key', 'webhook_secret' => 'fixture-webhook-secret',
    'workflow_id' => '11111111-2222-3333-4444-555555555555', 'panel_url' => 'https://panel.example.test',
];
$plugin = new Plugin(Runtime::CODE);
$plugin->setConfig($settings);
fixtureEnableRealname($plugin);
Http::preventStrayRequests();
Http::fake();

foreach (['0', '101', '-1', '1.5', 'abc'] as $limit) {
    [$exit, $message] = exerciseCommand(new SyncVerifications(), ['--limit' => $limit]);
    commandCheck($exit === Command::INVALID && str_contains($message, '1–100'), 'sync rejects invalid batch limit ' . $limit);
}
[$exit, $message] = exerciseCommand(new SyncVerifications());
commandCheck($exit === 0 && str_contains($message, '处理 0'), 'sync command reports a successful empty batch');
$plugin->setConfig([]);
fixtureEnableRealname($plugin);
[$exit, $message] = exerciseCommand(new SyncVerifications());
commandCheck($exit === 1 && str_contains($message, '尚未配置') && !str_contains($message, 'fixture-api-key'), 'sync reports missing credentials without exposing secrets');
$plugin->setConfig($settings);
fixtureEnableRealname($plugin);

$user = User::create(['id' => 1]);
DB::table(Verification::TABLE)->insert([
    'user_id' => 1, 'session_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
    'vendor_data' => str_repeat('a', 64), 'workflow_id' => $settings['workflow_id'], 'status' => 'Approved',
    'verified_at' => time() - 30, 'last_checked_at' => time() - 20,
    'attempts' => 2, 'attempts_day' => gmdate('Y-m-d'), 'created_at' => time(), 'updated_at' => time(),
]);
[$exit] = exerciseCommand(new ResetVerification(), ['user_id' => '0', '--force' => true]);
commandCheck($exit === Command::INVALID, 'reset validates the numeric user ID');
[$exit, $message] = exerciseCommand(new ResetVerification(), ['user_id' => '999', '--force' => true]);
commandCheck($exit === 1 && str_contains($message, '用户不存在'), 'reset does not invent an absent account');
[$exit, $message] = exerciseCommand(new ResetVerification(), ['user_id' => '1']);
commandCheck($exit === 0 && DB::table(Verification::TABLE)->where('user_id', 1)->value('status') === 'Approved', 'noninteractive reset without force preserves the confirmation default');
[$exit, $message] = exerciseCommand(new ResetVerification(), ['user_id' => '1', '--force' => true]);
$row = DB::table(Verification::TABLE)->where('user_id', 1)->first();
commandCheck($exit === 0 && $row->session_id === null && $row->verified_at === null, 'explicit forced reset revokes approval and old session association');
commandCheck((int) $row->attempts === 2 && $row->vendor_data === str_repeat('a', 64), 'reset retains daily limits and stable anonymous vendor identity');
commandCheck(str_contains($message, 'Didit 端原有资料未删除'), 'reset output accurately describes data-retention scope');
fixtureEnableRealname(null);
[$exit] = exerciseCommand(new SyncVerifications());
commandCheck($exit === 0, 'disabled plugin leaves a stale scheduled command harmless');
[$exit] = exerciseCommand(new ResetVerification(), ['user_id' => 1, '--force' => true]);
commandCheck($exit === 1, 'disabled plugin cannot reset retained data');
commandCheck(Http::recorded()->isEmpty(), 'command validation and reset never contact Didit');

// The real Schedule records the plugin's command, expression and mutex policy.
app()->alias('cache', \Illuminate\Contracts\Cache\Factory::class);
if (!function_exists('php_binary')) { function php_binary(): string { return PHP_BINARY; } }
if (!function_exists('artisan_binary')) { function artisan_binary(): string { return 'artisan'; } }
$schedule = new Schedule('UTC');
$plugin->schedule($schedule);
$events = $schedule->events();
commandCheck(count($events) === 1 && str_contains($events[0]->command, 'realname:sync') && str_contains($events[0]->command, '--limit'), 'scheduler invokes the registered command with an explicit batch limit');
commandCheck($events[0]->expression === '* * * * *' && $events[0]->withoutOverlapping === true && $events[0]->runInBackground === true, 'minute schedule prevents overlap and runs the bounded batch in background');
// Exercise the real Container::call method binding, not a direct helper-only approximation.
fixtureEnableRealname($plugin);
$provider = new \Plugin\RealNameVerify\Providers\PluginServiceProvider(app());
$provider->register();
$provider->register();
function exerciseWs(string $action): array
{
    $command = new \App\Console\Commands\NodeWebSocketServer();
    $input = new ArrayInput(['action' => $action], $command->getDefinition());
    $buffer = new BufferedOutput();
    $command->setLaravel(app()); $command->setInput($input);
    $command->setOutput(new OutputStyle($input, $buffer));
    return [app()->call([$command, 'handle']), $command->called, $buffer->fetch()];
}
foreach (['start', 'restart', 'reload', 'unknown'] as $action) {
    [$exit, $called, $message] = exerciseWs($action);
    commandCheck($exit === 1 && $called === 0 && str_contains($message, 'HTTP'), 'enabled v1 blocks unsafe ws-server action ' . $action);
}
foreach (['stop', 'status'] as $action) {
    [$exit, $called] = exerciseWs($action);
    commandCheck($exit === 0 && $called === 1, 'operator can still run ws-server ' . $action);
}
fixtureEnableRealname(null);
[$exit, $called] = exerciseWs('start');
commandCheck($exit === 0 && $called === 1, 'retained method binding becomes inert on DB disable');
\App\Models\Plugin::where('code', Runtime::CODE)->update(['is_enabled' => true, 'config' => '{broken']);
[$exit, $called] = exerciseWs('start');
commandCheck($exit === 1 && $called === 0, 'configuration failure cannot authorize an unguarded WebSocket startup');
[$exit, $called] = exerciseWs('stop');
commandCheck($exit === 0 && $called === 1, 'operator stop remains available even with damaged configuration');
fixtureEnableRealname($plugin);
echo PHP_EOL . $checks . ' command/scheduler checks passed.' . PHP_EOL;
}
