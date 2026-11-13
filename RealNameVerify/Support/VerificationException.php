<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

/** Only user-safe messages belong here; never include a provider response or a secret. */
final class VerificationException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 503,
        public readonly string $errorCode = 'REALNAME_UNAVAILABLE',
        private readonly array $diagnostic = [],
    ) {
        parent::__construct($message);
    }

    /** A hard allowlist: never serialize a response body, URL, session, key or exception message. */
    public function diagnostics(): array
    {
        $safe = [];
        $allowed = [
            'operation' => ['create_session', 'retrieve_decision', 'encrypt_session'],
            'category' => ['authentication', 'authorization', 'request', 'billing', 'resource', 'method',
                'conflict', 'rate_limit', 'redirect', 'provider', 'unexpected_status', 'connection',
                'dns', 'timeout', 'tls', 'client', 'response_validation', 'local_validation', 'local_encryption'],
            'api_version' => ['v3'],
        ];
        foreach ($allowed as $key => $values) {
            if (in_array($this->diagnostic[$key] ?? null, $values, true)) $safe[$key] = $this->diagnostic[$key];
        }
        $status = $this->diagnostic['provider_http_status'] ?? null;
        if (is_int($status) && $status >= 100 && $status <= 599) $safe['provider_http_status'] = $status;
        $errno = $this->diagnostic['curl_errno'] ?? null;
        if (is_int($errno) && in_array($errno, [5, 6, 7, 28, 35, 51, 52, 55, 56, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91], true)) $safe['curl_errno'] = $errno;
        return $safe;
    }
}
