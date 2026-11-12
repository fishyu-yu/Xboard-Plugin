<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

final class PanelBranding
{
    /** Resolve local panel assets against the panel URL, not the subscription domain. */
    public static function logoUrl(string $value, string $panelUrl, string $requestOrigin): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('~\Adata:image/(?:png|jpeg|gif|webp|svg\+xml);base64,([A-Za-z0-9+/=]+)\z~', $value, $matches)) {
            return base64_decode($matches[1], true) !== false ? $value : null;
        }

        if (preg_match('~[\x00-\x20\x7f\\\\]~', $value) || str_starts_with($value, 'data:')) {
            return null;
        }

        $base = SubscriptionLinks::panelUrl($panelUrl) ?? $requestOrigin;
        try {
            $base = (new Uri($base))->withQuery('')->withFragment('');
            $base = $base->withPath(rtrim($base->getPath(), '/') . '/');
            $url = (string) UriResolver::resolve($base, new Uri($value));
        } catch (\InvalidArgumentException $exception) {
            return null;
        }

        return SubscriptionLinks::panelUrl($url);
    }

    /** Only allow the configured logo's origin in addition to the local QR data URI. */
    public static function imageSources(?string $logo): string
    {
        if ($logo === null || str_starts_with($logo, 'data:')) {
            return 'data:';
        }

        $origin = (new Uri($logo))->withPath('')->withQuery('')->withFragment('');

        return 'data: ' . (string) $origin;
    }
}
