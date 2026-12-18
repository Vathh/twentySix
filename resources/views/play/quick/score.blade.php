@extends('layouts.app')

@section('title', 'Szybka gra — scoring')

@section('content')
<div
    class="play-score play-stage play-stage--wide"
    x-data="ffaOnlineScoring(@js([
        'apiToken' => $apiToken,
        'lobbyId' => $lobbyId,
        'hubUrl' => route('play.hub'),
        'reverb' => $reverb,
        'player' => $player ? ['id' => $player->id, 'name' => $player->name, 'userId' => Auth::id()] : null,
    ]))"
    x-init="init()"
    @keydown.window="handleScorePadKey($event)"
>
    <div class="play-stage-body">
    <div class="play-toolbar">
        <button type="button" class="link-back" @click="leave()">← Graj</button>
        <div class="flex items-center gap-2">
            <a :href="liveUrl" target="_blank" class="text-xs text-accent underline">Live</a>
            <span class="play-format-pill" x-text="label"></span>
        </div>
    </div>

    <div
        x-show="isFinished"
        x-cloak
        class="play-finish"
    >
        <p class="font-semibold text-success-bright mb-2">Mecz zakończony</p>
        <button type="button" class="btn btn-primary !py-2" @click="leave()">Wróć</button>
    </div>

    <p class="text-center text-sm text-text-muted mb-3" x-show="waitingMessage" x-text="waitingMessage" x-cloak></p>
    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <div class="play-scoreboard" :class="players.length > 4 ? 'grid-cols-2 md:grid-cols-4' : 'grid-cols-2'">
        <template x-for="(p, i) in players" :key="p.playerId ?? p.id ?? i">
            <div
                class="play-score-card"
                :class="currentIndex === i && !isFinished && 'is-turn'"
            >
                <div class="play-score-name truncate" x-text="p.name"></div>
                <div class="play-score-remaining" x-text="remaining(p)"></div>
                <div class="play-score-meta">
                    <span x-text="matchScore(p)"></span>
                </div>
            </div>
        </template>
    </div>

    <template x-if="!isFinished">
        <div>
            @include('play.partials.score-pad')
            <button
                type="button"
                class="btn btn-secondary w-full mt-3 !py-2 text-danger"
                x-show="youAreHost"
                x-cloak
                @click="abort()"
            >Anuluj mecz</button>
        </div>
    </template>
    </div>
</div>
@endsection
