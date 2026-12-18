@extends('layouts.app')

@section('title', 'Graj — twentySix')

@section('content')
<div
    class="play-hub"
    x-data="playHub(@js([
        'apiToken' => $apiToken,
        'isGuest' => $isGuest,
        'activeMatchUrl' => '/api/quick-game/lobby/active-match',
        'quickLobbyUrl' => route('play.quick.lobby'),
        'quickScoreUrl' => route('play.quick.score'),
        'trainingSetupUrl' => route('play.training.setup'),
        'trainingHomeUrl' => route('play.training.home'),
        'leagueIndexUrl' => route('play.league.index'),
        'refereeUrl' => route('referee.login'),
        'loginUrl' => route('pages.loginPanel'),
    ]))"
    x-init="init()"
>
    <section class="play-hero">
        <img
            class="play-hero-image"
            src="{{ asset('images/play/ph-hero.jpg') }}"
            alt=""
            width="1600"
            height="900"
        >
        <div class="play-hero-shade"></div>
        <div class="play-hero-copy">
            <p class="play-kicker">Centrum gry</p>
            <h1>Graj</h1>
            <p class="play-hero-lead">
                Przy jednej tarczy albo każdy na swoim telefonie — te same tryby co w aplikacji.
            </p>
        </div>
    </section>

    <div class="play-hub-body">
        <div
            x-show="activeGame"
            x-cloak
            class="play-live"
        >
            <div>
                <p class="play-live-kicker"><span class="play-live-dot" aria-hidden="true"></span> Mecz w toku</p>
                <p class="play-live-title" x-text="activeLabel"></p>
            </div>
            <div class="play-live-actions">
                <a :href="resumeUrl" class="btn btn-primary !py-2 !px-4 text-sm">Wróć do meczu</a>
                <button type="button" class="btn btn-secondary !py-2 !px-4 text-sm" @click="dismissActive()">Ukryj</button>
            </div>
        </div>

        <div class="play-mode-grid {{ $isGuest ? 'play-mode-grid--guest' : '' }}">
            @unless($isGuest)
                <a href="{{ route('play.quick.lobby') }}" class="play-mode play-mode--featured">
                    <img src="{{ asset('images/play/ph-quick.jpg') }}" alt="" width="1600" height="900">
                    <span class="play-mode-shade"></span>
                    <span class="play-mode-body">
                        <span class="play-mode-kicker">Online · FFA 2–8</span>
                        <span class="play-mode-title">Szybka gra</span>
                        <span class="play-mode-hint">Lobby ze znajomymi, zaproszenia, BO3</span>
                        <span class="play-mode-cta">Otwórz lobby</span>
                    </span>
                </a>
                <a href="{{ route('play.league.index') }}" class="play-mode">
                    <img src="{{ asset('images/play/ph-league.jpg') }}" alt="" width="1600" height="900">
                    <span class="play-mode-shade"></span>
                    <span class="play-mode-body">
                        <span class="play-mode-kicker">Sezon</span>
                        <span class="play-mode-title">Mecze ligowe</span>
                        <span class="play-mode-hint">Twoje mecze w otwartym oknie kolejki</span>
                        <span class="play-mode-cta">Lista meczów</span>
                    </span>
                </a>
                <a href="{{ route('play.training.home') }}" class="play-mode">
                    <img src="{{ asset('images/play/ph-training.jpg') }}" alt="" width="1600" height="900">
                    <span class="play-mode-shade"></span>
                    <span class="play-mode-body">
                        <span class="play-mode-kicker">Biblioteka</span>
                        <span class="play-mode-title">Trening</span>
                        <span class="play-mode-hint">Ćwiczenia, plany, wyzwania i wolna gra</span>
                        <span class="play-mode-cta">Wejdź na trening</span>
                    </span>
                </a>
            @else
                <a href="{{ route('play.training.setup') }}" class="play-mode play-mode--featured">
                    <img src="{{ asset('images/play/ph-free.jpg') }}" alt="" width="1600" height="900">
                    <span class="play-mode-shade"></span>
                    <span class="play-mode-body">
                        <span class="play-mode-kicker">Bez konta</span>
                        <span class="play-mode-title">Wolna gra</span>
                        <span class="play-mode-hint">Lokalnie w przeglądarce · 1–8 graczy</span>
                        <span class="play-mode-cta">Ustaw mecz</span>
                    </span>
                </a>
                <a href="{{ route('pages.loginPanel') }}" class="play-mode">
                    <img src="{{ asset('images/play/ph-login.jpg') }}" alt="" width="1600" height="900">
                    <span class="play-mode-shade"></span>
                    <span class="play-mode-body">
                        <span class="play-mode-kicker">Konto</span>
                        <span class="play-mode-title">Zaloguj się</span>
                        <span class="play-mode-hint">Szybka gra, liga i trening strukturalny</span>
                        <span class="play-mode-cta">Zaloguj</span>
                    </span>
                </a>
            @endunless

            <a href="{{ route('referee.login') }}" class="play-mode play-mode--strip">
                <img src="{{ asset('images/play/ph-referee.jpg') }}" alt="" width="1600" height="900">
                <span class="play-mode-shade"></span>
                <span class="play-mode-body">
                    <span class="play-mode-kicker">Turniej</span>
                    <span class="play-mode-title">Sędziowanie</span>
                    <span class="play-mode-hint">Kod albo QR od organizatora</span>
                    <span class="play-mode-cta">Wejdź z kodem</span>
                </span>
            </a>
        </div>
    </div>
</div>
@endsection
