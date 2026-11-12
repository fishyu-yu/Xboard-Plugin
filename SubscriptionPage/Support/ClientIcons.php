<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

final class ClientIcons
{
    private const FILES = [
        'flclash' => 'flclash.svg', 'sing-box' => 'sing-box.svg',
        'clash-party' => 'clash-party.png',
        'clash-verge' => 'clash-verge.svg', 'hiddify' => 'hiddify.svg',
        'v2rayng' => 'v2rayng.png', 'surge' => 'surge.png',
        'stash' => 'stash.png', 'quantumult-x' => 'quantumult-x.png',
    ];

    private const DARK_FILES = [
        'clash-party' => 'clash-party-dark.png',
        'clash-verge' => 'clash-verge-dark.svg',
    ];

    public static function dataUri(string $client, bool $dark = false): ?string
    {
        if (!isset(self::FILES[$client])) {
            return null;
        }
        $filename = $dark && isset(self::DARK_FILES[$client]) ? self::DARK_FILES[$client] : self::FILES[$client];
        $path = dirname(__DIR__) . '/resources/assets/clients/' . $filename;
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $content = file_get_contents($path);

        $mime = str_ends_with($filename, '.svg') ? 'image/svg+xml' : 'image/png';

        return $content !== false ? 'data:' . $mime . ';base64,' . base64_encode($content) : null;
    }

    public static function usesMask(string $client): bool
    {
        return in_array($client, ['v2rayng', 'surge', 'stash', 'quantumult-x'], true);
    }
}
