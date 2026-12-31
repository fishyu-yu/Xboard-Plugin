<section class="subscription-link" aria-labelledby="link-title">
    <h2 id="link-title">订阅链接</h2>
    <div class="composer">
        <div class="address">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13.5a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.8 1.8M14 10.5a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.8-1.8"/></svg>
            <span class="masked-url" dir="ltr">{{ $origin }}/••••••••••••</span>
            <input id="subscription-url" dir="ltr" aria-labelledby="link-title" type="text" readonly spellcheck="false" autocomplete="off" autocapitalize="none" value="{{ $link['url'] }}">
            <button id="reveal-link" class="button icon-button" type="button" aria-controls="subscription-url" aria-label="显示订阅链接" title="显示订阅链接" hidden>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M3 3l18 18"/></svg>
            </button>
        </div>
        <noscript><p class="fallback-note">请长按或选中订阅地址进行复制。</p></noscript>
        <div class="toolbar">
            @if ($notice)
                <p class="notice"><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>{{ $notice }}</p>
            @endif
            <div class="link-actions">
                @if ($link['qr'])
                    <button class="button secondary" id="show-qr" type="button" aria-haspopup="dialog" aria-controls="qr-dialog" hidden>
                        <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3v4m7-7v3m-3 4h3"/></svg>二维码
                    </button>
                @endif
                <button class="button primary-button" type="button" data-copy hidden>
                    <svg class="icon copy-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2.5"/><path d="M16 8V5.5A2.5 2.5 0 0 0 13.5 3h-8A2.5 2.5 0 0 0 3 5.5v8A2.5 2.5 0 0 0 5.5 16H8"/></svg>
                    <svg class="icon check-icon" viewBox="0 0 24 24" aria-hidden="true"><path pathLength="1" stroke-dasharray="1" d="m5 12.5 4.5 4.5L19 7"/></svg>
                    <span class="copy-label">复制链接</span>
                </button>
            </div>
        </div>
    </div>
    @if ($link['qr'])
        <figure class="qr-code">
            <img src="{{ $link['qr'] }}" width="256" height="256" alt="订阅链接二维码">
            <figcaption id="qr-hint">使用客户端扫码添加订阅，请勿分享二维码。</figcaption>
        </figure>
        <dialog id="qr-dialog" aria-labelledby="qr-title" aria-describedby="qr-hint">
            <div class="dialog-header">
                <h2 id="qr-title">订阅二维码</h2>
                <button class="button icon-button" id="close-qr" type="button" aria-label="关闭二维码" autofocus>
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
                </button>
            </div>
        </dialog>
    @else
        <p class="fallback-note">链接较长，无法生成二维码，请复制链接导入。</p>
    @endif
</section>
