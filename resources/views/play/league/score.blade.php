@extends('layouts.app')

@section('title', 'Mecz ligowy — scoring')

@section('content')
<div
    class="play-score play-stage play-stage--wide"
    x-data="leagueGameScoring(@js([
        'apiToken' => $apiToken,
        'leagueGameId' => $leagueGameId,
        'indexUrl' => route('play.league.index'),
        'reverb' => $reverb,
    ]))"
    x-init="init()"
    @keydown.window="handleScorePadKey($event)"
>
    <div class="play-stage-body">
    <div class="play-toolbar">
        <button type="button" class="link-back" @click="leave()">← Mecze</button>
        <span class="play-format-pill" x-text="label"></span>
    </div>

    <div
        x-show="isFinished"
        x-cloak
        class="play-finish"
    >
        <p class="font-semibold text-success-bright mb-2">Mecz zakończony</p>
        <button type="button" class="btn btn-primary !py-2" @click="leave()">Wróć</button>
    </div>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <div class="play-scoreboard grid-cols-2">
        <div
            class="play-score-card"
            :class="turnIndex === 0 && 'is-turn'"
        >
            <div class="play-score-name truncate" x-text="player1?.name ?? 'Gracz 1'"></div>
            <div class="play-score-remaining" x-text="remaining(player1)"></div>
            <div class="play-score-meta">Wynik: <span x-text="matchScore(player1)"></span></div>
        </div>
        <div
            class="play-score-card"
            :class="turnIndex === 1 && 'is-turn'"
        >
            <div class="play-score-name truncate" x-text="player2?.name ?? 'Gracz 2'"></div>
            <div class="play-score-remaining" x-text="remaining(player2)"></div>
            <div class="play-score-meta">Wynik: <span x-text="matchScore(player2)"></span></div>
        </div>
    </div>

    <template x-if="!isFinished">
        <div>
            @include('play.partials.score-pad')
        </div>
    </template>

    <div x-show="openerOpen" x-cloak class="play-modal-backdrop">
        <div class="play-modal">
            <p class="font-semibold text-lg mb-3">Kto zaczyna?</p>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" class="btn btn-primary" @click="chooseOpener(0)" x-text="player1?.name ?? 'Gracz 1'"></button>
                <button type="button" class="btn btn-primary" @click="chooseOpener(1)" x-text="player2?.name ?? 'Gracz 2'"></button>
            </div>
        </div>
    </div>
    </div>
</div>
@endsection
