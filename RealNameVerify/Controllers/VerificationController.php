<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Plugin\RealNameVerify\Support\Responses;
use Plugin\RealNameVerify\Support\Runtime;
use Plugin\RealNameVerify\Support\ThemePage;
use Plugin\RealNameVerify\Support\Verification;
use Plugin\RealNameVerify\Support\VerificationException;

final class VerificationController extends Controller
{
    public function page()
    {
        $settings = Runtime::settings();
        abort_unless($settings !== null, 404);
        $nonce = base64_encode(random_bytes(18));
        $appearance = ThemePage::make();
        $brand = $appearance['brand'];
        $boot = [
            'apiBase' => Runtime::API,
            'panelUrl' => '/#/dashboard', 'loginUrl' => '/#/login', 'logoutUrl' => '',
            'privacyUrl' => $settings->privacyUrl(),
            'brand' => $brand, 'clearKeys' => $settings->clearKeys(),
        ] + $settings->authOptions();
        // Nothing about the user, API key, webhook secret, or session URL is rendered in this shell.
        return response()->view('RealNameVerify::verify', [
            'brand' => $brand, 'nonce' => $nonce,
            'logo' => $appearance['logo'], 'defaultAppearance' => $appearance['appearance'],
            'navigation' => $appearance['navigation'],
            'brandSvg' => $this->asset('whale-logo.svg'),
            'appearanceScript' => $this->asset('appearance.js'),
            'bootJson' => json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'styles' => $this->asset('verify.css'),
            'script' => $this->asset('auth.js') . "\n" . $this->asset('verify.js'),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store, no-cache, max-age=0, must-revalidate',
            'Pragma' => 'no-cache', 'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; connect-src 'self'; img-src {$appearance['imageSources']}; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
        ]);
    }

    public function status(Request $request)
    {
        return $this->run(fn (Verification $verification): array => $verification->status($request->user()));
    }

    public function session(Request $request)
    {
        return $this->run(fn (Verification $verification): array => $verification->start($request->user(), $request->input('consent') === true));
    }

    public function refresh(Request $request)
    {
        // A caller cannot choose a session/user or bypass the provider-query cooldown.
        return $this->run(fn (Verification $verification): array => $verification->refresh($request->user()));
    }

    public function webhook(Request $request)
    {
        try {
            $verification = Runtime::verification();
            if ($verification === null) throw new VerificationException('实名认证插件未启用。', 404, 'REALNAME_DISABLED');
            $verification->handleWebhook($request->getContent(), $request->headers->all());
            // The domain commits a reduced pending-sync notification before acknowledging it.
            return Responses::data(['accepted' => true])->setStatusCode(202);
        } catch (VerificationException $error) {
            return Responses::error($error);
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
    }

    public function guardScript()
    {
        return response($this->asset('auth.js') . "\n" . $this->asset('guard.js'), 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function guardStyle()
    {
        return response($this->asset('guard.css'), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function run(callable $callback)
    {
        try {
            $verification = Runtime::verification();
            if ($verification === null) throw new VerificationException('实名认证插件未启用。', 404, 'REALNAME_DISABLED');
            return Responses::data($callback($verification));
        } catch (VerificationException $error) {
            return Responses::error($error);
        } catch (\Throwable $error) {
            return Responses::unavailable($error);
        }
    }

    private function asset(string $file): string
    {
        $content = file_get_contents(dirname(__DIR__) . '/resources/assets/' . $file);
        if (!is_string($content)) throw new \RuntimeException('Missing RealNameVerify asset.');
        return $content;
    }
}
