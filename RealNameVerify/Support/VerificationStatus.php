<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

/** Exact Didit status values. An unrecognised value must never grant access. */
final class VerificationStatus
{
    public const NOT_STARTED = 'Not Started';
    public const IN_PROGRESS = 'In Progress';
    public const IN_REVIEW = 'In Review';
    public const APPROVED = 'Approved';
    public const DECLINED = 'Declined';
    public const ABANDONED = 'Abandoned';
    public const EXPIRED = 'Expired';
    public const AWAITING_USER = 'Awaiting User';
    public const RESUBMITTED = 'Resubmitted';
    public const KYC_EXPIRED = 'Kyc Expired';

    public static function known(string $status): bool
    {
        return in_array($status, [
            self::NOT_STARTED, self::IN_PROGRESS, self::IN_REVIEW, self::APPROVED,
            self::DECLINED, self::ABANDONED, self::EXPIRED, self::AWAITING_USER,
            self::RESUBMITTED, self::KYC_EXPIRED,
        ], true);
    }

    public static function approved(?string $status): bool
    {
        return $status === self::APPROVED;
    }

    public static function publicState(?string $status): string
    {
        return match ($status) {
            null => 'unverified',
            self::NOT_STARTED, self::IN_PROGRESS, self::AWAITING_USER, self::RESUBMITTED => 'pending',
            self::IN_REVIEW => 'review',
            self::APPROVED => 'approved',
            self::DECLINED => 'declined',
            self::ABANDONED => 'abandoned',
            self::EXPIRED, self::KYC_EXPIRED => 'expired',
            default => 'error',
        };
    }

    public static function canStart(?string $status): bool
    {
        return in_array($status, [null, self::DECLINED, self::ABANDONED, self::EXPIRED, self::KYC_EXPIRED], true);
    }

    public static function canResume(?string $status): bool
    {
        return in_array($status, [self::NOT_STARTED, self::IN_PROGRESS, self::AWAITING_USER, self::RESUBMITTED], true);
    }
}
