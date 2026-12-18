{{-- Ta sama klawiatura co sędziowanie meczu turniejowego. --}}
<div class="flex gap-3 mb-4 items-stretch">
    <div class="play-pad-display flex-1 min-w-0 rounded-xl border px-4 py-5 text-center flex flex-col justify-center">
        <div class="text-xs text-text-muted mb-1">Wynik wizyty</div>
        <div class="text-5xl font-bold tabular-nums text-text tracking-wider min-h-[3.5rem]" x-text="input === '' ? '—' : input"></div>
    </div>
    <div class="flex-1 min-w-0 flex flex-col gap-2">
        <button
            type="button"
            class="btn btn-primary flex-1 !py-2"
            x-show="showsX01Pad()"
            @click="submitCheck()"
            :disabled="!canCheck()"
        >Check</button>
        <button
            type="button"
            class="btn btn-secondary flex-1 !py-2"
            x-show="showsX01Pad()"
            @click="submitRemaining()"
            :disabled="!canRemaining()"
        >Zostało</button>
        <button
            type="button"
            class="btn btn-secondary flex-1 !py-2"
            @click="undo()"
            :disabled="padLocked()"
        >Undo</button>
    </div>
</div>
<p
    class="text-center text-xs text-text-muted -mt-2 mb-4"
>Ctrl+Z cofa ostatnią wizytę.</p>

<div class="referee-numpad mb-4">
    <template x-for="row in [['1','2','3'],['4','5','6'],['7','8','9'],['C','0','OK']]" :key="row.join('-')">
        <div class="grid grid-cols-3 gap-2 mb-2">
            <template x-for="key in row" :key="key">
                <button
                    type="button"
                    class="referee-numpad-key"
                    :class="{
                        'referee-numpad-key-accent': key === 'OK',
                        'referee-numpad-key-muted': key === 'C',
                    }"
                    :disabled="padLocked()"
                    @click="
                        if (key === 'C') clearInput();
                        else if (key === 'OK') submitVisit();
                        else pressDigit(key);
                    "
                    x-text="key"
                ></button>
            </template>
        </div>
    </template>
</div>

<button
    type="button"
    class="btn btn-secondary w-full !py-3"
    @click="backspace()"
    :disabled="padLocked() || input === ''"
>
    ⌫
</button>
