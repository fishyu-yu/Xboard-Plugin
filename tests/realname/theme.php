<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Services\Plugin\PluginManager;
use Plugin\RealNameVerify\Controllers\VerificationController;
use Plugin\RealNameVerify\Plugin;
use Plugin\RealNameVerify\Support\ThemePage;

$checks = 0;
function themeCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function themeSettings(array $extra = []): void
{
    app()->instance('settings', array_replace([
        'app_name' => 'Panel Brand', 'frontend_theme' => 'Whale-Network', 'logo' => '/panel-logo.svg',
    ], $extra));
}

$plugin = new Plugin('real_name_verify');
$plugin->setConfig([]);
fixtureEnableRealname($plugin);
$controller = new VerificationController();
realnameRequest('/real-name-verify');

themeSettings();
$data = ThemePage::make();
themeCheck($data['brand'] === 'Panel Brand' && $data['logo'] === '/panel-logo.svg', 'panel branding supplies fallback metadata');
themeCheck($data['appearance'] === 'system' && $data['imageSources'] === "'self'", 'default appearance and logo CSP are conservative');
themeSettings(['app_name' => 'Whale Network']);
themeCheck(ThemePage::make()['brand'] === 'Whale Network Inc.', 'panel name uses the current merchant display name');
themeSettings(['theme_Whale-Network' => ['brand_name' => 'Whale Network']]);
themeCheck(ThemePage::make()['brand'] === 'Whale Network Inc.', 'legacy theme name uses the same merchant display name');
themeSettings(['theme_Whale-Network' => ['brand_name' => 'Whale Network Inc.']]);
themeCheck(ThemePage::make()['brand'] === 'Whale Network Inc.', 'existing merchant suffix is not doubled');
themeSettings(['theme_Whale-Network' => ['brand_name' => 'Whale Custom', 'logo_url' => 'https://cdn.example.test/brand.svg', 'appearance' => 'dark', 'api_key' => 'NEVER_EXPOSE_THEME_SECRET']]);
$data = ThemePage::make();
themeCheck($data['brand'] === 'Whale Custom' && $data['appearance'] === 'dark', 'active Whale configuration overrides site fallback');
themeCheck($data['logo'] === 'https://cdn.example.test/brand.svg' && $data['imageSources'] === "'self' https://cdn.example.test", 'custom HTTPS origin is the only added image permission');
$response = $controller->page();
$html = $response->getContent();
themeCheck(!str_contains($html, 'NEVER_EXPOSE_THEME_SECRET') && !str_contains($html, 'api_key'), 'whole theme configuration is never forwarded into the shell');
themeCheck(str_contains($html, 'Whale Custom') && str_contains($html, 'data-default-appearance="dark"'), 'shell contains the selected public brand and default appearance');
themeCheck(str_contains($response->headers->get('Content-Security-Policy'), "img-src 'self' https://cdn.example.test;"), 'logo origin is constrained in the actual page CSP');
themeCheck(str_contains($response->headers->get('Content-Security-Policy'), "connect-src 'self'"), 'theme integration does not broaden credential-bearing connections');
preg_match('/<script nonce="([^"]+)"/', $html, $nonce);
themeCheck(isset($nonce[1]) && str_contains($response->headers->get('Content-Security-Policy'), "'nonce-{$nonce[1]}'"), 'prepaint appearance script uses the response nonce');
themeCheck(strpos($html, "const key = 'whale-appearance'") < strpos($html, '<style'), 'appearance preference is applied before first stylesheet paint');
themeCheck(str_contains($html, 'role="menuitemradio"') && substr_count($html, 'role="menuitemradio"') === 3, 'appearance control has exactly three declared modes');
themeCheck(str_contains($html, 'href="/#/shop"') && str_contains($html, 'href="/#/orders"')
    && str_contains($html, 'href="/#/profile"'), 'verification shell links back to the actual Whale routes');

themeSettings(['theme_Whale-Network' => ['logo_url' => 'HTTPS://cdn.example.test/logo.svg']]);
themeCheck(ThemePage::make()['logo'] === 'HTTPS://cdn.example.test/logo.svg', 'HTTPS scheme validation is correctly case-insensitive');
themeSettings(['theme_Whale-Network' => json_encode(['brand_name' => 'JSON Brand', 'appearance' => 'light'])]);
$data = ThemePage::make();
themeCheck($data['brand'] === 'JSON Brand' && $data['appearance'] === 'light', 'theme setting JSON and decoded-array formats are supported');
themeSettings(['theme_Whale-Network' => '{broken']);
themeCheck(ThemePage::make()['brand'] === 'Panel Brand', 'broken optional theme JSON does not break the authentication page');
themeSettings(['frontend_theme' => 'Xboard', 'theme_Whale-Network' => ['brand_name' => 'Wrong Theme']]);
themeCheck(ThemePage::make()['brand'] === 'Panel Brand', 'inactive Whale configuration cannot override another theme');
themeCheck(ThemePage::make()['navigation'] === ['/#/dashboard' => '仪表盘'], 'other themes retain the common dashboard link');

foreach (['javascript:alert(1)', 'data:image/svg+xml,<svg/>', '//evil.example/logo.png', 'https://user:pass@cdn.example.test/logo.svg', "https://cdn.example.test/\nlogo.svg", 'https://cdn.example.test\\@evil.example/logo.svg', 'http://cdn.example.test/logo.png', 'relative/logo.svg'] as $url) {
    themeSettings(['theme_Whale-Network' => ['logo_url' => $url], 'logo' => '']);
    $data = ThemePage::make();
    themeCheck($data['logo'] === null && $data['imageSources'] === "'self'", 'unsafe logo cannot add a CSP source or executable URL');
}
themeSettings(['theme_Whale-Network' => ['logo_url' => "https://cdn.example.test/'nonce-attack'"], 'logo' => '']);
$response = $controller->page();
themeCheck(!str_contains($response->headers->get('Content-Security-Policy'), 'nonce-attack'), 'logo path is never concatenated into the CSP source expression');
themeSettings(['theme_Whale-Network' => ['brand_name' => '"><img src=x onerror=alert(1)>', 'appearance' => 'dark" onload="attack()']]);
$response = $controller->page();
$html = $response->getContent();
themeCheck(!str_contains($html, '<img src=x') && str_contains($html, '&lt;img'), 'custom brand is escaped, not inserted as HTML');
themeCheck(str_contains($html, 'data-default-appearance="system"'), 'unknown appearance strings cannot inject attributes');
themeCheck(str_contains($html, 'm26 31-3 6 7-3M35 31h2'), 'local original Whale logo fallback is included without an external fetch');

echo $checks . ' Whale appearance/branding checks passed.' . PHP_EOL;
