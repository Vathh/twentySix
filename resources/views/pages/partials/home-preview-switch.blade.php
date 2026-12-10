{{-- Tymczasowy A/B: stack vs split. Usunąć po wyborze layoutu. --}}
@php
    $homeLayout = $homeLayout ?? 'stack';
@endphp
<div
    class="home-preview-switch"
    role="navigation"
    aria-label="Podgląd układu strony głównej"
    x-data="{
        layout: @js($homeLayout),
        pick(next) {
            this.layout = next;
            try { localStorage.setItem('home-layout', next); } catch (e) {}
            const url = new URL(window.location.href);
            url.searchParams.set('home', next);
            window.location.assign(url.toString());
        }
    }"
>
    <span class="home-preview-switch-label">Podgląd layoutu</span>
    <div class="home-preview-switch-btns">
        <button
            type="button"
            class="home-preview-switch-btn"
            :class="{ 'is-active': layout === 'stack' }"
            @click="pick('stack')"
        >Stack</button>
        <button
            type="button"
            class="home-preview-switch-btn"
            :class="{ 'is-active': layout === 'split' }"
            @click="pick('split')"
        >Split</button>
    </div>
</div>
