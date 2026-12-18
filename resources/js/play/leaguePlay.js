import { playFetch } from './api.js';
import { formatLabel } from './matchFormat.js';
import { evaluateVisit } from './x01Engine.js';
import { padMixin } from './padUi.js';
import { newClientVisitId } from './api.js';

export function registerLeaguePlay(Alpine) {
    Alpine.data('leagueGamesList', (config) => ({
        games: [],
        busy: false,
        error: '',

        async init() {
            await this.load();
        },

        async load() {
            this.busy = true;
            this.error = '';
            try {
                const data = await playFetch('/api/league-games/mine', { token: config.apiToken });
                this.games = data?.games ?? data ?? [];
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        open(game) {
            window.location.href = `${config.lobbyBaseUrl}/${game.id ?? game.leagueGameId}`;
        },
    }));

    Alpine.data('leagueGameLobby', (config) => ({
        game: null,
        busy: false,
        error: '',
        pollTimer: null,

        async init() {
            await this.refresh();
            this.pollTimer = setInterval(() => this.refresh(), 3000);
        },

        destroy() {
            if (this.pollTimer) {
                clearInterval(this.pollTimer);
            }
        },

        async refresh() {
            try {
                const data = await playFetch(`/api/league-games/${config.leagueGameId}`, {
                    token: config.apiToken,
                });
                this.game = data?.game ?? data;
                if (this.game?.status === 'in_progress' || this.game?.canResumeScoring) {
                    window.location.href = config.scoreUrl;
                }
            } catch (e) {
                this.error = e.message;
            }
        },

        async openLobby() {
            this.busy = true;
            this.error = '';
            try {
                const data = await playFetch(`/api/league-games/${config.leagueGameId}/open-lobby`, {
                    method: 'POST',
                    token: config.apiToken,
                });
                this.game = data?.game ?? data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async accept() {
            this.busy = true;
            this.error = '';
            try {
                const data = await playFetch(`/api/league-games/${config.leagueGameId}/accept`, {
                    method: 'POST',
                    token: config.apiToken,
                });
                this.game = data?.game ?? data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async start() {
            this.busy = true;
            this.error = '';
            try {
                await playFetch(`/api/league-games/${config.leagueGameId}/start`, {
                    method: 'POST',
                    token: config.apiToken,
                });
                window.location.href = config.scoreUrl;
            } catch (e) {
                this.error = e.message;
                this.busy = false;
            }
        },

        leave() {
            window.location.href = config.indexUrl;
        },

        initials(name) {
            const parts = String(name || '')
                .trim()
                .split(/\s+/)
                .filter(Boolean);
            if (!parts.length) {
                return '?';
            }
            if (parts.length === 1) {
                return parts[0].slice(0, 2).toUpperCase();
            }
            return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
        },

        get statusLabel() {
            const labels = {
                scheduled: 'Zaplanowany',
                lobby: 'Lobby otwarte',
                in_progress: 'W trakcie',
                finished: 'Zakończony',
                voided: 'Anulowany',
            };
            return labels[this.game?.status] ?? (this.game?.status || '—');
        },

        get statusHint() {
            if (!this.game) {
                return '';
            }
            if (this.game.canOpenLobby) {
                return 'Otwórz lobby, żeby przeciwnik mógł dołączyć.';
            }
            if (this.game.opponentAccepted) {
                return 'Przeciwnik zaakceptował. Gospodarz może wystartować.';
            }
            if (this.game.status === 'lobby' && this.game.isHost) {
                return 'Czekamy, aż przeciwnik zaakceptuje zaproszenie.';
            }
            if (this.game.canAccept) {
                return 'Zaakceptuj, żeby gospodarz mógł wystartować mecz.';
            }
            if (this.game.status === 'in_progress') {
                return 'Mecz trwa. Scoring jest na jednym urządzeniu.';
            }
            return 'Składu i formatu nie da się zmienić.';
        },

        get matchMeta() {
            const bits = [];
            if (this.game?.league?.name) {
                bits.push(this.game.league.name);
            }
            if (this.game?.division?.name) {
                bits.push(this.game.division.name);
            }
            if (this.game?.matchday?.roundNumber) {
                bits.push(`Kolejka ${this.game.matchday.roundNumber}`);
            }
            return bits.join(' · ');
        },

        get formatSummary() {
            return this.game?.formatLabel || formatLabel(this.game?.format);
        },

        sideRole(player) {
            const hostId = Number(this.game?.lobbyHostPlayerId);
            if (!hostId) {
                return 'Zawodnik';
            }
            return Number(player?.playerId) === hostId ? 'Gospodarz' : 'Gość';
        },
    }));

    Alpine.data('leagueGameScoring', (config) => ({
        ...padMixin(),
        state: null,
        currentLegId: null,
        openerOpen: false,
        openerChosen: false,
        chosenOpenerIndex: null,

        get players() {
            return this.state?.players ?? [];
        },

        get player1() {
            return this.players[0] ?? null;
        },

        get player2() {
            return this.players[1] ?? null;
        },

        get turnIndex() {
            if (!this.hasProgress && this.chosenOpenerIndex != null) {
                return this.chosenOpenerIndex;
            }
            return this.state?.turn?.currentPlayerIndex
                ?? this.state?.currentPlayerIndex
                ?? 0;
        },

        get hasProgress() {
            return (this.state?.visits?.length ?? 0) > 0 || (this.state?.legs?.length ?? 0) > 0;
        },

        get isFinished() {
            return this.state?.game?.status === 'finished' || this.state?.status === 'finished';
        },

        get label() {
            return formatLabel(this.state?.game?.matchFormat ?? this.state?.matchFormat);
        },

        get current() {
            return this.players[this.turnIndex] ?? null;
        },

        async init() {
            await this.refresh();
        },

        async refresh() {
            try {
                const data = await playFetch(
                    `/api/league-games/${config.leagueGameId}/scoring/state`,
                    { token: config.apiToken },
                );
                this.state = data;
                this.currentLegId =
                    data?.currentLeg?.id ?? data?.turn?.legId ?? this.currentLegId;
                if (!this.hasProgress && !this.openerChosen) {
                    this.openerOpen = true;
                }
                this.error = '';
            } catch (e) {
                this.error = e.message;
            }
        },

        remaining(p) {
            return p?.remaining ?? p?.score ?? '—';
        },

        padLocked() {
            return this.busy || this.isFinished || this.openerOpen || !this.openerChosen;
        },

        showsX01Pad() {
            return true;
        },

        padRemaining() {
            return Number(this.current?.remaining ?? 501);
        },

        matchScore(p) {
            const sets = p?.setsWon ?? 0;
            const legs = p?.legsWon ?? 0;
            const format = this.state?.game?.matchFormat;
            if (format && (format.setsToWinMatch ?? 1) <= 1) {
                return String(legs);
            }
            return `${sets}`;
        },

        async chooseOpener(index) {
            this.chosenOpenerIndex = index;
            this.openerChosen = true;
            this.openerOpen = false;
            await this.ensureLeg(index);
        },

        async ensureLeg() {
            if (this.currentLegId) {
                return;
            }
            const data = await playFetch(`/api/league-games/${config.leagueGameId}/legs`, {
                method: 'POST',
                token: config.apiToken,
                body: {
                    player1DoubleTracked: false,
                    player2DoubleTracked: false,
                },
            });
            this.state = data;
            this.currentLegId = data?.currentLeg?.id ?? data?.leg?.id ?? data?.turn?.legId;
        },

        submit() {
            if (this.busy || this.isFinished) {
                return;
            }
            const score = Number(this.input);
            if (!Number.isFinite(score) || this.input === '') {
                this.error = 'Podaj wynik wizyty.';
                return;
            }
            const player = this.current;
            const before = Number(player?.remaining ?? 501);
            const ev = evaluateVisit(before, score, 3);
            if (!ev.ok) {
                this.error = ev.error;
                return;
            }
            if (ev.bust) {
                this.sendVisit({
                    playerId: player.id ?? player.playerId,
                    score: 0,
                    remainingBefore: before,
                    remainingAfter: before,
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
            this.sendVisit({
                playerId: player.id ?? player.playerId,
                score: ev.scoreApplied,
                remainingBefore: before,
                remainingAfter: ev.remainingAfter,
                dartsInVisit: 3,
                bust: false,
                closedLeg: false,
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

        async finishCheckout(darts) {
            const player = this.current;
            const before = Number(player.remaining);
            const winnerId = player.id ?? player.playerId;
            this.checkoutDartsOpen = false;
            await this.sendVisit({
                playerId: winnerId,
                score: this.pendingCheckoutScore,
                remainingBefore: before,
                remainingAfter: 0,
                dartsInVisit: darts,
                bust: false,
                closedLeg: true,
            });
            this.pendingCheckoutScore = null;
            if (this.currentLegId && !this.isFinished) {
                try {
                    await playFetch(
                        `/api/league-games/${config.leagueGameId}/legs/${this.currentLegId}/close`,
                        {
                            method: 'POST',
                            token: config.apiToken,
                            body: {
                                winnerId,
                                reason: 'checkout',
                                players: this.players.map((p) => ({
                                    playerId: p.id ?? p.playerId,
                                    doubleTracked: false,
                                    checkoutDart: (p.id ?? p.playerId) === winnerId ? darts : null,
                                })),
                            },
                        },
                    );
                    this.currentLegId = null;
                    await this.refresh();
                } catch (e) {
                    // visit with closedLeg may already have closed — refresh
                    this.currentLegId = null;
                    await this.refresh();
                    if (!this.state) {
                        this.error = e.message;
                    }
                }
            }
        },

        async sendVisit(payload) {
            this.busy = true;
            this.error = '';
            try {
                if (!this.currentLegId) {
                    await this.ensureLeg();
                }
                const data = await playFetch(
                    `/api/league-games/${config.leagueGameId}/legs/${this.currentLegId}/visits`,
                    {
                        method: 'POST',
                        token: config.apiToken,
                        body: {
                            ...payload,
                            clientVisitId: newClientVisitId(),
                        },
                    },
                );
                this.state = data;
                this.currentLegId =
                    data?.currentLeg?.id ?? data?.turn?.legId ?? this.currentLegId;
                this.input = '';
            } catch (e) {
                this.error = e.message;
                await this.refresh();
            } finally {
                this.busy = false;
            }
        },

        async undo() {
            if (!this.currentLegId) {
                return;
            }
            this.busy = true;
            try {
                const data = await playFetch(
                    `/api/league-games/${config.leagueGameId}/legs/${this.currentLegId}/visits/undo`,
                    { method: 'POST', token: config.apiToken },
                );
                this.state = data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        leave() {
            window.location.href = config.indexUrl;
        },
    }));
}
