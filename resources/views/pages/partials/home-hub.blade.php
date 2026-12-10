{{-- Wspólna treść huba (stack i split). Oczekuje $hub. --}}
@php
    /** @var array{playerName: string, invitationCount: int, places: list<array{label: string, url: string, kind: string}>, placesTotal: int} $hub */
    $invitationCount = (int) ($hub['invitationCount'] ?? 0);
    $places = $hub['places'] ?? [];
    $placesTotal = (int) ($hub['placesTotal'] ?? 0);
@endphp

<section class="home-hub" aria-label="Twój hub">
    <header class="home-hub-welcome">
        <p class="home-hub-kicker">twentySix</p>
        <h1 class="home-hub-title">Cześć, {{ $hub['playerName'] }}</h1>
        <p class="home-hub-lead">Turnieje, organizacje i tablica bańki — w jednym miejscu.</p>
    </header>

    <section class="home-hub-block" aria-labelledby="home-hub-now">
        <h2 id="home-hub-now" class="home-hub-block-title">Teraz</h2>
        <div class="home-hub-actions">
            <a href="{{ route('invitations.index') }}" class="home-hub-action {{ $invitationCount > 0 ? 'home-hub-action--accent' : '' }}">
                <span class="home-hub-action-label">Zaproszenia</span>
                @if($invitationCount > 0)
                    <span class="home-hub-action-badge">{{ $invitationCount }}</span>
                @else
                    <span class="home-hub-action-meta">Brak nowych</span>
                @endif
            </a>
            <a href="{{ route('referee.login') }}" class="home-hub-action">
                <span class="home-hub-action-label">Sędziowanie</span>
                <span class="home-hub-action-meta">Tablet / przeglądarka</span>
            </a>
            @if(config('mobile.apk_download_url'))
                <a
                    href="{{ \App\Support\MobileApkDownloadUrl::href(config('mobile.apk_download_url')) }}"
                    class="home-hub-action"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <span class="home-hub-action-label">Pobierz aplikację mobilną</span>
                    <span class="home-hub-action-meta">Quick game i trening</span>
                </a>
            @endif
        </div>
    </section>

    <section class="home-hub-block" aria-labelledby="home-hub-places">
        <div class="home-hub-block-head">
            <h2 id="home-hub-places" class="home-hub-block-title">Gdzie gram</h2>
            @if($placesTotal > 0)
                <a href="{{ route('me.index') }}" class="home-hub-more">Wszystkie</a>
            @endif
        </div>

        @if(count($places) === 0)
            <p class="home-hub-empty">
                Nie jesteś jeszcze w żadnej organizacji ani turnieju.
                <a href="{{ route('tournaments.index') }}">Zobacz turnieje</a>
                albo
                <a href="{{ route('players.search') }}">szukaj graczy</a>.
            </p>
        @else
            <ul class="home-hub-chips">
                @foreach($places as $place)
                    <li>
                        <a href="{{ $place['url'] }}" class="home-hub-chip" data-kind="{{ $place['kind'] }}">
                            {{ $place['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
