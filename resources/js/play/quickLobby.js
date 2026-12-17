import Pusher from 'pusher-js';
import { playFetch, PlayApiError } from './api.js';
import {
    DEFAULT_MATCH_FORMAT,
    GAME_TYPE_OPTIONS,
    STARTING_SCORE_OPTIONS,
    normalizeMatchFormat,
    isX01,
    formatLabel,
} from './matchFormat.js';

export function registerQuickLobby(Alpine) {
    Alpine.data('quickLobby', (config) => ({
        lobby: null,
        friends: [],
        format: { ...DEFAULT_MATCH_FORMAT },
        scoringMode: 'one_device',
        gameTypes: GAME_TYPE_OPTIONS,
        startingScores: STARTING_SCORE_OPTIONS,
        guestName: '',
        busy: false,
        error: '',
        inviteOpen: false,
        pollTimer: null,
        pusher: null,

        get isHost() {
            return !!this.lobby?.youAreHost;
        },

        get members() {
            return this.lobby?.players ?? [];
        },

        get acceptedCount() {
            return this.members.length;
        },

        get canStart() {
            return this.isHost && this.acceptedCount >= 2 && !this.busy;
        },

        get formatSummary() {
            return formatLabel(this.format);
        },

        get showX01Options() {
            return isX01(this.format);
        },

        async init() {
            try {
                if (config.lobbyId) {
                    await this.loadLobby(config.lobbyId);
                } else {
                    await this.ensureLobby();
                }
                await this.loadFriends();
                this.startPoll();
                this.connectRealtime();
            } catch (e) {
                this.error = e.message || 'Nie udało się otworzyć lobby.';
            }
        },

        destroy() {
            if (this.pollTimer) {
                clearInterval(this.pollTimer);
            }
            if (this.pusher) {
                this.pusher.disconnect();
            }
        },

        startPoll() {
            this.pollTimer = setInterval(() => {
                if (this.lobby?.id) {
                    this.loadLobby(this.lobby.id).catch(() => {});
                }
            }, 4000);
        },

        connectRealtime() {
            if (!config.reverb?.key || !this.lobby?.id) {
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
            const ch = this.pusher.subscribe(`private-quick-game-lobby.${this.lobby.id}`);
            ch.bind('lobby.updated', () => this.loadLobby(this.lobby.id));
            ch.bind('.lobby.updated', () => this.loadLobby(this.lobby.id));
        },

        async ensureLobby() {
            try {
                const created = await playFetch('/api/quick-game/lobby/create', {
                    method: 'POST',
                    token: config.apiToken,
                    body: {},
                });
                this.applyLobby(created);
            } catch (e) {
                if (e instanceof PlayApiError && e.status === 409 && e.data?.existingLobbyId) {
                    await this.loadLobby(e.data.existingLobbyId);
                    return;
                }
                throw e;
            }
        },

        async loadLobby(id) {
            const data = await playFetch(`/api/quick-game/lobby/${id}`, {
                token: config.apiToken,
            });
            this.applyLobby(data);
            if (data?.matchInProgress) {
                window.location.href = `${config.scoreUrl}?lobbyId=${id}`;
            }
        },

        applyLobby(data) {
            this.lobby = data;
            if (data?.matchFormat) {
                this.format = normalizeMatchFormat(data.matchFormat);
            }
            if (data?.scoringMode) {
                this.scoringMode = data.scoringMode;
            }
        },

        async loadFriends() {
            try {
                const data = await playFetch('/api/friends', { token: config.apiToken });
                this.friends = data?.friends ?? [];
            } catch {
                this.friends = [];
            }
        },

        async saveSettings() {
            if (!this.lobby?.id || !this.isHost) {
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                const body = {
                    ...normalizeMatchFormat(this.format),
                    scoringMode: this.scoringMode,
                };
                const data = await playFetch(`/api/quick-game/lobby/${this.lobby.id}`, {
                    method: 'PATCH',
                    token: config.apiToken,
                    body,
                });
                this.applyLobby(data);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async invite(playerId) {
            if (!this.lobby?.id) {
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                await playFetch(`/api/quick-game/lobby/${this.lobby.id}/invite`, {
                    method: 'POST',
                    token: config.apiToken,
                    body: { playerId },
                });
                await this.loadLobby(this.lobby.id);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async addGuest() {
            const name = this.guestName.trim();
            if (!name || !this.lobby?.id) {
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                await playFetch(`/api/quick-game/lobby/${this.lobby.id}/add-guest`, {
                    method: 'POST',
                    token: config.apiToken,
                    body: { tempPlayerName: name },
                });
                this.guestName = '';
                await this.loadLobby(this.lobby.id);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async setReady(ready = true) {
            if (!this.lobby?.id) {
                return;
            }
            this.busy = true;
            try {
                await playFetch(`/api/quick-game/lobby/${this.lobby.id}/ready`, {
                    method: 'POST',
                    token: config.apiToken,
                    body: { ready },
                });
                await this.loadLobby(this.lobby.id);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async start() {
            if (!this.canStart) {
                return;
            }
            this.busy = true;
            this.error = '';
            try {
                await this.saveSettings();
                await playFetch(`/api/quick-game/lobby/${this.lobby.id}/start`, {
                    method: 'POST',
                    token: config.apiToken,
                    body: {
                        scoringMode: this.scoringMode,
                        ...normalizeMatchFormat(this.format),
                    },
                });
                window.location.href = `${config.scoreUrl}?lobbyId=${this.lobby.id}`;
            } catch (e) {
                this.error = e.message;
                this.busy = false;
            }
        },

        async leave() {
            if (!this.lobby?.id) {
                window.location.href = config.hubUrl;
                return;
            }
            try {
                await playFetch(`/api/quick-game/lobby/${this.lobby.id}/leave`, {
                    method: 'POST',
                    token: config.apiToken,
                });
            } catch {
                // ignore
            }
            window.location.href = config.hubUrl;
        },
    }));
}
