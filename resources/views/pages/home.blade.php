@extends('layouts.app')

@section('title', 'twentySix')

@section('scripts')
@if((($hub ?? [])['playerId'] ?? null) !== null)
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('homeHubData', () => ({
        gameHistory: {
            items: @json($hub['gameHistoryItems'] ?? []),
            hasMore: @json($hub['gameHistoryHasMore'] ?? false),
            page: 1,
            loading: false
        },
        loadMoreGames() {
            if (this.gameHistory.loading || !this.gameHistory.hasMore) return;
            this.gameHistory.loading = true;
            fetch('{{ url('/players') }}/{{ $hub['playerId'] }}/games?page=' + (this.gameHistory.page + 1), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.json())
            .then(data => {
                this.gameHistory.items = this.gameHistory.items.concat(data.items);
                this.gameHistory.hasMore = data.has_more;
                this.gameHistory.page++;
            })
            .finally(() => { this.gameHistory.loading = false; });
        },
        typeLabel(type) {
            if (type === 'quick') return 'Szybkie';
            if (type === 'group' || type === 'playoff') return 'Turniej';
            if (type === 'league') return 'Liga';
            if (type === 'training') return 'Trening';
            return type || '–';
        },
        typeTone(type) {
            if (type === 'quick') return 'quick';
            if (type === 'league') return 'league';
            if (type === 'training') return 'training';
            if (type === 'group' || type === 'playoff') return 'tournament';
            return 'muted';
        },
        resultLabel(result) {
            if (result === 'wygrana') return 'Wygrana';
            if (result === 'porażka') return 'Porażka';
            return result || '–';
        },
        formatScore(score) {
            return score ? String(score).replaceAll(' : ', '–') : '';
        },
        historyDate(formatted) {
            return String(formatted || '').split(' ')[0] || '–';
        },
        historyTime(formatted) {
            return String(formatted || '').split(' ')[1] || '';
        },
        gameUrl(m) {
            if (m?.type === 'league' && m?.id) {
                return '{{ url('/league-games') }}/' + m.id;
            }
            if (!m?.id || !['quick', 'group', 'playoff'].includes(m.type)) {
                return null;
            }
            return '{{ url('/games') }}/' + m.type + '/' + m.id;
        },
        openGame(m) {
            const url = this.gameUrl(m);
            if (url) {
                window.location.href = url;
            }
        }
    }));
});
</script>
@endif
@endsection

@section('content')

    @guest
    <div class="landing">
        <section class="landing-hero" aria-label="twentySix">
            <div class="landing-hero-media" aria-hidden="true">
                <img
                    src="{{ asset('images/landing/hero-placeholder.jpg') }}"
                    alt=""
                    class="landing-hero-image"
                    width="1920"
                    height="1080"
                    fetchpriority="high"
                >
            </div>
            <div class="landing-hero-shade" aria-hidden="true"></div>
            <div class="landing-section-inner landing-hero-inner">
                <div class="landing-hero-content">
                    <p class="landing-brand">twentySix</p>
                    <h1 class="landing-headline">Sport, który łączy.<br>Rywalizacja, która wciąga</h1>
                    <p class="landing-lead">
                        Organizacje, turnieje i aplikacja do scoringu — wszystko w jednym miejscu.
                    </p>
                    <div class="landing-cta">
                        <a href="{{ route('tournaments.index') }}" class="btn btn-primary landing-cta-primary">Zobacz turnieje</a>
                        <a href="{{ route('pages.registerPanel') }}" class="btn btn-secondary">Dołącz</a>
                    </div>
                </div>
            </div>
        </section>

        @include('pages.partials.landing-live', [
            'landingTournaments' => $landingTournaments ?? [],
            'landingOrganizations' => $landingOrganizations ?? [],
        ])

        <section class="landing-section landing-feature">
            <div class="landing-section-inner landing-feature-grid">
                <div class="landing-copy">
                    <p class="landing-kicker">Turnieje</p>
                    <h2 class="landing-title">Turniej pod pełną kontrolą</h2>
                    <p class="landing-text">
                        Od zapisów zawodników, przez grupy i drabinki, aż po wyniki i sędziowanie.
                        Wszystko, czego potrzebujesz do sprawnego przeprowadzenia turnieju.
                    </p>
                    <div class="landing-inline-actions">
                        <a href="{{ route('tournaments.index') }}" class="btn btn-primary">Przeglądaj turnieje</a>
                        <a href="{{ route('referee.login') }}" class="btn btn-secondary">Sędziowanie</a>
                    </div>
                </div>
                <div class="landing-bleed" aria-hidden="true">
                    <img
                        src="{{ asset('images/landing/tournament-placeholder.jpg') }}"
                        alt=""
                        width="1600"
                        height="900"
                        loading="lazy"
                    >
                </div>
            </div>
        </section>

        <section class="landing-section landing-feature landing-feature-reverse">
            <div class="landing-section-inner landing-feature-grid">
                <div class="landing-copy">
                    <p class="landing-kicker">Aplikacja</p>
                    <h2 class="landing-title">Graj, trenuj i rywalizuj.</h2>
                    <p class="landing-text">
                        Wszystko, co potrzebne do gry, zawsze pod ręką.
                        Sędziuj mecze turniejowe, trenuj swoje umiejętności i rywalizuj ze znajomymi — gdziekolwiek jesteś.
                    </p>
                    <div class="landing-inline-actions">
                        @if(config('mobile.apk_download_url'))
                            <a
                                href="{{ \App\Support\MobileApkDownloadUrl::href(config('mobile.apk_download_url')) }}"
                                class="btn btn-primary"
                                target="_blank"
                                rel="noopener noreferrer"
                            >Pobierz aplikację</a>
                        @else
                            <a href="{{ route('pages.loginPanel') }}" class="btn btn-primary">Zaloguj się</a>
                        @endif
                    </div>
                </div>
                <div class="landing-bleed" aria-hidden="true">
                    <img
                        src="{{ asset('images/landing/app-placeholder.jpg') }}"
                        alt=""
                        width="1600"
                        height="900"
                        loading="lazy"
                    >
                </div>
            </div>
        </section>

        <section class="landing-footer-cta">
            <div class="landing-section-inner landing-footer-cta-inner">
                <h2 class="landing-title">Gotowy na mecz?</h2>
                <p class="landing-text">Załóż konto albo od razu zajrzyj w turnieje.</p>
                <div class="landing-cta">
                    <a href="{{ route('pages.registerPanel') }}" class="btn btn-primary landing-cta-primary">Dołącz</a>
                    <a href="{{ route('pages.loginPanel') }}" class="btn btn-secondary">Zaloguj się</a>
                </div>
            </div>
        </section>
    </div>
    @endguest

    @auth
        @include('pages.partials.home-layout-split', ['hub' => $hub, 'feed' => $feed])
    @endauth

@endsection
