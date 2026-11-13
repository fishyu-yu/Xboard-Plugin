<?php

declare(strict_types=1);

// Offline onboarding checks for the soft-dashboard/exit path. Every host, token, and
// user below is fictional; no server, network, browser, or real credential is used.

require __DIR__ . '/bootstrap.php';

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Plugin\RealNameVerify\Controllers\VerificationController;
use Plugin\RealNameVerify\Middleware\InjectThemeGuard;
use Plugin\RealNameVerify\Plugin;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\Settings;

$checks = 0;
function onboardingCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    ++$checks;
    echo 'PASS: ' . $message . PHP_EOL;
}

/** Write a temporary plugin record so Runtime::settings() sees the requested policy. */
function onboardingEnable(array $config = []): void
{
    $plugin = new Plugin(Runtime::CODE);
    $plugin->setConfig($config);
    fixtureEnableRealname($plugin);
}

/** Run the real middleware against an actual Request/Response pair. */
function onboardingInject(): string
{
    $guard = new InjectThemeGuard();
    $response = $guard->handle(
        Request::create('https://panel.example.test/', 'GET'),
        static fn (): Response => new Response(
            '<!doctype html><html><head><title>Fixture panel</title></head><body><div id="app"></div></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8']
        )
    );
    $content = $response->getContent();
    if (!is_string($content)) throw new RuntimeException('The guard response does not have a string body.');
    return $content;
}

function onboardingGuardTag(string $html): string
{
    if (preg_match('~<script\b[^>]*\bdata-realname-guard\b[^>]*>~i', $html, $match) !== 1) {
        throw new RuntimeException('The root page did not receive the RealNameVerify guard script.');
    }
    return $match[0];
}

function onboardingAttribute(string $tag, string $name): ?string
{
    if (preg_match('~\b' . preg_quote($name, '~') . '="([^"]*)"~', $tag, $match) !== 1) return null;
    return html_entity_decode($match[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function onboardingClearKeys(string $tag): array
{
    $raw = onboardingAttribute($tag, 'data-clear-keys');
    $keys = $raw === null ? null : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($keys)) throw new RuntimeException('The guard script has no JSON data-clear-keys attribute.');
    return $keys;
}

function onboardingAssertGuard(string $html, string $expected): void
{
    $tag = onboardingGuardTag($html);
    onboardingCheck(onboardingAttribute($tag, 'data-allow-dashboard') === $expected,
        'guard exposes data-allow-dashboard="' . $expected . '"');
    $keys = onboardingClearKeys($tag);
    onboardingCheck(in_array('auth_data', $keys, true) && in_array('token', $keys, true),
        'guard data-clear-keys clears theme auth_data and token');
}

onboardingCheck((new Settings([]))->allowDashboard() === true, 'allowDashboard defaults to true when absent');
onboardingCheck((new Settings(['allow_dashboard' => '0']))->allowDashboard() === false, 'allowDashboard treats "0" as disabled');
onboardingCheck((new Settings(['allow_dashboard' => false]))->allowDashboard() === false, 'allowDashboard treats boolean false as disabled');
onboardingCheck((new Settings(['allow_dashboard' => '1']))->allowDashboard() === true, 'allowDashboard treats "1" as enabled');
onboardingCheck((new Settings(['allow_dashboard' => true]))->allowDashboard() === true, 'allowDashboard treats boolean true as enabled');

onboardingEnable();
onboardingAssertGuard(onboardingInject(), '1');
onboardingEnable(['allow_dashboard' => '0']);
onboardingAssertGuard(onboardingInject(), '0');
onboardingEnable(['allow_dashboard' => false]);
onboardingAssertGuard(onboardingInject(), '0');
onboardingEnable(['allow_dashboard' => '1']);
onboardingAssertGuard(onboardingInject(), '1');

$manifestPath = dirname(__DIR__, 2) . '/RealNameVerify/config.json';
$manifestRaw = file_get_contents($manifestPath);
onboardingCheck(is_string($manifestRaw), 'plugin manifest config.json is readable');
$manifest = json_decode((string) $manifestRaw, true, 512, JSON_THROW_ON_ERROR);
$definition = $manifest['config']['allow_dashboard'] ?? null;
onboardingCheck(is_array($definition), 'plugin manifest documents allow_dashboard');
onboardingCheck(($definition['type'] ?? null) === 'boolean', 'allow_dashboard is declared as a boolean');
onboardingCheck(array_key_exists('default', $definition) && $definition['default'] === true, 'config.json allow_dashboard default is true');
$defaults = [];
foreach ($manifest['config'] as $name => $item) {
    if (is_array($item) && array_key_exists('default', $item)) $defaults[$name] = $item['default'];
}
onboardingCheck((new Settings($defaults))->allowDashboard() === true, 'shipped manifest defaults keep dashboard access on');

onboardingEnable();
$page = (new VerificationController())->page();
$html = $page->getContent();
onboardingCheck($page->getStatusCode() === 200 && is_string($html), 'verification page renders locally');
onboardingCheck(preg_match('~<footer\b[^>]*class="page-footer".*?</footer>~s', $html, $footer) === 1,
    'verification page still renders its footer');
$footerHtml = $footer[0];
onboardingCheck(str_contains($footerHtml, 'footer-actions'), 'footer keeps the actions container');
onboardingCheck(preg_match('~<button\b[^>]*\bid="footer-logout"[^>]*>~', $footerHtml, $button) === 1,
    'footer renders the logout control');
onboardingCheck(str_contains($button[0], 'type="button"'), 'footer logout is a plain button, not a navigation link');
onboardingCheck(str_contains($footerHtml, '退出登录'), 'footer logout is labelled for unverified users');
onboardingCheck(str_contains($html, "byId('footer-logout')"), 'inline page script binds the footer logout control');
onboardingCheck(preg_match('~<script\b[^>]*\bid="realname-boot"[^>]*>(.*?)</script>~s', $html, $bootMatch) === 1,
    'verification page keeps its boot JSON');
$boot = json_decode($bootMatch[1], true, 512, JSON_THROW_ON_ERROR);
onboardingCheck(($boot['loginUrl'] ?? null) === '/#/login', 'boot JSON keeps a local login/logout target');
onboardingCheck(in_array('auth_data', $boot['clearKeys'] ?? [], true) && in_array('token', $boot['clearKeys'] ?? [], true),
    'boot JSON clears theme auth_data and token on logout');

echo PHP_EOL . $checks . ' onboarding/dashboard/exit checks passed.' . PHP_EOL;
