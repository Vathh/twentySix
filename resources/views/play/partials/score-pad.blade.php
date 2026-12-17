{{-- Wspólny pad + modal checkout; wymaga Alpine z padMixin (input, submit, checkout*). --}}
<div class="play-pad mt-4">
    <div class="flex gap-2 mb-3">
        <input
            type="text"
            inputmode="numeric"
            class="input-field flex-1 text-center text-2xl font-bold tabular-nums"
            x-model="input"
            @keydown.enter.prevent="submit()"
            placeholder="0"
            :disabled="busy || (typeof canInput !== 'undefined' && !canInput)"
        >
        <button type="button" class="btn btn-primary !px-5" @click="submit()" :disabled="busy || (typeof canInput !== 'undefined' && !canInput)">OK</button>
    </div>
    <div class="grid grid-cols-3 gap-2">
        <template x-for="d in ['1','2','3','4','5','6','7','8','9']" :key="d">
            <button type="button" class="play-pad-key" @click="appendDigit(d)" x-text="d"></button>
        </template>
        <button type="button" class="play-pad-key" @click="clearInput()">C</button>
        <button type="button" class="play-pad-key" @click="appendDigit('0')">0</button>
        <button type="button" class="play-pad-key" @click="backspace()">⌫</button>
    </div>
    <div class="flex gap-2 mt-3">
        <button type="button" class="btn btn-secondary flex-1 !py-2" @click="undo()" :disabled="busy">Cofnij</button>
    </div>
</div>

<div
    x-show="checkoutOpen"
    x-cloak
    class="play-modal-backdrop"
    @keydown.escape.window="cancelCheckout()"
>
    <div class="play-modal">
        <p class="font-semibold text-lg mb-2">Checkout?</p>
        <p class="text-text-muted text-sm mb-4">Czy kończysz leg wynikiem <span class="text-text font-semibold" x-text="pendingCheckoutScore"></span>?</p>
        <div class="flex gap-2">
            <button type="button" class="btn btn-secondary flex-1" @click="cancelCheckout()">Nie</button>
            <button type="button" class="btn btn-primary flex-1" @click="confirmCheckout()">Tak</button>
        </div>
    </div>
</div>

<div
    x-show="checkoutDartsOpen"
    x-cloak
    class="play-modal-backdrop"
>
    <div class="play-modal">
        <p class="font-semibold text-lg mb-2">Na której lotce?</p>
        <div class="grid grid-cols-3 gap-2">
            <button type="button" class="btn btn-primary" @click="finishCheckout(1)">1</button>
            <button type="button" class="btn btn-primary" @click="finishCheckout(2)">2</button>
            <button type="button" class="btn btn-primary" @click="finishCheckout(3)">3</button>
        </div>
    </div>
</div>
