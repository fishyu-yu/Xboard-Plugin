<!doctype html>
<html lang="zh-CN" data-default-appearance="{{ $defaultAppearance }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f9f9f7">
    @if ($android)
        <link rel="manifest" href="/subscription-page/clients.webmanifest">
    @endif
    <title>{{ $restricted ? '浏览器访问受限' : '我的订阅' }} · {{ $brand }}</title>
    <style nonce="{{ $nonce }}">{!! $styles !!}</style>
    <script nonce="{{ $nonce }}">{!! $script !!}</script>
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <div class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg class="brand-glyph" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square">
                        <path d="M5 9h6l4 4 4-4h6l-5 8v6h14l9 9v4l-7 7H20L10 33V17Z"/>
                        <path d="m26 31-3 6 7-3M35 31h2"/>
                    </svg>
                    @if ($logo)
                        <img class="brand-logo" src="{{ $logo }}" width="28" height="28" alt="" referrerpolicy="no-referrer">
                    @endif
                </span>
                <span>{{ $brand }}</span>
            </div>
            <div class="segmented appearance" role="group" aria-label="外观" hidden>
                <button type="button" data-mode="system" aria-label="跟随系统" title="跟随系统">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/></svg>
                </button>
                <button type="button" data-mode="light" aria-label="浅色" title="浅色">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
                </button>
                <button type="button" data-mode="dark" aria-label="深色" title="深色">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 13.1A8.6 8.6 0 0 1 10.9 3.5 8.6 8.6 0 1 0 20.5 13.1Z"/></svg>
                </button>
            </div>
            @if (!$restricted && $panelUrl)
                <a class="button panel-link" href="{{ $panelUrl }}" rel="noreferrer">用户中心<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
            @endif
        </div>
    </header>
    <main class="subscription-page">
        @if ($restricted)
            <section class="restricted" aria-labelledby="restricted-title">
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 9h18M7 6.5h.2M10 6.5h.2M10 12l4 5m0-5-4 5"/></svg>
                <h1 id="restricted-title">请使用其他浏览器打开</h1>
                <p>当前使用的是{{ $restricted }}，无法在这里查看订阅。</p>
                <p>点击右上角菜单，选择「在浏览器中打开」，或复制本页地址，在 Safari、Chrome 或 Edge 中粘贴打开。</p>
                <button class="button primary-button" type="button" data-copy hidden><span class="copy-label">复制本页地址</span></button>
                <p class="notice">地址包含个人订阅凭证，请勿转发给他人。</p>
                <nav aria-label="推荐浏览器"><a href="https://www.google.cn/chrome/" rel="noreferrer">下载 Chrome</a><a href="https://www.microsoft.com/edge" rel="noreferrer">下载 Edge</a></nav>
            </section>
        @else
            <div class="page-title">
                <h1>我的订阅</h1>
                <svg class="flight" viewBox="0 0 300 88" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <defs><path id="route" pathLength="100" d="M4 68c42-26 74 12 113-13 25-16 1-33-10-17-16 25 44 52 94 6"/></defs>
                    <use href="#route" class="flight-path" stroke-dasharray="1.5 2" stroke-width="1.6"/>
                    <use href="#route" class="flight-sweep" stroke-dasharray="5 105" stroke-width="3.5"/>
                    <g class="flight-plane">
                        <path d="m197 29 67-21-28 55-14-17-14 9 4-17Z" fill="#e9906b" stroke-width="1.8"/>
                        <path d="m197 29 67-21-52 30Z" fill="#ffceb0"/>
                        <path d="m212 38 52-30-45 34-11 13Z" fill="#c6613f"/>
                        <path d="m208 55 11-13 3 4Z" fill="currentColor"/>
                        <path d="m219 42 17 21M190 34l-10 1m17 6-16 5m12 3-5 3" stroke-width="1.6"/>
                    </g>
                    <path d="M74 25v10m-5-5h10m92-18v6m-3-3h6m98 31v9m-4.5-4.5h9" stroke-width="1.6"/>
                </svg>
            </div>
            @include('SubscriptionPage::overview')
            @include('SubscriptionPage::link')
            @include('SubscriptionPage::clients')
        @endif
        <footer>© {{ date('Y') }} {{ $brand }}</footer>
    </main>
    <div class="toast" role="status" aria-live="polite" aria-atomic="true"></div>
</body>
</html>
