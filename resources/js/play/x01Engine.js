/**
 * Lokalny silnik X01 FFA (1–8 graczy) — reguły double-out jak mobile/trening.
 */

export function createPlayers(names, startingScore) {
    return names.map((name, index) => ({
        id: `local-${index}`,
        name: String(name).trim() || `Gracz ${index + 1}`,
        remaining: startingScore,
        legsWon: 0,
        setsWon: 0,
        legsInSet: 0,
        dartsThrown: 0,
        pointsScored: 0,
    }));
}

export function evaluateVisit(remainingBefore, score, dartsInVisit = 3) {
    const scoreNum = Number(score);
    if (!Number.isFinite(scoreNum) || scoreNum < 0 || scoreNum > 180) {
        return { ok: false, error: 'Wynik musi być w zakresie 0–180.' };
    }
    if (dartsInVisit < 1 || dartsInVisit > 3) {
        return { ok: false, error: 'Liczba lotek 1–3.' };
    }

    const after = remainingBefore - scoreNum;
    if (after < 0 || after === 1) {
        return {
            ok: true,
            bust: true,
            closedLeg: false,
            remainingAfter: remainingBefore,
            scoreApplied: 0,
        };
    }
    if (after === 0) {
        return {
            ok: true,
            bust: false,
            closedLeg: true,
            remainingAfter: 0,
            scoreApplied: scoreNum,
            needsCheckoutConfirm: true,
        };
    }
    return {
        ok: true,
        bust: false,
        closedLeg: false,
        remainingAfter: after,
        scoreApplied: scoreNum,
    };
}

/**
 * @param {object} state
 * @param {{ playerIndex: number, score: number, dartsInVisit: number, closedLeg?: boolean, bust?: boolean }} visit
 * @param {{ startingScore: number, legsToWinSet: number, setsToWinMatch: number }} format
 */
export function applyVisit(state, visit, format) {
    const players = state.players.map((p) => ({ ...p }));
    const idx = visit.playerIndex;
    const player = players[idx];
    if (!player) {
        throw new Error('Nieprawidłowy gracz.');
    }

    const remainingBefore = player.remaining;
    let remainingAfter = remainingBefore;
    let scoreApplied = 0;
    let bust = !!visit.bust;
    let closedLeg = !!visit.closedLeg;

    if (bust) {
        remainingAfter = remainingBefore;
        scoreApplied = 0;
    } else if (closedLeg) {
        remainingAfter = 0;
        scoreApplied = remainingBefore;
    } else {
        scoreApplied = Number(visit.score) || 0;
        remainingAfter = remainingBefore - scoreApplied;
    }

    player.remaining = remainingAfter;
    player.dartsThrown += visit.dartsInVisit || 3;
    player.pointsScored += scoreApplied;

    const logEntry = {
        playerIndex: idx,
        score: scoreApplied,
        remainingBefore,
        remainingAfter,
        dartsInVisit: visit.dartsInVisit || 3,
        bust,
        closedLeg,
    };

    let currentPlayerIndex = state.currentPlayerIndex;
    let legOpenerIndex = state.legOpenerIndex;
    let currentLegNumber = state.currentLegNumber;
    let currentSetNumber = state.currentSetNumber;
    let finished = false;
    let winnerIndex = null;

    if (closedLeg && !bust) {
        player.legsWon += 1;
        player.legsInSet += 1;
        const legsToWin = format.legsToWinSet || 2;
        const setsToWin = format.setsToWinMatch || 1;

        if (player.legsInSet >= legsToWin) {
            player.setsWon += 1;
            player.legsInSet = 0;
            players.forEach((p, i) => {
                if (i !== idx) {
                    p.legsInSet = 0;
                }
            });
            if (player.setsWon >= setsToWin) {
                finished = true;
                winnerIndex = idx;
            }
        }

        if (!finished) {
            currentLegNumber += 1;
            legOpenerIndex = (legOpenerIndex + 1) % players.length;
            currentPlayerIndex = legOpenerIndex;
            const start = format.startingScore || 501;
            players.forEach((p) => {
                p.remaining = start;
            });
            if (player.legsInSet === 0 && player.setsWon > 0) {
                currentSetNumber = Math.min(currentSetNumber + 1, setsToWin);
            }
        }
    } else {
        currentPlayerIndex = (idx + 1) % players.length;
    }

    return {
        ...state,
        players,
        currentPlayerIndex,
        legOpenerIndex,
        currentLegNumber,
        currentSetNumber,
        visitLog: [...(state.visitLog || []), logEntry],
        finished,
        winnerIndex,
    };
}

export function undoLastVisit(state, format) {
    const log = [...(state.visitLog || [])];
    if (log.length === 0) {
        return state;
    }
    // Pełne undo po zamknięciu lega jest trudne — uproszczone: tylko wizyty w bieżącym legu bez closedLeg.
    const last = log[log.length - 1];
    if (last.closedLeg) {
        return { ...state, error: 'Cofnięcie zamkniętego lega nie jest dostępne w wolnej grze.' };
    }

    log.pop();
    const players = state.players.map((p) => ({ ...p }));
    const player = players[last.playerIndex];
    player.remaining = last.remainingBefore;
    player.dartsThrown = Math.max(0, player.dartsThrown - (last.dartsInVisit || 3));
    player.pointsScored = Math.max(0, player.pointsScored - (last.score || 0));

    return {
        ...state,
        players,
        visitLog: log,
        currentPlayerIndex: last.playerIndex,
        error: null,
    };
}

export function createInitialState(playerNames, format) {
    const startingScore = format.startingScore || 501;
    return {
        players: createPlayers(playerNames, startingScore),
        currentPlayerIndex: 0,
        legOpenerIndex: 0,
        currentLegNumber: 1,
        currentSetNumber: 1,
        visitLog: [],
        finished: false,
        winnerIndex: null,
        format: { ...format },
        error: null,
    };
}
