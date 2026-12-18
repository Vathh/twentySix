{{-- Wspólny pad scoringu + modal checkout; wymaga Alpine z padMixin. --}}
<div class="play-pad">
    <x-scoring-keypad />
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
