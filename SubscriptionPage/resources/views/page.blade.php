<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title>我的订阅 · {{ $brand }}</title>
    <style nonce="{{ $nonce }}">{!! $styles !!}</style>
</head>
<body>
    @php
        $remainingParts = explode(' ', (string) $subscription['remaining'], 2);
    @endphp
    <main class="page">
        <header class="top">
            <div class="brand">
                @if ($logo)
                    <img class="brand-logo" src="{{ $logo }}" width="28" height="28" alt="" referrerpolicy="no-referrer">
                @endif
                <span>{{ $brand }}</span>
            </div>
        </header>

        <article class="subscription-card" aria-labelledby="page-title">
            <header class="card-head">
                <h1 id="page-title">我的订阅</h1>
                <div class="card-meta">
                    <span class="secure"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 5 6v5c0 4.5 3 8.2 7 10 4-1.8 7-5.5 7-10V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>安全订阅页</span>
                    <span class="status status-{{ $subscription['status'] }}"><span aria-hidden="true"></span>{{ $subscription['status_label'] }}</span>
                </div>
            </header>

            <section class="subscription-info" aria-label="订阅情况">
                <p class="plan-name">{{ $subscription['plan_name'] }}</p>
                <p class="remaining-label">剩余流量</p>
                <p class="remaining">{{ $remainingParts[0] }}@if (isset($remainingParts[1]))<span class="cur">{{ $remainingParts[1] }}</span>@endif</p>
                @if ($subscription['status'] !== 'active')
                    <p class="state-message">{{ $subscription['message'] }}</p>
                @endif

                <div class="progress" role="progressbar" aria-label="已用流量" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $subscription['usage_percent'] }}">
                    <svg viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="4" rx="2" class="progress-track"/><rect width="{{ $subscription['usage_percent'] }}" height="4" rx="2" class="progress-value"/></svg>
                </div>
                <p class="traffic-summary">已用 {{ $subscription['used'] }}<span>共 {{ $subscription['total'] }}</span></p>

                <dl class="details">
                    <div><dt>到期时间</dt><dd class="expiry">{{ $subscription['expiry'] }}</dd></div>
                    @if ($nodeTypes)
                        <div class="node-types" aria-label="节点类型"><dt>节点类型</dt><dd class="type-tags">@foreach ($nodeTypes as $type)<span class="type-tag">{{ $type }}</span>@endforeach</dd></div>
                    @endif
                </dl>
            </section>

            <section class="subscription-link" aria-label="添加订阅">
                <label class="section-title" for="subscription-url">订阅链接</label>
                <input id="subscription-url" class="link-input" type="text" readonly spellcheck="false" autocomplete="off" value="{{ $link['url'] }}">
                <button class="primary-button copy-button" type="button" data-copy>
                    <span class="copy-icon-wrap" aria-hidden="true">
                        <svg class="icon copy-icon" viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>
                        <svg class="icon check-icon" viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7"/></svg>
                    </span>
                    <span class="copy-label">复制订阅链接</span>
                </button>

                <div class="import-controls" id="import-controls">
                    <div class="import-heading"><span class="section-title">导入客户端</span><span id="device-label" class="device-label"></span></div>
                    <div class="client-buttons" role="group" aria-label="一键导入客户端" aria-describedby="import-hint">
                        @foreach ($imports as $id => $client)
                            <a class="client-button" data-client="{{ $id }}" data-platforms="{{ implode(' ', $client['platforms']) }}" data-label="{{ $client['label'] }}" @if ($client['unavailable']) aria-disabled="true" data-unavailable="{{ $client['unavailable'] }}" title="{{ $client['unavailable'] }}" @else href="{{ $client['url'] }}" rel="noreferrer" @endif>
                                <span class="client-icon-wrap" aria-hidden="true">
                                    @if ($client['icon'])
                                        @if ($client['icon_mask'])
                                            <svg class="client-icon client-icon-mask" viewBox="0 0 100 100" aria-hidden="true">
                                                <defs><mask id="client-mask-{{ $id }}" x="0" y="0" width="100" height="100" maskUnits="userSpaceOnUse" mask-type="alpha"><image href="{{ $client['icon'] }}" x="0" y="0" width="100" height="100" preserveAspectRatio="xMidYMid meet"/></mask></defs>
                                                <rect width="100" height="100" fill="currentColor" mask="url(#client-mask-{{ $id }})"/>
                                            </svg>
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
                    <p class="import-hint" id="import-hint">点击图标，导入到已安装的客户端</p>
                </div>
                <noscript><p class="fallback-note">请长按或选中订阅地址进行复制。</p></noscript>
                @if ($link['qr'])
                    <figure class="qr-code">
                        <div class="qr-frame"><img src="{{ $link['qr'] }}" width="128" height="128" alt="订阅链接二维码"></div>
                        <figcaption><strong>扫码添加订阅</strong><span>使用客户端扫描二维码</span></figcaption>
                    </figure>
                @else
                    <p class="fallback-note">链接较长，无法生成二维码，请复制链接导入。</p>
                @endif
            </section>
            @if ($notice)
                <p class="notice">{{ $notice }}</p>
            @endif
            @if ($panelUrl)
                <a class="button panel-link" href="{{ $panelUrl }}" rel="noreferrer">前往用户中心 <span aria-hidden="true">→</span></a>
            @endif
        </article>

        <footer class="page-footer">© 2026 {{ $brand }}</footer>
    </main>
    <div class="toast" role="status" aria-live="polite" aria-atomic="true" hidden></div>
    <script nonce="{{ $nonce }}">{!! $script !!}</script>
</body>
</html>
