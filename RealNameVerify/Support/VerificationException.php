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
    ) {
        parent::__construct($message);
    }
}
