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
        } catch (\Throwable $error) {
            throw ProviderFailure::transport($error, 'create_session');
        }
        if ($response->status() !== 201) {
            throw ProviderFailure::http($response->status(), 'create_session');
        }
        $data = $this->decode($response, 'create_session');
        $sessionId = $data['session_id'] ?? null;
        $url = $data['url'] ?? null;
        if (!is_string($sessionId) || !self::isUuid($sessionId)
            || !is_string($url) || !self::isSafeSessionUrl($url)
            || !is_string($data['workflow_id'] ?? null) || !self::sameUuid($workflow, $data['workflow_id'])
            || !is_string($data['vendor_data'] ?? null) || !hash_equals($vendorData, $data['vendor_data'])
            || !is_string($data['status'] ?? null)) {
            throw ProviderFailure::invalidResponse('create_session', $response->status());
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
     * @return array{status:?string, approved:bool, environment:?string, identity:array<string,string>}
     */
    public function retrieveDecision(string $sessionId, string $vendorData, string $workflowId): array
    {
        $this->settings->requireCredentials();
        if (!self::isUuid($sessionId) || !self::isUuid($workflowId) || $vendorData === '') {
            throw ProviderFailure::invalidResponse('retrieve_decision');
        }
        try {
            $response = $this->request()->get(self::ENDPOINT . rawurlencode($sessionId) . '/decision/');
        } catch (\Throwable $error) {
            throw ProviderFailure::transport($error, 'retrieve_decision');
        }
        if ($response->status() !== 200) {
            throw ProviderFailure::http($response->status(), 'retrieve_decision');
        }
        $data = $this->decode($response, 'retrieve_decision');
        if (!is_string($data['session_id'] ?? null) || !self::sameUuid($sessionId, $data['session_id'])
            || !is_string($data['vendor_data'] ?? null) || !hash_equals($vendorData, $data['vendor_data'])
            || (array_key_exists('workflow_id', $data)
                && (!is_string($data['workflow_id']) || !self::sameUuid($workflowId, $data['workflow_id'])))
            || !is_string($data['status'] ?? null)) {
            throw ProviderFailure::invalidResponse('retrieve_decision', $response->status());
        }
        $status = VerificationStatus::known($data['status']) ? $data['status'] : null;
        $environment = is_string($data['environment'] ?? null) && in_array($data['environment'], ['live', 'sandbox'], true)
            ? $data['environment'] : null;
        $live = $environment === 'live';
        $sandboxAccepted = $environment === 'sandbox' && $this->settings->acceptSandboxApprovals();
        $approved = $status === VerificationStatus::APPROVED
            && ($live || $sandboxAccepted)
            && $this->hasApprovedStep($data['id_verifications'] ?? null)
            && $this->hasApprovedStep($data['liveness_checks'] ?? null)
            && $this->hasApprovedStep($data['face_matches'] ?? null);
        // Only the minimal identity snapshot leaves this method; images and full reports are dropped here.
        $identity = IdentityVault::extract($data);

        return ['status' => $status, 'approved' => $approved, 'environment' => $environment, 'identity' => $identity];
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
    private function decode(Response $response, string $operation): array
    {
        try {
            $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ProviderFailure::invalidResponse($operation, $response->status());
        }
        if (!is_array($data) || array_is_list($data)) {
            throw ProviderFailure::invalidResponse($operation, $response->status());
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
}
