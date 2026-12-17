export const DEFAULT_MATCH_FORMAT = {
    startingScore: 501,
    legsToWinSet: 2,
    setsToWinMatch: 1,
    gameType: 'x01',
    outRule: 'double_out',
    bob27Mode: 'hard',
    bob27Bull: 'with',
    winMode: 'first_to',
    winLength: 2,
    dartLimit: null,
    lossThreshold: null,
};

export const STARTING_SCORE_OPTIONS = [101, 201, 301, 401, 501, 601, 701, 801, 901, 1001];

export const GAME_TYPE_OPTIONS = [
    { value: 'x01', label: '501 / X01', description: 'Klasyczny x01, double out' },
    { value: 'cricket', label: 'Cricket', description: '20–15 i bull' },
    { value: 'bob27', label: "Bob's 27", description: 'Trening dubli D1–D20' },
    { value: 'atc', label: 'Around the Clock', description: '1 → 20 → bull' },
    { value: 'catch40', label: 'Catch 40', description: 'Checkouty 61–100' },
    { value: 'cricket56', label: 'Cricket 60', description: '15–20 i bull, 7 rund' },
];

export function normalizeMatchFormat(raw = {}) {
    const gameType = String(raw.gameType ?? DEFAULT_MATCH_FORMAT.gameType).toLowerCase();
    const startingScore = Number(raw.startingScore) || DEFAULT_MATCH_FORMAT.startingScore;
    const legsToWinSet = Math.max(1, Number(raw.legsToWinSet) || DEFAULT_MATCH_FORMAT.legsToWinSet);
    const setsToWinMatch =
        gameType === 'x01'
            ? Math.max(1, Number(raw.setsToWinMatch) || DEFAULT_MATCH_FORMAT.setsToWinMatch)
            : 1;

    return {
        ...DEFAULT_MATCH_FORMAT,
        ...raw,
        gameType,
        startingScore,
        legsToWinSet,
        setsToWinMatch,
        outRule: raw.outRule || 'double_out',
        bob27Mode: raw.bob27Mode || 'hard',
        bob27Bull: raw.bob27Bull || 'with',
        winMode: raw.winMode || 'first_to',
        winLength: Number(raw.winLength) || legsToWinSet,
        dartLimit: raw.dartLimit ?? null,
        lossThreshold: raw.lossThreshold ?? null,
    };
}

export function isX01(format) {
    return String(format?.gameType ?? 'x01').toLowerCase() === 'x01';
}

export function formatLabel(format) {
    if (!format) {
        return '';
    }
    const type = GAME_TYPE_OPTIONS.find((o) => o.value === format.gameType);
    if (!isX01(format)) {
        return type?.label ?? format.gameType;
    }
    const legs = format.legsToWinSet ?? 2;
    const sets = format.setsToWinMatch ?? 1;
    if (sets <= 1) {
        return `${format.startingScore} · BO${legs * 2 - 1}`;
    }
    return `${format.startingScore} · ${sets} set × BO${legs * 2 - 1}`;
}
