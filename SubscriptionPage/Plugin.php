<?php

declare(strict_types=1);

namespace Plugin\SubscriptionPage;

use App\Services\Plugin\AbstractPlugin;
use App\Services\UserService;
use Plugin\SubscriptionPage\Support\BrowserRequest;
use Plugin\SubscriptionPage\Support\ClientImports;
use Plugin\SubscriptionPage\Support\NodeTypes;
use Plugin\SubscriptionPage\Support\PanelBranding;
use Plugin\SubscriptionPage\Support\QrCode;
use Plugin\SubscriptionPage\Support\SubscriptionData;
use Plugin\SubscriptionPage\Support\SubscriptionLinks;
use Plugin\SubscriptionPage\Support\ThemePage;

final class Plugin extends AbstractPlugin
{
    public function boot(): void
    {
        $this->listen('client.subscribe.before', function (): void {
            $request = request();
            if (!BrowserRequest::matches($request, app('protocols.flags'))) {
                return;
            }

            // Xboard's client middleware has already validated the subscription token.
            $user = $request->user();
            if ($user === null) {
                return;
            }

            $theme = ThemePage::settings();
            $brand = (string) ($this->getConfig('brand_name') ?: $theme['brand'] ?: admin_setting('app_name', 'Xboard'));
            $panelSetting = (string) admin_setting('app_url', '');
            $origin = $request->getSchemeAndHttpHost();
            $logo = PanelBranding::logoUrl($this->getConfig('logo_url') ?: $theme['logo'], $panelSetting, $origin)
                ?? PanelBranding::logoUrl((string) admin_setting('logo', ''), $panelSetting, $origin);
            $agent = $request->userAgent() ?? '';
            $restricted = filter_var($this->getConfig('browser_restriction', true), FILTER_VALIDATE_BOOLEAN)
                ? BrowserRequest::restrictedBrowser($agent, (string) $this->getConfig('restricted_browsers', 'WeChat,QQ,360,Baidu,Sogou'))
                : null;
            $android = !$restricted && preg_match('/android/i', $agent) === 1;
            $imageSources = PanelBranding::imageSources($logo);

            $nonce = base64_encode(random_bytes(18));
            $view = [
                'brand' => $brand,
                'restricted' => $restricted,
                'android' => $android,
                'defaultAppearance' => $theme['appearance'],
                'logo' => $logo,
                'notice' => $this->getConfig('notice', ''),
                'panelUrl' => SubscriptionLinks::panelUrl($this->getConfig('panel_url') ?: $panelSetting),
                'nonce' => $nonce,
                'styles' => file_get_contents(__DIR__ . '/resources/assets/page.css'),
                'script' => file_get_contents(__DIR__ . '/resources/assets/page.js'),
            ];
            if ($restricted === null) {
                $data = SubscriptionData::make(
                    $user->only(['u', 'd', 'transfer_enable', 'expired_at', 'plan_id', 'banned', 'speed_limit', 'device_limit']),
                    $user->plan?->name ?? '',
                    app(UserService::class)->getResetDay($user),
                    config('app.timezone', 'UTC')
                );
                $links = SubscriptionLinks::make($request);
                $link = $links['auto'];
                $link['qr'] = QrCode::dataUri($link['url']);
                $showDownload = filter_var($this->getConfig('show_android_download', true), FILTER_VALIDATE_BOOLEAN);
                $view += [
                    'subscription' => $data,
                    'link' => $link,
                    'origin' => $origin,
                    'imports' => ClientImports::make($links, $brand),
                    'packages' => ClientImports::ANDROID_PACKAGES,
                    'download' => $android && $showDownload
                        ? SubscriptionLinks::androidDownload((string) $this->getConfig('private_client_url', ''), $panelSetting)
                        : null,
                    'nodeTypes' => NodeTypes::forUser($user, $request),
                ];
            }
            $html = $this->view('page', $view)->render();

            $this->intercept(response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'private, no-store, no-cache, max-age=0, must-revalidate',
                'Pragma' => 'no-cache',
                'Vary' => 'Accept, User-Agent, Sec-Fetch-Dest, Sec-Fetch-Mode',
                'Referrer-Policy' => 'no-referrer',
                'X-Robots-Tag' => 'noindex, nofollow, noarchive',
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Content-Security-Policy' => "default-src 'none'; style-src 'nonce-{$nonce}'; script-src 'nonce-{$nonce}'; img-src {$imageSources}; connect-src 'none'; manifest-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            ]));
        });
    }
}
