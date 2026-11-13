<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * Minimal identity snapshot taken from a Didit decision. Only these five fields ever leave the
 * provider payload; images, portraits, addresses and full reports are discarded immediately.
 * The snapshot is encrypted with APP_KEY before it is written to the plugin table.
 */
final class IdentityVault
{
    private const LIMITS = [
        'name' => 190, 'first_name' => 96, 'last_name' => 96,
        'id_number' => 64, 'id_type' => 64,
        'country' => 96, 'country_code' => 8, 'birth_date' => 32,
    ];

    /** @return array<string,string> */
    public static function extract(array $decision): array
    {
        $identity = [];
        foreach (self::idVerifications($decision) as $item) {
            $name = self::text($item['full_name'] ?? null, 'name')
                ?? self::joinName($item['first_name'] ?? null, $item['last_name'] ?? null);
            $number = self::text($item['document_number'] ?? null, 'id_number')
                ?? self::text($item['personal_number'] ?? null, 'id_number');
            if ($name === null && $number === null) {
                continue; // Not the report that carries document identity; keep scanning.
            }
            $identity = [
                'name' => $name,
                'first_name' => self::text($item['first_name'] ?? null, 'first_name'),
                'last_name' => self::text($item['last_name'] ?? null, 'last_name'),
                'id_number' => $number,
                'id_type' => self::text($item['document_type'] ?? null, 'id_type'),
                'country' => self::text($item['issuing_state_name'] ?? null, 'country'),
                'country_code' => strtoupper((string) (self::text($item['issuing_state'] ?? null, 'country_code') ?? '')),
                'birth_date' => self::text($item['date_of_birth'] ?? null, 'birth_date'),
            ];
            return array_filter($identity, static fn (?string $value): bool => $value !== null && $value !== '');
        }
        return [];
    }

    /** Encryption failure must not block a provider state update; the snapshot is simply not kept. */
    public static function encrypt(array $identity): ?string
    {
        if ($identity === []) {
            return null;
        }
        try {
            return Crypt::encryptString(json_encode($identity, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } catch (\Throwable) {
            return null;
        }
    }

    /** Tolerant read for the admin panel: a rotated APP_KEY must never break the whole list. */
    public static function decrypt(?string $ciphertext): ?array
    {
        if (!is_string($ciphertext) || $ciphertext === '') {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($ciphertext), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($data) || array_is_list($data)) {
            return null;
        }
        $safe = [];
        foreach (self::LIMITS as $key => $limit) {
            $value = $data[$key] ?? null;
            if (is_string($value) && $value !== '' && strlen($value) <= $limit && !self::hasControlCharacters($value)) {
                $safe[$key] = $value;
            }
        }
        return $safe === [] ? null : $safe;
    }

    public static function summary(?array $identity): ?string
    {
        if ($identity === null) {
            return null;
        }
        $parts = array_values(array_filter([
            $identity['id_type'] ?? null,
            $identity['country'] ?? null,
        ], static fn (?string $value): bool => is_string($value) && $value !== ''));
        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** @return array<int,array<string,mixed>> */
    private static function idVerifications(array $decision): array
    {
        $items = $decision['id_verifications'] ?? null;
        if (!is_array($items) || !array_is_list($items)) {
            return [];
        }
        $approved = [];
        foreach ($items as $item) {
            if (is_array($item) && ($item['status'] ?? null) === VerificationStatus::APPROVED) {
                $approved[] = $item;
            }
        }
        return $approved;
    }

    private static function text(mixed $value, string $key): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = preg_replace('/\s+/u', ' ', trim((string) $value));
        if (!is_string($value) || $value === '' || self::hasControlCharacters($value)) {
            return null;
        }
        return mb_substr($value, 0, self::LIMITS[$key]);
    }

    private static function joinName(mixed $first, mixed $last): ?string
    {
        $parts = array_filter([
            self::text($first, 'first_name'),
            self::text($last, 'last_name'),
        ], static fn (?string $value): bool => $value !== null);
        return $parts === [] ? null : self::text(implode(' ', $parts), 'name');
    }

    private static function hasControlCharacters(string $value): bool
    {
        return preg_match('/[\x00-\x1f\x7f]/', $value) === 1;
    }
}
