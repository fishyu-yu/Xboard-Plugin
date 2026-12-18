<!doctype html>
<html lang="zh-CN" data-default-appearance="{{ $defaultAppearance }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $brand }} 实名认证</title>
    <script nonce="{{ $nonce }}">{!! $appearanceScript !!}</script>
    <style nonce="{{ $nonce }}">{!! $styles !!}</style>
</head>
<body>
    <svg class="icon-library" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
        <symbol id="icon-identity" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="3"></rect><circle cx="8.5" cy="10" r="1.7"></circle><path d="M5.8 15c.5-2.3 4.9-2.3 5.4 0M14 9h4m-4 4h4"></path></symbol>
        <symbol id="icon-face" viewBox="0 0 24 24"><path d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M3 16v3a2 2 0 0 0 2 2h3m13-5v3a2 2 0 0 1-2 2h-3M8 9v2m8-2v2m-8 4c2 2 6 2 8 0"></path></symbol>
        <symbol id="icon-chevron" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"></path></symbol>
        <symbol id="icon-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"></path></symbol>
        <symbol id="icon-dashboard" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/></symbol>
        <symbol id="icon-shop" viewBox="0 0 24 24"><path d="M5 7h14l1 12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2L5 7Zm4 3V6a3 3 0 0 1 6 0v4"/></symbol>
        <symbol id="icon-docs" viewBox="0 0 24 24"><path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8l-5-5Zm0 0v5h5M9 12h6m-6 4h4"/></symbol>
        <symbol id="icon-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
        <symbol id="icon-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 3v.1"/></symbol>
        <symbol id="icon-link" viewBox="0 0 24 24"><path d="M7 17 17 7M7 7h10v10"></path></symbol>
        <symbol id="icon-check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"></path></symbol>
        <symbol id="icon-refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 0 0-14-5L3 9m0-6v6h6M4 13a8 8 0 0 0 14 5l3-3m0 6v-6h-6"></path></symbol>
        <symbol id="icon-lock" viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="3"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"></path></symbol>
        <symbol id="icon-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"></path></symbol>
        <symbol id="icon-exit" viewBox="0 0 24 24"><path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5m5-13 5 5-5 5m-8-5h13"></path></symbol>
        <symbol id="icon-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"></path></symbol>
        <symbol id="icon-monitor" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="13" rx="2"></rect><path d="M8 21h8m-4-4v4"></path></symbol>
        <symbol id="icon-moon" viewBox="0 0 24 24"><path d="M20.5 13.1A8.6 8.6 0 0 1 10.9 3.5 8.6 8.6 0 1 0 20.5 13.1Z"></path></symbol>
    </svg>

    <header class="portal-header">
        <div class="portal-header-inner">
            <a class="brand" href="/#/dashboard" aria-label="{{ $brand }} 仪表盘">
                <span class="brand-mark" aria-hidden="true">{!! $brandSvg !!}@if($logo)<img id="brand-logo" src="{{ $logo }}" alt="" referrerpolicy="no-referrer">@endif</span>
                <span>{{ $brand }}</span>
            </a>
            <nav class="portal-quick" aria-label="常用入口">
                @foreach(array_slice($navigation, 0, 3, true) as $href => $label)
                    <a href="{{ $href }}"><svg class="icon" aria-hidden="true"><use href="#icon-{{ basename($href) }}"></use></svg>{{ $label }}</a>
                @endforeach
            </nav>
            <details class="portal-navigation" id="portal-navigation">
                <summary class="portal-menu-button">
                    <svg class="icon" aria-hidden="true"><use href="#icon-menu"></use></svg>
                    <span>菜单</span>
                </summary>
                <nav class="portal-menu" aria-label="用户中心导航">
                    @foreach($navigation as $href => $label)
                        <a href="{{ $href }}"><span>{{ $label }}</span><svg class="icon" aria-hidden="true"><use href="#icon-link"></use></svg></a>
                    @endforeach
                </nav>
            </details>
            <div class="header-actions">
                <div class="appearance-control">
                    <button class="icon-button theme-toggle" id="theme-toggle" type="button" aria-label="外观：跟随系统" aria-haspopup="menu" aria-controls="appearance-menu" aria-expanded="false" hidden>
                        <svg class="icon theme-sun" aria-hidden="true"><use href="#icon-sun"></use></svg>
                        <svg class="icon theme-moon" aria-hidden="true"><use href="#icon-moon"></use></svg>
                        <svg class="icon theme-monitor" aria-hidden="true"><use href="#icon-monitor"></use></svg>
                    </button>
                    <div class="appearance-menu" id="appearance-menu" role="menu" aria-label="外观模式" hidden>
                        <button type="button" role="menuitemradio" aria-checked="true" data-appearance="system"><svg class="icon" aria-hidden="true"><use href="#icon-monitor"></use></svg><span>跟随系统</span><svg class="icon option-check" aria-hidden="true"><use href="#icon-check"></use></svg></button>
                        <button type="button" role="menuitemradio" aria-checked="false" data-appearance="light"><svg class="icon" aria-hidden="true"><use href="#icon-sun"></use></svg><span>浅色</span><svg class="icon option-check" aria-hidden="true"><use href="#icon-check"></use></svg></button>
                        <button type="button" role="menuitemradio" aria-checked="false" data-appearance="dark"><svg class="icon" aria-hidden="true"><use href="#icon-moon"></use></svg><span>深色</span><svg class="icon option-check" aria-hidden="true"><use href="#icon-check"></use></svg></button>
                    </div>
                </div>
                <button class="account-button" id="switch-account" type="button" aria-label="退出登录" title="退出登录" hidden>
                    <svg class="icon" aria-hidden="true"><use href="#icon-exit"></use></svg>
                    <span class="visually-hidden" id="switch-account-label">退出登录</span>
                </button>
            </div>
        </div>
    </header>

    <main class="verification-page">
        <h1 id="page-title">实名认证</h1>
        <div class="verification-layout">
            <section class="verification-card" id="verification-card" aria-labelledby="state-heading" aria-busy="true" data-state="loading">
                <div class="state-banner">
                    <svg class="security-print" viewBox="0 0 210 180" aria-hidden="true" fill="none" stroke="currentColor">
                        <defs><path id="wave" d="M-50 170C34 150 8 47 97 62S175 8 244 -15"/></defs>
                        @for($line = -12; $line <= 22; $line++)
                            <use href="#wave" y="{{ $line * 6 }}"/>
                        @endfor
                    </svg>
                    <div class="state-badge" id="state-badge">读取中</div>
                    <div class="state-illustration" aria-hidden="true">
                        <svg class="icon identity-icon"><use href="#icon-identity"></use></svg>
                        <svg class="icon clock-icon"><use href="#icon-clock"></use></svg>
                        <svg class="icon alert-icon"><use href="#icon-alert"></use></svg>
                        <svg class="icon success-icon" id="success-icon" hidden><use href="#icon-check"></use></svg>
                        <span class="state-loader"></span>
                    </div>
                    <h2 id="state-heading">正在读取认证状态</h2>
                    <p class="state-description" id="state-description">正在确认当前账户的认证要求。</p>
                </div>
                <div class="card-body">
                    <p class="service-message" id="service-message" hidden></p>

                    <div class="notice" id="notice" role="alert" aria-atomic="true" hidden>
                        <p id="notice-message"></p>
                        <p class="diagnostic-info" id="diagnostic-info" hidden></p>
                    </div>

                    <dl class="preparation" id="preparation" aria-label="认证准备事项" hidden>
                        <div>
                            <dt><svg class="icon" aria-hidden="true"><use href="#icon-identity"></use></svg>本人有效证件</dt>
                            <dd>使用证件原件，确保照片和文字清晰。</dd>
                        </div>
                        <div>
                            <dt><svg class="icon" aria-hidden="true"><use href="#icon-face"></use></svg>可用的摄像头</dt>
                            <dd>在光线充足的地方拍摄，保持面部无遮挡。</dd>
                        </div>
                    </dl>

                    <dl class="attempt-details" id="attempt-details" aria-label="申请限制" hidden>
                        <div><dt>今日剩余申请次数</dt><dd id="attempts-remaining"></dd></div>
                        <div id="retry-row" hidden><dt>可重试时间</dt><dd id="retry-time"></dd></div>
                    </dl>
                    <p class="availability-note" id="availability-note" hidden></p>

                    <fieldset class="consent-block" id="consent-block" hidden>
                        <legend class="visually-hidden">认证资料处理同意</legend>
                        <label class="consent-label" for="verification-consent">
                            <input id="verification-consent" type="checkbox" aria-describedby="consent-note">
                            <span>我同意 Didit 处理本人的证件和人脸资料，用于本次实名认证。</span>
                        </label>
                        <p class="consent-note" id="consent-note">勾选并点击认证按钮后才会创建新会话。<a id="consent-privacy" href="#privacy">资料与隐私</a></p>
                    </fieldset>

                    <div class="actions">
                        <button class="button button-primary" id="primary-action" type="button" disabled>
                            <span id="primary-label">正在读取状态…</span>
                            <svg class="icon" aria-hidden="true"><use id="primary-icon" href="#icon-arrow"></use></svg>
                        </button>
                        <button class="button button-secondary" id="refresh-action" type="button" hidden>刷新认证状态</button>
                        <button class="button button-secondary" id="login-action" type="button" hidden>退出并返回登录</button>
                    </div>
                    <p class="provider-note" id="provider-note"><svg class="icon" aria-hidden="true"><use href="#icon-lock"></use></svg>身份核验由 Didit 提供</p>
                    <noscript><p class="notice noscript-notice">请启用 JavaScript 后重新打开此页，才能读取认证状态或开始认证。</p></noscript>
                </div>
            </section>

            <aside class="verification-guide" aria-label="认证流程与隐私说明">
                <section class="guide-section" id="guide-steps">
                    <h2>如何完成认证</h2>
                    <ol class="verification-steps">
                        <li><span class="step-number" aria-hidden="true">1</span><div><h3>拍摄证件</h3><p>阅读并同意资料处理说明后，按 Didit 提示拍摄本人有效证件。</p></div></li>
                        <li><span class="step-number" aria-hidden="true">2</span><div><h3>完成人脸验证</h3><p>允许使用摄像头，按提示完成活体检测和人证比对。</p></div></li>
                        <li><span class="step-number" aria-hidden="true">3</span><div><h3>查看认证结果</h3><p>返回认证页面查看结果。审核期间无需重复申请。</p></div></li>
                    </ol>
                </section>
                <section class="privacy-note guide-section" id="privacy" tabindex="-1">
                    <h2><svg class="icon" aria-hidden="true"><use href="#icon-lock"></use></svg>资料与隐私</h2>
                    <p>Didit 处理证件和人脸资料。本站记录认证结果和会话信息，可加密保存姓名、证件号码等身份信息，不保存证件照片。</p>
                    <a id="privacy-link" rel="noopener noreferrer" hidden><span>阅读本站隐私政策</span><svg class="icon" aria-hidden="true"><use href="#icon-chevron"></use></svg></a>
                </section>
            </aside>
        </div>
        <footer class="page-footer">
            <span>© {{ date('Y') }} {{ $brand }}</span>
            <div class="footer-actions"><button class="text-button" id="footer-logout" type="button" hidden>退出登录</button></div>
        </footer>
        <p class="visually-hidden" id="live-status" role="status" aria-live="polite" aria-atomic="true"></p>
    </main>
    <script type="application/json" id="realname-boot" nonce="{{ $nonce }}">{!! $bootJson !!}</script>
    <script nonce="{{ $nonce }}">{!! $script !!}</script>
</body>
</html>
