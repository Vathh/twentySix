import Pusher from 'pusher-js';

const GAME_STATE_EVENTS = ['game.state', '.game.state'];

/** Rejestruje komponent Alpine — musi być wywołane przed Alpine.start(). */
export function registerGameOverlaySummary(Alpine) {
    Alpine.data('gameOverlaySummary', (config) => ({
        panel: config.initialPanel ?? null,
        connection: 'connecting',
        pollTimer: null,
        pusher: null,

        init() {
            this.connectWebSocket(config);
            // Rzadki fallback gdy WS milczy / się urwie — jak w Overlay OBS, nie live tick.
            this.pollTimer = setInterval(() => this.fetchState(), 30000);
            if (!config.initialPanel) {
                this.fetchState();
            }
        },

        destroy() {
            if (this.pollTimer) {
                clearInterval(this.pollTimer);
                this.pollTimer = null;
            }
            if (this.pusher) {
                if (config.channel) {
                    this.pusher.unsubscribe(config.channel);
                }
                this.pusher.disconnect();
                this.pusher = null;
            }
        },

        connectWebSocket(cfg) {
            if (!cfg.reverb?.key || !cfg.channel) {
                this.connection = 'offline';
                return;
            }

            const useTls = cfg.reverb.scheme === 'https';
            this.pusher = new Pusher(cfg.reverb.key, {
                cluster: 'reverb',
                wsHost: cfg.reverb.host,
                wsPort: cfg.reverb.port,
                wssPort: cfg.reverb.port,
                forceTLS: useTls,
                disableStats: true,
                enabledTransports: ['ws', 'wss'],
            });

            const channel = this.pusher.subscribe(cfg.channel);

            channel.bind('pusher:subscription_succeeded', () => {
                this.connection = 'live';
            });

            channel.bind('pusher:subscription_error', () => {
                this.connection = 'error';
            });

            GAME_STATE_EVENTS.forEach((eventName) => {
                channel.bind(eventName, () => {
                    this.connection = 'live';
                    this.fetchState();
                });
            });
        },

        async fetchState() {
            if (!config.stateUrl) {
                return;
            }
            try {
                const res = await fetch(config.stateUrl, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) {
                    return;
                }
                const data = await res.json();
                if (data?.panel) {
                    this.panel = data.panel;
                }
            } catch {
                // ignore — WS/poll retry
            }
        },
    }));
}
