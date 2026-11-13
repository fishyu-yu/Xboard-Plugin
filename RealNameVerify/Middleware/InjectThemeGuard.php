<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Middleware;

use Closure;
use Illuminate\Http\Request;
use Plugin\RealNameVerify\Support\Runtime;
use Symfony\Component\HttpFoundation\Response;

/** Inject a same-origin bridge; do not patch theme files or depend on Vue private instances. */
final class InjectThemeGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (!in_array($request->method(), ['GET', 'HEAD'], true) || trim($request->path(), '/') !== ''
            || $response->getStatusCode() !== 200
            || !str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html')
            || $response->headers->has('Content-Encoding') || !method_exists($response, 'getContent')) return $response;

        $settings = Runtime::settings();
        if ($settings === null || !$settings->themeGuardEnabled()) return $response;
        $html = $response->getContent();
        if (!is_string($html) || stripos($html, '<head') === false || str_contains($html, 'data-realname-guard')) return $response;

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $options = $settings->authOptions();
        $nonce = '';
        // Reuse an existing authorised nonce without weakening the site's CSP.
        if (preg_match('~<script\b[^>]*\bnonce\s*=\s*([\'\"])([^\'\"]+)\1~i', $html, $match)
            && preg_match('~^[A-Za-z0-9+/_=-]{8,256}$~D', $match[2])) $nonce = $match[2];
        elseif (preg_match("~'nonce-([A-Za-z0-9+/_=-]{8,256})'~", (string) $response->headers->get('Content-Security-Policy'), $match)) $nonce = $match[1];
        $nonceAttribute = $nonce === '' ? '' : ' nonce="' . $escape($nonce) . '"';
        $script = '<link rel="stylesheet" href="' . Runtime::PAGE . '/guard.css?v=' . Runtime::VERSION . '">' . "\n"
            . '<script data-realname-guard src="' . Runtime::PAGE . '/guard.js?v=' . Runtime::VERSION . '"'
            . $nonceAttribute . ' data-api-base="' . Runtime::API . '" data-verify-url="' . Runtime::PAGE . '"'
            . ' data-token-keys="' . $escape(json_encode($options['tokenKeys'], JSON_THROW_ON_ERROR)) . '"'
            . ' data-read-cookie="' . ($options['readAuthCookie'] ? '1' : '0') . '"'
            . ' data-read-window="' . ($options['readWindowAuth'] ? '1' : '0') . '"'
            . ' data-allow-dashboard="' . ($settings->allowDashboard() ? '1' : '0') . '"'
            . ' data-clear-keys="' . $escape(json_encode($settings->clearKeys(), JSON_THROW_ON_ERROR)) . '"></script>';
        $html = preg_replace_callback('~<head\b[^>]*>~i', static fn (array $match): string => $match[0] . "\n" . $script, $html, 1);
        if (!is_string($html)) return $response;
        $response->setContent($html);
        $response->headers->remove('Content-Length');
        $response->headers->remove('ETag');
        $response->headers->remove('Last-Modified');
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-RealName-Verify', Runtime::VERSION);
        return $response;
    }
}
