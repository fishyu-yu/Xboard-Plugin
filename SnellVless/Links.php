<?php

declare(strict_types=1);

namespace Plugin\SurgeVless;

use App\Utils\Helper;
use Symfony\Component\Yaml\Yaml;

final class Links
{
    public static function render($response, array $servers, string $format)
    {
        $entries = Snell::entries($servers, []);
        if (!$entries && in_array($format, ['egern', 'corduit'], true)) {
            return response('No compatible Snell nodes.', 422, ['Cache-Control' => 'private, no-store']);
        }
        if (!$entries) return $response;
        $response->header('Cache-Control', 'private, no-store');
        if ($format === 'corduit') {
            foreach ($entries as &$entry) {
                $entry['tag'] = $entry['name'];
                unset($entry['name']);
            }
            unset($entry);
            $response->setContent(Yaml::dump(['outbounds' => $entries], 4, 2));
            return $response->header('Content-Type', 'text/yaml');
        }
        if ($format === 'egern') {
            $items = [];
            foreach ($entries as $entry) {
                unset($entry['type'], $entry['udp']);
                $items[] = ['snell' => $entry];
            }
            $response->setContent(Yaml::dump(['proxies' => $items], 4, 2));
            return $response->header('Content-Type', 'text/yaml');
        }
        $content = base64_decode($response->getContent(), true);
        if ($content === false) return $response;
        $lines = $content === '' ? [] : [rtrim($content, "\r\n")];
        foreach ($entries as $entry) {
            $address = Helper::wrapIPv6($entry['server']) . ':' . $entry['port'];
            $psk = $entry['psk'];
            $authority = $format === 'shadowrocket' ? base64_encode("chacha20-ietf-poly1305:$psk@$address") : rawurlencode($psk) . '@' . $address;
            $lines[] = 'snell://' . $authority . '?version=6&mode=default' . ($format === 'shadowrocket' ? '&udp=1' : '') . '#' . rawurlencode($entry['name']);
        }
        $response->setContent(base64_encode(implode("\r\n", $lines) . "\r\n"));
        return $response;
    }
}
