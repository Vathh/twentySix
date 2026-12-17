@extends('layouts.app')

@section('title', ($mode ?? 'exercise') === 'challenge' ? 'Wyzwanie' : 'Ćwiczenie')

@section('content')
<div
    class="max-w-xl mx-auto"
    x-data="structuredTrainingExercise(@js([
        'apiToken' => $apiToken,
        'exerciseId' => $exerciseId,
        'mode' => $mode ?? 'exercise',
        'homeUrl' => route('play.training.home'),
        'backUrl' => $backUrl ?? route('play.training.home'),
    ]))"
    x-init="init()"
>
    <a href="{{ $backUrl ?? route('play.training.home') }}" class="link-back mb-4 inline-block">{{ $backLabel ?? '← Trening' }}</a>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
    <p class="text-text-muted" x-show="busy && !exercise && !challenge">Ładowanie…</p>

    <template x-if="isChallenge && challenge && phase === 'setup'">
        <div>
            <h1 class="text-2xl font-bold mb-2" style="font-family: 'Space Grotesk', sans-serif;" x-text="challenge.name"></h1>
            <p class="text-text-muted text-sm mb-4" x-show="challenge.description" x-text="challenge.description"></p>
            <ol class="space-y-2 mb-5">
                <template x-for="(item, i) in challengeSlots" :key="'slot-' + i">
                    <li class="flex justify-between rounded-lg border border-border px-3 py-2 text-sm">
                        <span x-text="(i + 1) + '. ' + (item.name || item.exerciseKey)"></span>
                        <span class="text-text-muted" x-text="item.scored === false ? 'Rozgrzewka' : 'Punktowane'"></span>
                    </li>
                </template>
            </ol>
            <div class="mb-5" x-show="showChallengeInputMode" x-cloak>
                <p class="text-sm mb-2">Sposób wpisywania</p>
                <div class="flex gap-2">
                    <button type="button" class="btn flex-1 !py-2" :class="inputMode === 'sum' ? 'btn-primary' : 'btn-secondary'" @click="setInputMode('sum')">Suma trzech rzutów</button>
                    <button type="button" class="btn flex-1 !py-2" :class="inputMode === 'per_dart' ? 'btn-primary' : 'btn-secondary'" @click="setInputMode('per_dart')">Każdy rzut osobno</button>
                </div>
            </div>
            <button type="button" class="btn btn-primary w-full" @click="start()" :disabled="busy || !!error">Rozpocznij</button>
        </div>
    </template>

    <template x-if="!isChallenge && exercise && phase === 'setup'">
        <div>
            <h1 class="text-2xl font-bold mb-2" style="font-family: 'Space Grotesk', sans-serif;" x-text="exercise.name || exercise.title"></h1>
            <p class="text-text-muted text-sm mb-4" x-show="exercise.description" x-text="exercise.description"></p>

            <template x-if="instructions">
                <div class="play-train-guide mb-5">
                    <p class="font-semibold mb-2" x-text="instructions.goal"></p>
                    <p class="text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">Jak grać</p>
                    <ul class="text-sm text-text-muted mb-3 list-disc pl-5 space-y-1">
                        <template x-for="(line, i) in instructions.how || []" :key="'how-' + i">
                            <li x-text="line"></li>
                        </template>
                    </ul>
                    <p class="text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">Punktacja</p>
                    <ul class="text-sm text-text-muted mb-3 list-disc pl-5 space-y-1">
                        <template x-for="(line, i) in instructions.scoring || []" :key="'sc-' + i">
                            <li x-text="line"></li>
                        </template>
                    </ul>
                    <p class="text-sm text-text-muted" x-show="instructions.limit" x-text="instructions.limit"></p>
                </div>
            </template>

            <div class="mb-4" x-show="showNineVariant" x-cloak>
                <p class="text-sm mb-2">Wariant</p>
                <div class="flex gap-2">
                    <button type="button" class="btn flex-1 !py-2" :class="nineVariant === '9' ? 'btn-primary' : 'btn-secondary'" @click="nineVariant = '9'">9 lotek</button>
                    <button type="button" class="btn flex-1 !py-2" :class="nineVariant === '18' ? 'btn-primary' : 'btn-secondary'" @click="nineVariant = '18'">18 lotek</button>
                </div>
            </div>

            <div class="mb-4" x-show="showPressureVariant" x-cloak>
                <p class="text-sm mb-2">Wariant</p>
                <div class="grid grid-cols-2 gap-2">
                    <template x-for="variant in pressureVariants" :key="variant">
                        <button type="button" class="btn !py-2" :class="pressureVariant === variant ? 'btn-primary' : 'btn-secondary'" @click="pressureVariant = variant" x-text="variant"></button>
                    </template>
                </div>
            </div>

            <div class="mb-5" x-show="showInputMode" x-cloak>
                <p class="text-sm mb-2">Sposób wpisywania</p>
                <div class="flex gap-2">
                    <button type="button" class="btn flex-1 !py-2" :class="inputMode === 'sum' ? 'btn-primary' : 'btn-secondary'" @click="setInputMode('sum')">Suma trzech rzutów</button>
                    <button type="button" class="btn flex-1 !py-2" :class="inputMode === 'per_dart' ? 'btn-primary' : 'btn-secondary'" @click="setInputMode('per_dart')">Każdy rzut osobno</button>
                </div>
            </div>

            <button type="button" class="btn btn-primary w-full" @click="start()" :disabled="busy || !!error">Rozpocznij</button>
        </div>
    </template>

    <template x-if="playing && view">
        <div>
            <div class="flex items-start justify-between gap-3 mb-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-accent mb-1" x-show="isChallenge" x-text="challengeProgress"></p>
                    <h1 class="text-2xl font-bold" style="font-family: 'Space Grotesk', sans-serif;" x-text="session.name"></h1>
                    <p class="text-sm text-text-muted" x-show="view.variantLabel" x-text="view.variantLabel"></p>
                </div>
                <button type="button" class="btn btn-secondary !py-2 text-sm" @click="abort()">Przerwij</button>
            </div>

            <div class="play-train-clock mb-4" x-show="view.timed" x-cloak>
                <p class="text-xs uppercase tracking-wider text-text-muted text-center mb-1">Zostało</p>
                <p class="text-3xl font-bold tabular-nums text-center" :class="view.urgent && 'text-danger'" x-text="view.remainingLabel"></p>
                <div class="play-train-bar mt-2">
                    <div class="play-train-bar-fill" :style="'width:' + Math.round(view.progress * 100) + '%'"></div>
                </div>
            </div>

            <p class="text-center text-sm text-text-muted mb-1" x-show="view.liveLabel" x-text="view.liveLabel"></p>
            <p class="text-center text-4xl font-bold tabular-nums mb-3" x-show="view.liveValue !== null" x-text="view.liveValue"></p>
            <p class="text-center text-4xl font-bold tabular-nums mb-2" x-show="view.remainingScore !== null" x-text="view.remainingScore"></p>
            <p class="text-center text-sm text-text-muted mb-3 min-h-[1.25rem]" x-show="view.openLabels" x-text="view.openLabels"></p>

            <div class="play-train-reel mb-3" x-show="view.reel.length">
                <template x-for="(slot, i) in view.reel" :key="i">
                    <span class="play-train-reel-item" :class="slot.active && 'is-active'" x-text="slot.label"></span>
                </template>
            </div>

            <p class="text-center text-base mb-2">
                <template x-for="(part, i) in view.instructionParts" :key="i">
                    <span :class="part.strong && 'font-bold'" x-text="part.text"></span>
                </template>
            </p>
            <p class="text-center text-sm text-text-muted mb-4" x-show="view.dartLabel" x-text="view.dartLabel"></p>

            <template x-if="view.input === 'hitmiss'">
            <div class="grid grid-cols-2 gap-2 mb-3">
                <button type="button" class="play-train-miss" @click="hit(false)">Pudło</button>
                <button type="button" class="play-train-hit" @click="hit(true)">Trafiona</button>
            </div>
            </template>

            <template x-if="view.input === 'clockbull'">
            <div class="grid grid-cols-3 gap-2 mb-3">
                <button type="button" class="play-train-hit" @click="hit(true, 'inner')">Czerwony środek</button>
                <button type="button" class="play-train-hit" @click="hit(true, 'outer')">Zielony środek</button>
                <button type="button" class="play-train-miss" @click="hit(false)">Pudło</button>
            </div>
            </template>

            <template x-if="view.input === 'bull3'">
            <div class="grid grid-cols-3 gap-2 mb-3">
                <button type="button" class="play-train-hit" @click="bullDart('inner')">Czerwony środek</button>
                <button type="button" class="play-train-hit" @click="bullDart('outer')">Zielony środek</button>
                <button type="button" class="play-train-miss" @click="bullDart('miss')">Pudło</button>
            </div>
            </template>

            <template x-if="view.input === 'nine'">
            <div>
                <div class="grid grid-cols-3 gap-2 mb-2" x-show="view.nineStage === 0">
                    <button type="button" class="play-train-hit" @click="nineDart('inner')">Czerwony środek</button>
                    <button type="button" class="play-train-hit" @click="nineDart('outer')">Zielony środek</button>
                    <button type="button" class="play-train-miss" @click="nineDart('miss')">Pudło</button>
                </div>
                <div x-show="view.nineStage === 1 || view.nineStage === 2">
                    <div class="grid grid-cols-3 gap-2 mb-2">
                        <button type="button" class="play-train-hit" @click="nineDart('triple', view.nineAim)">Triple</button>
                        <button type="button" class="play-train-hit" @click="nineDart('double', view.nineAim)">Double</button>
                        <button type="button" class="play-train-hit" @click="nineDart('single', view.nineAim)">Single</button>
                    </div>
                    <button type="button" class="play-train-miss w-full mb-2" @click="nineDart('miss')">Pudło</button>
                </div>
                <div x-show="view.nineStage === 3">
                    <template x-for="n in [20, 19, 18]" :key="n">
                        <div class="play-train-rot mb-2" :class="view.nineAim === n && 'is-active'">
                            <span class="play-train-rot-n" x-text="n"></span>
                            <button type="button" class="play-train-hit" @click="nineDart('triple', n)">T</button>
                            <button type="button" class="play-train-hit" @click="nineDart('double', n)">D</button>
                            <button type="button" class="play-train-hit" @click="nineDart('single', n)">S</button>
                        </div>
                    </template>
                    <button type="button" class="play-train-miss w-full mb-2" @click="nineDart('miss')">Pudło</button>
                </div>
            </div>
            </template>

            <template x-if="view.input === 'pressure'">
            <div>
                <div x-show="!view.pressureRotation">
                    <div class="grid grid-cols-3 gap-2 mb-2">
                        <button type="button" class="play-train-hit" @click="pressureDart('triple')">Triple</button>
                        <button type="button" class="play-train-hit" @click="pressureDart('double')">Double</button>
                        <button type="button" class="play-train-hit" @click="pressureDart('single')">Single</button>
                    </div>
                    <button type="button" class="play-train-miss w-full mb-2" @click="pressureDart('miss')">Pudło</button>
                </div>
                <div x-show="view.pressureRotation">
                    <template x-for="n in [20, 19, 18]" :key="'p-' + n">
                        <div class="play-train-rot mb-2" :class="view.pressureAim === n && 'is-active'">
                            <span class="play-train-rot-n" x-text="n"></span>
                            <button type="button" class="play-train-hit" @click="pressureDart('triple', n)">T</button>
                            <button type="button" class="play-train-hit" @click="pressureDart('double', n)">D</button>
                            <button type="button" class="play-train-hit" @click="pressureDart('single', n)">S</button>
                        </div>
                    </template>
                    <button type="button" class="play-train-miss w-full mb-2" @click="pressureDart('miss')">Pudło</button>
                </div>
            </div>
            </template>

            <template x-if="view.input === 'shanghai'">
            <div>
                <div x-show="view.shanghaiType === 'shanghai'">
                    <div class="grid grid-cols-3 gap-2 mb-2">
                        <button type="button" class="play-train-hit" @click="shanghaiDart('triple')">Triple</button>
                        <button type="button" class="play-train-hit" @click="shanghaiDart('double')">Double</button>
                        <button type="button" class="play-train-hit" @click="shanghaiDart('single')">Single</button>
                    </div>
                    <button type="button" class="play-train-miss w-full mb-2" @click="shanghaiDart('miss')">Pudło</button>
                </div>
                <div class="grid grid-cols-2 gap-2 mb-3" x-show="view.shanghaiType === 'doubles'">
                    <button type="button" class="play-train-miss" @click="shanghaiDart('miss')">Pudło</button>
                    <button type="button" class="play-train-hit" @click="shanghaiDart(view.shanghaiBull ? 'inner' : 'double')">Trafiona</button>
                </div>
            </div>
            </template>

            <template x-if="view.input === 'dartpad'">
            <div class="mb-3">
                <div class="grid grid-cols-3 gap-2 mb-2">
                    <button type="button" class="play-pad-key" :class="modifier === 'single' && 'play-train-mod-on'" @click="modifier = 'single'">Single</button>
                    <button type="button" class="play-pad-key" :class="modifier === 'double' && 'play-train-mod-on'" @click="modifier = 'double'">Double</button>
                    <button type="button" class="play-pad-key" :class="modifier === 'triple' && 'play-train-mod-on'" @click="modifier = 'triple'">Triple</button>
                </div>
                <div class="grid grid-cols-5 gap-2 mb-2">
                    <template x-for="n in [1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20]" :key="n">
                        <button type="button" class="play-pad-key" @click="padThrow(n)" x-text="n"></button>
                    </template>
                </div>
                <div class="grid grid-cols-2 gap-2 mb-2">
                    <button type="button" class="play-pad-key" @click="padBull('outer')">Zielony środek</button>
                    <button type="button" class="play-pad-key" @click="padBull('inner')">Czerwony środek</button>
                </div>
                <button type="button" class="play-train-miss w-full" @click="padThrow(0)">Pudło</button>
            </div>
            </template>

            <template x-if="view.input === 'sumpad'">
            <div class="play-pad mb-3">
                <div class="flex gap-2 mb-3">
                    <input type="text" inputmode="numeric" class="input-field flex-1 text-center text-2xl font-bold tabular-nums" x-model="sumInput" @keydown.enter.prevent="submitSum()" placeholder="0">
                    <button type="button" class="btn btn-primary !px-5" @click="submitSum()">OK</button>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <template x-for="d in ['1','2','3','4','5','6','7','8','9']" :key="'s-' + d">
                        <button type="button" class="play-pad-key" @click="appendSum(d)" x-text="d"></button>
                    </template>
                    <button type="button" class="play-pad-key" @click="clearSum()">C</button>
                    <button type="button" class="play-pad-key" @click="appendSum('0')">0</button>
                    <button type="button" class="play-pad-key" @click="backspaceSum()">⌫</button>
                </div>
            </div>
            </template>

            <button type="button" class="btn btn-secondary w-full !py-2" x-show="view.input !== 'none'" @click="undo()" :disabled="!view.canUndo">Cofnij</button>
        </div>
    </template>

    <template x-if="phase === 'summary'">
        <div>
            <h1 class="text-2xl font-bold mb-1" style="font-family: 'Space Grotesk', sans-serif;" x-text="isChallenge ? (challenge?.name || hang?.summary?.name) : (session?.name || exercise?.name)"></h1>
            <p class="text-sm text-text-muted mb-4" x-show="!isChallenge && view?.variantLabel" x-text="view.variantLabel"></p>

            <div class="space-y-2 mb-4">
                <template x-for="line in summaryLines()" :key="line.label">
                    <div class="flex justify-between rounded-lg border border-border px-3 py-2">
                        <span class="text-text-muted" x-text="line.label"></span>
                        <span class="font-semibold tabular-nums" x-text="line.value"></span>
                    </div>
                </template>
            </div>

            <div class="mb-4" x-show="summaryAims().length">
                <p class="text-xs font-semibold uppercase tracking-wider text-text-muted mb-2">Skuteczność</p>
                <ul class="space-y-1">
                    <template x-for="row in summaryAims()" :key="row.aim">
                        <li class="flex justify-between text-sm">
                            <span x-text="row.aim"></span>
                            <span class="tabular-nums" x-text="row.text"></span>
                        </li>
                    </template>
                </ul>
            </div>

            <p class="text-success-bright text-sm mb-3" x-show="saved">Sesja zapisana</p>
            <p class="text-text-muted text-sm mb-3" x-show="publishInfo?.publishedScore != null && !publishInfo?.canPublish" x-text="'Opublikowany wynik: ' + publishInfo.publishedScore"></p>
            <p class="text-danger text-sm mb-3" x-show="saveError" x-text="saveError"></p>
            <button type="button" class="btn btn-secondary w-full mb-2" x-show="saveError && !isChallenge" @click="save()" :disabled="busy">Spróbuj zapisać ponownie</button>
            <button type="button" class="btn btn-secondary w-full mb-2" x-show="saveError && isChallenge" @click="saveChallenge()" :disabled="busy">Spróbuj zapisać ponownie</button>
            <button type="button" class="btn btn-primary w-full mb-2" x-show="isChallenge && publishInfo?.canPublish && savedSessionId" @click="publish()" :disabled="publishing">Opublikuj wynik</button>
            <button type="button" class="btn btn-secondary w-full mb-2" x-show="isChallenge && publishInfo?.publishedScore != null && !publishInfo?.canPublish" @click="withdraw()" :disabled="publishing">Wycofaj publikację</button>
            <button type="button" class="btn btn-secondary w-full mb-2" x-show="isChallenge" @click="retry()">Spróbuj ponownie</button>
            <a href="{{ $backUrl ?? route('play.training.home') }}" class="btn btn-primary w-full">Wróć</a>
        </div>
    </template>
</div>
@endsection
