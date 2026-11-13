<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\Support;

final class Settings
{
    public function __construct(private readonly array $config = []) {}

    public function apiKey(): string { return $this->text('api_key'); }
    public function workflowId(): string { return $this->text('workflow_id'); }
    public function webhookSecret(): string { return $this->text('webhook_secret'); }

    public function requireCredentials(): void
    {
        if ($this->apiKey() === '' || $this->workflowId() === '' || $this->webhookSecret() === '') {
            throw new VerificationException('实名认证服务尚未配置，请联系站点管理员。', 503, 'REALNAME_NOT_CONFIGURED');
        }
    }

    public function dailyLimit(): int
    {
        $value = $this->config['max_attempts_per_day'] ?? 3;
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]) !== false ? (int) $value : 3;
    }

    public function themeGuardEnabled(): bool
    {
        return filter_var($this->config['theme_guard_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * Test-only switch. Sandbox decisions are simulated and must never unlock production accounts
     * unless the operator explicitly acknowledges that trade-off in the admin panel.
     */
    public function acceptSandboxApprovals(): bool
    {
        return filter_var($this->config['accept_sandbox_approvals'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /** When enabled, only the dashboard is exempt from the injected redirect; service gates still apply. */
    public function allowDashboard(): bool
    {
        return filter_var($this->config['allow_dashboard'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /** Never construct an external callback from an untrusted HTTP Host header. */
    public function siteOrigin(): string
    {
        $url = rtrim($this->text('panel_url') ?: (string) admin_setting('app_url', ''), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !in_array($parts['path'] ?? '', ['', '/'], true)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new VerificationException('请先在插件或站点设置中配置正确的用户中心 HTTPS 地址。', 503, 'REALNAME_NOT_CONFIGURED');
        }
        return $url;
    }

    public function privacyUrl(): ?string
    {
        $url = $this->text('privacy_policy_url');
        $parts = parse_url($url);
        if ($url === '' || !is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return null;
        return $url;
    }

    /** The subscription `token` is NOT a panel Authorization credential. */
    public function authOptions(): array
    {
        $theme = strtolower((string) admin_setting('frontend_theme', 'Xboard'));
        if ($theme === 'xboard') {
            return ['tokenKeys' => ['VUE_NAIVE_ACCESS_TOKEN'], 'readAuthCookie' => false, 'readWindowAuth' => false];
        }
        if (str_contains($theme, 'whale') || str_contains($theme, 'ez-theme')) {
            return ['tokenKeys' => ['auth_data', 'cookie_auth_data'], 'readAuthCookie' => true, 'readWindowAuth' => true];
        }
        return ['tokenKeys' => ['auth_data'], 'readAuthCookie' => false, 'readWindowAuth' => false];
    }

    public function clearKeys(): array
    {
        return ['token', 'auth_data', 'cookie_auth_data', 'userInfo', 'is_admin', 'vuex', 'user', 'auth', 'VUE_NAIVE_ACCESS_TOKEN'];
    }

    private function text(string $key): string
    {
        $value = $this->config[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    }
}
