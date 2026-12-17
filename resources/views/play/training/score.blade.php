@extends('layouts.app')

@section('title', 'Wolna gra — scoring')

@section('content')
<div
    class="play-score max-w-2xl mx-auto"
    x-data="localFfaScoring(@js([
        'setupUrl' => route('play.training.setup'),
        'hubUrl' => route('play.hub'),
    ]))"
    x-init="init()"
    @keydown.window="if ($event.key >= '0' && $event.key <= '9') appendDigit($event.key)"
>
    <div class="flex items-center justify-between mb-4">
        <button type="button" class="link-back" @click="leave()">← Setup</button>
        <span class="text-sm text-text-muted" x-text="label"></span>
    </div>

    <div
        x-show="finished"
        x-cloak
        class="mb-4 p-4 rounded-xl border border-success/40 bg-success-muted/20 text-center"
    >
        <p class="font-semibold text-success-bright mb-1">Koniec meczu</p>
        <p class="text-sm text-text-muted mb-3" x-text="players[state.winnerIndex]?.name ?? ''"></p>
        <a href="{{ route('play.training.setup') }}" class="btn btn-primary !py-2">Nowa gra</a>
    </div>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <div class="grid gap-2 mb-4" :class="players.length > 4 ? 'grid-cols-2 md:grid-cols-4' : 'grid-cols-2'">
        <template x-for="(p, i) in players" :key="i">
            <div
                class="rounded-xl border p-3 text-center transition"
                :class="state.currentPlayerIndex === i && !finished ? 'border-accent bg-accent/10' : 'border-border bg-bg-elevated/40'"
            >
                <div class="font-semibold truncate text-sm" x-text="p.name"></div>
                <div class="text-2xl font-bold text-accent tabular-nums my-1" x-text="isX01Game ? p.remaining : p.pointsScored"></div>
                <div class="text-xs text-text-muted" x-show="isX01Game">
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
@endsection
