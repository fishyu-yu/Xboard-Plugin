<?php

declare(strict_types=1);

namespace App\Services\Plugin {
    abstract class AbstractPlugin
    {
        private array $config = [];
        public array $filters = [];

        public function __construct(string $code) {}
        public function setConfig(array $config): void { $this->config = $config; }
        protected function getConfig(string $key, mixed $default = null): mixed { return $this->config[$key] ?? $default; }
        protected function filter(string $hook, callable $callback, int $priority = 20): void
        {
            $this->filters[$hook] = $priority;
        }
    }
}

namespace App\Services {
    final class TelegramService
    {
        public array $messages = [];
        public function sendMessage(int $chatId, string $text): void { $this->messages[] = [$chatId, $text]; }
    }
}

namespace App\Models {
    final class User
    {
        public static array $records = [];
        public function __construct(
            public int $id,
            public int $telegram_id,
            public ?int $plan_id,
            public int $transfer_enable,
            public int $u = 0,
            public int $d = 0,
            public bool $banned = false,
            public ?int $expired_at = null,
            public string $email = 'user@example.com',
            public int $balance = 0,
            public ?object $plan = null,
        ) {}

        public static function where(string $key, mixed $value): UserQuery { return new UserQuery($key, $value); }
        public static function whereKey(int $id): UserQuery { return new UserQuery('id', $id); }
        public function save(): bool { self::$records[$this->id] = $this; return true; }
    }

    final class UserQuery
    {
        public function __construct(private string $key, private mixed $value) {}
        public function limit(int $limit): self { return $this; }
        public function lockForUpdate(): self { return $this; }
        public function first(): ?User { return $this->get()->first(); }
        public function get(): UserCollection
        {
            return new UserCollection(array_values(array_filter(User::$records,
                fn (User $user) => (string) $user->{$this->key} === (string) $this->value)));
        }
    }

    final class UserCollection
    {
        public function __construct(private array $users) {}
        public function count(): int { return count($this->users); }
        public function isEmpty(): bool { return $this->users === []; }
        public function first(): ?User { return $this->users[0] ?? null; }
    }
}

namespace Illuminate\Support\Facades {
    final class DB
    {
        public static array $logs = [];
        public static function transaction(callable $callback, int $attempts = 1): mixed { return $callback(); }
        public static function table(string $table): CheckinQuery { return new CheckinQuery(); }
    }

    final class CheckinQuery
    {
        private array $conditions = [];
        public function where(string $key, mixed $value): self { $this->conditions[$key] = $value; return $this; }
        public function exists(): bool
        {
            foreach (DB::$logs as $log) {
                if (array_diff_assoc($this->conditions, $log) === []) return true;
            }
            return false;
        }
        public function insert(array $log): bool { DB::$logs[] = $log; return true; }
    }

    final class Log
    {
        public static function error(string $message, array $context): void { throw new \RuntimeException($message); }
    }
}

namespace {
    require __DIR__ . '/../vendor/autoload.php';
    require __DIR__ . '/../TelegramCheckin/Support/Reward.php';
    require __DIR__ . '/../TelegramCheckin/Plugin.php';

    use App\Models\User;
    use App\Services\TelegramService;
    use Illuminate\Support\Facades\DB;
    use Plugin\TelegramCheckin\Plugin;
    use Plugin\TelegramCheckin\Support\Reward;

    function config(string $key, mixed $default = null): mixed { return $key === 'app.timezone' ? 'Asia/Shanghai' : $default; }
    function app(?string $name = null): mixed
    {
        static $telegram;
        return $telegram ??= new TelegramService();
    }
    function checkinAssert(bool $condition, string $message): void
    {
        if (!$condition) throw new \RuntimeException($message);
        echo "PASS: {$message}\n";
    }
    function message(string $command, int $chatId = 123, bool $private = true): object
    {
        return (object) ['message_type' => 'message', 'command' => $command, 'chat_id' => $chatId, 'is_private' => $private];
    }

    checkinAssert(Reward::bytes(100) === 104857600 && Reward::bytes('100.0') === 104857600, 'Reward converts whole MiB to bytes');
    foreach ([0, -1, 10241, '1.5', 'abc'] as $invalid) {
        try {
            Reward::bytes($invalid);
            throw new \RuntimeException('Invalid reward was accepted');
        } catch (\InvalidArgumentException) {}
    }
    checkinAssert(true, 'Reward rejects out of range and fractional values');

    $plugin = new Plugin('telegram_checkin');
    $plugin->setConfig(['reward_mb' => 100]);
    $plugin->boot();
    checkinAssert($plugin->filters === ['telegram.message.handle' => 5, 'telegram.bot.commands' => 20], 'Plugin runs before official command handler');
    $menu = $plugin->addBotCommands([['command' => '/start', 'description' => '开始使用']]);
    checkinAssert($menu[0]['command'] === 'start' && $menu[2]['command'] === 'checkin', 'Bot menu normalizes official commands and adds check-in');
    checkinAssert($plugin->handleMessage(false, [message('/traffic')]) === false, 'Official command passes through');
    checkinAssert($plugin->handleMessage(true, [message('/checkin')]) === true, 'Already handled command is not processed again');

    User::$records[1] = new User(1, 123, 1, 1073741824, plan: (object) ['name' => '标准套餐']);
    checkinAssert($plugin->handleMessage(false, [message('/checkin')]) === true, 'Check-in command is handled');
    checkinAssert(count(DB::$logs) === 1 && User::$records[1]->transfer_enable === 1178599424, 'First check-in records and grants exactly 100 MiB');
    checkinAssert(DB::$logs[0]['checkin_date'] === \Carbon\CarbonImmutable::now('Asia/Shanghai')->toDateString(), 'Check-in day uses panel timezone');
    $plugin->handleMessage(false, [message('/checkin')]);
    checkinAssert(count(DB::$logs) === 1 && User::$records[1]->transfer_enable === 1178599424, 'Repeated check-in grants no extra traffic');
    checkinAssert(str_contains(app()->messages[array_key_last(app()->messages)][1], '已经签到'), 'Repeated check-in explains the limit');

    $plugin->handleMessage(false, [message('/account')]);
    checkinAssert(str_contains(app()->messages[array_key_last(app()->messages)][1], '今日签到：已完成'), 'Account status reflects check-in');
    $plugin->handleMessage(false, [message('/checkin', 456)]);
    checkinAssert(count(DB::$logs) === 1 && str_contains(app()->messages[array_key_last(app()->messages)][1], '请先发送 /bind'), 'Unbound user gets no reward');

    User::$records[2] = new User(2, 789, null, 0);
    $plugin->handleMessage(false, [message('/checkin', 789)]);
    checkinAssert(count(DB::$logs) === 1 && str_contains(app()->messages[array_key_last(app()->messages)][1], '无法签到'), 'Inactive user gets no reward');
    $plugin->handleMessage(false, [message('/checkin', 123, false)]);
    checkinAssert(count(DB::$logs) === 1 && str_contains(app()->messages[array_key_last(app()->messages)][1], '私聊'), 'Group chat cannot claim reward');

    User::$records[3] = new User(3, 123, 1, 1073741824);
    $plugin->handleMessage(false, [message('/checkin')]);
    checkinAssert(count(DB::$logs) === 1 && str_contains(app()->messages[array_key_last(app()->messages)][1], '多个面板账号'), 'Ambiguous Telegram binding cannot claim reward');
}
