<?php

declare(strict_types=1);

namespace Plugin\TelegramCheckin;

use App\Models\User;
use App\Services\Plugin\AbstractPlugin;
use App\Services\TelegramService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Plugin\TelegramCheckin\Support\Reward;
use Throwable;

final class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        // Core Telegram handles /bind, /traffic, /getlatesturl and /unbind at priority 10.
        $this->filter('telegram.message.handle', [$this, 'handleMessage'], 5);
        $this->filter('telegram.bot.commands', [$this, 'addBotCommands'], 20);
    }

    public function handleMessage(bool $handled, array $data): bool
    {
        if ($handled || !isset($data[0]) || !is_object($data[0])) {
            return $handled;
        }

        $message = $data[0];
        if (($message->message_type ?? '') !== 'message') {
            return false;
        }

        $command = $message->command ?? '';
        if (!in_array($command, ['/account', '/checkin', '/help'], true)) {
            return false;
        }

        try {
            if (!($message->is_private ?? false)) {
                $this->reply($message, '请在私聊中使用此命令。');
                return true;
            }

            if ($command === '/help') {
                $this->reply($message, "可用命令：\n/bind 订阅链接 - 绑定账号\n/account - 查询账户信息\n/traffic - 查询流量\n/checkin - 每日签到领流量\n/getlatesturl - 获取订阅链接\n/unbind - 解绑账号");
                return true;
            }

            $user = $this->boundUser($message);
            if ($user === null) {
                return true;
            }

            if ($command === '/account') {
                $this->showAccount($message, $user);
            } else {
                $this->checkin($message, $user);
            }
        } catch (Throwable $error) {
            Log::error('Telegram 签到命令处理失败', [
                'command' => $command,
                'chat_id' => $message->chat_id ?? null,
                'exception' => $error,
            ]);
            $this->reply($message, '操作失败，请稍后重试或联系管理员。');
        }

        return true;
    }

    public function addBotCommands(array $commands): array
    {
        // Core Telegram stores dispatch keys with '/', while Bot API menu entries omit it.
        foreach ($commands as &$entry) {
            if (isset($entry['command']) && is_string($entry['command'])) {
                $entry['command'] = ltrim($entry['command'], '/');
            }
        }
        unset($entry);

        foreach ([
            'account' => '查询账户信息',
            'checkin' => '每日签到领流量',
            'help' => '查看命令帮助',
        ] as $command => $description) {
            $commands[] = compact('command', 'description');
        }

        return $commands;
    }

    private function boundUser(object $message): ?User
    {
        $users = User::where('telegram_id', $message->chat_id)->limit(2)->get();
        if ($users->count() !== 1) {
            $this->reply($message, $users->isEmpty()
                ? '请先发送 /bind 订阅链接 绑定账号。'
                : '此 Telegram 账号关联了多个面板账号，请联系管理员处理。');
            return null;
        }

        return $users->first();
    }

    private function showAccount(object $message, User $user): void
    {
        $now = CarbonImmutable::now(config('app.timezone', 'UTC'));
        $expires = $user->expired_at !== null
            ? CarbonImmutable::createFromTimestamp((int) $user->expired_at, config('app.timezone', 'UTC'))->format('Y-m-d H:i')
            : '长期有效';
        $plan = $user->plan?->name ?? '未开通';
        $total = (int) ($user->transfer_enable ?? 0);
        $used = (int) ($user->u ?? 0) + (int) ($user->d ?? 0);
        $remaining = max(0, $total - $used);
        $status = $this->active($user, $now->timestamp) ? '正常' : '不可用或已到期';
        $checkedIn = DB::table('telegram_checkin_logs')
            ->where('user_id', $user->id)
            ->where('checkin_date', $now->toDateString())
            ->exists();

        $this->reply($message, sprintf(
            "账户信息\n邮箱：%s\n套餐：%s\n状态：%s\n到期：%s\n已用：%s GiB\n剩余：%s GiB\n总量：%s GiB\n余额：%.2f 元\n今日签到：%s",
            $user->email,
            $plan,
            $status,
            $expires,
            Reward::gib($used),
            Reward::gib($remaining),
            Reward::gib($total),
            (int) ($user->balance ?? 0) / 100,
            $checkedIn ? '已完成' : '未签到'
        ));
    }

    private function checkin(object $message, User $user): void
    {
        $rewardBytes = Reward::bytes($this->getConfig('reward_mb', 100));
        $now = CarbonImmutable::now(config('app.timezone', 'UTC'));
        $result = DB::transaction(function () use ($user, $message, $now, $rewardBytes): array {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            if ($locked === null || (string) $locked->telegram_id !== (string) $message->chat_id) {
                return ['status' => 'unbound'];
            }
            if (!$this->active($locked, $now->timestamp)) {
                return ['status' => 'inactive'];
            }
            if (DB::table('telegram_checkin_logs')
                ->where('user_id', $locked->id)
                ->where('checkin_date', $now->toDateString())
                ->exists()) {
                return ['status' => 'already'];
            }

            $current = (int) ($locked->transfer_enable ?? 0);
            if ($current < 0 || $current > PHP_INT_MAX - $rewardBytes) {
                throw new \OverflowException('User traffic quota overflow');
            }

            $inserted = DB::table('telegram_checkin_logs')->insert([
                'user_id' => $locked->id,
                'telegram_id' => $message->chat_id,
                'checkin_date' => $now->toDateString(),
                'reward_bytes' => $rewardBytes,
                'created_at' => $now->timestamp,
            ]);
            if (!$inserted) {
                throw new \RuntimeException('Unable to record check-in reward');
            }
            $locked->transfer_enable = $current + $rewardBytes;
            if (!$locked->save()) {
                throw new \RuntimeException('Unable to save traffic reward');
            }

            return ['status' => 'success', 'remaining' => max(0, (int) $locked->transfer_enable - (int) $locked->u - (int) $locked->d)];
        }, 3);

        $text = match ($result['status']) {
            'success' => sprintf('签到成功！获得 %d MiB 流量，当前剩余 %s GiB。', intdiv($rewardBytes, 1048576), Reward::gib($result['remaining'])),
            'already' => '今天已经签到过了，明天再来吧。',
            'inactive' => '当前账户未开通套餐、已到期或已停用，无法签到。',
            default => '账号绑定已变更，请重新绑定后再试。',
        };
        $this->reply($message, $text);
    }

    private function active(User $user, int $now): bool
    {
        return !$user->banned
            && (int) $user->plan_id > 0
            && ($user->expired_at === null || (int) $user->expired_at > $now);
    }

    private function reply(object $message, string $text): void
    {
        app(TelegramService::class)->sendMessage((int) $message->chat_id, $text);
    }
}
