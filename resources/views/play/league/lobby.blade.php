@extends('layouts.app')

@section('title', 'Mecz ligowy — lobby')

@section('content')
<div
    class="max-w-xl mx-auto"
    x-data="leagueGameLobby(@js([
        'apiToken' => $apiToken,
        'leagueGameId' => $leagueGameId,
        'scoreUrl' => route('play.league.score', $leagueGameId),
        'indexUrl' => route('play.league.index'),
        'reverb' => $reverb,
    ]))"
    x-init="init()"
>
    <button type="button" class="link-back mb-4" @click="leave()">← Mecze ligowe</button>
    <h1 class="text-2xl font-bold mb-2" style="font-family: 'Space Grotesk', sans-serif;">Lobby meczu</h1>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <template x-if="game">
        <div class="space-y-4">
            <p class="text-lg font-semibold" x-text="(game.player1?.name || 'A') + ' vs ' + (game.player2?.name || 'B')"></p>
            <p class="text-sm text-text-muted" x-text="'Status: ' + (game.status || '—')"></p>
            <div class="flex flex-col gap-2">
                <button type="button" class="btn btn-secondary" @click="openLobby()" :disabled="busy || !game.canOpenLobby" x-show="game.canOpenLobby">Otwórz lobby</button>
                <button type="button" class="btn btn-secondary" @click="accept()" :disabled="busy || !game.canAccept" x-show="game.canAccept">Akceptuj</button>
                <button type="button" class="btn btn-primary" @click="start()" :disabled="busy || !(game.canStartScoring || game.canResumeScoring)" x-show="game.canStartScoring || game.canResumeScoring">
                    <span x-text="game.canResumeScoring ? 'Wznów scoring' : 'Rozpocznij scoring'"></span>
                </button>
            </div>
        </div>
    </template>
</div>
@endsection
