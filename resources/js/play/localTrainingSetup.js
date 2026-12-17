import {
    DEFAULT_MATCH_FORMAT,
    GAME_TYPE_OPTIONS,
    STARTING_SCORE_OPTIONS,
    normalizeMatchFormat,
    isX01,
} from './matchFormat.js';

const STORAGE_KEY = 'play.wolna.setup';
const SCORE_KEY = 'play.wolna.score';

export function registerLocalTrainingSetup(Alpine) {
    Alpine.data('localTrainingSetup', (config) => ({
        players: [],
        newName: '',
        format: { ...DEFAULT_MATCH_FORMAT },
        gameTypes: GAME_TYPE_OPTIONS,
        startingScores: STARTING_SCORE_OPTIONS,
        error: '',

        init() {
            try {
                const raw = localStorage.getItem(STORAGE_KEY);
                if (raw) {
                    const parsed = JSON.parse(raw);
                    if (Array.isArray(parsed.players) && parsed.players.length) {
                        this.players = parsed.players;
                    }
                    if (parsed.format) {
                        this.format = normalizeMatchFormat(parsed.format);
                    }
                }
            } catch {
                // ignore
            }
            if (this.players.length === 0 && config.player?.name) {
                this.players = [{ name: config.player.name, isSelf: true }];
            }
            if (this.players.length === 0) {
                this.players = [{ name: 'JA', isSelf: !!config.player }];
            }
        },

        get canStart() {
            return this.players.length >= 1 && this.players.length <= 8;
        },

        get showX01Options() {
            return isX01(this.format);
        },

        persist() {
            localStorage.setItem(
                STORAGE_KEY,
                JSON.stringify({ players: this.players, format: this.format }),
            );
        },

        addPlayer() {
            const name = this.newName.trim();
            if (!name) {
                this.error = 'Podaj imię zawodnika.';
                return;
            }
            if (this.players.length >= 8) {
                this.error = 'Maksimum 8 graczy.';
                return;
            }
            if (this.players.some((p) => p.name.toLowerCase() === name.toLowerCase())) {
                this.error = 'Ten gracz jest już na liście.';
                return;
            }
            this.players.push({ name, isSelf: false });
            this.newName = '';
            this.error = '';
            this.persist();
        },

        removePlayer(index) {
            this.players.splice(index, 1);
            this.persist();
        },

        movePlayer(index, dir) {
            const next = index + dir;
            if (next < 0 || next >= this.players.length) {
                return;
            }
            const copy = [...this.players];
            const [item] = copy.splice(index, 1);
            copy.splice(next, 0, item);
            this.players = copy;
            this.persist();
        },

        setGameType(value) {
            this.format = normalizeMatchFormat({ ...this.format, gameType: value });
            this.persist();
        },

        start() {
            if (!this.canStart) {
                this.error = 'Dodaj od 1 do 8 graczy.';
                return;
            }
            const nonX01 = !isX01(this.format);
            // Lokalnie pełny scoring X01; inne typy — ten sam silnik wizyt z uproszczeniem (punkty / runda).
            const payload = {
                players: this.players.map((p) => p.name),
                format: normalizeMatchFormat(this.format),
                mode: 'local',
                createdAt: Date.now(),
            };
            sessionStorage.setItem(SCORE_KEY, JSON.stringify(payload));
            this.persist();
            window.location.href = config.scoreUrl;
        },
    }));
}

export { SCORE_KEY as LOCAL_SCORE_STORAGE_KEY };
