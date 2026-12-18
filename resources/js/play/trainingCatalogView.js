import { libraryInstructionsFor } from './trainingLib/training/exerciseLibraryInstructions.js';
import { isBobsKey } from './trainingLib/training/bobs27Group.js';
import { isClockKey } from './trainingLib/training/clockGroup.js';

function formatDuration(seconds) {
    const value = Number(seconds);
    if (!Number.isFinite(value) || value <= 0) {
        return '';
    }
    if (value % 60 === 0) {
        return `${value / 60} min`;
    }
    return `${value} s`;
}

const EXERCISE_MARKS = {
    loose_throws: 'LR',
    nine_darts: '9',
    clock_1_20_bull: 'Z',
    clock_sdt: 'Z',
    doubles_clock: 'Z',
    bobs_27_easy: '27',
    bobs_27_hard: '27',
    catch_20: 'C20',
    scoring_under_pressure: 'SP',
    scoring_65: '65',
    singles_under_pressure: 'S',
    checkout_41: '41',
    checkout_bull_81: '81',
    bull_counter: 'B',
    shanghai_10_15: '10',
    doubles_54: 'D',
    shanghai_16_20: '16',
};

export function catalogMark(item) {
    const exerciseMark = EXERCISE_MARKS[item?.exerciseKey];
    if (exerciseMark) {
        return exerciseMark;
    }
    const name = String(item?.name || item?.title || '').trim();
    if (!name) {
        return '•';
    }
    const parts = name.split(/\s+/).filter(Boolean);
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }
    return `${parts[0][0] ?? ''}${parts[1][0] ?? ''}`.toUpperCase();
}

export function catalogMeta(item) {
    if (!item) {
        return '';
    }
    if (isClockKey(item.exerciseKey) && item.durationSeconds == null && item.dartCount == null) {
        return '3 warianty';
    }
    if (isBobsKey(item.exerciseKey) && item.durationSeconds == null && item.dartCount == null) {
        return '2 warianty';
    }
    if (item.exerciseKey === 'nine_darts') {
        return '2 warianty';
    }
    if (item.exerciseKey === 'scoring_under_pressure') {
        return 'Warianty 20 / 19 / 18';
    }

    const parts = [];
    if (item.difficultyLabel) {
        parts.push(item.difficultyLabel);
    }
    if (item.declaredMinutes) {
        parts.push(`${item.declaredMinutes} min`);
    } else if (item.durationSeconds) {
        const duration = formatDuration(item.durationSeconds);
        if (duration) {
            parts.push(duration);
        }
    } else if (item.dartCount) {
        parts.push(`${item.dartCount} lotek`);
    }
    return parts.join(' · ');
}

export function catalogHint(item) {
    const instructions = libraryInstructionsFor(item);
    if (instructions?.goal) {
        return instructions.goal;
    }
    return item?.summary || item?.description || '';
}

export function catalogCountLabel(count) {
    if (count === 1) {
        return '1 pozycja';
    }
    if (count > 1 && count < 5) {
        return `${count} pozycje`;
    }
    return `${count} pozycji`;
}
