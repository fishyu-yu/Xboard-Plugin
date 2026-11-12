<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class QrCode
{
    public static function dataUri(string $url): ?string
    {
        try {
            $renderer = new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd());
            $svg = (new Writer($renderer))->writeString($url, 'UTF-8');

            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        } catch (\BaconQrCode\Exception\ExceptionInterface $exception) {
            // Very long URLs must not prevent access to the copyable subscription link.
            return null;
        }
    }
}
