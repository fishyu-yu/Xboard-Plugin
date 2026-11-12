<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use Plugin\RealNameVerify\ThirdParty\Didit\Exception\ConfigurationException;
use Plugin\RealNameVerify\ThirdParty\Didit\Exception\WebhookVerificationException;
use Plugin\RealNameVerify\ThirdParty\Didit\Webhooks\Webhook;

/** Strong signatures only; the pinned SDK implements lossless Python-compatible V2 canonicalization. */
final class DiditWebhook
{
    private const MAX_BODY_BYTES = 1048576;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array{event_id:string, session_id:string, vendor_data:string, workflow_id:string}|null
     *         Null means an authenticated test or non-live event; never an approval.
     */
    public function verify(string $rawBody, array $headers): ?array
    {
        if (strlen($rawBody) > self::MAX_BODY_BYTES) {
            throw new VerificationException('认证回调内容过大。', 413, 'REALNAME_WEBHOOK_TOO_LARGE');
        }
        try {
            // This read only bounds the supported typed-event branches. It is NOT signature
            // canonicalization; the original bytes are always passed unchanged to the SDK.
            $shape = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw self::invalid();
        }
        if (!is_array($shape) || !in_array($shape['webhook_type'] ?? null, ['status.updated', 'data.updated'], true)) {
            throw self::invalid();
        }
        unset($shape);
        try {
            $event = Webhook::verify(
                $rawBody,
                $headers,
                $this->settings->webhookSecret(),
                tolerance: 300,
                allowSimple: false,
            );
        } catch (ConfigurationException) {
            throw new VerificationException('实名认证回调密钥尚未配置。', 503, 'REALNAME_NOT_CONFIGURED');
        } catch (WebhookVerificationException) {
            throw self::invalid();
        } catch (\Throwable) {
            throw self::invalid();
        }
        if (!$event->bodyAuthenticated()) {
            throw self::invalid();
        }
        if ($this->isTestDelivery($headers) || $event->environment !== 'live') {
            return null;
        }
        $id = $event->get('event_id');
        $session = $event->get('session_id');
        $vendor = $event->get('vendor_data');
        $workflow = $event->get('workflow_id');
        if (!is_string($id) || preg_match('/\A[A-Za-z0-9_.:-]{1,191}\z/', $id) !== 1
            || !is_string($session) || !DiditClient::isUuid($session)
            || !is_string($vendor) || preg_match('/\A[0-9a-f]{64}\z/', $vendor) !== 1
            || !is_string($workflow) || !DiditClient::isUuid($workflow)) {
            throw self::invalid();
        }
        // Do not return status, decision, metadata, documents or any other payload field.
        return [
            'event_id' => $id,
            'session_id' => strtolower($session),
            'vendor_data' => $vendor,
            'workflow_id' => strtolower($workflow),
        ];
    }

    private function isTestDelivery(array $headers): bool
    {
        foreach ($headers as $name => $values) {
            if (strtolower((string) $name) !== 'x-didit-test-webhook') {
                continue;
            }
            foreach (is_array($values) ? $values : [$values] as $value) {
                if (is_string($value) && strtolower(trim($value)) === 'true') {
                    return true;
                }
            }
        }
        return false;
    }

    private static function invalid(): VerificationException
    {
        return new VerificationException('认证回调签名、时间戳或格式无效。', 400, 'REALNAME_WEBHOOK_INVALID');
    }
}
