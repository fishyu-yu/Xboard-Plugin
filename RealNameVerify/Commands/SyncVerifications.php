<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Commands;

use Illuminate\Console\Command;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\VerificationException;

final class SyncVerifications extends Command
{
    protected $signature = 'realname:sync {--limit=25 : 每次最多同步的会话数量（1–100）}';
    protected $description = '同步 Didit 实名认证的待处理通知和到期状态确认';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            $this->error('--limit 必须是 1–100 的整数。');
            return self::INVALID;
        }
        try {
            $verification = Runtime::verification();
            if ($verification === null) {
                $this->line('实名认证插件未启用，未执行同步。');
                return self::SUCCESS;
            }
            $result = $verification->sync($limit);
            $this->line(sprintf('本批处理 %d，失败 %d，仍有 %d 个到期会话待同步。', $result['processed'], $result['failed'], $result['remaining']));
            if ($result['remaining'] > 0) $this->warn('本次有明确批量上限；剩余会话将在下一轮处理。');
            return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (VerificationException $error) {
            $this->error($error->getMessage());
        } catch (\Throwable) {
            $this->error('认证同步失败，请检查插件数据库、配置及服务连通性；未输出敏感响应。');
        }
        return self::FAILURE;
    }
}
