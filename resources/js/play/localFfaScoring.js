import { formatLabel, isX01, normalizeMatchFormat } from './matchFormat.js';
import {
    applyVisit,
    createInitialState,
    evaluateVisit,
    undoLastVisit,
} from './x01Engine.js';
import { LOCAL_SCORE_STORAGE_KEY } from './localTrainingSetup.js';
import { padMixin } from './padUi.js';

export function registerLocalFfaScoring(Alpine) {
    Alpine.data('localFfaScoring', (config) => ({
        ...padMixin(),
        state: null,
        setupUrl: config.setupUrl,

        init() {
            let payload = null;
            try {
                payload = JSON.parse(sessionStorage.getItem(LOCAL_SCORE_STORAGE_KEY) || 'null');
            } catch {
                payload = null;
            }
            if (!payload?.players?.length) {
                window.location.href = config.setupUrl;
                return;
            }
            const format = normalizeMatchFormat(payload.format || {});
            this.state = createInitialState(payload.players, format);
        },

        get players() {
            return this.state?.players ?? [];
        },

        get current() {
            return this.players[this.state?.currentPlayerIndex ?? 0] ?? null;
        },

        get finished() {
            return !!this.state?.finished;
        },

        get label() {
            return formatLabel(this.state?.format);
        },

        get isX01Game() {
            return isX01(this.state?.format);
        },

        showsX01Pad() {
            return this.isX01Game;
        },

        padRemaining() {
            return this.current?.remaining ?? this.state?.format?.startingScore ?? 501;
        },

        leave() {
            window.location.href = config.setupUrl;
        },

        submit() {
            if (!this.state || this.busy || this.finished) {
                return;
            }
            const score = Number(this.input);
            if (!Number.isFinite(score) || this.input === '') {
                this.error = 'Podaj wynik wizyty.';
                return;
            }
            const idx = this.state.currentPlayerIndex;
            const before = this.players[idx].remaining;

            if (this.isX01Game) {
                const ev = evaluateVisit(before, score, 3);
                if (!ev.ok) {
                    this.error = ev.error;
                    return;
                }
                if (ev.bust) {
                    this.commitVisit({
                        playerIndex: idx,
                        score: 0,
                        dartsInVisit: 3,
                        bust: true,
                        closedLeg: false,
                    });
                    return;
                }
                if (ev.closedLeg) {
                    this.pendingCheckoutScore = score;
                    this.checkoutOpen = true;
                    return;
                }
                this.commitVisit({
                    playerIndex: idx,
                    score: ev.scoreApplied,
                    dartsInVisit: 3,
                    bust: false,
                    closedLeg: false,
                });
                return;
            }

            // Uproszczone tryby nie-X01: wynik wizyty jako punkty, bez remaining.
            this.commitVisit({
                playerIndex: idx,
                score,
                dartsInVisit: 3,
                bust: false,
                closedLeg: false,
                altMode: true,
            });
        },

        confirmCheckout() {
            this.checkoutOpen = false;
            this.checkoutDartsOpen = true;
        },

        cancelCheckout() {
            this.checkoutOpen = false;
            this.pendingCheckoutScore = null;
        },

        finishCheckout(darts) {
            const idx = this.state.currentPlayerIndex;
            this.checkoutDartsOpen = false;
            this.commitVisit({
                playerIndex: idx,
                score: this.pendingCheckoutScore,
                dartsInVisit: darts,
                bust: false,
                closedLeg: true,
            });
            this.pendingCheckoutScore = null;
        },

        commitVisit(visit) {
            if (visit.altMode) {
                const players = this.state.players.map((p) => ({ ...p }));
                const p = players[visit.playerIndex];
                p.pointsScored += visit.score;
                p.dartsThrown += visit.dartsInVisit;
                const next = (visit.playerIndex + 1) % players.length;
                // Po winLength wizytach na gracza — zwycięzca po punktach (uproszczenie lokalne).
                const visitsDone = (this.state.visitLog?.length || 0) + 1;
                const n = players.length;
                const targetVisits = (this.state.format.winLength || 2) * n;
                let finished = false;
                let winnerIndex = null;
                if (visitsDone >= targetVisits) {
                    finished = true;
                    let best = -1;
                    players.forEach((pl, i) => {
                        if (pl.pointsScored > best) {
                            best = pl.pointsScored;
                            winnerIndex = i;
                        }
                    });
                }
                this.state = {
                    ...this.state,
                    players,
                    currentPlayerIndex: finished ? this.state.currentPlayerIndex : next,
                    visitLog: [...(this.state.visitLog || []), visit],
                    finished,
                    winnerIndex,
                };
            } else {
                this.state = applyVisit(this.state, visit, this.state.format);
            }
            this.input = '';
            this.error = this.state.error || '';
        },

        undo() {
            if (!this.state || this.finished) {
                return;
            }
            this.state = undoLastVisit(this.state, this.state.format);
            this.error = this.state.error || '';
        },
    }));
}
