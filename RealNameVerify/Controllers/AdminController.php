<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plugin as StoredPlugin;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Plugin\RealNameVerify\Support\DiditClient;
use Plugin\RealNameVerify\Support\IdentityVault;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\Settings;
use Plugin\RealNameVerify\Support\Verification;
use Plugin\RealNameVerify\Support\VerificationException;

/**
 * Admin APIs consumed by Xboard's built-in plugin CRUD renderer (`admin_crud` in config.json).
 * Authentication is the core Sanctum admin guard; responses never contain provider payloads,
 * session URLs, API keys or webhook secrets.
 */
final class AdminController extends Controller
{
    private const SORTABLE = [
        'user_id' => 'u.id',
        'verification_required' => 'r.verification_required',
        'status' => 'r.status',
        'verified_at' => 'r.verified_at',
        'updated_at' => 'r.updated_at',
        'manual' => 'r.manual_status',
        'identity_synced_at' => 'r.identity_synced_at',
    ];

    public function users(Request $request)
    {
        return $this->handle(fn (): JsonResponse => $this->listUsers($request));
    }

    public function saveUser(Request $request)
    {
        return $this->handle(function () use ($request): JsonResponse {
            $verification = $this->verification();
            $operator = $this->operator($request);
            $userId = $this->positiveInt($request->input('user_id'), 'user_id');
            $action = $request->input('action', 'none');
            $action = is_string($action) ? $action : '';
            $reason = $request->input('reason', '');
            $reason = is_string($reason) ? $reason : '';
            if (!in_array($action, ['none', 'require', 'exempt', 'approve', 'revoke', 'restore', 'reset'], true)) {
                throw new VerificationException('未知的管理操作。', 422, 'REALNAME_ADMIN_INVALID');
            }
            if ($action !== 'none' && mb_strlen(trim($reason)) < 2) {
                throw new VerificationException('管理操作必须填写至少 2 个字符的原因。', 422, 'REALNAME_ADMIN_REASON_REQUIRED');
            }
            $operatorId = (int) $operator->getKey();
            switch ($action) {
                case 'none':
                    break;
                case 'require':
                case 'exempt':
                    $verification->setRequired($userId, $action === 'require', $reason);
                    break;
                case 'approve':
                    $verification->setManualStatus($userId, 'approved', $reason, $operatorId);
                    break;
                case 'revoke':
                    $verification->setManualStatus($userId, 'revoked', $reason, $operatorId);
                    break;
                case 'restore':
                    $verification->setManualStatus($userId, null, $reason, $operatorId);
                    break;
                case 'reset':
                    $verification->adminReset($userId, $reason, $operatorId);
                    break;
            }
            if ($action !== 'none') {
                try {
                    // Never log a reason, email or identity field here.
                    Log::info('RealNameVerify admin action', [
                        'action' => $action, 'user_id' => $userId, 'operator_id' => $operatorId,
                    ]);
                } catch (\Throwable) {
                    // Audit logging must not turn a completed state change into an error response.
                }
            }
            return Responses::adminData(['user_id' => $userId, 'action' => $action]);
        });
    }

    public function runtime(Request $request)
    {
        return $this->handle(function (): JsonResponse {
            $rows = $this->runtimeRows();
            return Responses::adminList($rows, count($rows));
        });
    }

    public function saveRuntime(Request $request)
    {
        return $this->handle(function () use ($request): JsonResponse {
            $operator = $this->operator($request);
            $values = $this->storedConfig();
            $changed = [];
            foreach (['theme_guard_enabled', 'accept_sandbox_approvals'] as $key) {
                $value = $this->boolInput($request, $key);
                if ($value !== null && ($values[$key] ?? null) !== $value) {
                    $values[$key] = $value;
                    $changed[] = $key;
                }
            }
            if ($request->exists('max_attempts_per_day')) {
                $limit = filter_var($request->input('max_attempts_per_day'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => 10],
                ]);
                if ($limit === false) {
                    throw new VerificationException('每日创建次数必须是 1–10 的整数。', 422, 'REALNAME_ADMIN_INVALID');
                }
                if ((int) ($values['max_attempts_per_day'] ?? 3) !== $limit) {
                    $values['max_attempts_per_day'] = $limit;
                    $changed[] = 'max_attempts_per_day';
                }
            }
            if ($changed !== []) {
                try {
                    StoredPlugin::query()->useWritePdo()->where('code', Runtime::CODE)->update([
                        'config' => json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                } catch (\Throwable) {
                    throw new VerificationException('保存运行配置失败，请检查插件数据库权限。', 503, 'REALNAME_STORAGE_UNAVAILABLE');
                }
            }
            $queued = 0;
            if ($this->boolInput($request, 'sync_now') === true) {
                $queued = $this->verification()->queueSync();
            }
            try {
                Log::info('RealNameVerify runtime settings updated', [
                    'operator_id' => (int) $operator->getKey(), 'changed' => $changed, 'queued' => $queued,
                ]);
            } catch (\Throwable) {
                // Same rationale as saveUser: the change already committed.
            }
            return Responses::adminData(['changed' => $changed, 'queued' => $queued]);
        });
    }

    private function listUsers(Request $request): JsonResponse
    {
        $verification = $this->verification();
        $current = $this->boundedQueryInt($request, 'current', 1, 1, 1000000);
        $pageSize = $this->boundedQueryInt($request, 'pageSize', 20, 1, 100);
        $search = $request->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        if (mb_strlen($search) > 100) {
            throw new VerificationException('搜索内容过长。', 422, 'REALNAME_ADMIN_INVALID');
        }
        // Keep LIKE wildcards literal in every supported database engine.
        $search = trim((string) preg_replace('/[%_\\\\]+/u', ' ', $search));
        $sort = $request->query('sort_field', '');
        $sort = is_string($sort) && isset(self::SORTABLE[$sort]) ? self::SORTABLE[$sort] : self::SORTABLE['updated_at'];
        $order = strtolower((string) $request->query('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';

        $usersTable = (new User())->getTable();
        $query = DB::table($usersTable . ' as u')->useWritePdo()
            ->leftJoin(Verification::TABLE . ' as r', 'r.user_id', '=', 'u.id');
        if ($search !== '') {
            $query->where(function ($where) use ($search): void {
                $where->where('u.email', 'like', '%' . $search . '%');
                if (ctype_digit($search)) {
                    $where->orWhere('u.id', (int) $search);
                }
            });
        }
        try {
            $total = (clone $query)->count();
            $query->orderBy($sort, $order);
            if ($sort !== 'u.id') $query->orderByDesc('u.id');
            $rows = $query
                ->offset(($current - 1) * $pageSize)->limit($pageSize)
                ->get([
                    'u.id as user_id', 'r.verification_required', 'r.session_id', 'r.workflow_id', 'r.vendor_data', 'r.status',
                    'r.verified_at', 'r.last_checked_at', 'r.manual_status', 'r.manual_reason', 'r.manual_at',
                    'r.last_admin_action', 'r.last_admin_reason', 'r.last_admin_at',
                    'r.identity_ciphertext', 'r.identity_synced_at', 'r.environment',
                    'r.attempts_day', 'r.attempts', 'r.updated_at', 'u.email as email',
                ]);
        } catch (\Throwable) {
            throw new VerificationException('读取认证记录失败，请检查插件数据库。', 503, 'REALNAME_STORAGE_UNAVAILABLE');
        }

        $today = gmdate('Y-m-d');
        $data = [];
        foreach ($rows as $row) {
            $record = (array) $row;
            $identity = IdentityVault::decrypt($record['identity_ciphertext'] ?? null);
            $data[] = [
                'user_id' => (int) $record['user_id'],
                'verification_required' => Verification::requiresVerification($record) ? 'required' : 'exempt',
                'email' => is_string($record['email'] ?? null) ? $record['email'] : null,
                'name' => $identity['name'] ?? null,
                'id_number' => $identity['id_number'] ?? null,
                'id_summary' => IdentityVault::summary($identity),
                'birth_date' => $identity['birth_date'] ?? null,
                'country_code' => $identity['country_code'] ?? null,
                'status' => is_string($record['status'] ?? null) ? $record['status'] : null,
                'effective' => $verification->localState($record),
                'manual' => in_array($record['manual_status'] ?? null, ['approved', 'revoked'], true)
                    ? $record['manual_status'] : 'none',
                'last_reason' => is_string($record['last_admin_reason'] ?? null) && $record['last_admin_reason'] !== ''
                    ? $record['last_admin_reason']
                    : (is_string($record['manual_reason'] ?? null) ? $record['manual_reason'] : null),
                'attempts_today' => ($record['attempts_day'] ?? null) === $today ? (int) $record['attempts'] : 0,
                'environment' => is_string($record['environment'] ?? null) ? $record['environment'] : null,
                'identity_synced_at' => (int) ($record['identity_synced_at'] ?? 0) ?: null,
                'verified_at' => (int) ($record['verified_at'] ?? 0) ?: null,
                'updated_at' => (int) ($record['updated_at'] ?? 0) ?: null,
                'last_admin_action' => is_string($record['last_admin_action'] ?? null) ? $record['last_admin_action'] : null,
                'last_admin_at' => (int) ($record['last_admin_at'] ?? 0) ?: null,
            ];
        }
        return Responses::adminList($data, (int) $total);
    }

    /** @return array<int,array<string,mixed>> */
    private function runtimeRows(): array
    {
        $settings = Runtime::settings();
        if ($settings === null) {
            throw new VerificationException('实名认证插件未启用。', 404, 'REALNAME_DISABLED');
        }
        $counts = (new Verification($settings))->adminCounts();
        $origin = null;
        try {
            $origin = $settings->siteOrigin();
        } catch (VerificationException) {
            // The runtime page reports the missing configuration instead of failing to render.
        }
        $workflow = $settings->workflowId();
        $base = [
            'sync_now' => false,
            'theme_guard_enabled' => $settings->themeGuardEnabled(),
            'accept_sandbox_approvals' => $settings->acceptSandboxApprovals(),
            'max_attempts_per_day' => $settings->dailyLimit(),
        ];
        $rows = [
            ['id' => 'version', 'item' => '插件版本', 'value' => 'v' . Runtime::VERSION . ' · 已启用',
                'detail' => '认证接口仅接受 HTTPS；节点请使用 HTTPS 轮询，WebSocket 启动/重启请求会被拒绝。启用/停用请使用 Xboard 插件管理列表；停用后管理 API 也立即失效。'],
            ['id' => 'environment', 'item' => 'Didit 环境', 'value' => 'Live 生产接口',
                'detail' => $settings->acceptSandboxApprovals()
                    ? 'Sandbox 放行已开启：仅用于测试，Sandbox 的模拟通过也会解锁账户。'
                    : 'Sandbox 结果默认拒绝；只有 live、总体 Approved 且证件/活体/人证比对均通过才放行。'],
            ['id' => 'sandbox', 'item' => 'Sandbox 放行', 'value' => $settings->acceptSandboxApprovals() ? '已开启（仅测试）' : '关闭（推荐）',
                'detail' => '此开关修改插件配置 accept_sandbox_approvals；生产环境应保持关闭。'],
            ['id' => 'api_key', 'item' => 'Didit API Key', 'value' => $settings->apiKey() !== '' ? '已配置' : '未配置',
                'detail' => '密钥只保存在服务端数据库，不会显示在本页或 API 响应中。'],
            ['id' => 'workflow', 'item' => 'Didit Workflow', 'value' => $workflow === '' ? '未配置' : (DiditClient::isUuid($workflow) ? '已配置（UUID 格式有效）' : '已配置（格式无效）'),
                'detail' => '需包含证件核验、活体检测和人证比对，并在 Didit 控制台发布。'],
            ['id' => 'webhook', 'item' => 'Webhook Secret', 'value' => $settings->webhookSecret() !== '' ? '已配置' : '未配置',
                'detail' => '用于校验 Didit 回调 V2 签名；不是 API Key。'],
            ['id' => 'origin', 'item' => '用户中心地址', 'value' => $origin ?? '未配置或无效',
                'detail' => 'Didit 回调与会话跳转使用该 HTTPS 根地址；留空则继承 app_url。'],
            ['id' => 'records', 'item' => '认证记录', 'value' => $counts['records'] . ' 条',
                'detail' => '其中已保存加密身份快照 ' . $counts['with_identity'] . ' 条；人工通过 ' . $counts['manual_approved'] . '，人工撤销 ' . $counts['manual_revoked'] . '。'],
            ['id' => 'approvals', 'item' => 'Didit 已通过（原始状态）', 'value' => $counts['provider_approved'] . ' 条',
                'detail' => '仅表示供应商状态为 Approved；实际放行还取决于确认有效期、工作流匹配和人工撤销。'],
            ['id' => 'sync', 'item' => '同步队列', 'value' => $counts['due_sessions'] . ' 个到期 · ' . $counts['pending_sessions'] . ' 个进行中',
                'detail' => '依赖 Xboard 每分钟调度执行 realname:sync；保存时勾选“保存时排入一次同步”只会把会话排入下一轮调度，不等待 Didit 响应。'],
            ['id' => 'last', 'item' => '最近确认', 'value' => $this->time($counts['last_checked_at']),
                'detail' => '最近一次成功读取 Didit 决定的时间；身份快照最近更新：' . $this->time($counts['last_identity_synced_at']) . '。'],
            ['id' => 'guard', 'item' => '页面实名提示', 'value' => $settings->themeGuardEnabled() ? '开启' : '关闭',
                'detail' => '关闭提示后，已设置的服务端实名要求仍生效。'],
            ['id' => 'limit', 'item' => '每日创建上限', 'value' => $settings->dailyLimit() . ' 次/UTC 日',
                'detail' => '按 UTC 日历日计数；继续已有会话和刷新结果不占用次数。'],
        ];
        return array_map(static fn (array $row): array => $row + $base, $rows);
    }

    /** @return array<string,mixed> */
    private function storedConfig(): array
    {
        try {
            $plugin = StoredPlugin::query()->useWritePdo()->where('code', Runtime::CODE)->first(['config']);
        } catch (\Throwable) {
            throw new VerificationException('读取插件配置失败，请检查插件数据库。', 503, 'REALNAME_STORAGE_UNAVAILABLE');
        }
        if ($plugin === null) {
            throw new VerificationException('实名认证插件未安装。', 404, 'REALNAME_DISABLED');
        }
        $raw = $plugin->config;
        if (is_array($raw)) {
            // Some Xboard forks cast `config` to an array; never discard existing keys.
            if ($raw !== [] && array_is_list($raw)) {
                throw new VerificationException('插件配置格式无效，请先在插件配置页修正后再试。', 422, 'REALNAME_ADMIN_CONFIG_INVALID');
            }
            return $raw;
        }
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        try {
            $values = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new VerificationException('插件配置格式无效，请先在插件配置页修正后再试。', 422, 'REALNAME_ADMIN_CONFIG_INVALID');
        }
        if (!is_array($values) || array_is_list($values)) {
            throw new VerificationException('插件配置格式无效，请先在插件配置页修正后再试。', 422, 'REALNAME_ADMIN_CONFIG_INVALID');
        }
        return $values;
    }

    private function verification(): Verification
    {
        $verification = Runtime::verification();
        if ($verification === null) {
            throw new VerificationException('实名认证插件未启用。', 404, 'REALNAME_DISABLED');
        }
        return $verification;
    }

    private function operator(Request $request): User
    {
        $user = $request->user();
        if (!$user instanceof User || !$user->is_admin || !empty($user->banned)) {
            throw new VerificationException('需要实名认证插件管理员权限。', 403, 'REALNAME_ADMIN_REQUIRED');
        }
        return $user;
    }

    private function boolInput(Request $request, string $key): ?bool
    {
        if (!$request->exists($key)) {
            return null;
        }
        $value = $request->input($key);
        if ($value === null) {
            return null; // Treat an explicit JSON null as "not provided" instead of silently disabling.
        }
        if (is_bool($value)) {
            return $value;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($parsed === null) {
            throw new VerificationException('配置项 ' . $key . ' 必须是布尔值。', 422, 'REALNAME_ADMIN_INVALID');
        }
        return $parsed;
    }

    private function boundedQueryInt(Request $request, string $key, int $default, int $min, int $max): int
    {
        $value = $request->query($key, $default);
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($parsed === false) {
            throw new VerificationException('分页参数无效。', 422, 'REALNAME_ADMIN_INVALID');
        }
        return $parsed;
    }

    private function positiveInt(mixed $value, string $name): int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parsed === false) {
            throw new VerificationException('参数 ' . $name . ' 必须是正整数。', 422, 'REALNAME_ADMIN_INVALID');
        }
        return $parsed;
    }

    private function time(int $timestamp): string
    {
        return $timestamp > 0 ? gmdate('Y-m-d H:i', $timestamp) . ' UTC' : '从未';
    }

    private function handle(callable $callback)
    {
        try {
            return $callback();
        } catch (VerificationException $error) {
            return Responses::error($error);
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
    }
}
