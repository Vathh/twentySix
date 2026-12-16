@php
    $ambience = $hub['ambience'] ?? 'default';
@endphp
<div class="home-auth-shell home-auth-shell--ambience-{{ $ambience }}">
    <div
        class="home-auth home-auth--split"
        @if(($hub['playerId'] ?? null) !== null)
            x-data="homeHubData()"
        @endif
    >
        @include('pages.partials.home-live-pulse', ['hub' => $hub])
        {{-- Telefon: wyzwanie → cześć → nadchodzące → z bańki → gdzie gram → historia --}}
        @include('pages.partials.home-promo')
        <div class="home-auth-inner home-split-grid">
            <div class="home-hub-watermark" aria-hidden="true">
                <img src="{{ asset('images/home/dartboard-mark.svg') }}" alt="" width="220" height="220">
            </div>
            @include('pages.partials.home-hub', ['hub' => $hub])
            <div class="home-split-block home-split-block--feed">
                @include('pages.partials.home-feed-section', ['feed' => $feed])
            </div>
        </div>
    </div>
</div>
