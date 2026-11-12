<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use Illuminate\Console\Command;
use Illuminate\Contracts\Container\Container;

/** v1 supports HTTP node synchronization only; it must not claim a full-list filter covers WS deltas. */
final class WebSocketMode
{
    public static function handle(Command $command, Container $container): int
    {
        if (in_array($command->argument('action'), ['stop', 'status'], true)) {
            $command->handle();
            return Command::SUCCESS;
        }
        try {
            if (Runtime::settings() !== null) {
                $command->error('Didit 实名认证 v1.0 仅支持 HTTP 节点同步，已阻止启动 / 重启 / reload WebSocket 节点服务。');
                $command->line('请先停止旧 ws-server、关闭其自动拉起，并将节点改用 HTTP 同步。');
                return Command::FAILURE;
            }
        } catch (\Throwable) {
            $command->error('无法确认实名认证插件是否启用，已拒绝启动 WebSocket 节点服务；stop / status 仍可使用。');
            return Command::FAILURE;
        }
        $command->handle();
        return Command::SUCCESS;
    }
}
