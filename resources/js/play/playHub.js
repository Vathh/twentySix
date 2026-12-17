import { playFetch } from './api.js';

export function registerPlayHub(Alpine) {
    Alpine.data('playHub', (config) => ({
        activeGame: null,
        dismissed: false,

        init() {
            if (!config.apiToken || config.isGuest) {
                return;
            }
            this.loadActive();
        },

        get activeLabel() {
            if (!this.activeGame) {
                return '';
            }
            const names = (this.activeGame.players || [])
                .map((p) => p.name)
                .filter(Boolean)
                .join(' · ');
            return names || `Lobby #${this.activeGame.lobbyId ?? ''}`;
        },

        get resumeUrl() {
            if (!this.activeGame?.lobbyId) {
                return config.quickLobbyUrl;
            }
            return `${config.quickScoreUrl}?lobbyId=${this.activeGame.lobbyId}`;
        },

        async loadActive() {
            try {
                const data = await playFetch(config.activeMatchUrl, { token: config.apiToken });
                const match = data?.match ?? data;
                if (match?.lobbyId && !this.dismissed) {
                    this.activeGame = match;
                }
            } catch {
                this.activeGame = null;
            }
        },

        dismissActive() {
            this.dismissed = true;
            this.activeGame = null;
        },
    }));
}
