import Pusher from 'pusher-js';
import { playFetch, newClientVisitId } from './api.js';
import { formatLabel, isX01 } from './matchFormat.js';
import { evaluateVisit } from './x01Engine.js';
import { padMixin } from './padUi.js';

export function registerFfaOnlineScoring(Alpine) {
    Alpine.data('ffaOnlineScoring', (config) => ({
        ...padMixin(),
        state: null,
        pusher: null,
        presenceTimer: null,
        myPlayerIndex: null,
        youAreHost: false,

        get session() {
            return this.state?.session ?? null;
        },

        get players() {
            return this.state?.players ?? [];
        },

        get currentIndex() {
            return this.session?.currentPlayerIndex ?? 0;
        },

        get current() {
            return this.players[this.currentIndex] ?? null;
        },

        get scoringMode() {
            return this.session?.scoringMode ?? 'one_device';
        },

        get isOneDevice() {
            return this.scoringMode === 'one_device';
        },

        get isFinished() {
            return (
                this.session?.status === 'finished' ||
                this.state?.game?.status === 'finished'
            );
        },

        get canInput() {
            if (this.isFinished || this.busy) {
                return false;
            }
            if (this.isOneDevice) {
                return this.youAreHost;
            }
            return this.myPlayerIndex != null && this.myPlayerIndex === this.currentIndex;
        },

        get waitingMessage() {
            if (this.canInput || this.isFinished) {
                return '';
            }
            if (this.isOneDevice && !this.youAreHost) {
                return 'Host wpisuje wyniki na tym meczu.';
            }
            const name = this.current?.name ?? 'przeciwnik';
            return `Tura: ${name}`;
        },

        get label() {
            return formatLabel(this.session?.matchFormat ?? this.state?.game?.matchFormat);
        },

        get liveUrl() {
            return `/quick-game/lobby/${config.lobbyId}/live`;
        },

        async init() {
            await this.refresh();
            this.connectRealtime();
            this.presenceTimer = setInterval(() => this.pingPresence('connected'), 25000);
            this.pingPresence('connected');
            window.addEventListener('beforeunload', this._onUnload = () => {
                this.pingPresence('disconnected');
            });
        },

        destroy() {
            if (this.presenceTimer) {
                clearInterval(this.presenceTimer);
            }
            if (this._onUnload) {
                window.removeEventListener('beforeunload', this._onUnload);
            }
            if (this.pusher) {
                this.pusher.disconnect();
            }
            this.pingPresence('disconnected');
        },

        applyState(data) {
            this.state = data;
            if (data?.myPlayerIndex != null) {
                this.myPlayerIndex = data.myPlayerIndex;
            }
            if (data?.youAreHost != null) {
                this.youAreHost = data.youAreHost;
            }
        },

        async refresh() {
            try {
                const data = await playFetch(
                    `/api/quick-game/lobby/${config.lobbyId}/ffa/state`,
                    { token: config.apiToken },
                );
                this.applyState(data);
                this.error = '';
            } catch (e) {
                this.error = e.message;
            }
        },

        connectRealtime() {
            // one_device host: HTTP primary; each_own / spectators: WS
            if (!config.reverb?.key) {
                return;
            }
            const useTls = config.reverb.scheme === 'https';
            this.pusher = new Pusher(config.reverb.key, {
                cluster: 'reverb',
                wsHost: config.reverb.host,
                wsPort: config.reverb.port,
                wssPort: config.reverb.port,
                forceTLS: useTls,
                disableStats: true,
                enabledTransports: ['ws', 'wss'],
                authEndpoint: '/broadcasting/auth',
                auth: {
                    headers: {
                        Authorization: `Bearer ${config.apiToken}`,
                        Accept: 'application/json',
                    },
                },
            });
            const ch = this.pusher.subscribe(`private-quick-game-lobby.${config.lobbyId}`);
            const onState = (payload) => {
                if (payload?.session || payload?.players) {
                    this.applyState(payload);
                } else {
                    this.refresh();
                }
            };
            ch.bind('ffa.state.updated', onState);
            ch.bind('.ffa.state.updated', onState);
        },

        async pingPresence(status) {
            try {
                await playFetch(`/api/quick-game/lobby/${config.lobbyId}/ffa/presence`, {
                    method: 'POST',
                    token: config.apiToken,
                    body: { status },
                });
            } catch {
                // ignore
            }
        },

        remaining(player) {
            if (player?.remaining != null) {
                return player.remaining;
            }
            return player?.score ?? '—';
        },

        showsX01Pad() {
            const gameType = String(this.session?.gameType || this.session?.matchFormat?.gameType || 'x01').toLowerCase();
            return gameType === 'x01' || isX01(this.session?.matchFormat);
        },

        padRemaining() {
            return Number(this.current?.remaining ?? this.session?.startingScore ?? 501);
        },

        matchScore(player) {
            const sets = player?.setsWon ?? 0;
            const legs = player?.legsWon ?? player?.legsInSet ?? 0;
            const format = this.session?.matchFormat;
            if (format && (format.setsToWinMatch ?? 1) <= 1) {
                return String(legs);
            }
            return `${sets} / ${legs}`;
        },

        submit() {
            if (!this.canInput) {
                return;
            }
            const score = Number(this.input);
            if (!Number.isFinite(score) || this.input === '') {
                this.error = 'Podaj wynik wizyty.';
                return;
            }
            const player = this.current;
            if (!player) {
                return;
            }
            const before = Number(player.remaining ?? this.session?.startingScore ?? 501);
            const gameType = String(this.session?.gameType || this.session?.matchFormat?.gameType || 'x01').toLowerCase();

            if (gameType === 'x01' || isX01(this.session?.matchFormat)) {
                const ev = evaluateVisit(before, score, 3);
                if (!ev.ok) {
                    this.error = ev.error;
                    return;
                }
                if (ev.bust) {
                    this.sendVisit({
                        playerId: player.playerId ?? player.id,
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
                    playerId: player.playerId ?? player.id,
                    score: ev.scoreApplied,
                    remainingBefore: before,
                    remainingAfter: ev.remainingAfter,
                    dartsInVisit: 3,
                    bust: false,
                    closedLeg: false,
                });
                return;
            }

            // Non-X01: delegacja do wariantowych endpointów z prostym payloadem
            this.sendVariantVisit(gameType, player, score);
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
            const player = this.current;
            const before = Number(player.remaining);
            this.checkoutDartsOpen = false;
            this.sendVisit({
                playerId: player.playerId ?? player.id,
                score: this.pendingCheckoutScore,
                remainingBefore: before,
                remainingAfter: 0,
                dartsInVisit: darts,
                bust: false,
                closedLeg: true,
            });
            this.pendingCheckoutScore = null;
        },

        async sendVisit(payload) {
            this.busy = true;
            this.error = '';
            try {
                const data = await playFetch(
                    `/api/quick-game/lobby/${config.lobbyId}/ffa/visits`,
                    {
                        method: 'POST',
                        token: config.apiToken,
                        body: {
                            ...payload,
                            clientVisitId: newClientVisitId(),
                        },
                    },
                );
                this.applyState(data);
                this.input = '';
            } catch (e) {
                this.error = e.message;
                await this.refresh();
            } finally {
                this.busy = false;
            }
        },

        async sendVariantVisit(gameType, player, score) {
            const map = {
                cricket: 'cricket/visits',
                bob27: 'bob27/darts',
                atc: 'atc/visits',
                catch40: 'catch40/visits',
                cricket56: 'cricket56/visits',
            };
            const path = map[gameType];
            if (!path) {
                this.error = `Tryb ${gameType} — użyj aplikacji mobilnej do pełnego scoringu.`;
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                const body =
                    gameType === 'bob27'
                        ? {
                              playerId: player.playerId ?? player.id,
                              hit: score > 0,
                              clientVisitId: newClientVisitId(),
                          }
                        : {
                              playerId: player.playerId ?? player.id,
                              score,
                              clientVisitId: newClientVisitId(),
                          };
                const data = await playFetch(
                    `/api/quick-game/lobby/${config.lobbyId}/ffa/${path}`,
                    {
                        method: 'POST',
                        token: config.apiToken,
                        body,
                    },
                );
                this.applyState(data);
                this.input = '';
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async undo() {
            if (!this.canInput && !(this.isOneDevice && this.youAreHost)) {
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                const data = await playFetch(
                    `/api/quick-game/lobby/${config.lobbyId}/ffa/visits/undo`,
                    { method: 'POST', token: config.apiToken },
                );
                this.applyState(data);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async abort() {
            if (!confirm('Anulować mecz?')) {
                return;
            }
            try {
                await playFetch(`/api/quick-game/lobby/${config.lobbyId}/ffa/abort`, {
                    method: 'POST',
                    token: config.apiToken,
                });
                window.location.href = config.hubUrl;
            } catch (e) {
                this.error = e.message;
            }
        },

        leave() {
            window.location.href = config.hubUrl;
        },
    }));
}
