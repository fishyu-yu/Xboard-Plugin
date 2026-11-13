<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\VerificationException;

final class ResetVerification extends Command
{
    protected $signature = 'realname:reset {user_id : 面板用户 ID} {--force : 跳过交互确认}';
    protected $description = '撤销指定账户的本地实名认证关联（不会把账户标记为通过）';

    public function handle(): int
    {
        $id = filter_var($this->argument('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->error('user_id 必须为正整数。');
            return self::INVALID;
        }
        try {
            $verification = Runtime::verification();
            if ($verification === null) {
                $this->error('实名认证插件未启用。');
                return self::FAILURE;
            }
            if (!User::whereKey($id)->exists()) {
                $this->error('用户不存在。');
                return self::FAILURE;
            }
            if (!$this->option('force') && !$this->confirm('撤销用户 ' . $id . ' 的当前认证关联并要求重新认证？', false)) {
                $this->line('未修改认证状态。');
                return self::SUCCESS;
            }
            $verification->reset($id);
            $this->info('本地认证关联与加密身份快照已删除；每日尝试次数保留。Didit 端原有资料未删除。');
            return self::SUCCESS;
        } catch (VerificationException $error) {
            $this->error($error->getMessage());
        } catch (\Throwable) {
            $this->error('重置失败，请检查插件数据库；未输出敏感信息。');
        }
        return self::FAILURE;
    }
}
