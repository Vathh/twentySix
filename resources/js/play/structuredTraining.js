import { playFetch } from './api.js';
import {
    canPlayChallenge,
    challengeProgressLabel,
    emptyChallengeHang,
    finalizeChallengeHang,
    planItemAt,
    recordChallengeExercise,
    slotToExerciseDefinition,
    slotVariant,
} from './trainingLib/training/challengeSession.js';
import {
    INPUT_PER_DART,
    INPUT_SUM,
    SCORING_PRESSURE_VARIANTS,
    canPlayExercise,
    completionFor,
    expireSession,
    instructionsFor,
    isTimedSession,
    needsInputMode,
    needsNineVariant,
    needsPressureVariant,
    padDart,
    playView,
    recordBull,
    recordHit,
    recordNine,
    recordPadDart,
    recordPressure,
    recordShanghai,
    recordSum,
    remainingMs,
    startExercise,
    summaryAims,
    summaryLines,
    undoSession,
} from './exerciseRuntime.js';
import {
    CLOCK_VARIANTS,
    clockPlayDefinition,
    clockVariantId,
    groupClockCatalog,
    isClockKey,
} from './trainingLib/training/clockGroup.js';
import {
    BOBS_VARIANTS,
    bobsPlayDefinition,
    bobsVariantId,
    groupBobsCatalog,
    isBobsKey,
} from './trainingLib/training/bobs27Group.js';
import {
    catalogCountLabel,
    catalogHint,
    catalogMark,
    catalogMeta,
} from './trainingCatalogView.js';

const KIND_LABELS = {
    exercises: 'Ćwiczenia',
    plans: 'Plany',
    challenges: 'Wyzwania',
    events: 'Eventy',
};

const INPUT_MODE_KEY = 'play.training.inputMode';

export function registerStructuredTraining(Alpine) {
    Alpine.data('structuredTrainingHome', (config) => ({
        medals: null,

        async init() {
            try {
                this.medals = await playFetch('/api/training/medals', { token: config.apiToken });
            } catch {
                this.medals = null;
            }
        },

        kindLabel(kind) {
            return KIND_LABELS[kind] || kind;
        },
    }));

    Alpine.data('structuredTrainingCatalog', (config) => ({
        items: [],
        busy: false,
        error: '',
        kind: config.kind,
        query: '',

        get title() {
            return KIND_LABELS[this.kind] || this.kind;
        },

        get visibleItems() {
            const needle = this.query.trim().toLocaleLowerCase('pl');
            if (!needle) {
                return this.items;
            }
            return this.items.filter((item) => {
                const haystack = [
                    item?.name,
                    item?.title,
                    catalogHint(item),
                    catalogMeta(item),
                ].join(' ').toLocaleLowerCase('pl');
                return haystack.includes(needle);
            });
        },

        get countLabel() {
            return catalogCountLabel(this.visibleItems.length);
        },

        itemMark(item) {
            return catalogMark(item);
        },

        itemMeta(item) {
            return catalogMeta(item);
        },

        itemHint(item) {
            return catalogHint(item);
        },

        async init() {
            this.busy = true;
            try {
                const data = await playFetch(`/api/training/catalog/${this.kind}`, {
                    token: config.apiToken,
                });
                this.items = presentExerciseCatalog(this.kind, data?.items ?? []);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        openItem(item) {
            if (this.kind === 'exercises' && item.exerciseKey) {
                window.location.href = `${config.exerciseBaseUrl}/${encodeURIComponent(item.exerciseKey)}`;
                return;
            }
            if (this.kind === 'challenges' && item.id) {
                window.location.href = `${config.challengeBaseUrl}/${encodeURIComponent(item.id)}`;
                return;
            }
            alert('Ten typ katalogu otwórz na razie w aplikacji mobilnej, albo wybierz ćwiczenie.');
        },
    }));

    Alpine.data('structuredTrainingExercise', (config) => ({
        exercise: null,
        challenge: null,
        hang: null,
        mode: config.mode === 'challenge' ? 'challenge' : 'exercise',
        busy: false,
        error: '',
        session: null,
        now: Date.now(),
        timer: null,
        phase: 'setup',
        nineVariant: '9',
        pressureVariant: '20',
        clockVariant: 'fast',
        bobsVariant: 'easy',
        libraryExercise: null,
        paused: false,
        inputMode: INPUT_SUM,
        modifier: 'single',
        sumInput: '',
        record: null,
        saved: false,
        saveError: '',
        savedSessionId: null,
        publishInfo: null,
        publishing: false,
        pressureVariants: SCORING_PRESSURE_VARIANTS,
        clockVariants: CLOCK_VARIANTS,
        bobsVariants: BOBS_VARIANTS,
        homeUrl: config.homeUrl,
        backUrl: config.backUrl || config.homeUrl,

        get isChallenge() {
            return this.mode === 'challenge';
        },

        get challengeProgress() {
            if (!this.hang) {
                return '';
            }
            return challengeProgressLabel(this.hang.index, this.hang.total);
        },

        get challengeSlots() {
            return (this.challenge?.items || []).filter((row) => row?.kind === 'exercise');
        },

        get showChallengeInputMode() {
            return this.challengeSlots.some((item) => needsInputMode(slotToExerciseDefinition(this.challenge, item)));
        },

        async init() {
            this.busy = true;
            try {
                const stored = localStorage.getItem(INPUT_MODE_KEY);
                this.inputMode = stored === INPUT_PER_DART ? INPUT_PER_DART : INPUT_SUM;
                if (this.isChallenge) {
                    await this.loadChallenge();
                } else {
                    await this.loadExercise();
                }
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        async loadExercise() {
            const data = await playFetch(`/api/training/exercises/${encodeURIComponent(config.exerciseId)}`, {
                token: config.apiToken,
            });
            this.libraryExercise = data?.exercise ?? data;
            this.applyLibraryExercise(this.libraryExercise);
            if (this.exercise?.variant === '18' || this.exercise?.variant === '9') {
                this.nineVariant = String(this.exercise.variant);
            }
            if (SCORING_PRESSURE_VARIANTS.includes(this.exercise?.variant)) {
                this.pressureVariant = this.exercise.variant;
            }
            if (!canPlayExercise(this.exercise)) {
                this.error = 'Tego ćwiczenia nie da się jeszcze rozegrać w przeglądarce.';
            }
        },

        async loadChallenge() {
            const data = await playFetch(`/api/training/definitions/${encodeURIComponent(config.exerciseId)}`, {
                token: config.apiToken,
            });
            this.challenge = data;
            if (!canPlayChallenge(this.challenge)) {
                this.error = 'Tego wyzwania nie da się jeszcze rozegrać w przeglądarce.';
                return;
            }
            const blocked = this.challengeSlots.find((item) => !canPlayExercise(slotToExerciseDefinition(this.challenge, item)));
            if (blocked) {
                this.error = 'Jednego z ćwiczeń tego wyzwania nie da się jeszcze rozegrać w przeglądarce.';
            }
        },

        applyLibraryExercise(item) {
            this.libraryExercise = item;
            if (isClockKey(item?.exerciseKey)) {
                this.clockVariant = clockVariantId(item.exerciseKey);
                this.exercise = clockPlayDefinition(item, this.clockVariant);
                return;
            }
            if (isBobsKey(item?.exerciseKey)) {
                this.bobsVariant = bobsVariantId(item.exerciseKey);
                this.exercise = bobsPlayDefinition(item, this.bobsVariant);
                return;
            }
            this.exercise = item;
            if (item?.exerciseKey === 'nine_darts') {
                this.exercise = { ...item, name: '9/18 lotek' };
            }
            if (item?.exerciseKey === 'scoring_under_pressure') {
                this.exercise = { ...item, name: 'Scoring z presją' };
            }
        },

        chooseClockVariant(id) {
            this.clockVariant = id;
            this.exercise = clockPlayDefinition(this.libraryExercise, id);
        },

        chooseBobsVariant(id) {
            this.bobsVariant = id;
            this.exercise = bobsPlayDefinition(this.libraryExercise, id);
        },

        get instructions() {
            return instructionsFor(this.exercise, {
                dartVariant: this.nineVariant,
                pressureVariant: this.pressureVariant,
                clockVariant: this.clockVariant,
                bobsVariant: this.bobsVariant,
            });
        },

        get setupMark() {
            return catalogMark(this.libraryExercise || this.exercise || this.challenge);
        },

        get setupMeta() {
            return catalogMeta(this.exercise || this.libraryExercise);
        },

        get showInputMode() {
            return !this.isChallenge && needsInputMode(this.exercise);
        },

        get showNineVariant() {
            return !this.isChallenge && needsNineVariant(this.exercise);
        },

        get showPressureVariant() {
            return !this.isChallenge && needsPressureVariant(this.exercise);
        },

        get showClockVariant() {
            return !this.isChallenge && isClockKey(this.libraryExercise?.exerciseKey || this.exercise?.exerciseKey);
        },

        get showBobsVariant() {
            return !this.isChallenge && isBobsKey(this.libraryExercise?.exerciseKey || this.exercise?.exerciseKey);
        },

        get canAct() {
            return this.playing && !this.paused;
        },

        get view() {
            return playView(this.session, this.now);
        },

        get playing() {
            return this.phase === 'play' && this.session?.status === 'playing';
        },

        setInputMode(mode) {
            this.inputMode = mode === INPUT_PER_DART ? INPUT_PER_DART : INPUT_SUM;
            localStorage.setItem(INPUT_MODE_KEY, this.inputMode);
        },

        start() {
            if (this.isChallenge) {
                this.startChallenge();
                return;
            }
            if (!canPlayExercise(this.exercise)) {
                return;
            }
            const variant = this.showNineVariant
                ? this.nineVariant
                : this.showPressureVariant
                    ? this.pressureVariant
                    : this.exercise?.variant;
            this.beginExercise(this.exercise, variant);
        },

        startChallenge() {
            if (!canPlayChallenge(this.challenge) || this.error) {
                return;
            }
            this.hang = emptyChallengeHang(this.challenge, cryptoSessionId(), this.inputMode);
            this.record = null;
            this.saved = false;
            this.saveError = '';
            this.savedSessionId = null;
            this.publishInfo = null;
            this.beginCurrentSlot();
        },

        beginCurrentSlot() {
            const item = planItemAt(this.hang?.plan, this.hang?.index);
            const definition = item ? slotToExerciseDefinition(this.hang.plan, item) : null;
            if (!definition) {
                this.error = 'Brak ćwiczeń w wyzwaniu.';
                this.phase = 'setup';
                return;
            }
            this.exercise = definition;
            this.beginExercise(definition, slotVariant(item));
        },

        beginExercise(definition, variant) {
            this.session = startExercise(definition, {
                inputMode: this.inputMode,
                variant,
            });
            if (!this.session) {
                this.error = 'Nie udało się rozpocząć ćwiczenia.';
                return;
            }
            this.phase = 'play';
            this.record = null;
            this.saved = false;
            this.saveError = '';
            this.sumInput = '';
            this.modifier = 'single';
            this.paused = false;
            this.now = Date.now();
            this.startTimer();
        },

        startTimer() {
            this.stopTimer();
            if (!isTimedSession(this.session)) {
                return;
            }
            this.timer = setInterval(() => {
                if (this.paused) {
                    return;
                }
                this.now = Date.now();
                if (this.session?.status === 'playing' && remainingMs(this.session, this.now) <= 0) {
                    this.apply(expireSession(this.session));
                }
            }, 200);
        },

        stopTimer() {
            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
        },

        apply(next) {
            this.session = next;
            this.modifier = 'single';
            this.sumInput = '';
            if (next?.status === 'completed') {
                this.finish();
            }
        },

        async finish() {
            this.stopTimer();
            const completedAt = new Date().toISOString();
            this.record = completionFor(this.session, completedAt);
            if (this.isChallenge) {
                await this.finishChallengeSlot();
                return;
            }
            this.phase = 'summary';
            await this.save();
        },

        async finishChallengeSlot() {
            const item = planItemAt(this.hang?.plan, this.hang?.index);
            if (!this.hang || !item || !this.record) {
                this.error = 'Nie udało się zapisać etapu wyzwania.';
                return;
            }
            const next = recordChallengeExercise(this.hang, item, this.record);
            if (next.phase === 'summary') {
                this.hang = finalizeChallengeHang(next);
                this.phase = 'summary';
                this.session = null;
                await this.saveChallenge();
                return;
            }
            this.hang = next;
            this.beginCurrentSlot();
        },

        async save() {
            if (!this.record) {
                return;
            }
            this.busy = true;
            this.saveError = '';
            try {
                const score = this.record.score == null || this.record.score === ''
                    ? null
                    : Math.trunc(Number(this.record.score));
                await playFetch('/api/training/sessions', {
                    method: 'POST',
                    token: config.apiToken,
                    body: {
                        clientSessionId: this.record.clientSessionId,
                        completedAt: this.record.completedAt,
                        exerciseKey: this.record.exerciseKey,
                        score: Number.isFinite(score) ? score : null,
                        stats: this.record.stats && typeof this.record.stats === 'object'
                            ? this.record.stats
                            : {},
                    },
                });
                this.saved = true;
            } catch (e) {
                this.saveError = e.message;
            } finally {
                this.busy = false;
            }
        },

        async saveChallenge() {
            const summary = this.hang?.summary;
            if (!summary) {
                return;
            }
            this.busy = true;
            this.saveError = '';
            try {
                const score = summary.score == null || summary.score === ''
                    ? null
                    : Math.trunc(Number(summary.score));
                const saved = await playFetch('/api/training/sessions', {
                    method: 'POST',
                    token: config.apiToken,
                    body: {
                        clientSessionId: summary.clientSessionId,
                        definitionId: summary.definitionId,
                        completedAt: summary.completedAt,
                        score: Number.isFinite(score) ? score : null,
                        stats: summary.stats && typeof summary.stats === 'object'
                            ? summary.stats
                            : { aims: [] },
                        items: summary.items || [],
                    },
                });
                this.saved = true;
                this.savedSessionId = saved?.id ?? null;
                await this.loadPublishInfo();
            } catch (e) {
                this.saveError = e.message;
            } finally {
                this.busy = false;
            }
        },

        async loadPublishInfo() {
            if (!this.savedSessionId || !this.challenge?.id) {
                this.publishInfo = { publishedScore: null, canPublish: Boolean(this.savedSessionId) };
                return;
            }
            try {
                const ranking = await playFetch(`/api/training/challenges/${this.challenge.id}/ranking?limit=1`, {
                    token: config.apiToken,
                });
                const publishedScore = ranking?.publishedScore ?? null;
                const currentScore = Math.trunc(Number(this.hang?.summary?.score));
                this.publishInfo = {
                    publishedScore,
                    canPublish: publishedScore == null || currentScore > publishedScore,
                };
            } catch {
                this.publishInfo = { publishedScore: null, canPublish: true };
            }
        },

        async publish() {
            if (!this.savedSessionId || this.publishing) {
                return;
            }
            this.publishing = true;
            this.saveError = '';
            try {
                const result = await playFetch(`/api/training/sessions/${this.savedSessionId}/publish`, {
                    method: 'POST',
                    token: config.apiToken,
                });
                this.publishInfo = {
                    publishedScore: result?.score ?? this.hang?.summary?.score ?? null,
                    canPublish: false,
                    place: result?.place ?? null,
                };
            } catch (e) {
                this.saveError = e.message;
            } finally {
                this.publishing = false;
            }
        },

        async withdraw() {
            if (!this.challenge?.id || this.publishing) {
                return;
            }
            this.publishing = true;
            this.saveError = '';
            try {
                await playFetch(`/api/training/challenges/${this.challenge.id}/publication`, {
                    method: 'DELETE',
                    token: config.apiToken,
                });
                this.publishInfo = {
                    publishedScore: null,
                    canPublish: true,
                    place: null,
                };
            } catch (e) {
                this.saveError = e.message;
            } finally {
                this.publishing = false;
            }
        },

        togglePause() {
            if (!this.playing || !isTimedSession(this.session)) {
                return;
            }
            if (this.paused) {
                this.resumeTimer();
                return;
            }
            this.pauseTimer();
        },

        pauseTimer() {
            const left = remainingMs(this.session, Date.now());
            this.session = {
                ...this.session,
                endsAt: null,
                remainingMs: left,
            };
            this.paused = true;
            this.stopTimer();
            this.now = Date.now();
        },

        resumeTimer() {
            const left = Number.isFinite(this.session?.remainingMs)
                ? this.session.remainingMs
                : remainingMs(this.session, Date.now());
            this.session = {
                ...this.session,
                remainingMs: left,
                endsAt: Date.now() + left,
            };
            this.paused = false;
            this.now = Date.now();
            this.startTimer();
        },

        abort() {
            const prompt = this.isChallenge
                ? 'Przerwać wyzwanie? Ta próba przepadnie.'
                : 'Przerwać ćwiczenie? Ta sesja przepadnie.';
            if (!window.confirm(prompt)) {
                return;
            }
            this.stopTimer();
            this.paused = false;
            this.session = null;
            this.hang = null;
            this.phase = 'setup';
            this.record = null;
            window.location.href = this.isChallenge ? this.backUrl : this.homeUrl;
        },

        retry() {
            this.paused = false;
            if (this.isChallenge) {
                this.startChallenge();
                return;
            }
            this.phase = 'setup';
            this.session = null;
            this.record = null;
        },

        undo() {
            if (!this.canAct) {
                return;
            }
            this.apply(undoSession(this.session));
        },

        hit(value, bullRing = 'outer') {
            if (!this.canAct) {
                return;
            }
            this.apply(recordHit(this.session, value, bullRing));
        },

        nineDart(ring, number = null) {
            if (!this.canAct) {
                return;
            }
            this.apply(recordNine(this.session, number == null ? { ring } : { ring, number }));
        },

        pressureDart(ring, number = null) {
            if (!this.canAct) {
                return;
            }
            this.apply(recordPressure(this.session, number == null ? { ring } : { ring, number }));
        },

        bullDart(ring) {
            if (!this.canAct) {
                return;
            }
            this.apply(recordBull(this.session, ring));
        },

        shanghaiDart(ring) {
            if (!this.canAct) {
                return;
            }
            this.apply(recordShanghai(this.session, ring));
        },

        padThrow(baseValue) {
            if (!this.canAct || this.view?.input !== 'dartpad') {
                return;
            }
            const dart = padDart(baseValue, this.modifier);
            if (!dart) {
                return;
            }
            this.apply(recordPadDart(this.session, dart));
        },

        padBull(ring) {
            if (!this.canAct || this.view?.input !== 'dartpad') {
                return;
            }
            const dart = padDart(25, ring === 'inner' ? 'double' : 'single');
            if (!dart) {
                return;
            }
            this.apply(recordPadDart(this.session, dart));
        },

        appendSum(digit) {
            if (!this.canAct) {
                return;
            }
            const next = `${this.sumInput}${digit}`;
            if (Number(next) > 180) {
                return;
            }
            this.sumInput = next;
        },

        clearSum() {
            this.sumInput = '';
        },

        backspaceSum() {
            this.sumInput = this.sumInput.slice(0, -1);
        },

        submitSum() {
            if (!this.canAct || this.view?.input !== 'sumpad') {
                return;
            }
            const points = Number(this.sumInput);
            if (!Number.isInteger(points) || points < 0 || points > 180) {
                return;
            }
            this.apply(recordSum(this.session, points));
        },

        summaryLines() {
            if (this.isChallenge) {
                const rows = [{ label: 'Wynik', value: this.hang?.summary?.score ?? '—' }];
                for (const row of this.hang?.summary?.results || []) {
                    rows.push({
                        label: row.name,
                        value: row.scored ? (row.score ?? '—') : 'Rozgrzewka',
                    });
                }
                return rows;
            }
            return summaryLines(this.record);
        },

        summaryAims() {
            if (this.isChallenge) {
                return (this.hang?.summary?.stats?.aims || []).map((row) => ({
                    aim: row.aim,
                    text: `${row.hits}/${row.attempts}`,
                }));
            }
            return summaryAims(this.record);
        },
    }));
}

function presentExerciseCatalog(kind, items) {
    if (kind !== 'exercises') {
        return items;
    }
    return groupBobsCatalog(groupClockCatalog(items)).map((item) => {
        if (item?.exerciseKey === 'nine_darts') {
            return { ...item, name: '9/18 lotek' };
        }
        if (item?.exerciseKey === 'scoring_under_pressure') {
            return { ...item, name: 'Scoring z presją' };
        }
        return item;
    });
}

function cryptoSessionId() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}
