<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage\Support;

final class ClientImports
{
    public const ANDROID_PACKAGES = [
        'whale' => 'com.follow.clash.dev',
        'v2rayng' => 'com.v2ray.ang',
        'sing-box' => 'io.nekohasekai.sfa',
        'flclash' => 'com.follow.clash',
        'hiddify' => 'app.hiddify.com',
    ];

    public static function make(array $links, string $brand): array
    {
        // App-specific schemes avoid collisions with other apps claiming clash://.
        // First-party URI references are listed in README.md.
        $clients = [
            'flclash' => [
                'label' => 'FlClash',
                'platforms' => ['android'],
                'url' => 'flclash://install-config?url=' . rawurlencode($links['clash']['url']),
            ],
            'sing-box' => [
                'label' => 'sing-box',
                'platforms' => ['android', 'ios'],
                'url' => 'sing-box://import-remote-profile?url=' . rawurlencode($links['sing-box']['url']) . '#' . rawurlencode($brand),
            ],
            'clash-party' => [
                'label' => 'Clash Party',
                'platforms' => ['windows'],
                'url' => 'mihomo://install-config?url=' . rawurlencode($links['clash']['url']),
            ],
            'clash-verge' => [
                'label' => 'Clash Verge Rev',
                'platforms' => ['macos', 'linux'],
                'url' => 'clash-verge://install-config?url=' . rawurlencode($links['clash']['url']),
            ],
            'surge' => [
                'label' => 'Surge',
                'platforms' => ['ios', 'macos'],
                'url' => 'surge:///install-config?url=' . rawurlencode($links['surge']['url']),
            ],
            'hiddify' => [
                'label' => 'Hiddify',
                'platforms' => ['android', 'ios', 'windows', 'macos', 'linux'],
                'url' => 'hiddify://import/' . $links['sing-box']['url'] . '#' . rawurlencode($brand),
                'unavailable' => parse_url($links['sing-box']['url'], PHP_URL_SCHEME) === 'https'
                    ? null : 'Hiddify 需要 HTTPS 订阅地址，请使用其他客户端或复制链接。',
            ],
            'v2rayng' => [
                'label' => 'v2rayNG',
                'platforms' => ['android'],
                // Android query parsing and v2rayNG's URLDecoder each decode once.
                'url' => 'v2rayng://install-config?url=' . rawurlencode(rawurlencode($links['auto']['url'])) . '#' . rawurlencode($brand),
            ],
            'stash' => [
                'label' => 'Stash',
                'platforms' => ['ios', 'macos'],
                'url' => 'stash://install-config?url=' . rawurlencode($links['stash']['url']),
            ],
            'quantumult-x' => [
                'label' => 'Quantumult X',
                'platforms' => ['ios'],
                // add-resource keeps existing resources rather than replacing the configuration.
                'url' => 'quantumult-x:///add-resource?remote-resource=' . rawurlencode(json_encode(
                    ['server_remote' => [$links['quantumult-x']['url']]],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                )),
            ],
        ];

        foreach ($clients as $id => &$client) {
            $client['unavailable'] ??= null;
            $client['icon'] = ClientIcons::dataUri($id);
            $client['icon_dark'] = in_array($id, ['clash-verge', 'clash-party'], true) ? ClientIcons::dataUri($id, true) : null;
            $client['icon_mask'] = ClientIcons::usesMask($id);
        }
        unset($client);

        return $clients;
    }
}
