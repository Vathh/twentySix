@extends('layouts.broadcast')

@section('title', ($player1->name ?? '—').' vs '.($player2->name ?? '—').' — podsumowanie')

@section('content')
    <div
        class="game-overlay-stage"
        x-data="gameOverlaySummary(@js([
            'initialPanel' => $summaryPanel,
            'stateUrl' => $summaryStateUrl,
            'channel' => $broadcastChannel,
            'reverb' => $reverb,
            'previewDemo' => (bool) $overlayPreview,
        ]))"
        x-init="init()"
    >
        <div class="game-overlay-match-summary is-standalone" aria-live="polite">
            <div class="game-overlay-match-summary-card">
                <div class="game-overlay-match-summary-top">
                    <img
                        class="game-overlay-match-summary-logo"
                        src="{{ asset('images/logo.svg') }}"
                        alt="twentySix"
                        width="209"
                        height="44"
                    >
                    <p class="game-overlay-match-summary-meta" x-text="panel?.meta || ''">{{ $summaryPanel['meta'] ?? '' }}</p>
                </div>
                <div class="game-overlay-match-summary-players">
                    <p class="game-overlay-match-summary-name is-left" x-text="panel?.players?.left || ''">{{ $summaryPanel['players']['left'] ?? '' }}</p>
                    <p class="game-overlay-match-summary-score">
                        <span x-text="panel?.score?.left ?? ''">{{ $summaryPanel['score']['left'] ?? '' }}</span>
                        <span class="game-overlay-match-summary-score-sep">-</span>
                        <span x-text="panel?.score?.right ?? ''">{{ $summaryPanel['score']['right'] ?? '' }}</span>
                    </p>
                    <p class="game-overlay-match-summary-name is-right" x-text="panel?.players?.right || ''">{{ $summaryPanel['players']['right'] ?? '' }}</p>
                </div>
                <div class="game-overlay-match-summary-rows">
                    <template x-for="row in (panel?.rows || [])" :key="row.label">
                        <div class="game-overlay-match-summary-row">
                            <span class="game-overlay-match-summary-value is-left" x-text="row.left"></span>
                            <span class="game-overlay-match-summary-label" x-text="row.label"></span>
                            <span class="game-overlay-match-summary-value is-right" x-text="row.right"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
@endsection
