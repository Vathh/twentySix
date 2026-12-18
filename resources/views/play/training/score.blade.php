@extends('layouts.app')

@section('title', 'Wolna gra — scoring')

@section('content')
<div
    class="play-score play-stage play-stage--wide"
    x-data="localFfaScoring(@js([
        'setupUrl' => route('play.training.setup'),
        'hubUrl' => route('play.hub'),
    ]))"
    x-init="init()"
    @keydown.window="handleScorePadKey($event)"
>
    <div class="play-stage-body">
    <div class="play-toolbar">
        <button type="button" class="link-back" @click="leave()">← Setup</button>
        <span class="play-format-pill" x-text="label"></span>
    </div>

    <div
        x-show="finished"
        x-cloak
        class="play-finish"
    >
        <p class="font-semibold text-success-bright mb-1">Koniec meczu</p>
        <p class="text-sm text-text-muted mb-3" x-text="players[state.winnerIndex]?.name ?? ''"></p>
        <a href="{{ route('play.training.setup') }}" class="btn btn-primary !py-2">Nowa gra</a>
    </div>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <div class="play-scoreboard" :class="players.length > 4 ? 'grid-cols-2 md:grid-cols-4' : 'grid-cols-2'">
        <template x-for="(p, i) in players" :key="i">
            <div
                class="play-score-card"
                :class="state.currentPlayerIndex === i && !finished && 'is-turn'"
            >
                <div class="play-score-name truncate" x-text="p.name"></div>
                <div class="play-score-remaining" x-text="isX01Game ? p.remaining : p.pointsScored"></div>
                <div class="play-score-meta" x-show="isX01Game">
                    L <span x-text="p.legsWon"></span>
                    <span x-show="(state.format.setsToWinMatch || 1) > 1"> · S <span x-text="p.setsWon"></span></span>
                </div>
            </div>
        </template>
    </div>

    <template x-if="!finished">
        <div>
            @include('play.partials.score-pad')
        </div>
    </template>
    </div>
</div>
@endsection
