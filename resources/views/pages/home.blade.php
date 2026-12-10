@extends('layouts.app')

@section('title', 'twentySix')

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
                    <h1 class="landing-headline">Wieczór meczowy.<br>Wyniki na żywo.</h1>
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
                    <h2 class="landing-title">Prowadź rozgrywki jak na sali</h2>
                    <p class="landing-text">
                        Grupy, drabinki i sędziowanie — w przeglądarce i na tablecie.
                        Ten sam mecz, ten sam wynik, bez chaosu na kartce.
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
                    <h2 class="landing-title">Scoring w ręku — trening i quick game</h2>
                    <p class="landing-text">
                        Wpisywanie wyniku przy tarczy, lobby ze znajomymi i tryb FFA.
                        Web do zarządzania, telefon do gry.
                    </p>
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
        @if(($homeLayout ?? 'stack') === 'split')
            @include('pages.partials.home-layout-split', ['hub' => $hub, 'feed' => $feed, 'homeLayout' => $homeLayout])
        @else
            @include('pages.partials.home-layout-stack', ['hub' => $hub, 'feed' => $feed, 'homeLayout' => $homeLayout ?? 'stack'])
        @endif
    @endauth

@endsection
