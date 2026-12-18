/**
 * Przebieg ćwiczeń biblioteki na webie — te same silniki co w aplikacji mobilnej.
 * Kopie silników: resources/js/play/trainingLib (z twentysix-mobile/helpers).
 */

import { newClientVisitId } from './api.js';
import { libraryInstructionsFor } from './trainingLib/training/exerciseLibraryInstructions.js';
import {
    LOOSE_THROWS_MECHANIC,
    canPlayLooseThrows,
    expireLooseThrows,
    looseThrowsCompletion,
    startLooseThrowsSession,
} from './trainingLib/training/looseThrowsExercise.js';
import {
    NINE_DARTS_MECHANIC,
    aimInstruction,
    canPlayNineDarts,
    currentAim,
    nineDartsCompletion,
    recordNineDart,
    startNineDartsSession,
    undoNineDart,
} from './trainingLib/training/nineDartsExercise.js';
import {
    CLOCK_MECHANIC,
    DOUBLES_AIM_TEXT,
    DOUBLES_CLOCK_MECHANIC,
    canPlayClock,
    clockCompletion,
    currentTarget,
    currentVisit,
    recordOutcome,
    startClockSession,
    targetLabel,
    undoDart,
} from './trainingLib/training/clockExercise.js';
import {
    SECTOR_AIM_TEXT,
    SECTOR_CLOCK_MECHANIC,
    canPlaySectorClock,
    currentSectorVisit,
    expireSectorClock,
    formatRemaining,
    recordSectorOutcome,
    sectorClockCompletion,
    startSectorClockSession,
    undoSectorDart,
    visibleRemainingMs,
} from './trainingLib/training/sectorClockExercise.js';
import {
    BOB27_EASY_AIM_TEXT,
    BOB27_EASY_MECHANIC,
    canPlayBob27Easy,
    currentBob27EasyVisit,
    expireBob27Easy,
    recordBob27EasyDart,
    startBob27EasySession,
    undoBob27EasyDart,
    bob27EasyCompletion,
} from './trainingLib/training/bobs27EasyExercise.js';
import {
    BOB27_HARD_MECHANIC,
    bob27HardAimText,
    bob27HardCompletion,
    bob27HardScore,
    canPlayBob27Hard,
    currentBob27HardVisit,
    expireBob27Hard,
    recordBob27HardDart,
    startBob27HardSession,
    undoBob27HardDart,
} from './trainingLib/training/bobs27HardExercise.js';
import {
    CATCH20_MECHANIC,
    INPUT_PER_DART,
    INPUT_SUM,
    canPlayCatch20,
    catch20Completion,
    catch20View,
    dartFromPad,
    expireCatch20,
    interpretCatch20Sum,
    recordCatch20Dart,
    recordCatch20Sum,
    startCatch20Session,
    undoCatch20,
} from './trainingLib/training/catch20Exercise.js';
import {
    CHECKOUT_41_MECHANIC,
    canPlayCheckout41,
    checkout41Completion,
    checkout41View,
    expireCheckout41,
    recordCheckout41Dart,
    startCheckout41Session,
    undoCheckout41,
} from './trainingLib/training/checkout41Exercise.js';
import {
    CHECKOUT_BULL_81_MECHANIC,
    canPlayCheckoutBull81,
    checkoutBull81Completion,
    checkoutBull81View,
    expireCheckoutBull81,
    recordCheckoutBull81Dart,
    startCheckoutBull81Session,
    undoCheckoutBull81,
} from './trainingLib/training/checkoutBull81Exercise.js';
import {
    SCORING_65_MECHANIC,
    canPlayScoring65,
    expireScoring65,
    recordScoring65Dart,
    recordScoring65Sum,
    scoring65Completion,
    scoring65View,
    startScoring65Session,
    undoScoring65,
} from './trainingLib/training/scoring65Exercise.js';
import {
    SCORING_PRESSURE_MECHANIC,
    SCORING_PRESSURE_VARIANTS,
    canPlayScoringPressure,
    currentScoringPressureAim,
    expireScoringPressure,
    recordScoringPressureDart,
    scoringPressureCompletion,
    scoringPressureInstruction,
    scoringPressureStreak,
    startScoringPressureSession,
    undoScoringPressureDart,
} from './trainingLib/training/scoringUnderPressureExercise.js';
import {
    SINGLES_AIM_TEXT,
    SINGLES_MECHANIC,
    canPlaySingles,
    currentSinglesVisit,
    expireSingles,
    recordSinglesOutcome,
    singlesCompletion,
    startSinglesSession,
    undoSinglesDart,
} from './trainingLib/training/singlesUnderPressureExercise.js';
import {
    BULL_COUNTER_AIM_TEXT,
    BULL_COUNTER_MECHANIC,
    bullCounterCompletion,
    bullCounterScore,
    canPlayBullCounter,
    expireBullCounter,
    recordBullCounterDart,
    startBullCounterSession,
    undoBullCounterDart,
} from './trainingLib/training/bullCounterExercise.js';
import {
    canPlayShanghaiDoubles,
    currentShanghaiDoublesTarget,
    isShanghaiDoublesKey,
    recordShanghaiDoublesDart,
    shanghaiDoublesAimText,
    shanghaiDoublesCompletion,
    startShanghaiDoublesSession,
    undoShanghaiDoublesDart,
} from './trainingLib/training/shanghaiDoublesExercises.js';
import { BULL_INNER_LABEL, BULL_OUTER_LABEL } from './trainingLib/training/bullLabels.js';

export { INPUT_PER_DART, INPUT_SUM, SCORING_PRESSURE_VARIANTS, formatRemaining };

const CLOCK_FAST_AIM = 'Celuj kolejno po jednej lotce w te sektory';
const LOOSE_AIM = 'Celuj gdziekolwiek, rozgrzej rękę.';

function sessionKey(session) {
    return session?.exerciseKey || '';
}

function partsFrom(value) {
    if (!value) {
        return [];
    }
    if (typeof value === 'string') {
        return [{ text: value }];
    }
    if (Array.isArray(value)) {
        return value.map((part) => ({
            text: part.text ?? String(part),
            strong: Boolean(part.strong),
        }));
    }
    return [];
}

function lastScoring65Visit(session, view, perDart) {
    if (perDart) {
        return view.settled ? view.running : null;
    }
    const last = session?.actions?.[session.actions.length - 1];
    return last?.kind === 'sum' ? last.points : null;
}

function reelFromVisit(visit, formatLabel, { alreadyWindowed = false } = {}) {
    if (!visit) {
        return [];
    }
    const targets = visit.targets ?? [];
    const start = visit.windowStart ?? 0;
    const slice = alreadyWindowed ? targets : targets.slice(start, start + 3);
    return slice.map((target, index) => ({
        label: formatLabel(target),
        active: index === (visit.activeOffset ?? 0),
    }));
}

export function canPlayExercise(definition) {
    return Boolean(
        canPlayLooseThrows(definition)
        || canPlayNineDarts(definition)
        || canPlayClock(definition)
        || canPlaySectorClock(definition)
        || canPlayBob27Easy(definition)
        || canPlayBob27Hard(definition)
        || canPlayCatch20(definition)
        || canPlayCheckout41(definition)
        || canPlayCheckoutBull81(definition)
        || canPlayScoring65(definition)
        || canPlayScoringPressure(definition)
        || canPlaySingles(definition)
        || canPlayBullCounter(definition)
        || canPlayShanghaiDoubles(definition),
    );
}

export function needsInputMode(definition) {
    return canPlayCatch20(definition) || canPlayScoring65(definition);
}

export function needsNineVariant(definition) {
    return canPlayNineDarts(definition);
}

export function needsPressureVariant(definition) {
    return canPlayScoringPressure(definition);
}

export function instructionsFor(definition, opts = {}) {
    return libraryInstructionsFor(definition, opts);
}

export function startExercise(definition, { inputMode = INPUT_SUM, variant = null } = {}) {
    const id = newClientVisitId();
    const now = Date.now();
    if (canPlayScoringPressure(definition)) {
        return startScoringPressureSession(definition, id, variant, now);
    }
    if (canPlaySingles(definition)) {
        return startSinglesSession(definition, id, now);
    }
    if (canPlayCatch20(definition)) {
        return startCatch20Session(definition, id, now, inputMode);
    }
    if (canPlayCheckout41(definition)) {
        return startCheckout41Session(definition, id, now);
    }
    if (canPlayCheckoutBull81(definition)) {
        return startCheckoutBull81Session(definition, id, now);
    }
    if (canPlayScoring65(definition)) {
        return startScoring65Session(definition, id, now, inputMode);
    }
    if (canPlayLooseThrows(definition)) {
        return startLooseThrowsSession(definition, id, now);
    }
    if (canPlayNineDarts(definition)) {
        return startNineDartsSession(definition, id, variant);
    }
    if (canPlayShanghaiDoubles(definition)) {
        return startShanghaiDoublesSession(definition, id);
    }
    if (canPlayBob27Easy(definition)) {
        return startBob27EasySession(definition, id, now);
    }
    if (canPlayBob27Hard(definition)) {
        return startBob27HardSession(definition, id, now);
    }
    if (canPlayBullCounter(definition)) {
        return startBullCounterSession(definition, id, now);
    }
    if (canPlaySectorClock(definition)) {
        return startSectorClockSession(definition, id, now);
    }
    if (canPlayClock(definition)) {
        return startClockSession(definition, id);
    }
    return null;
}

export function isTimedSession(session) {
    return Boolean(session?.endsAt || session?.durationMs);
}

export function remainingMs(session, now = Date.now()) {
    if (!session) {
        return 0;
    }
    if (session.endsAt || Number.isFinite(session.remainingMs)) {
        return visibleRemainingMs(session, now);
    }
    return 0;
}

export function expireSession(session) {
    if (!session || session.status !== 'playing') {
        return session;
    }
    const key = sessionKey(session);
    if (key === LOOSE_THROWS_MECHANIC) {
        return expireLooseThrows(session);
    }
    if (key === SECTOR_CLOCK_MECHANIC) {
        return expireSectorClock(session);
    }
    if (key === BOB27_EASY_MECHANIC) {
        return expireBob27Easy(session);
    }
    if (key === BOB27_HARD_MECHANIC) {
        return expireBob27Hard(session);
    }
    if (key === BULL_COUNTER_MECHANIC) {
        return expireBullCounter(session);
    }
    if (key === CATCH20_MECHANIC) {
        return expireCatch20(session);
    }
    if (key === CHECKOUT_41_MECHANIC) {
        return expireCheckout41(session);
    }
    if (key === CHECKOUT_BULL_81_MECHANIC) {
        return expireCheckoutBull81(session);
    }
    if (key === SCORING_65_MECHANIC) {
        return expireScoring65(session);
    }
    if (key === SCORING_PRESSURE_MECHANIC) {
        return expireScoringPressure(session);
    }
    if (key === SINGLES_MECHANIC) {
        return expireSingles(session);
    }
    return session;
}

export function undoSession(session) {
    if (!session) {
        return session;
    }
    const key = sessionKey(session);
    if (key === NINE_DARTS_MECHANIC) {
        return undoNineDart(session);
    }
    if (isShanghaiDoublesKey(key)) {
        return undoShanghaiDoublesDart(session);
    }
    if (key === CATCH20_MECHANIC) {
        return undoCatch20(session);
    }
    if (key === CHECKOUT_41_MECHANIC) {
        return undoCheckout41(session);
    }
    if (key === CHECKOUT_BULL_81_MECHANIC) {
        return undoCheckoutBull81(session);
    }
    if (key === SCORING_65_MECHANIC) {
        return undoScoring65(session);
    }
    if (key === SCORING_PRESSURE_MECHANIC) {
        return undoScoringPressureDart(session);
    }
    if (key === SINGLES_MECHANIC) {
        return undoSinglesDart(session);
    }
    if (key === BULL_COUNTER_MECHANIC) {
        return undoBullCounterDart(session);
    }
    if (key === BOB27_EASY_MECHANIC) {
        return undoBob27EasyDart(session);
    }
    if (key === BOB27_HARD_MECHANIC) {
        return undoBob27HardDart(session);
    }
    if (key === SECTOR_CLOCK_MECHANIC) {
        return undoSectorDart(session);
    }
    if (key === CLOCK_MECHANIC || key === DOUBLES_CLOCK_MECHANIC) {
        return undoDart(session);
    }
    return session;
}

export function canUndo(session) {
    if (!session || session.status !== 'playing') {
        return false;
    }
    if (Array.isArray(session.actions)) {
        return session.actions.length > 0;
    }
    if (Array.isArray(session.darts)) {
        return session.darts.length > 0;
    }
    return false;
}

export function recordHit(session, hit, bullRing = 'outer') {
    const key = sessionKey(session);
    if (key === BOB27_EASY_MECHANIC) {
        return recordBob27EasyDart(session, hit);
    }
    if (key === BOB27_HARD_MECHANIC) {
        return recordBob27HardDart(session, hit);
    }
    if (key === SINGLES_MECHANIC) {
        return recordSinglesOutcome(session, hit);
    }
    if (key === SECTOR_CLOCK_MECHANIC) {
        return recordSectorOutcome(session, hit);
    }
    if (key === CLOCK_MECHANIC || key === DOUBLES_CLOCK_MECHANIC) {
        return recordOutcome(session, hit, bullRing);
    }
    return session;
}

export function recordNine(session, dart) {
    return recordNineDart(session, dart);
}

export function recordPressure(session, dart) {
    return recordScoringPressureDart(session, dart);
}

export function recordBull(session, ring) {
    return recordBullCounterDart(session, ring);
}

export function recordShanghai(session, ring) {
    const result = recordShanghaiDoublesDart(session, ring);
    return result?.session ?? session;
}

export function recordPadDart(session, dart) {
    const key = sessionKey(session);
    if (key === CATCH20_MECHANIC) {
        return recordCatch20Dart(session, dart);
    }
    if (key === CHECKOUT_41_MECHANIC) {
        return recordCheckout41Dart(session, dart);
    }
    if (key === CHECKOUT_BULL_81_MECHANIC) {
        return recordCheckoutBull81Dart(session, dart);
    }
    if (key === SCORING_65_MECHANIC) {
        return recordScoring65Dart(session, dart);
    }
    return session;
}

export function recordSum(session, points) {
    const key = sessionKey(session);
    if (key === SCORING_65_MECHANIC) {
        return recordScoring65Sum(session, points);
    }
    if (key === CATCH20_MECHANIC) {
        const remaining = catch20View(session).remaining;
        const kind = interpretCatch20Sum(remaining, points);
        if (kind == null) {
            return session;
        }
        return recordCatch20Sum(session, points, kind === 'checkout');
    }
    return session;
}

export function padDart(baseValue, modifier) {
    return dartFromPad(baseValue, modifier);
}

export function completionFor(session, completedAt) {
    const key = sessionKey(session);
    if (key === LOOSE_THROWS_MECHANIC) {
        return looseThrowsCompletion(session, completedAt);
    }
    if (key === NINE_DARTS_MECHANIC) {
        return nineDartsCompletion(session, completedAt);
    }
    if (isShanghaiDoublesKey(key)) {
        return shanghaiDoublesCompletion(session, completedAt);
    }
    if (key === BOB27_EASY_MECHANIC) {
        return bob27EasyCompletion(session, completedAt);
    }
    if (key === BOB27_HARD_MECHANIC) {
        return bob27HardCompletion(session, completedAt);
    }
    if (key === BULL_COUNTER_MECHANIC) {
        return bullCounterCompletion(session, completedAt);
    }
    if (key === CATCH20_MECHANIC) {
        return catch20Completion(session, completedAt);
    }
    if (key === CHECKOUT_41_MECHANIC) {
        return checkout41Completion(session, completedAt);
    }
    if (key === CHECKOUT_BULL_81_MECHANIC) {
        return checkoutBull81Completion(session, completedAt);
    }
    if (key === SCORING_65_MECHANIC) {
        return scoring65Completion(session, completedAt);
    }
    if (key === SCORING_PRESSURE_MECHANIC) {
        return scoringPressureCompletion(session, completedAt);
    }
    if (key === SINGLES_MECHANIC) {
        return singlesCompletion(session, completedAt);
    }
    if (key === SECTOR_CLOCK_MECHANIC) {
        return sectorClockCompletion(session, completedAt);
    }
    return clockCompletion(session, completedAt);
}

function variantLabel(session) {
    if (!session) {
        return null;
    }
    const key = sessionKey(session);
    if (key === NINE_DARTS_MECHANIC) {
        return session.variant === '18' ? '18 lotek' : '9 lotek';
    }
    if (key === SCORING_PRESSURE_MECHANIC) {
        return session.variant || null;
    }
    if (key === SECTOR_CLOCK_MECHANIC) {
        return 'Sektory';
    }
    if (key === DOUBLES_CLOCK_MECHANIC) {
        return 'Double';
    }
    if (key === CLOCK_MECHANIC) {
        return 'Szybki';
    }
    if (key === BOB27_HARD_MECHANIC) {
        return 'Hard';
    }
    if (key === BOB27_EASY_MECHANIC) {
        return 'Easy';
    }
    return null;
}

export function playView(session, now = Date.now()) {
    if (!session) {
        return null;
    }
    const timed = isTimedSession(session);
    const left = timed ? remainingMs(session, now) : 0;
    const progress = timed && session.durationMs
        ? Math.min(1, Math.max(0, 1 - left / session.durationMs))
        : 0;
    const base = {
        timed,
        remainingLabel: timed ? formatRemaining(left) : '',
        progress,
        urgent: timed && left > 0 && left <= 5000,
        variantLabel: variantLabel(session),
        instructionParts: [],
        dartLabel: '',
        reel: [],
        liveLabel: '',
        liveValue: null,
        remainingScore: null,
        openLabels: '',
        input: 'none',
        nineStage: null,
        nineAim: null,
        pressureRotation: false,
        pressureAim: null,
        doublesClockBull: false,
        shanghaiBull: false,
        shanghaiType: null,
        padModifierNeeded: true,
        canUndo: canUndo(session),
    };

    const key = sessionKey(session);

    if (key === LOOSE_THROWS_MECHANIC) {
        return { ...base, instructionParts: partsFrom(LOOSE_AIM), input: 'none' };
    }

    if (key === NINE_DARTS_MECHANIC) {
        const aim = currentAim(session);
        return {
            ...base,
            instructionParts: partsFrom(aimInstruction(aim)),
            dartLabel: session.darts ? `Lotka nr ${(session.darts.length % 3) + 1}` : '',
            input: aim ? 'nine' : 'none',
            nineStage: aim?.stage ?? null,
            nineAim: aim?.number ?? null,
        };
    }

    if (isShanghaiDoublesKey(key)) {
        const target = currentShanghaiDoublesTarget(session);
        return {
            ...base,
            instructionParts: partsFrom(shanghaiDoublesAimText(target)),
            dartLabel: target ? `Lotka nr ${target.dartNumber}` : '',
            input: target ? 'shanghai' : 'none',
            shanghaiType: target?.stageType ?? null,
            shanghaiBull: Boolean(target?.isBull),
        };
    }

    if (key === SCORING_PRESSURE_MECHANIC) {
        const aim = currentScoringPressureAim(session);
        return {
            ...base,
            liveLabel: 'Seria',
            liveValue: scoringPressureStreak(session.darts),
            instructionParts: partsFrom(scoringPressureInstruction(session.variant)),
            dartLabel: aim ? `Lotka nr ${aim.dartNumber}` : '',
            input: aim ? 'pressure' : 'none',
            pressureRotation: Boolean(aim?.rotation),
            pressureAim: aim?.number ?? null,
        };
    }

    if (key === BULL_COUNTER_MECHANIC) {
        return {
            ...base,
            liveLabel: 'Licznik',
            liveValue: bullCounterScore(session.darts),
            instructionParts: partsFrom(BULL_COUNTER_AIM_TEXT),
            input: 'bull3',
        };
    }

    if (key === BOB27_EASY_MECHANIC || key === BOB27_HARD_MECHANIC) {
        const hard = key === BOB27_HARD_MECHANIC;
        const visit = hard ? currentBob27HardVisit(session) : currentBob27EasyVisit(session);
        return {
            ...base,
            liveLabel: hard ? 'Licznik' : '',
            liveValue: hard ? bob27HardScore(session.darts) : null,
            instructionParts: partsFrom(hard ? bob27HardAimText(visit) : BOB27_EASY_AIM_TEXT),
            dartLabel: visit ? `Lotka nr ${visit.dartNumber}` : '',
            reel: visit ? [{ label: visit.label, active: true }] : [],
            input: visit ? 'hitmiss' : 'none',
        };
    }

    if (key === CATCH20_MECHANIC) {
        const view = catch20View(session);
        const perDart = session.inputMode === INPUT_PER_DART;
        return {
            ...base,
            liveLabel: `Checkout ${view.checkout}`,
            remainingScore: view.remaining,
            openLabels: (view.openLabels || []).join('  '),
            dartLabel: perDart ? `Wizyta ${view.visit} · Lotka nr ${view.dartsInVisit + 1}` : `Wizyta ${view.visit}`,
            input: perDart ? 'dartpad' : 'sumpad',
        };
    }

    if (key === CHECKOUT_41_MECHANIC) {
        const view = checkout41View(session);
        return {
            ...base,
            liveLabel: `Checkout ${view.checkout}`,
            remainingScore: view.remaining,
            openLabels: (view.openLabels || []).join('  '),
            dartLabel: `Lotka nr ${view.dartsInVisit + 1}`,
            input: 'dartpad',
        };
    }

    if (key === CHECKOUT_BULL_81_MECHANIC) {
        const view = checkoutBull81View(session);
        return {
            ...base,
            liveLabel: `Checkout ${view.checkout}`,
            remainingScore: view.remaining,
            openLabels: (view.openLabels || []).join('  '),
            dartLabel: view.dartsInVisit === 2 ? 'Lotka nr 3 · celuj w czerwony środek' : `Lotka nr ${view.dartsInVisit + 1}`,
            input: 'dartpad',
        };
    }

    if (key === SCORING_65_MECHANIC) {
        const view = scoring65View(session);
        const perDart = session.inputMode === INPUT_PER_DART;
        const lastVisit = lastScoring65Visit(session, view, perDart);
        return {
            ...base,
            liveLabel: 'Punkty',
            liveValue: view.points,
            remainingScore: perDart ? view.running : null,
            openLabels: (view.openLabels || []).join('  '),
            instructionParts: partsFrom(lastVisit == null
                ? 'Zdobądź jak najwięcej punktów w trzech lotkach'
                : `Ostatnie podejście: ${lastVisit}. Punkt od 65.`),
            dartLabel: perDart ? `Lotka nr ${view.dartsInVisit + 1}` : `Podejście ${view.approaches + 1}`,
            input: perDart ? 'dartpad' : 'sumpad',
        };
    }

    if (key === SINGLES_MECHANIC) {
        const visit = currentSinglesVisit(session);
        const length = session.darts?.length ?? 0;
        return {
            ...base,
            instructionParts: partsFrom(SINGLES_AIM_TEXT),
            dartLabel: `Lotka nr ${(length % 3) + 1}`,
            reel: reelFromVisit(visit, (target) => target?.aim || targetLabel(target)),
            input: 'hitmiss',
        };
    }

    if (key === SECTOR_CLOCK_MECHANIC) {
        const visit = currentSectorVisit(session);
        const length = session.darts?.length ?? 0;
        return {
            ...base,
            instructionParts: partsFrom(SECTOR_AIM_TEXT),
            dartLabel: `Lotka nr ${(length % 3) + 1}`,
            reel: reelFromVisit(visit, (target) => targetLabel(target), { alreadyWindowed: true }),
            input: 'hitmiss',
        };
    }

    if (key === CLOCK_MECHANIC || key === DOUBLES_CLOCK_MECHANIC) {
        const visit = currentVisit(session);
        const target = currentTarget(session);
        const doubles = key === DOUBLES_CLOCK_MECHANIC;
        const length = session.darts?.length ?? 0;
        return {
            ...base,
            instructionParts: partsFrom(doubles ? DOUBLES_AIM_TEXT : CLOCK_FAST_AIM),
            dartLabel: `Lotka nr ${(length % 3) + 1}`,
            reel: reelFromVisit(visit, (item) => targetLabel(item, { doubles }), { alreadyWindowed: true }),
            input: doubles && target?.kind === 'bull' ? 'clockbull' : 'hitmiss',
        };
    }

    return base;
}

export function summaryLines(record) {
    if (!record) {
        return [];
    }
    const lines = [];
    if (record.score != null) {
        lines.push({ label: 'Wynik', value: String(record.score) });
    }
    const stats = record.stats || {};
    if (stats.elapsedSeconds != null) {
        lines.push({ label: 'Czas', value: `${stats.elapsedSeconds} s` });
    }
    if (stats.hits != null && stats.attempts != null) {
        lines.push({ label: 'Trafienia', value: `${stats.hits}/${stats.attempts}` });
    }
    if (stats.percent != null) {
        lines.push({ label: 'Skuteczność', value: `${stats.percent}%` });
    }
    if (stats.closed != null) {
        lines.push({ label: 'Zamknięte checkouty', value: String(stats.closed) });
    }
    if (stats.average != null) {
        lines.push({ label: 'Średnia', value: String(stats.average) });
    }
    if (stats.approaches != null) {
        lines.push({ label: 'Podejścia', value: String(stats.approaches) });
    }
    return lines;
}

export function summaryAims(record) {
    const aims = record?.stats?.aims;
    if (!Array.isArray(aims)) {
        return [];
    }
    return aims
        .filter((row) => row && (row.attempts || row.hits))
        .map((row) => ({
            aim: row.aim,
            text: `${row.hits ?? 0}/${row.attempts ?? 0}`,
        }));
}

export { BULL_INNER_LABEL, BULL_OUTER_LABEL };
