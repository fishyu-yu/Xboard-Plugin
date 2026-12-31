<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Plugin\SubscriptionPage\Support\BrowserRequest;
use Plugin\SubscriptionPage\Support\ClientImports;
use Plugin\SubscriptionPage\Support\NodeTypes;
use Plugin\SubscriptionPage\Support\PanelBranding;
use Plugin\SubscriptionPage\Support\QrCode;
use Plugin\SubscriptionPage\Support\SubscriptionData;
use Plugin\SubscriptionPage\Support\SubscriptionLinks;

$passed = 0;
$failed = 0;
function check(bool $condition, string $message): void
{
    global $passed, $failed;
    if (!$condition) { $failed++; fwrite(STDERR, "FAIL: {$message}\n"); return; }
    $passed++;
    echo "PASS: {$message}\n";
}

$flags = app('protocols.flags');
check(BrowserRequest::matches(browserRequest(), $flags), 'Desktop browser selects HTML');
check(BrowserRequest::matches(browserRequest(headers: ['Sec-Fetch-Dest' => null, 'Sec-Fetch-Mode' => null]), $flags), 'Older browsers without fetch metadata select HTML');
foreach (['clash/1.0', 'ClashMetaForAndroid/2.11', 'FlClash/v0.8', 'sing-box/1.12', 'Hiddify/2.0', 'Surge iOS/3500', 'Shadowrocket/2.2', 'Stash/3.0', 'v2rayN/7.0'] as $agent) {
    check(!BrowserRequest::matches(browserRequest(headers: ['User-Agent' => $agent]), $flags), $agent . ' bypasses HTML even with browser Accept');
}
foreach (['*/*', 'text/*', 'application/json', 'text/plain', 'text/html;q=0,*/*;q=1', ''] as $accept) {
    check(!BrowserRequest::matches(browserRequest(headers: ['Accept' => $accept]), $flags), 'Non-HTML Accept bypasses page: ' . $accept);
}
foreach (['?raw=1', '?flag=meta', '?flag=sing-box', '?flag[]=meta', '?raw[]=1'] as $query) {
    check(!BrowserRequest::matches(browserRequest('https://example.com/s/token' . $query), $flags), 'Explicit / malformed controls bypass page: ' . $query);
}
check(!BrowserRequest::matches(browserRequest(headers: ['Sec-Fetch-Mode' => 'cors', 'Sec-Fetch-Dest' => 'empty']), $flags), 'Background fetch bypasses HTML');
$post = browserRequest(); $post->setMethod('POST');
check(!BrowserRequest::matches($post, $flags), 'Non-read requests bypass HTML');

$request = browserRequest('https://example.com/api/v1/client/subscribe?token=abc%2Bdef&types=vless%2Ctrojan&filter=HK');
$links = SubscriptionLinks::make($request);
parse_str(parse_url($links['clash']['url'], PHP_URL_QUERY), $query);
check($query === ['token' => 'abc+def', 'types' => 'vless,trojan', 'filter' => 'HK', 'raw' => '1', 'flag' => 'meta'], 'Token and filters survive RFC3986 link generation; Mihomo selects Meta');
check(str_starts_with(SubscriptionLinks::make(browserRequest('https://example.com/custom/path/token'))['auto']['url'], 'https://example.com/custom/path/token?'), 'Custom path token is preserved');
check(SubscriptionLinks::panelUrl('javascript:alert(1)') === null && SubscriptionLinks::panelUrl('https://u:p@example.com') === null, 'Unsafe panel URLs are rejected');

$imports = ClientImports::make($links, '品牌 + 名称');
check(count($imports) === 9, 'Nine client import integrations are available');
parse_str(parse_url($imports['v2rayng']['url'], PHP_URL_QUERY), $native);
check(urldecode($native['url']) === $links['auto']['url'], 'v2rayNG extra URLDecoder preserves plus signs and query parameters');
parse_str(explode('?', $imports['quantumult-x']['url'], 2)[1], $native);
check(json_decode($native['remote-resource'], true)['server_remote'] === [$links['quantumult-x']['url']], 'Quantumult X adds only the requested subscription resource');
$hiddify = parse_url($imports['hiddify']['url']);
check(substr($hiddify['path'], 1) . '?' . $hiddify['query'] === $links['sing-box']['url'], 'Hiddify path-form import preserves the complete nested URL');
check($imports['hiddify']['unavailable'] === null && ClientImports::make(SubscriptionLinks::make(browserRequest('http://example.com/s/token')), '')['hiddify']['unavailable'] !== null, 'Hiddify requires HTTPS without silently changing the subscription scheme');

$nodeUser = new FixtureUser();
check(NodeTypes::forUser($nodeUser, browserRequest()) === ['VLESS', 'Trojan', 'Hysteria 2'], 'Node labels come from current user available servers');
check(NodeTypes::forUser($nodeUser, browserRequest('https://example.com/s/token?types=vless%7Ctrojan&filter=HK')) === ['VLESS'], 'Node labels respect subscription type and keyword filters');
$nodeUser->servers[] = ['type' => 'vless'];
$nodeUser->servers[] = ['type' => '<script>'];
check(NodeTypes::forUser($nodeUser, browserRequest()) === ['VLESS', 'Trojan', 'Hysteria 2'], 'Node labels are deduplicated and unknown metadata is omitted');
$nodeUser->servers[] = ['type' => 'snell', 'name' => 'Snell HK'];
check(NodeTypes::forUser($nodeUser, browserRequest('https://example.com/s/token?types=snell')) === ['Snell'], 'Show Snell when selected and authorized');
\App\Services\Plugin\HookManager::registerFilter('client.subscribe.servers', fn ($servers) => array_filter($servers, fn ($server) => $server['type'] === 'trojan'));
check(NodeTypes::forUser($nodeUser, browserRequest()) === ['Trojan'], 'Node labels honor other subscription plugins permission filters');
\App\Services\Plugin\HookManager::reset();
$nodeUser->serverLookupFails = true;
check(NodeTypes::forUser($nodeUser, browserRequest()) === [], 'Unavailable node service returns no optional labels');
$missingNodes = subscriptionResponse(browserRequest(), $nodeUser);
check($missingNodes->getStatusCode() === 200 && !str_contains($missingNodes->getContent(), '<div class="node-types"'), 'Node lookup failure hides the whole section and keeps the page usable');

check(PanelBranding::logoUrl('/storage/logo.png', 'https://panel.example.com', 'https://sub.example.com') === 'https://panel.example.com/storage/logo.png', 'Panel logo path resolves against panel domain, not subscription domain');
check(PanelBranding::logoUrl('images/logo.svg', 'https://panel.example.com/app', 'https://sub.example.com') === 'https://panel.example.com/app/images/logo.svg', 'Relative logo path supports panels in a subdirectory');
check(PanelBranding::logoUrl('//cdn.example.com/logo.png', 'https://panel.example.com', 'http://sub.example.com') === 'https://cdn.example.com/logo.png', 'Protocol-relative logo uses panel scheme');
check(PanelBranding::logoUrl('/logo.png', '', 'https://sub.example.com') === 'https://sub.example.com/logo.png', 'No panel URL falls back to current request origin');
check(PanelBranding::logoUrl($fixtureLogo, '', 'https://sub.example.com') === $fixtureLogo, 'Embedded panel image is supported');
foreach (['', 'javascript:alert(1)', 'data:text/html;base64,PHNjcmlwdD4=', 'https://u:p@example.com/logo.png', "https://example.com/\r\nscript-src", 'https://example.com\\logo.png'] as $badLogo) {
    check(PanelBranding::logoUrl($badLogo, 'https://panel.example.com', 'https://sub.example.com') === null, 'Unsafe / empty logo is rejected: ' . json_encode($badLogo));
}
check(PanelBranding::imageSources('https://cdn.example.com:8443/logo.png?x=1#mark') === 'data: https://cdn.example.com:8443', 'Logo CSP allows only configured origin without image path or query');

$now = 1800000000;
$base = ['u' => 100, 'd' => 200, 'transfer_enable' => 1000, 'expired_at' => $now + 100, 'plan_id' => 1];
$data = SubscriptionData::make($base, 'Plan', 0, 'Asia/Shanghai', $now);
check($data['remaining'] === '700 B' && $data['usage_percent'] === 30.0 && $data['reset'] === '今日重置', 'Traffic, usage and today reset are computed correctly');
$nearExhausted = SubscriptionData::make(['u' => 99968, 'd' => 0, 'transfer_enable' => 100000] + $base, 'Plan', null, 'Asia/Shanghai', $now);
$exhausted = SubscriptionData::make(['u' => 800] + $base, 'Plan', null, 'Asia/Shanghai', $now);
check($nearExhausted['usage_percent'] === 99.9 && $nearExhausted['status'] === 'active' && $exhausted['usage_percent'] === 100, 'Near-exhausted traffic never rounds to a misleading full meter');
foreach ([['banned' => true, 'expected' => 'suspended'], ['expired_at' => 0, 'expected' => 'expired'], ['u' => 9999, 'expected' => 'exhausted'], ['plan_id' => null, 'transfer_enable' => 0, 'expected' => 'inactive'], ['expired_at' => null, 'expected' => 'active']] as $case) {
    $expected = $case['expected']; unset($case['expected']);
    $result = SubscriptionData::make(array_replace($base, $case), 'Plan', null, 'Asia/Shanghai', $now);
    check($result['status'] === $expected, 'Subscription state: ' . $expected);
    check($result['usage_percent'] >= 0 && $result['usage_percent'] <= 100, 'Traffic percentage stays within bounds: ' . $expected);
}
check(SubscriptionData::traffic(0) === '0 B' && SubscriptionData::traffic(1073741824) === '1 GB', 'Binary units and zero values format correctly');
$qr = QrCode::dataUri($links['auto']['url']);
check($qr !== null && str_starts_with(base64_decode(explode(',', $qr)[1]), '<?xml'), 'Local SVG QR generation succeeds');
check(QrCode::dataUri(str_repeat('a', 5000)) === null, 'Oversized QR payload degrades to copyable link');

$response = subscriptionResponse(browserRequest(), new FixtureUser());
check($response !== null && str_contains($response->getContent(), '星际漫游'), 'Official hook and interception snapshots render the Blade page');
check(str_contains($response->getContent(), '<span>NEXUS</span>') && str_contains($response->getContent(), $fixtureLogo) && str_contains($response->getContent(), 'href="https://example.com"'), 'Name, logo and user-center link automatically inherit panel settings');
$html = $response->getContent();
check(str_contains($html, 'role="meter"') && str_contains($html, 'aria-valuenow="22.7"') && str_contains($html, 'stroke-dashoffset="77.3"'), 'Meter shows used rather than remaining traffic');
check(str_contains($html, 'aria-valuetext="已用 22.7%，上传') && str_contains($html, 'class="traffic-breakdown">上传'), 'Meter exposes percentage and upload/download details to assistive technology');
check(str_contains($html, 'class="masked-url" dir="ltr">https://sub.example.com/••••••••••••</span>'), 'Masked preview contains the origin only');
$inactive = subscriptionResponse(browserRequest(), new FixtureUser(['plan_id' => null, 'transfer_enable' => 0], ''))->getContent();
check(str_contains($inactive, '暂无订阅') && !str_contains($inactive, 'role="meter"') && !str_contains($inactive, '设备限制'), 'No fabricated quota or device details for inactive users');
$longUrl = 'https://sub.example.com/s/' . str_repeat('a', 5000);
$longPage = subscriptionResponse(browserRequest($longUrl), new FixtureUser())->getContent();
check(str_contains($longPage, $longUrl . '?raw=1') && str_contains($longPage, '无法生成二维码') && !str_contains($longPage, 'id="show-qr"'), 'Unencodable URLs remain available without a broken QR button');
check($response->headers->get('Content-Type') === 'text/html; charset=UTF-8', 'Page response has HTML content type');
check(str_contains($response->headers->get('Cache-Control'), 'no-store'), 'Personal page is not cacheable');
check($response->headers->get('Referrer-Policy') === 'no-referrer', 'Panel navigation cannot leak subscription URL via referrer');
check(str_contains($response->headers->get('Content-Security-Policy'), "connect-src 'none'"), 'Page prevents script-driven network calls');
preg_match('/<script nonce="([^"]+)"/', $response->getContent(), $nonce);
check(isset($nonce[1]) && str_contains($response->headers->get('Content-Security-Policy'), "'nonce-{$nonce[1]}'"), 'CSP nonce authorizes the actual script');
check(subscriptionResponse(browserRequest(), null) === null, 'Missing authenticated user never renders a page');
check(subscriptionResponse(browserRequest('https://example.com/s/token?raw=1'), new FixtureUser()) === null, 'raw=1 never intercepts Xboard response');
check(subscriptionResponse(browserRequest(headers: ['User-Agent' => 'Clash/1.0']), new FixtureUser()) === null, 'Client request never intercepts Xboard response');
$escaped = subscriptionResponse(browserRequest(), new FixtureUser([], '<script>alert(1)</script>'), ['brand_name' => '"><img src=x onerror=alert(1)>', 'notice' => '<script>notice()</script>', 'panel_url' => 'javascript:alert(1)'])->getContent();
check(!str_contains($escaped, '<script>alert(1)</script>') && str_contains($escaped, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Plan names are escaped');
check(!str_contains($escaped, '<img src=x') && !str_contains($escaped, 'href="javascript:'), 'Brand, notice and configured URL cannot inject HTML');
$next = subscriptionResponse(browserRequest(), new FixtureUser(['banned' => true]));
check(str_contains($next->getContent(), '账户已停用') && !str_contains($next->getContent(), '&lt;script&gt;alert(1)'), 'Consecutive requests do not retain prior user data');

$originalPanelSettings = app('settings');
app()->instance('settings', ['app_name' => '新站点', 'app_url' => 'https://panel.example.com', 'logo' => '/assets/new-logo.svg']);
$inherited = subscriptionResponse(browserRequest(), new FixtureUser());
check(str_contains($inherited->getContent(), '<span>新站点</span>') && str_contains($inherited->getContent(), 'src="https://panel.example.com/assets/new-logo.svg"'), 'Next request reflects changed panel branding without plugin edits');
check(str_contains($inherited->headers->get('Content-Security-Policy'), 'img-src data: https://panel.example.com;'), 'Panel logo origin is permitted by page CSP');
$overridden = subscriptionResponse(browserRequest(), new FixtureUser(), ['brand_name' => '自定义品牌', 'logo_url' => 'https://cdn.example.com/brand.png', 'panel_url' => 'https://members.example.com']);
check(str_contains($overridden->getContent(), '<span>自定义品牌</span>') && str_contains($overridden->getContent(), 'src="https://cdn.example.com/brand.png"') && str_contains($overridden->getContent(), 'href="https://members.example.com"'), 'Explicit plugin branding overrides automatic defaults');
app()->instance('settings', ['app_name' => '无Logo站点', 'app_url' => 'https://panel.example.com', 'logo' => 'javascript:alert(1)']);
$withoutLogo = subscriptionResponse(browserRequest(), new FixtureUser());
check(!str_contains($withoutLogo->getContent(), '<img class="brand-logo"') && str_contains($withoutLogo->getContent(), '<span>无Logo站点</span>'), 'Invalid logo falls back to site name without rendering a broken image');
app()->instance('settings', $originalPanelSettings);

$androidRequest = fn () => browserRequest(headers: ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0']);
$androidHtml = subscriptionResponse($androidRequest(), new FixtureUser())->getContent();
check(str_contains($androidHtml, 'href="https://app.shenzhenluluuniversity.tech/#platforms"') && str_contains($androidHtml, 'rel="manifest"'), 'Android defaults to the public Whale download page');
check(!str_contains($response->getContent(), 'href="https://app.shenzhenluluuniversity.tech/'), 'Desktop responses have no Android download');
foreach (['iPhone', 'iPad', 'Macintosh'] as $apple) {
    $appleHtml = subscriptionResponse(browserRequest(headers: ['User-Agent' => "Mozilla/5.0 ($apple) Safari/605"]), new FixtureUser())->getContent();
    check(!str_contains($appleHtml, 'class="whale-download"') && !str_contains($appleHtml, 'rel="manifest"'), "$apple excludes Android download and detection");
}
app()->instance('settings', $originalPanelSettings + ['frontend_theme' => 'Whale', 'theme_Whale' => json_encode([
    'brand_name' => 'Ocean', 'logo_url' => '/wave.png', 'appearance' => 'light', 'secret' => 'never-render-this',
]), 'android_download_url' => '/apps/android']);
$themeHtml = subscriptionResponse($androidRequest(), new FixtureUser())->getContent();
check(str_contains($themeHtml, 'href="https://example.com/apps/android"') && str_contains($themeHtml, '<span>Ocean</span>') && str_contains($themeHtml, 'src="https://example.com/wave.png"') && str_contains($themeHtml, 'data-default-appearance="light"') && !str_contains($themeHtml, 'never-render-this'), 'Only public theme fields and the panel download are inherited');
$customHtml = subscriptionResponse($androidRequest(), new FixtureUser(), ['private_client_url' => 'https://apps.example.com/download?a=1&b=2'])->getContent();
check(str_contains($customHtml, 'href="https://apps.example.com/download?a=1&amp;b=2"'), 'Plugin download overrides panel without adding credentials');
foreach (['javascript:alert(1)', '//other.example', 'http://unsafe.example', 'https://u:p@unsafe.example/', 'https://bad.example\\path'] as $unsafe) {
    check(SubscriptionLinks::androidDownload($unsafe, 'https://example.com') === null, 'Reject unsafe client link: ' . $unsafe);
}
check(!str_contains(subscriptionResponse($androidRequest(), new FixtureUser(), ['show_android_download' => false])->getContent(), 'class="whale-download"'), 'Download recommendation can be disabled');
app()->instance('settings', $originalPanelSettings);
$webview = fn ($ua) => browserRequest('https://example.com/s/secret-placeholder', ['User-Agent' => 'Mozilla/5.0 Android Chrome/130 ' . $ua]);
foreach (['MicroMessenger/8 MQQBrowser/6', 'QQBrowser', 'QQ/8.8', 'QiHu', '360SE', '360EE', 'BaiduBrowser', 'BIDUBrowser', 'baiduboxapp', 'MetaSr', 'Sogou'] as $ua) {
    $blocked = subscriptionResponse($webview($ua), new FixtureUser())->getContent();
    check(str_contains($blocked, 'class="restricted"') && !preg_match('/secret-placeholder|星际漫游|<progress|class="qr-code"|<a class="client-button"|class="whale-download"|rel="manifest"/', $blocked), "$ua gets guidance without subscription content");
}
foreach (['UCBrowser', 'Maxthon', 'Safari/605', 'Edg/130', 'Firefox/130'] as $ua) {
    check(str_contains(subscriptionResponse($webview($ua), new FixtureUser())->getContent(), 'id="subscription-url"'), "$ua remains allowed");
}
check(str_contains(subscriptionResponse($webview('MicroMessenger'), new FixtureUser(), ['browser_restriction' => 'false'])->getContent(), 'id="subscription-url"'), 'Restriction switch works');
check(str_contains(subscriptionResponse($webview('UCWEB'), new FixtureUser(), ['restricted_browsers' => 'UC, Maxthon'])->getContent(), 'class="restricted"'), 'Restriction list can be customized');
check(subscriptionResponse(browserRequest('https://example.com/s/token?raw=1', ['User-Agent' => 'MicroMessenger']), new FixtureUser()) === null, 'Restriction never overrides native raw responses');
$manifest = (new \Plugin\SubscriptionPage\Controllers\ClientManifest())->show();
check(array_column(json_decode($manifest->getContent(), true)['related_applications'], 'id') === array_values(ClientImports::ANDROID_PACKAGES) && !str_contains($manifest->getContent(), 'token'), 'Public client manifest contains only fixed application metadata');

file_put_contents(__DIR__ . '/output/preview.html', $response->getContent());
file_put_contents(__DIR__ . '/output/qr.svg', base64_decode(explode(',', $qr)[1]));
echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
