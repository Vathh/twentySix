@extends('layouts.app')

@section('title', 'Graj — twentySix')

@section('content')
<div
    class="play-hub max-w-2xl mx-auto"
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
    <header class="mb-6">
        <h1 class="text-2xl md:text-3xl font-bold tracking-tight text-text" style="font-family: 'Space Grotesk', sans-serif;">
            Graj
        </h1>
        <p class="mt-1 text-text-muted text-sm md:text-base">
            Centrum gry w przeglądarce — te same tryby co w aplikacji.
        </p>
    </header>

    <div
        x-show="activeGame"
        x-cloak
        class="mb-5 rounded-xl border border-accent/40 bg-accent/10 p-4"
    >
        <p class="font-semibold text-text mb-1">Mecz w toku</p>
        <p class="text-sm text-text-muted mb-3" x-text="activeLabel"></p>
        <div class="flex flex-wrap gap-2">
            <a :href="resumeUrl" class="btn btn-primary !py-2 !px-4 text-sm">Wróć do meczu</a>
            <button type="button" class="btn !py-2 !px-4 text-sm" @click="dismissActive()">Ukryj</button>
        </div>
    </div>

    <p class="text-xs font-semibold uppercase tracking-wider text-text-muted mb-2">Graj</p>
    <div class="space-y-3 mb-8">
        @unless($isGuest)
            <a href="{{ route('play.quick.lobby') }}" class="play-tile play-tile--primary">
                <span class="play-tile-title">Szybka gra online</span>
                <span class="play-tile-hint">Lobby ze znajomymi · FFA 2–8</span>
            </a>
            <a href="{{ route('play.league.index') }}" class="play-tile">
                <span class="play-tile-title">Mecze ligowe</span>
                <span class="play-tile-hint">Twoje mecze w otwartym sezonie</span>
            </a>
            <a href="{{ route('play.training.home') }}" class="play-tile">
                <span class="play-tile-title">Trening</span>
                <span class="play-tile-hint">Plany, ćwiczenia i wolna gra</span>
            </a>
        @else
            <a href="{{ route('play.training.setup') }}" class="play-tile play-tile--primary">
                <span class="play-tile-title">Wolna gra</span>
                <span class="play-tile-hint">Bez konta, lokalnie w przeglądarce</span>
            </a>
            <a href="{{ route('pages.loginPanel') }}" class="play-tile">
                <span class="play-tile-title">Zaloguj się</span>
                <span class="play-tile-hint">Szybka gra, liga i trening strukturalny</span>
            </a>
        @endunless
    </div>

    <p class="text-xs font-semibold uppercase tracking-wider text-text-muted mb-2">Turniej</p>
    <div class="space-y-3">
        <a href="{{ route('referee.login') }}" class="play-tile play-tile--referee">
            <span class="play-tile-title">Sędziowanie turnieju</span>
            <span class="play-tile-hint">Kod / QR od organizatora</span>
        </a>
    </div>
</div>
@endsection
