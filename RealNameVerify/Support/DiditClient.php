<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Fixed-origin v3 transport. No provider payload, token or exception is logged or persisted. */
final class DiditClient
{
    private const ENDPOINT = 'https://verification.didit.me/v3/session/';

    public function __construct(private readonly Settings $settings) {}

    /** @return array{session_id:string, vendor_data:string, workflow_id:string, url:string, status:?string} */
    public function createSession(string $vendorData): array
    {
        $this->settings->requireCredentials();
        $workflow = $this->settings->workflowId();
        if (!self::isUuid($workflow)) {
            throw new VerificationException('实名认证工作流配置不正确，请联系站点管理员。', 503, 'REALNAME_NOT_CONFIGURED');
        }
        $body = [
            'workflow_id' => $workflow,
            'vendor_data' => $vendorData,
            'callback' => $this->settings->siteOrigin() . '/real-name-verify',
            'callback_method' => 'both',
        ];

        try {
            // Do not retry a billable creation, including on connection failures.
            $response = $this->request()->post(self::ENDPOINT, $body);
        } catch (\Throwable) {
            throw self::unavailable();
        }
        if ($response->status() !== 201) {
            throw self::unavailable();
        }
        $data = $this->decode($response);
        $sessionId = $data['session_id'] ?? null;
        $url = $data['url'] ?? null;
        if (!is_string($sessionId) || !self::isUuid($sessionId)
            || !is_string($url) || !self::isSafeSessionUrl($url)
            || !is_string($data['workflow_id'] ?? null) || !self::sameUuid($workflow, $data['workflow_id'])
            || !is_string($data['vendor_data'] ?? null) || !hash_equals($vendorData, $data['vendor_data'])
            || !is_string($data['status'] ?? null)) {
            throw self::invalidResponse();
        }

        return [
            'session_id' => strtolower($sessionId),
            'vendor_data' => $vendorData,
            'workflow_id' => strtolower($workflow),
            'url' => $url,
            // Unknown provider text is neither a local status nor safe public text.
            'status' => VerificationStatus::known($data['status']) ? $data['status'] : null,
        ];
    }

    /**
     * Discard the full decision immediately after extracting this reduced result.
     * Only this endpoint can confirm approval; create/callback/webhook statuses cannot.
     *
     * @return array{status:?string, approved:bool}
     */
    public function retrieveDecision(string $sessionId, string $vendorData, string $workflowId): array
    {
        $this->settings->requireCredentials();
        if (!self::isUuid($sessionId) || !self::isUuid($workflowId) || $vendorData === '') {
            throw self::invalidResponse();
        }
        try {
            $response = $this->request()->get(self::ENDPOINT . rawurlencode($sessionId) . '/decision/');
        } catch (\Throwable) {
            throw self::unavailable();
        }
        if ($response->status() !== 200) {
            throw self::unavailable();
        }
        $data = $this->decode($response);
        if (!is_string($data['session_id'] ?? null) || !self::sameUuid($sessionId, $data['session_id'])
            || !is_string($data['vendor_data'] ?? null) || !hash_equals($vendorData, $data['vendor_data'])
            || (array_key_exists('workflow_id', $data)
                && (!is_string($data['workflow_id']) || !self::sameUuid($workflowId, $data['workflow_id'])))
            || !is_string($data['status'] ?? null)) {
            throw self::invalidResponse();
        }
        $status = VerificationStatus::known($data['status']) ? $data['status'] : null;
        $approved = $status === VerificationStatus::APPROVED
            && ($data['environment'] ?? null) === 'live'
            && $this->hasApprovedStep($data['id_verifications'] ?? null)
            && $this->hasApprovedStep($data['liveness_checks'] ?? null)
            && $this->hasApprovedStep($data['face_matches'] ?? null);

        return ['status' => $status, 'approved' => $approved];
    }

    public static function isUuid(string $value): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $value) === 1;
    }

    public static function sameUuid(string $expected, string $actual): bool
    {
        return self::isUuid($actual) && hash_equals(strtolower($expected), strtolower($actual));
    }

    /** Validate both at ingestion and after decrypting, before exposing a navigation URL. */
    public static function isSafeSessionUrl(string $url): bool
    {
        if (strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        return ($host === 'didit.me' || str_ends_with($host, '.didit.me'))
            && strlen($host) <= 253
            && preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/', $host) === 1;
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->asJson()
            ->withHeaders(['x-api-key' => $this->settings->apiKey()])
            ->connectTimeout(5)->timeout(15)->withoutRedirecting();
    }

    /** @return array<string,mixed> */
    private function decode(Response $response): array
    {
        try {
            $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw self::invalidResponse();
        }
        if (!is_array($data) || array_is_list($data)) {
            throw self::invalidResponse();
        }
        return $data;
    }

    private function hasApprovedStep(mixed $items): bool
    {
        if (!is_array($items) || !array_is_list($items)) {
            return false;
        }
        foreach ($items as $item) {
            if (is_array($item) && ($item['status'] ?? null) === VerificationStatus::APPROVED) {
                return true;
            }
        }
        return false;
    }

    private static function unavailable(): VerificationException
    {
        return new VerificationException('认证服务暂时不可用，请稍后重试。', 503, 'REALNAME_PROVIDER_UNAVAILABLE');
    }

    private static function invalidResponse(): VerificationException
    {
        return new VerificationException('无法确认认证结果，请稍后刷新或联系站点管理员。', 503, 'REALNAME_INVALID_RESPONSE');
    }
}
