import {
    DEFAULT_MATCH_FORMAT,
    GAME_TYPE_OPTIONS,
    STARTING_SCORE_OPTIONS,
    normalizeMatchFormat,
    isX01,
    formatLabel,
} from './matchFormat.js';
import { moveItem, playerOrderControls, shuffleList } from './playerOrder.js';

const STORAGE_KEY = 'play.wolna.setup';
const SCORE_KEY = 'play.wolna.score';

export function registerLocalTrainingSetup(Alpine) {
    Alpine.data('localTrainingSetup', (config) => ({
        ...playerOrderControls(),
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

        get formatSummary() {
            return formatLabel(this.format);
        },

        get seatLabel() {
            return `${this.players.length} / 8`;
        },

        get startHint() {
            if (!this.canStart) {
                return 'Dodaj od 1 do 8 graczy.';
            }
            if (this.players.length === 1) {
                return 'Solo albo dopisz kolejnych przy tarczy.';
            }
            return 'Skład jest gotowy.';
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

        playerRole(player, index) {
            const order = index === 0 ? 'Zaczyna' : `Kolejka ${index + 1}`;
            return player?.isSelf ? `Ty · ${order}` : order;
        },

        adjustFormat(key, delta) {
            const current = Math.max(1, Number(this.format[key]) || 1);
            this.format[key] = Math.min(9, Math.max(1, current + delta));
            this.persist();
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

        reorderPlayers(from, to) {
            if (this.players.length < 2) {
                return;
            }
            this.players = moveItem(this.players, from, to);
            this.persist();
        },

        shuffleOrder() {
            if (this.players.length < 2) {
                return;
            }
            this.players = shuffleList(this.players);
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
