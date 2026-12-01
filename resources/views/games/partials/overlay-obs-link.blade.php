@php
    $overlayUrl = route('games.overlay', ['type' => $kind, 'id' => $gameId]);
    $summaryAvailable = in_array($kind, ['group', 'playoff'], true);
    $summaryUrl = $summaryAvailable
        ? route('games.overlay-summary', ['type' => $kind, 'id' => $gameId])
        : null;
    $canOpenOverlayControls = ($canCorrectResult ?? false)
        && in_array($kind, ['group', 'playoff'], true);
@endphp
<div
    class="flex flex-wrap items-center gap-2"
    x-data="{ overlayCopied: false, summaryCopied: false }"
>
    <button
        type="button"
        class="px-3 py-1 rounded text-xs font-semibold border border-accent text-accent hover:bg-accent/10 transition"
        x-on:click="
            navigator.clipboard.writeText(@js($overlayUrl)).then(() => {
                overlayCopied = true;
                setTimeout(() => overlayCopied = false, 2000);
            })
        "
    >
        <span x-text="overlayCopied ? 'Skopiowano' : 'Kopiuj link overlay'">Kopiuj link overlay</span>
    </button>
    <a href="{{ $overlayUrl }}"
       class="px-3 py-1 rounded text-xs font-semibold border border-border text-text-muted hover:text-accent hover:border-accent/40 transition"
       target="_blank"
       rel="noopener noreferrer">
        Podgląd overlay
    </a>
    @if($summaryUrl)
        <button
            type="button"
            class="px-3 py-1 rounded text-xs font-semibold border border-accent text-accent hover:bg-accent/10 transition"
            x-on:click="
                navigator.clipboard.writeText(@js($summaryUrl)).then(() => {
                    summaryCopied = true;
                    setTimeout(() => summaryCopied = false, 2000);
                })
            "
        >
            <span x-text="summaryCopied ? 'Skopiowano' : 'Kopiuj link podsumowania'">Kopiuj link podsumowania</span>
        </button>
        <a href="{{ $summaryUrl }}"
           class="px-3 py-1 rounded text-xs font-semibold border border-border text-text-muted hover:text-accent hover:border-accent/40 transition"
           target="_blank"
           rel="noopener noreferrer">
            Podgląd podsumowania
        </a>
    @endif
    @if($canOpenOverlayControls)
        <a href="{{ route('games.overlay-controls', ['type' => $kind, 'id' => $gameId]) }}"
           class="px-3 py-1 rounded text-xs font-semibold border border-border text-text-muted hover:text-accent hover:border-accent/40 transition">
            Sterownia overlay
        </a>
    @endif
    <p class="w-full text-text-muted text-xs leading-snug">
        Baner i podsumowanie: OBS → źródło przeglądarki, 1920×1080, przezroczyste tło.
        Na drugi monitor dodaj <span class="score-num">?bg=solid</span>.
        Podsumowanie aktualizuje się na żywo w trakcie meczu.
    </p>
</div>
