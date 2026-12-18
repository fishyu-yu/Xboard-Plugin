<!doctype html>
<html lang="zh-CN" data-default-appearance="{{ $defaultAppearance }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f5f5f5">
    @if ($android)
        <link rel="manifest" href="/subscription-page/clients.webmanifest">
    @endif
    <title>{{ $restricted ? '浏览器访问受限' : '我的订阅' }} · {{ $brand }}</title>
    <script nonce="{{ $nonce }}">{!! $script !!}</script>
    <style nonce="{{ $nonce }}">{!! $styles !!}</style>
</head>
<body>
    <header class="portal-header">
        <div class="portal-header-inner">
            <div class="brand">
                <span class="brand-mark" aria-hidden="true">
                    <svg class="brand-glyph" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square" stroke-linejoin="miter" aria-hidden="true" focusable="false">
                        <path d="M5 9h6l4 4 4-4h6l-5 8v6h14l9 9v4l-7 7H20L10 33V17Z"/>
                        <path d="m26 31-3 6 7-3M35 31h2"/>
                    </svg>
                    @if ($logo)
                        <img class="brand-logo" src="{{ $logo }}" width="32" height="32" alt="" referrerpolicy="no-referrer">
                    @endif
                </span>
                <span>{{ $brand }}</span>
            </div>
            <div class="appearance" hidden>
                <button type="button" id="theme-toggle" aria-expanded="false" aria-controls="appearance-options" aria-label="外观">
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                        <g class="system"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/></g>
                        <g class="light"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></g>
                        <path class="dark" d="M20.5 13.1A8.6 8.6 0 0 1 10.9 3.5 8.6 8.6 0 1 0 20.5 13.1Z"/>
                    </svg>
                </button>
                <div id="appearance-options" role="group" aria-label="外观" hidden>
                    <button type="button" data-mode="system">跟随系统</button>
                    <button type="button" data-mode="light">浅色</button>
                    <button type="button" data-mode="dark">深色</button>
                </div>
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
                <button class="primary-button" type="button" data-copy hidden><span class="copy-label">复制本页地址</span></button>
                <p class="notice">地址包含个人订阅凭证，请勿转发给他人。</p>
                <nav aria-label="推荐浏览器"><a href="https://www.google.cn/chrome/" rel="noreferrer">下载 Chrome</a><a href="https://www.microsoft.com/edge" rel="noreferrer">下载 Edge</a></nav>
            </section>
        @else
            <h1>我的订阅</h1>
            <div class="layout">
                <section class="subscription-card" aria-label="订阅情况">
                    <div class="summary-banner">
                        <svg class="waves" viewBox="0 0 300 140" aria-hidden="true" fill="none" stroke="currentColor">
                            <defs><path id="wave" d="M-15 96 C90 172 115 8 195 52 S280 130 330 10"/></defs>
                            @for ($line = -12; $line <= 14; $line++)
                                <use href="#wave" y="{{ $line * 5 }}"/>
                            @endfor
                        </svg>
                        <div class="card-head">
                            <h2 class="plan-name">{{ $subscription['plan_name'] }}</h2>
                            <span class="status status-{{ $subscription['status'] }}"><span aria-hidden="true"></span>{{ $subscription['status_label'] }}</span>
                        </div>
                        @php($remainingParts = explode(' ', $subscription['remaining'], 2))
                        <p class="remaining-label">剩余流量</p>
                        <p class="remaining">{{ $remainingParts[0] }}<span class="cur">{{ $remainingParts[1] }}</span></p>
                        @if ($subscription['status'] !== 'active')
                            <p class="state-message">{{ $subscription['message'] }}</p>
                        @endif
                        <progress class="progress" aria-label="已用流量" value="{{ $subscription['usage_percent'] }}" max="100" title="已用 {{ $subscription['usage_percent'] }}%"></progress>
                        <p class="traffic-summary"><span>已用 {{ $subscription['used'] }}</span><span>共 {{ $subscription['total'] }}</span></p>
                    </div>
                    <dl class="details">
                        <div><dt>到期时间</dt><dd class="expiry">{{ $subscription['expiry'] }}</dd></div>
                        @if ($subscription['status'] !== 'inactive')
                            <div><dt>流量重置</dt><dd>{{ $subscription['reset'] }}</dd></div>
                            <div><dt>设备限制</dt><dd>{{ $subscription['devices'] }}</dd></div>
                        @endif
                        @if ($nodeTypes)
                            <div class="node-types" aria-label="节点类型"><dt>节点类型</dt><dd class="type-tags">@foreach ($nodeTypes as $type)<span class="type-tag">{{ $type }}</span>@endforeach</dd></div>
                        @endif
                    </dl>
                </section>
                <section class="subscription-link" aria-label="添加订阅">
                    <label class="section-title" for="subscription-url">订阅链接</label>
                    <div class="copy-row">
                        <input id="subscription-url" class="link-input" type="text" readonly spellcheck="false" autocomplete="off" value="{{ $link['url'] }}">
                        <button class="primary-button copy-button" type="button" data-copy hidden>
                            <span class="copy-icon-wrap" aria-hidden="true">
                                <svg class="icon copy-icon" viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>
                                <svg class="icon check-icon" viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7"/></svg>
                            </span>
                            <span class="copy-label">复制链接</span>
                        </button>
                    </div>

                    <noscript><p class="fallback-note">请长按或选中订阅地址进行复制。</p></noscript>
                    @if ($notice)
                        <p class="notice"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>{{ $notice }}</p>
                    @endif
                    @if ($link['qr'])
                        <figure class="qr-code">
                            <div class="qr-frame"><img src="{{ $link['qr'] }}" width="156" height="156" alt="订阅链接二维码"></div>
                            <figcaption>使用客户端扫码添加订阅</figcaption>
                        </figure>
                    @else
                        <p class="fallback-note">链接较长，无法生成二维码，请复制链接导入。</p>
                    @endif
                </section>
                <section id="import-controls" class="import-controls" @if ($android) data-packages="{{ json_encode($packages) }}" @endif aria-labelledby="import-title">
                    <div class="import-heading"><h2 id="import-title">导入客户端</h2><span id="device-label" class="device-label"></span></div>
                    @if ($download)
                        <a class="whale-download" href="{{ $download }}" rel="noopener noreferrer" target="_blank" hidden>
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                            <span><strong>下载 Whale Network</strong><small>登录后自动同步节点，无需导入链接</small></span>
                            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                        </a>
                    @endif
                    <p id="import-hint" aria-live="polite">选择已安装的客户端导入订阅。</p>
                    <div class="client-buttons" role="group" aria-label="一键导入客户端" aria-describedby="import-hint">
                        @foreach ($imports as $id => $client)
                            <a class="client-button" data-client="{{ $id }}" data-platforms="{{ implode(' ', $client['platforms']) }}" data-label="{{ $client['label'] }}" @if ($client['unavailable']) aria-disabled="true" data-unavailable="{{ $client['unavailable'] }}" title="{{ $client['unavailable'] }}" @else href="{{ $client['url'] }}" rel="noreferrer" @endif>
                                <span class="client-icon-wrap" aria-hidden="true">
                                    @if ($client['icon'])
                                        @if ($client['icon_mask'])
                                            <svg class="client-icon client-icon-mask" viewBox="0 0 100 100" aria-hidden="true"><defs><mask id="client-mask-{{ $id }}" x="0" y="0" width="100" height="100" maskUnits="userSpaceOnUse" mask-type="alpha"><image href="{{ $client['icon'] }}" x="0" y="0" width="100" height="100" preserveAspectRatio="xMidYMid meet"/></mask></defs><rect width="100" height="100" fill="currentColor" mask="url(#client-mask-{{ $id }})"/></svg>
                                        @elseif ($client['icon_dark'])
                                            <picture><source media="(prefers-color-scheme: dark)" srcset="{{ $client['icon_dark'] }}"><img class="client-icon" src="{{ $client['icon'] }}" width="36" height="36" alt=""></picture>
                                        @else
                                            <img class="client-icon" src="{{ $client['icon'] }}" width="36" height="36" alt="">
                                        @endif
                                    @else
                                        <svg class="icon" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                                    @endif
                                </span>
                                <span class="client-name">{{ $client['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            </div>
        @endif
        <footer class="page-footer">© {{ date('Y') }} {{ $brand }}</footer>
    </main>
    <div class="toast" role="status" aria-live="polite" aria-atomic="true" hidden></div>
</body>
</html>
