<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Reduced local state only: no document, face, identity details or full vendor payloads. */
final class Verification
{
    public const TABLE = 'real_name_verifications';
    public const APPROVAL_TTL = 86400;
    private const REFRESH_COOLDOWN = 15;
    private const PENDING_SYNC_INTERVAL = 300;
    private const APPROVED_SYNC_INTERVAL = 43200;

    private readonly DiditClient $client;

    public function __construct(private readonly Settings $settings)
    {
        $this->client = new DiditClient($settings);
    }

    /** GET is deliberately local-only, including when a prior approval is stale. */
    public function status(User $user): array
    {
        $this->settings->requireCredentials();
        return $this->publicStatus($this->record((int) $user->getKey()));
    }

    public function start(User $user, bool $consent): array
    {
        $this->settings->requireCredentials();
        $userId = (int) $user->getKey();
        $result = $this->withUserLock($userId, function () use ($userId, $consent): array|VerificationException {
            $now = time();
            $row = $this->record($userId);
            if ($row !== null && $row['session_id'] !== null) {
                // Reuse/wait for all nonterminal sessions, even unconfirmed or stale approvals.
                // A changed workflow requires an explicit administrative reset, not a silent new charge.
                if (!$this->workflowMatches($row) || !VerificationStatus::canStart($row['status'])) {
                    return $this->publicStatus($row);
                }
                if ($row['status'] === null) {
                    return $this->publicStatus($row);
                }
            }
            if (!$consent) {
                return new VerificationException('请先阅读认证说明并明确同意后再开始实名认证。', 422, 'REALNAME_CONSENT_REQUIRED');
            }
            // Fail configuration errors before reserving an attempted provider creation.
            $this->settings->siteOrigin();
            if (!DiditClient::isUuid($this->settings->workflowId())) {
                return new VerificationException('实名认证工作流配置不正确，请联系站点管理员。', 503, 'REALNAME_NOT_CONFIGURED');
            }
            if ($row === null) {
                $row = $this->createRecord($userId, $now);
            }
            $day = gmdate('Y-m-d', $now);
            $attempts = $row['attempts_day'] === $day ? (int) $row['attempts'] : 0;
            if ($attempts >= $this->settings->dailyLimit()) {
                return new VerificationException('今日创建认证会话的次数已用完，请在 UTC 次日后重试。', 429, 'REALNAME_DAILY_LIMIT');
            }
            // vendor_data is an opaque random ACCOUNT identifier, retained on retry and reset.
            $vendor = (string) ($row['vendor_data'] ?? '');
            if (preg_match('/\A[0-9a-f]{64}\z/', $vendor) !== 1) {
                $vendor = bin2hex(random_bytes(32));
            }
            $this->updateRecord($row, ['attempts_day' => $day, 'attempts' => $attempts + 1, 'vendor_data' => $vendor]);
            try {
                $session = $this->client->createSession($vendor);
                $encryptedUrl = Crypt::encryptString($session['url']);
            } catch (VerificationException $error) {
                // Returning, not throwing inside the transaction, commits the consumed attempt.
                return $error;
            } catch (\Throwable) {
                return self::unavailable();
            }
            $this->updateRecord($row, [
                'session_id' => $session['session_id'],
                'workflow_id' => $session['workflow_id'],
                'status' => $session['status'],
                'session_url' => $encryptedUrl,
                'consent_at' => $now,
                'verified_at' => null,
                'last_checked_at' => null,
                'last_refresh_attempt_at' => null,
                'last_event_id' => null,
                'sync_requested_at' => null,
                // Even a create response saying Approved must be independently checked.
                'next_sync_at' => $this->nextSync($session['status'], false, $now),
            ]);
            return $this->publicStatus($row);
        });
        if ($result instanceof VerificationException) {
            throw $result;
        }
        return $result;
    }

    public function refresh(User $user, bool $force = false): array
    {
        $this->settings->requireCredentials();
        $userId = (int) $user->getKey();
        $result = $this->withUserLock($userId, function () use ($userId, $force): array|VerificationException {
            $row = $this->record($userId);
            if ($row === null || $row['session_id'] === null) {
                return $this->publicStatus($row);
            }
            if (!$this->workflowMatches($row)) {
                return $this->publicStatus($row);
            }
            if (!$force && (int) ($row['last_refresh_attempt_at'] ?? 0) > time() - self::REFRESH_COOLDOWN) {
                return $this->publicStatus($row);
            }
            $error = $this->checkRecord($row);
            return $error ?? $this->publicStatus($row);
        });
        if ($result instanceof VerificationException) {
            throw $result;
        }
        return $result;
    }

    /** No network calls and no staff/admin exemption. Enabled-plugin selection is the caller's job. */
    public function isVerified(User|int $user): bool
    {
        try {
            $this->settings->requireCredentials();
            return $this->freshApproval($this->record($user instanceof User ? (int) $user->getKey() : $user), time());
        } catch (\Throwable) {
            return false;
        }
    }

    /** Batch/local-only form of isVerified for node account exports; any failure denies all. */
    public function approvedUserIds(array $ids): array
    {
        try {
            $this->settings->requireCredentials();
            $valid = [];
            foreach ($ids as $id) {
                if (!is_int($id) && !is_string($id)) {
                    continue;
                }
                $integer = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($integer !== false) {
                    $valid[$integer] = (int) $integer;
                }
            }
            $approved = [];
            $now = time();
            // 900 stays below legacy SQLite's 999 bound variables as well as the 1,000 cap.
            foreach (array_chunk(array_values($valid), 900) as $chunk) {
                $rows = DB::table(self::TABLE)->whereIn('user_id', $chunk)->get([
                    'user_id', 'status', 'session_id', 'vendor_data', 'workflow_id',
                    'verified_at', 'last_checked_at',
                ]);
                foreach ($rows as $row) {
                    if ($this->freshApproval((array) $row, $now)) {
                        $approved[] = (int) $row->user_id;
                    }
                }
            }
            return $approved;
        } catch (\Throwable) {
            return [];
        }
    }

    public function assertVerified(User $user): void
    {
        $this->settings->requireCredentials();
        if (!$this->isVerified($user)) {
            throw new VerificationException('请先完成实名认证并刷新认证结果后再继续操作。', 423, 'REALNAME_REQUIRED');
        }
    }

    public function handleWebhook(string $rawBody, array $headers): void
    {
        $this->settings->requireCredentials();
        $event = (new DiditWebhook($this->settings))->verify($rawBody, $headers);
        if ($event === null) {
            return; // Signed console test or non-live delivery: never a production decision.
        }
        try {
            $association = DB::table(self::TABLE)->where('session_id', $event['session_id'])->first(['user_id']);
        } catch (\Throwable) {
            throw self::storageUnavailable();
        }
        if ($association === null) {
            return; // Unknown/replaced session is never attached via vendor_data, and needs no API call.
        }
        $userId = (int) $association->user_id;
        $result = $this->withUserLock($userId, function () use ($userId, $event): ?VerificationException {
            $row = $this->record($userId);
            if ($row === null || $row['session_id'] !== $event['session_id']) {
                return null; // A concurrent reset/replacement won the stable user lock first.
            }
            if (!is_string($row['vendor_data']) || !hash_equals($row['vendor_data'], $event['vendor_data'])
                || !is_string($row['workflow_id']) || !DiditClient::sameUuid($row['workflow_id'], $event['workflow_id'])) {
                return new VerificationException('认证回调与当前会话不匹配。', 400, 'REALNAME_WEBHOOK_ASSOCIATION_MISMATCH');
            }
            if ($row['last_event_id'] === $event['event_id']) {
                return null;
            }
            // Persist a durable synchronization request instead of spending Didit's five-second
            // webhook delivery timeout on an outbound API call. Payload status never grants access.
            $changes = [
                'last_event_id' => $event['event_id'],
                'sync_requested_at' => time(),
                'next_sync_at' => time(),
            ];
            if ($row['status'] === VerificationStatus::APPROVED) {
                $changes['last_checked_at'] = 0;
            }
            $this->updateRecord($row, $changes);
            return null;
        });
        if ($result instanceof VerificationException) {
            throw $result;
        }
    }

    public function reset(int $userId): void
    {
        $this->withUserLock($userId, function () use ($userId): void {
            $row = $this->record($userId);
            if ($row === null) {
                return;
            }
            $this->updateRecord($row, [
                'session_id' => null, 'workflow_id' => null, 'status' => null,
                'session_url' => null, 'consent_at' => null, 'verified_at' => null,
                'last_checked_at' => null, 'last_refresh_attempt_at' => null,
                'last_event_id' => null, 'sync_requested_at' => null, 'next_sync_at' => null,
            ]);
            // Retain the opaque account identifier and UTC daily attempt accounting.
        });
    }

    /** Oldest due first; a failed row is delayed before its API request, avoiding batch starvation. */
    public function sync(int $limit = 25): array
    {
        $this->settings->requireCredentials();
        $limit = max(1, min(100, $limit));
        $now = time();
        try {
            $due = DB::table(self::TABLE)->whereIn('user_id', User::query()->select('id'))
                ->whereNotNull('session_id')->where('next_sync_at', '<=', $now)
                ->orderBy('next_sync_at')->orderBy('id')->limit($limit)->get(['user_id', 'session_id']);
        } catch (\Throwable) {
            throw self::storageUnavailable();
        }
        $processed = 0;
        $failed = 0;
        foreach ($due as $candidate) {
            $userId = (int) $candidate->user_id;
            $sessionId = (string) $candidate->session_id;
            try {
                $result = $this->withUserLock($userId, function () use ($userId, $sessionId): ?bool {
                    $row = $this->record($userId);
                    if ($row === null || $row['session_id'] !== $sessionId
                        || $row['next_sync_at'] === null || (int) $row['next_sync_at'] > time()) {
                        return null;
                    }
                    return $this->checkRecord($row) === null;
                });
                if ($result !== null) {
                    ++$processed;
                    $failed += $result ? 0 : 1;
                }
            } catch (\Throwable) {
                ++$processed;
                ++$failed;
            }
        }
        try {
            $remaining = DB::table(self::TABLE)->whereIn('user_id', User::query()->select('id'))
                ->whereNotNull('session_id')->where('next_sync_at', '<=', time())->count();
        } catch (\Throwable) {
            throw self::storageUnavailable();
        }
        return ['processed' => $processed, 'failed' => $failed, 'remaining' => $remaining];
    }

    /**
     * All mutators lock the EXISTING core user row first, including the first-ever start.
     * Do not retry this transaction automatically: its callback can create a billable session.
     */
    private function withUserLock(int $userId, callable $operation): mixed
    {
        try {
            return DB::transaction(function () use ($userId, $operation): mixed {
                $user = User::query()->select('id')->whereKey($userId)->lockForUpdate()->first();
                if ($user === null) {
                    throw new VerificationException('用户不存在，请重新登录。', 404, 'REALNAME_USER_NOT_FOUND');
                }
                return $operation();
            }, 1);
        } catch (VerificationException $error) {
            throw $error;
        } catch (\Throwable) {
            throw self::storageUnavailable();
        }
    }

    private function record(int $userId): ?array
    {
        try {
            $row = DB::table(self::TABLE)->where('user_id', $userId)->first();
            return $row === null ? null : (array) $row;
        } catch (\Throwable) {
            throw self::storageUnavailable();
        }
    }

    /** Must only be called while holding the stable user lock. */
    private function createRecord(int $userId, int $now): array
    {
        DB::table(self::TABLE)->insert([
            'user_id' => $userId,
            'vendor_data' => bin2hex(random_bytes(32)),
            'attempts_day' => gmdate('Y-m-d', $now),
            'attempts' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return $this->record($userId) ?? throw self::storageUnavailable();
    }

    /** Must only be called while holding the stable user lock. */
    private function updateRecord(array &$row, array $changes): void
    {
        $changes['updated_at'] = time();
        DB::table(self::TABLE)->where('user_id', $row['user_id'])->update($changes);
        $row = array_replace($row, $changes);
    }

    /** Returning the exception lets the caller commit a cooldown even after a failed API call. */
    private function checkRecord(array &$row): ?VerificationException
    {
        $now = time();
        $this->updateRecord($row, [
            'last_refresh_attempt_at' => $now,
            'next_sync_at' => $now + self::PENDING_SYNC_INTERVAL,
        ]);
        try {
            $decision = $this->client->retrieveDecision(
                (string) $row['session_id'], (string) $row['vendor_data'], (string) $row['workflow_id'],
            );
        } catch (VerificationException $error) {
            return $error;
        } catch (\Throwable) {
            return self::unavailable();
        }
        $now = time();
        $changes = [
            'status' => $decision['status'],
            'last_checked_at' => $now,
            'verified_at' => $decision['approved'] ? ((int) ($row['verified_at'] ?? 0) ?: $now) : null,
            'next_sync_at' => $this->nextSync($decision['status'], $decision['approved'], $now),
            'sync_requested_at' => null,
        ];
        $this->updateRecord($row, $changes);
        return null;
    }

    private function nextSync(?string $status, bool $approved, int $now): ?int
    {
        if (in_array($status, [VerificationStatus::DECLINED, VerificationStatus::EXPIRED,
            VerificationStatus::ABANDONED, VerificationStatus::KYC_EXPIRED], true)) {
            return null;
        }
        return $now + ($approved ? self::APPROVED_SYNC_INTERVAL : self::PENDING_SYNC_INTERVAL);
    }

    private function workflowMatches(array $row): bool
    {
        return is_string($row['workflow_id'] ?? null)
            && DiditClient::sameUuid($this->settings->workflowId(), $row['workflow_id']);
    }

    private function freshApproval(?array $row, int $now): bool
    {
        if ($row === null || ($row['status'] ?? null) !== VerificationStatus::APPROVED
            || !is_string($row['session_id'] ?? null) || !DiditClient::isUuid($row['session_id'])
            || !is_string($row['vendor_data'] ?? null) || preg_match('/\A[0-9a-f]{64}\z/', $row['vendor_data']) !== 1
            || !$this->workflowMatches($row)) {
            return false;
        }
        $verifiedAt = (int) ($row['verified_at'] ?? 0);
        $checkedAt = (int) ($row['last_checked_at'] ?? 0);
        return $verifiedAt > 0 && $verifiedAt <= $now && $checkedAt <= $now
            && $checkedAt > $now - self::APPROVAL_TTL;
    }

    private function publicStatus(?array $row): array
    {
        $now = time();
        $hasSession = $row !== null && $row['session_id'] !== null;
        $providerStatus = is_string($row['status'] ?? null) && VerificationStatus::known($row['status']) ? $row['status'] : null;
        $verified = $this->freshApproval($row, $now);
        $state = $hasSession ? ($providerStatus === null ? 'error' : VerificationStatus::publicState($providerStatus)) : 'unverified';
        $attempts = ($row['attempts_day'] ?? null) === gmdate('Y-m-d', $now) ? (int) $row['attempts'] : 0;
        $remaining = max(0, $this->settings->dailyLimit() - $attempts);
        $matches = !$hasSession || $this->workflowMatches($row);
        $canStart = $matches && $remaining > 0 && (!$hasSession || ($providerStatus !== null && VerificationStatus::canStart($providerStatus)));
        $url = null;
        $canResume = $hasSession && $matches && VerificationStatus::canResume($providerStatus);
        if ($canResume) {
            try {
                $decrypted = Crypt::decryptString((string) $row['session_url']);
                if (DiditClient::isSafeSessionUrl($decrypted)) {
                    $url = $decrypted;
                }
            } catch (\Throwable) {
                // Neither ciphertext nor encryption exceptions belong in a public response.
            }
            $canResume = $url !== null;
        }
        $message = match ($providerStatus) {
            VerificationStatus::NOT_STARTED => '认证会话已创建，请继续完成认证。',
            VerificationStatus::IN_PROGRESS => '认证进行中，完成后请刷新结果。',
            VerificationStatus::AWAITING_USER => '认证需要您继续操作，请返回原认证会话。',
            VerificationStatus::RESUBMITTED => '认证需要重新提交指定材料，请继续原认证会话。',
            VerificationStatus::IN_REVIEW => '认证正在人工审核，请稍后刷新结果。',
            VerificationStatus::APPROVED => '实名认证已通过。',
            VerificationStatus::DECLINED => '本次认证未通过，可在次数允许时重新认证。',
            VerificationStatus::ABANDONED => '本次认证已中止，可重新开始认证。',
            VerificationStatus::EXPIRED, VerificationStatus::KYC_EXPIRED => '本次认证已过期，请重新认证。',
            default => $hasSession ? '暂时无法确认认证状态，请刷新后重试。' : '请先完成实名认证后再使用用户服务。',
        };
        if ($providerStatus === VerificationStatus::APPROVED && !$verified) {
            $state = 'error';
            $message = (int) ($row['verified_at'] ?? 0) > 0
                ? '认证结果已超过有效确认时间，请刷新现有会话的结果，无需重新认证。'
                : '认证结果尚未满足生产身份核验要求（证件、活体、人证比对），请刷新或联系管理员。';
        }
        if (!$matches) {
            $state = 'error';
            $message = '认证工作流配置已变更，请联系管理员重置认证状态。';
        } elseif ($hasSession && VerificationStatus::canResume($providerStatus) && !$canResume) {
            $state = 'error';
            $message = '暂时无法打开现有认证会话，请联系管理员处理，勿重复创建。';
        }
        if (!$hasSession) {
            $providerStatus = null;
        }
        $retryAfter = $remaining === 0 ? (intdiv($now, 86400) + 1) * 86400 : null;
        $cooldownEnds = (int) ($row['last_refresh_attempt_at'] ?? 0) + self::REFRESH_COOLDOWN;
        if ($cooldownEnds > $now) {
            $retryAfter = max($retryAfter ?? 0, $cooldownEnds);
        }
        $result = [
            'required' => true, 'verified' => $verified, 'state' => $state,
            'provider_status' => $providerStatus, 'can_start' => $canStart,
            'can_resume' => $canResume, 'verification_url' => $url,
            'attempts_remaining' => $remaining, 'retry_after' => $retryAfter, 'message' => $message,
        ];
        foreach (['last_checked_at' => 'checked_at', 'verified_at' => 'verified_at'] as $column => $key) {
            if ((int) ($row[$column] ?? 0) > 0) {
                $result[$key] = (int) $row[$column];
            }
        }
        return $result;
    }

    private static function unavailable(): VerificationException
    {
        return new VerificationException('认证服务暂时不可用，请稍后重试。', 503, 'REALNAME_PROVIDER_UNAVAILABLE');
    }

    private static function storageUnavailable(): VerificationException
    {
        return new VerificationException('认证状态暂时不可用，请稍后重试或联系站点管理员。', 503, 'REALNAME_STORAGE_UNAVAILABLE');
    }
}
