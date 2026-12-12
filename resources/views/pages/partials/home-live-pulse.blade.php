@php
    /** @var list<array{label: string, meta: string|null, url: string}> $liveItems */
    $liveItems = $hub['liveItems'] ?? [];
@endphp

@if(count($liveItems) > 0)
    @php $live = $liveItems[0]; @endphp
    <a href="{{ $live['url'] }}" class="home-live-pulse">
        <span class="home-live-pulse-dot" aria-hidden="true"></span>
        <span class="home-live-pulse-label">Na żywo</span>
        <span class="home-live-pulse-text">{{ $live['label'] }}</span>
        @if(($live['meta'] ?? null) !== null && $live['meta'] !== '')
            <span class="home-live-pulse-meta">{{ $live['meta'] }}</span>
        @endif
        <span class="home-live-pulse-go" aria-hidden="true">›</span>
    </a>
@endif
