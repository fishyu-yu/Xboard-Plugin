<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class BrowserRequest
{
    /** Explicit formats and native clients always retain Xboard's original response. */
    public static function matches(Request $request, array $clientFlags = []): bool
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        // Do not interpret malformed array inputs or override an explicit format.
        $raw = $request->input('raw');
        $flag = $request->input('flag');
        if (is_array($raw) || in_array($raw, [1, '1', true], true)
            || ($flag !== null && $flag !== '')) {
            return false;
        }

        $agent = strtolower($request->userAgent() ?? '');
        foreach ($clientFlags as $clientFlag) {
            if (is_string($clientFlag) && $clientFlag !== ''
                && str_contains($agent, strtolower($clientFlag))) {
                return false;
            }
        }

        $destination = $request->header('Sec-Fetch-Dest');
        $mode = $request->header('Sec-Fetch-Mode');
        if (($destination !== null && $destination !== 'document')
            || ($mode !== null && $mode !== 'navigate')) {
            return false;
        }

        // */* is common in subscription clients and must never select the webpage.
        $html = AcceptHeader::fromString($request->header('Accept', ''))->all()['text/html'] ?? null;

        return $html !== null && $html->getQuality() > 0;
    }
}
