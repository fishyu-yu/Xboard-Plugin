<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $brand }} 实名认证</title>
    <style nonce="{{ $nonce }}">{!! $styles !!}</style>
</head>
<body>
    <main class="verification-page">
        <header class="page-header">
            <span class="brand">{{ $brand }}</span>
        </header>

        <section class="verification-card" id="verification-card" aria-labelledby="page-title" aria-busy="true">
            <div class="card-header">
                <h1 id="page-title">实名认证</h1>
                <span class="state-badge" id="state-badge">读取中</span>
            </div>

            <div class="card-body">
                <div class="state-heading-row">
                    <svg class="success-icon" id="success-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true" hidden>
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="m8 12 2.5 2.5L16 9"></path>
                    </svg>
                    <h2 id="state-heading">正在读取认证状态</h2>
                </div>
                <p class="state-description" id="state-description">正在连接本站，确认当前账户的认证要求。</p>
                <p class="service-message" id="service-message" hidden></p>

                <div class="notice" id="notice" role="alert" aria-atomic="true" hidden>
                    <p id="notice-message"></p>
                </div>

                <dl class="preparation" id="preparation" aria-label="认证准备事项" hidden>
                    <div>
                        <dt>有效身份证件</dt>
                        <dd>准备本人的有效证件，按 Didit 页面提示拍摄。</dd>
                    </div>
                    <div>
                        <dt>人脸验证</dt>
                        <dd>使用带摄像头的设备，在 Didit 完成人脸采集。</dd>
                    </div>
                </dl>

                <dl class="attempt-details" id="attempt-details" aria-label="申请限制" hidden>
                    <div>
                        <dt>剩余申请次数</dt>
                        <dd id="attempts-remaining"></dd>
                    </div>
                    <div id="retry-row" hidden>
                        <dt>重试时间</dt>
                        <dd id="retry-time"></dd>
                    </div>
                </dl>
                <p class="availability-note" id="availability-note" hidden></p>

                <fieldset class="consent-block" id="consent-block" hidden>
                    <legend class="visually-hidden">认证资料处理同意</legend>
                    <label class="consent-label" for="verification-consent">
                        <input id="verification-consent" type="checkbox" aria-describedby="consent-note">
                        <span>我同意由 Didit 处理本人的证件与人脸资料，用于本次实名认证。</span>
                    </label>
                    <p class="consent-note" id="consent-note">勾选后才会创建新的认证会话。</p>
                </fieldset>

                <div class="actions">
                    <button class="button button-primary" id="primary-action" type="button" disabled>
                        <span id="primary-label">正在读取状态…</span>
                    </button>
                    <button class="button button-secondary" id="refresh-action" type="button" hidden>刷新认证状态</button>
                    <button class="button button-secondary" id="login-action" type="button" hidden>返回登录</button>
                </div>

                <noscript>
                    <p class="notice noscript-notice">请启用 JavaScript 后重新打开此页，才能读取认证状态或开始认证。</p>
                </noscript>
            </div>

            <footer class="privacy-note">
                <p>证件与人脸资料由 Didit 处理。本插件仅保存认证状态与会话记录，不保存证件照片。</p>
                <a id="privacy-link" target="_blank" rel="noopener noreferrer" hidden>阅读本站隐私政策</a>
            </footer>
        </section>

        <footer class="page-footer">
            <button class="text-button" id="switch-account" type="button" hidden>切换账户</button>
        </footer>
        <p class="visually-hidden" id="live-status" role="status" aria-live="polite" aria-atomic="true"></p>
    </main>

    <script type="application/json" id="realname-boot" nonce="{{ $nonce }}">{!! $bootJson !!}</script>
    <script nonce="{{ $nonce }}">{!! $script !!}</script>
</body>
</html>
