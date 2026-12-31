<section class="subscription-card" aria-label="订阅情况">
    <div class="plan">
        <div class="plan-heading">
            <h2>{{ $subscription['plan_name'] }}</h2>
            <span class="status status-{{ $subscription['status'] }}">
                <span class="status-dot" aria-hidden="true"></span>{{ $subscription['status_label'] }}
            </span>
        </div>
        @if ($subscription['has_quota'])
            @php($usedPercent = $subscription['usage_percent'])
            @php($remaining = explode(' ', $subscription['remaining'], 2))
            <div class="usage">
                <div class="gauge" role="meter" aria-label="已用流量" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $usedPercent }}" aria-valuetext="已用 {{ $usedPercent }}%，上传 {{ $subscription['upload'] }}，下载 {{ $subscription['download'] }}，共 {{ $subscription['total'] }}" title="上传 {{ $subscription['upload'] }}，下载 {{ $subscription['download'] }}">
                    <svg viewBox="0 0 100 100" aria-hidden="true" fill="none" stroke-width="8">
                        <circle class="track" cx="50" cy="50" r="45"/>
                        @if ($usedPercent > 0)
                            <circle class="value" cx="50" cy="50" r="45" pathLength="100" stroke-dasharray="100" stroke-dashoffset="{{ 100 - $usedPercent }}" stroke-linecap="butt" transform="rotate(-90 50 50)"/>
                        @endif
                    </svg>
                    <span aria-hidden="true"><strong>{{ $usedPercent }}%</strong>已用</span>
                </div>
                <div class="balance">
                    <p class="remaining-label">剩余流量</p>
                    <p class="remaining">{{ $remaining[0] }} <span>{{ $remaining[1] }}</span></p>
                    <p class="traffic-summary">已用 {{ $subscription['used'] }} / 共 {{ $subscription['total'] }}</p>
                    <p class="traffic-breakdown">上传 {{ $subscription['upload'] }} · 下载 {{ $subscription['download'] }}</p>
                </div>
            </div>
        @elseif ($subscription['status'] !== 'inactive')
            <p class="traffic-summary">已用 {{ $subscription['used'] }} / 共 {{ $subscription['total'] }}</p>
        @endif
        @if ($subscription['status'] !== 'active')
            <p class="state-message">{{ $subscription['message'] }}</p>
        @endif
    </div>
    <dl class="details">
        <div>
            <dt><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7.5 3v4m9-4v4M3 10h18"/></svg>到期时间</dt>
            <dd>{{ $subscription['expiry'] }}</dd>
        </div>
        @if ($subscription['status'] !== 'inactive')
            <div>
                <dt><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 5v5h-5M4 19v-5h5M4.6 9A8 8 0 0 1 20 10M19.4 15A8 8 0 0 1 4 14"/></svg>流量重置</dt>
                <dd>{{ $subscription['reset'] }}</dd>
            </div>
            <div>
                <dt><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 16H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2v1M8 16v4m-3 0h5"/><rect x="13" y="10" width="9" height="12" rx="2"/><path d="M17 19h1"/></svg>设备限制</dt>
                <dd>{{ $subscription['devices'] }}</dd>
            </div>
        @endif
        @if ($nodeTypes)
            <div class="node-types">
                <dt><svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 10 5-10 5L2 8l10-5Zm-10 9 10 5 10-5M2 16l10 5 10-5"/></svg>节点类型</dt>
                <dd class="type-tags">@foreach ($nodeTypes as $type)<span class="type-tag">{{ $type }}</span>@endforeach</dd>
            </div>
        @endif
    </dl>
</section>
