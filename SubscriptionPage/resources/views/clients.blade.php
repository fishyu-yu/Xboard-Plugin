<section id="import-controls" @if ($android) data-packages="{{ json_encode($packages) }}" @endif aria-labelledby="import-title">
    <div class="import-heading">
        <h2 id="import-title">导入客户端</h2>
        <div class="segmented platforms" role="group" aria-label="筛选客户端" hidden>
            <button type="button" id="device-label" aria-controls="client-list"></button>
            <button type="button" id="all-clients" aria-controls="client-list">全部</button>
        </div>
    </div>
    <p id="import-hint" aria-live="polite">选择已安装的客户端，一键导入订阅。</p>
    @if ($download)
        <a class="whale-download" href="{{ $download }}" rel="noopener noreferrer" target="_blank" hidden>
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
            <span><strong>下载 Whale Network</strong><small>登录后自动同步节点，无需导入链接</small></span>
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
        </a>
    @endif
    <div class="client-buttons" id="client-list" role="group" aria-label="一键导入客户端" aria-describedby="import-hint">
        @foreach ($imports as $id => $client)
            <a class="client-button" data-client="{{ $id }}" data-platforms="{{ implode(' ', $client['platforms']) }}" data-label="{{ $client['label'] }}"
                @if ($client['unavailable']) aria-disabled="true" title="{{ $client['unavailable'] }}" data-unavailable="{{ $client['unavailable'] }}"
                @else href="{{ $client['url'] }}" rel="noreferrer" @endif>
                <span class="client-icon-wrap" aria-hidden="true">
                    @if ($client['icon_mask'] && $client['icon'])
                        <svg class="client-icon client-icon-mask" viewBox="0 0 100 100">
                            <defs><mask id="client-mask-{{ $id }}" x="0" y="0" width="100" height="100" maskUnits="userSpaceOnUse" mask-type="alpha">
                                <image href="{{ $client['icon'] }}" width="100" height="100" preserveAspectRatio="xMidYMid meet"/>
                            </mask></defs>
                            <rect width="100" height="100" fill="currentColor" mask="url(#client-mask-{{ $id }})"/>
                        </svg>
                    @elseif ($client['icon'])
                        <picture>
                            @if ($client['icon_dark'])
                                <source media="(prefers-color-scheme: dark)" srcset="{{ $client['icon_dark'] }}">
                            @endif
                            <img class="client-icon" src="{{ $client['icon'] }}" width="28" height="28" alt="">
                        </picture>
                    @else
                        <svg class="icon" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                    @endif
                </span>
                <span class="client-name">{{ $client['label'] }}@if ($client['unavailable'])<small>需要 HTTPS</small>@endif</span>
                @unless ($client['unavailable'])
                    <svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 18 18 6M6 6h12v12"/></svg>
                @endunless
            </a>
        @endforeach
    </div>
</section>
