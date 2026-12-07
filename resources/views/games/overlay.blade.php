@extends('layouts.broadcast')

@section('title', $player1->name.' vs '.$player2->name)

@section('content')
    @php
        $liveP1 = $initialState['players'][0] ?? [];
        $liveP2 = $initialState['players'][1] ?? [];
        $liveMatchFormat = $initialState['game']['matchFormat'] ?? [];
        $liveIsMultiSet = (int) ($liveMatchFormat['setsToWinMatch'] ?? 1) > 1;
        $livePrimaryLeft = $liveIsMultiSet
            ? (int) ($liveP1['setsWon'] ?? 0)
            : (int) ($liveP1['legsWonInSet'] ?? $liveP1['legsWon'] ?? 0);
        $livePrimaryRight = $liveIsMultiSet
            ? (int) ($liveP2['setsWon'] ?? 0)
            : (int) ($liveP2['legsWonInSet'] ?? $liveP2['legsWon'] ?? 0);
        $livePrimaryUnit = $liveIsMultiSet ? 'SETY' : 'LEGI';
        $liveLegsLeft = (int) ($liveP1['legsWonInSet'] ?? $liveP1['legsWon'] ?? 0);
        $liveLegsRight = (int) ($liveP2['legsWonInSet'] ?? $liveP2['legsWon'] ?? 0);
        $liveDistanceLabel = \App\Domain\GameScoring\MatchFormat::fromArray($liveMatchFormat)->broadcastDistanceLabel();
        $liveAvg1 = \App\Support\AverageFormat::display($liveP1['gameAverage'] ?? null);
        $liveAvg2 = \App\Support\AverageFormat::display($liveP2['gameAverage'] ?? null);
        $liveFinished = ($initialState['game']['status'] ?? '') === 'finished';
        $liveRemaining1 = $liveFinished ? '—' : ($liveP1['remaining'] ?? '—');
        $liveRemaining2 = $liveFinished ? '—' : ($liveP2['remaining'] ?? '—');
        $overlayEvent = $subtitle;
        $overlayRound = match ($kind) {
            'group' => 'Faza grupowa'.(! empty($groupNumber) ? ' · Grupa '.$groupNumber : ''),
            'playoff' => \App\Support\Tournament\PlayoffRoundLabel::broadcastLabel((string) ($playoffRound ?? '')),
            default => (string) $label,
        };
    @endphp
    <div
        class="game-overlay-stage"
        x-data="gameLiveViewer(@js([
            'initialState' => $initialState,
            'channel' => $broadcastChannel,
            'stateUrl' => $liveStateUrl,
            'showUrl' => $overlayShowUrl,
            'reverb' => $reverb,
            'redirectOnFinish' => false,
            'previewDemo' => (bool) $overlayPreview,
            'overlayFx' => true,
        ]))"
        x-init="init()"
    >
        <div class="game-overlay-dock">
            <div
                class="game-overlay-stat-panel"
                x-bind:class="{ 'is-visible': !!statPanel }"
                x-show="statPanel"
                x-cloak
                x-transition:enter="game-overlay-stat-panel-enter"
                x-transition:enter-start="game-overlay-stat-panel-enter-start"
                x-transition:enter-end="game-overlay-stat-panel-enter-end"
                x-transition:leave="game-overlay-stat-panel-leave"
                x-transition:leave-start="game-overlay-stat-panel-leave-start"
                x-transition:leave-end="game-overlay-stat-panel-leave-end"
                x-bind:data-type="statPanel?.type || ''"
                aria-live="polite"
            >
                <div class="game-overlay-stat-panel-inner">
                    <p class="game-overlay-stat-panel-title" x-text="statPanel?.panel?.title || ''"></p>
                    <template x-if="statPanel?.type === 'scoring_buckets'">
                        <div class="game-overlay-stat-table">
                            <div class="game-overlay-stat-table-head">
                                <span x-text="statPanel.panel.players.left"></span>
                                <span></span>
                                <span x-text="statPanel.panel.players.right"></span>
                            </div>
                            <template x-for="row in (statPanel.panel.rows || [])" :key="row.label">
                                <div class="game-overlay-stat-table-row">
                                    <span class="game-overlay-stat-num" x-text="row.left"></span>
                                    <span class="game-overlay-stat-label" x-text="row.label"></span>
                                    <span class="game-overlay-stat-num" x-text="row.right"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                    <template x-if="statPanel?.type === 'leg_darts'">
                        <div class="game-overlay-stat-table">
                            <div class="game-overlay-stat-table-head">
                                <span x-text="statPanel.panel.players.left"></span>
                                <span class="game-overlay-stat-label">Leg</span>
                                <span x-text="statPanel.panel.players.right"></span>
                            </div>
                            <template x-for="row in (statPanel.panel.legs || [])" :key="row.legNumber">
                                <div class="game-overlay-stat-table-row">
                                    <span class="game-overlay-stat-num" x-text="row.left ?? ''"></span>
                                    <span class="game-overlay-stat-label" x-text="row.legNumber"></span>
                                    <span class="game-overlay-stat-num" x-text="row.right ?? ''"></span>
                                </div>
                            </template>
                            <p
                                class="game-overlay-stat-empty"
                                x-show="!(statPanel.panel.legs || []).length"
                                x-cloak
                            >Brak ukończonych legów</p>
                        </div>
                    </template>
                    <template x-if="statPanel?.type === 'checkouts'">
                        <div class="game-overlay-stat-split">
                            <div class="game-overlay-stat-side">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.players.left"></p>
                                <p class="game-overlay-stat-side-values" x-text="(statPanel.panel.left || []).join(' · ') || '—'"></p>
                            </div>
                            <div class="game-overlay-stat-side is-right">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.players.right"></p>
                                <p class="game-overlay-stat-side-values" x-text="(statPanel.panel.right || []).join(' · ') || '—'"></p>
                            </div>
                        </div>
                    </template>
                    <template x-if="statPanel?.type === 'highest_checkout'">
                        <div class="game-overlay-stat-split">
                            <div class="game-overlay-stat-side">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.left.name"></p>
                                <p class="game-overlay-stat-side-hero" x-text="statPanel.panel.left.value ?? '—'"></p>
                            </div>
                            <div class="game-overlay-stat-side is-right">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.right.name"></p>
                                <p class="game-overlay-stat-side-hero" x-text="statPanel.panel.right.value ?? '—'"></p>
                            </div>
                        </div>
                    </template>
                    <template x-if="statPanel?.type === 'first_nine'">
                        <div class="game-overlay-stat-split">
                            <div class="game-overlay-stat-side">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.left.name"></p>
                                <p class="game-overlay-stat-side-hero" x-text="statPanel.panel.left.display"></p>
                            </div>
                            <div class="game-overlay-stat-side is-right">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.right.name"></p>
                                <p class="game-overlay-stat-side-hero" x-text="statPanel.panel.right.display"></p>
                            </div>
                        </div>
                    </template>
                    <template x-if="statPanel?.type === 'max_180'">
                        <div class="game-overlay-stat-split">
                            <div class="game-overlay-stat-side">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.left.name"></p>
                                <p class="game-overlay-stat-side-hero" x-text="statPanel.panel.left.value ?? 0"></p>
                            </div>
                            <div class="game-overlay-stat-side is-right">
                                <p class="game-overlay-stat-side-name" x-text="statPanel.panel.right.name"></p>
                                <p class="game-overlay-stat-side-hero" x-text="statPanel.panel.right.value ?? 0"></p>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
            <div class="game-overlay-scorebug" aria-live="polite">
                <div
                    class="game-overlay-player is-left"
                    x-bind:class="{ 'is-throwing': isThrowing(0) }"
                >
                    <span class="game-overlay-rail" aria-hidden="true"></span>
                    <div class="game-overlay-copy">
                        <div class="game-overlay-name-row">
                            <p class="game-overlay-name" x-text="player1?.name">{{ $liveP1['name'] ?? $player1->name }}</p>
                            @include('games.partials.overlay-opener-icon', ['index' => 0])
                        </div>
                        <div class="game-overlay-meta">
                            <div class="game-overlay-meta-stats">
                                <span class="game-overlay-avg">
                                    <span class="game-overlay-avg-label">Avg</span>
                                    <span x-text="formatAverage(player1?.gameAverage)">{{ $liveAvg1 }}</span>
                                </span>
                            </div>
                            <span
                                class="game-overlay-visit"
                                x-bind:class="{
                                    'is-empty': !lastVisitLabel(player1?.playerId),
                                    'is-bust': lastVisitIsBust(player1?.playerId),
                                    'is-one-eighty': lastVisitIs180(player1?.playerId),
                                    'is-ton-plus': lastVisitTier(player1?.playerId) === '170',
                                    'is-high': lastVisitTier(player1?.playerId) === '140',
                                    'is-checkout': lastVisitIsCheckout(player1?.playerId),
                                }"
                                x-text="lastVisitLabel(player1?.playerId)"
                            ></span>
                        </div>
                    </div>
                    <div class="game-overlay-score-block">
                        <span class="game-overlay-score-caption">Pozostało</span>
                        <p
                            class="game-overlay-remaining"
                            x-text="remainingDisplay(player1, 0)"
                        >{{ $liveRemaining1 }}</p>
                    </div>
                </div>

                <div class="game-overlay-hub">
                    <div class="game-overlay-brand">
                        <img
                            class="game-overlay-wordmark"
                            src="{{ asset('images/napis.svg') }}"
                            alt="twentySix"
                            width="120"
                            height="14"
                        >
                        <img
                            class="game-overlay-logotyp"
                            src="{{ asset('images/logotyp.svg') }}"
                            alt=""
                            width="48"
                            height="30"
                        >
                    </div>
                    <p class="game-overlay-scoreline">
                        <span class="game-overlay-scoreline-num" x-text="overlayPrimaryLeft">{{ $livePrimaryLeft }}</span>
                        <span class="game-overlay-scoreline-unit" x-text="overlayPrimaryUnit">{{ $livePrimaryUnit }}</span>
                        <span class="game-overlay-scoreline-num" x-text="overlayPrimaryRight">{{ $livePrimaryRight }}</span>
                    </p>
                    <p
                        class="game-overlay-scoreline is-secondary"
                        x-show="!isSingleSetFormat()"
                        x-cloak
                    >
                        <span class="game-overlay-scoreline-num" x-text="overlayLegsLeft">{{ $liveLegsLeft }}</span>
                        <span class="game-overlay-scoreline-unit">LEGI</span>
                        <span class="game-overlay-scoreline-num" x-text="overlayLegsRight">{{ $liveLegsRight }}</span>
                    </p>
                    <p
                        class="game-overlay-distance{{ $liveFinished ? ' is-finished' : '' }}"
                        x-bind:class="{ 'is-finished': isFinished }"
                        x-text="overlayDistanceLabel"
                    >{{ $liveFinished ? 'Koniec' : $liveDistanceLabel }}</p>
                </div>

                <div
                    class="game-overlay-player is-right{{ $overlayPreview ? ' is-throwing' : '' }}"
                    x-bind:class="{ 'is-throwing': isThrowing(1) }"
                >
                    <div class="game-overlay-score-block">
                        <span class="game-overlay-score-caption">Pozostało</span>
                        <p
                            class="game-overlay-remaining"
                            x-text="remainingDisplay(player2, 1)"
                        >{{ $liveRemaining2 }}</p>
                    </div>
                    <div class="game-overlay-copy">
                        <div class="game-overlay-name-row">
                            @include('games.partials.overlay-opener-icon', ['index' => 1])
                            <p class="game-overlay-name" x-text="player2?.name">{{ $liveP2['name'] ?? $player2->name }}</p>
                        </div>
                        <div class="game-overlay-meta">
                            <div class="game-overlay-meta-stats">
                                <span class="game-overlay-avg">
                                    <span class="game-overlay-avg-label">Avg</span>
                                    <span x-text="formatAverage(player2?.gameAverage)">{{ $liveAvg2 }}</span>
                                </span>
                            </div>
                            <span
                                class="game-overlay-visit"
                                x-bind:class="{
                                    'is-empty': !lastVisitLabel(player2?.playerId),
                                    'is-bust': lastVisitIsBust(player2?.playerId),
                                    'is-one-eighty': lastVisitIs180(player2?.playerId),
                                    'is-ton-plus': lastVisitTier(player2?.playerId) === '170',
                                    'is-high': lastVisitTier(player2?.playerId) === '140',
                                    'is-checkout': lastVisitIsCheckout(player2?.playerId),
                                }"
                                x-text="lastVisitLabel(player2?.playerId)"
                            ></span>
                        </div>
                    </div>
                    <span class="game-overlay-rail" aria-hidden="true"></span>
                </div>

                <div
                    class="game-overlay-callout"
                    x-show="flashCallout"
                    x-cloak
                    x-bind:class="calloutClass"
                >
                    <span class="game-overlay-callout-name" x-text="calloutPlayerName" x-show="calloutPlayerName" x-cloak></span>
                    <span
                        class="game-overlay-callout-kicker"
                        x-show="flashCallout?.type === 'shot'"
                        x-cloak
                    >GAME SHOT</span>
                    <span class="game-overlay-callout-main" x-text="calloutMainText"></span>
                    <span
                        class="game-overlay-callout-sub"
                        x-show="calloutSubText"
                        x-text="calloutSubText"
                        x-cloak
                    ></span>
                </div>
            </div>
            @if(filled($overlayEvent) || filled($overlayRound))
                <div class="game-overlay-footer">
                    @if(filled($overlayEvent))
                        <span class="game-overlay-event">{{ $overlayEvent }}</span>
                    @endif
                    @if(filled($overlayEvent) && filled($overlayRound))
                        <span class="game-overlay-footer-dot" aria-hidden="true">·</span>
                    @endif
                    @if(filled($overlayRound))
                        <span class="game-overlay-round">{{ $overlayRound }}</span>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection
