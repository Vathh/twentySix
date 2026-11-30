import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { patchRefereeState } from './refereeOutbox.js';

function baseState(currentPlayerIndex = 0) {
    return {
        turn: { currentPlayerIndex, legOpenerIndex: 0 },
        visits: [],
        players: [
            { playerId: 10, remaining: 501 },
            { playerId: 20, remaining: 501 },
        ],
    };
}

describe('patchRefereeState turn rotation', () => {
    it('advances turn after a bust (same as a full visit)', () => {
        const afterBust = patchRefereeState(baseState(0), {
            op: 'recordVisit',
            payload: {
                playerId: 10,
                score: 0,
                bust: true,
                remainingBefore: 501,
                remainingAfter: 501,
                dartsInVisit: 3,
                closedLeg: false,
            },
        });

        assert.equal(afterBust.turn.currentPlayerIndex, 1);
        assert.equal(afterBust.players[0].remaining, 501);
        assert.equal(afterBust.visits.length, 1);
    });

    it('advances turn after a normal visit', () => {
        const after = patchRefereeState(baseState(1), {
            op: 'recordVisit',
            payload: {
                playerId: 20,
                score: 60,
                bust: false,
                remainingBefore: 501,
                remainingAfter: 441,
                dartsInVisit: 3,
                closedLeg: false,
            },
        });

        assert.equal(after.turn.currentPlayerIndex, 0);
        assert.equal(after.players[1].remaining, 441);
    });

    it('returns turn to previous player when undoing a bust', () => {
        const withBust = patchRefereeState(baseState(0), {
            op: 'recordVisit',
            payload: {
                playerId: 10,
                score: 0,
                bust: true,
                remainingBefore: 40,
                remainingAfter: 40,
                dartsInVisit: 3,
                closedLeg: false,
            },
        });
        const undone = patchRefereeState(withBust, { op: 'undoVisit' });

        assert.equal(undone.turn.currentPlayerIndex, 0);
        assert.equal(undone.visits.length, 0);
        assert.equal(undone.players[0].remaining, 40);
    });
});
