<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Controllers;

use Plugin\SubscriptionPage\Support\ClientImports;
use Symfony\Component\HttpFoundation\Response;

final class ClientManifest
{
    public function show(): Response
    {
        // Never let the browser use a credential-bearing subscription URL as the app start URL.
        return response(json_encode([
            'name' => '订阅展示页',
            'start_url' => '/',
            'related_applications' => array_map(
                static fn (string $id): array => ['platform' => 'play', 'id' => $id],
                array_values(ClientImports::ANDROID_PACKAGES)
            ),
        ], JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/manifest+json',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
