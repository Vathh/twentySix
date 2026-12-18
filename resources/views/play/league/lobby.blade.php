@extends('layouts.app')

@section('title', 'Mecz ligowy — lobby')

@section('content')
<div
    class="play-stage play-stage--wide"
    x-data="leagueGameLobby(@js([
        'apiToken' => $apiToken,
        'leagueGameId' => $leagueGameId,
        'scoreUrl' => route('play.league.score', $leagueGameId),
        'indexUrl' => route('play.league.index'),
        'reverb' => $reverb,
    ]))"
    x-init="init()"
>
    @include('play.partials.masthead', [
        'image' => asset('images/play/ph-league.jpg'),
        'kicker' => 'Liga',
        'title' => 'Lobby meczu',
        'lead' => 'Skład i format są zablokowane · gra na jednym urządzeniu',
    ])

    <div class="play-stage-body">
        <div class="play-toolbar">
            <button type="button" class="link-back" @click="leave()">← Mecze ligowe</button>
            <span class="play-format-pill" x-show="game" x-text="statusLabel" x-cloak></span>
        </div>

        <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
        <p class="text-text-muted text-sm" x-show="!game && !error">Ładowanie meczu…</p>

        <template x-if="game">
            <div class="play-lobby play-lobby--league">
                <section class="play-panel play-lobby-roster">
                    <div class="play-lobby-head">
                        <h2>Pojedynek</h2>
                        <span class="play-lobby-count" x-text="matchMeta"></span>
                    </div>

                    <div class="play-lobby-versus">
                        <article class="play-lobby-side">
                            <span class="play-lib-mark" x-text="initials(game.player1?.name)"></span>
                            <span class="play-lib-copy">
                                <span class="play-lib-title" x-text="game.player1?.name || 'Gracz'"></span>
                                <span class="play-lib-meta" x-text="sideRole(game.player1)"></span>
                            </span>
                        </article>
                        <span class="play-lobby-vs">vs</span>
                        <article class="play-lobby-side">
                            <span class="play-lib-mark" x-text="initials(game.player2?.name)"></span>
                            <span class="play-lib-copy">
                                <span class="play-lib-title" x-text="game.player2?.name || 'Gracz'"></span>
                                <span class="play-lib-meta" x-text="sideRole(game.player2)"></span>
                            </span>
                        </article>
                    </div>

                    <p class="play-lobby-note" x-text="statusHint"></p>
                </section>

                <section class="play-panel play-lobby-rules">
                    <div class="play-lobby-head">
                        <h2>Format</h2>
                        <span class="play-lobby-count">zablokowany</span>
                    </div>
                    <p class="play-lobby-readonly" x-text="formatSummary"></p>
                    <p class="play-lobby-note">Gospodarz wpisuje oba wyniki na jednym urządzeniu.</p>
                    <p class="play-lobby-note" x-show="game.matchday?.windowLabel" x-text="game.matchday.windowLabel"></p>
                </section>

                <div class="play-lobby-dock">
                    <div>
                        <p class="play-lobby-dock-kicker" x-text="statusLabel"></p>
                        <p class="play-lobby-dock-hint" x-text="statusHint"></p>
                    </div>
                    <div class="play-lobby-dock-actions">
                        <button type="button" class="btn btn-secondary" @click="openLobby()" :disabled="busy || !game.canOpenLobby" x-show="game.canOpenLobby">Otwórz lobby</button>
                        <button type="button" class="btn btn-secondary" @click="accept()" :disabled="busy || !game.canAccept" x-show="game.canAccept">Akceptuj</button>
                        <button type="button" class="btn btn-primary" @click="start()" :disabled="busy || !(game.canStartScoring || game.canResumeScoring)" x-show="game.canStartScoring || game.canResumeScoring">
                            <span x-text="game.canResumeScoring ? 'Wznów scoring' : 'Rozpocznij scoring'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>
@endsection
