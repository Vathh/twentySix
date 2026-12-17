@extends('layouts.app')

@section('title', 'Mecz ligowy — scoring')

@section('content')
<div
    class="play-score max-w-2xl mx-auto"
    x-data="leagueGameScoring(@js([
        'apiToken' => $apiToken,
        'leagueGameId' => $leagueGameId,
        'indexUrl' => route('play.league.index'),
        'reverb' => $reverb,
    ]))"
    x-init="init()"
>
    <div class="flex items-center justify-between mb-4">
        <button type="button" class="link-back" @click="leave()">← Mecze</button>
        <span class="text-sm text-text-muted" x-text="label"></span>
    </div>

    <div
        x-show="isFinished"
        x-cloak
        class="mb-4 p-4 rounded-xl border border-success/40 bg-success-muted/20 text-center"
    >
        <p class="font-semibold text-success-bright mb-2">Mecz zakończony</p>
        <button type="button" class="btn btn-primary !py-2" @click="leave()">Wróć</button>
    </div>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <div class="grid grid-cols-2 gap-3 mb-4">
        <div
            class="rounded-xl border p-4 text-center"
            :class="turnIndex === 0 ? 'border-accent bg-accent/10' : 'border-border bg-bg-elevated/40'"
        >
            <div class="font-semibold truncate" x-text="player1?.name ?? 'Gracz 1'"></div>
            <div class="text-3xl font-bold text-accent my-2 tabular-nums" x-text="remaining(player1)"></div>
            <div class="text-sm text-text-muted">Wynik: <span x-text="matchScore(player1)"></span></div>
        </div>
        <div
            class="rounded-xl border p-4 text-center"
            :class="turnIndex === 1 ? 'border-accent bg-accent/10' : 'border-border bg-bg-elevated/40'"
        >
            <div class="font-semibold truncate" x-text="player2?.name ?? 'Gracz 2'"></div>
            <div class="text-3xl font-bold text-accent my-2 tabular-nums" x-text="remaining(player2)"></div>
            <div class="text-sm text-text-muted">Wynik: <span x-text="matchScore(player2)"></span></div>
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
@endsection
