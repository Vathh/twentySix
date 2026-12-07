@extends('layouts.app')

@section('title', 'Sterownia overlay — '.$player1Name.' vs '.$player2Name)

@section('content')
    <div class="container mx-auto py-4 sm:py-5 max-w-2xl text-text px-4">
        <a href="{{ route('games.show', ['type' => $kind, 'id' => $gameId]) }}" class="link-back mb-4 inline-block">← Powrót do meczu</a>

        <h1 class="text-2xl font-semibold mb-1">Sterownia Overlay OBS</h1>
        <p class="text-text-muted text-sm mb-6">
            {{ $player1Name }} vs {{ $player2Name }}
        </p>

        <div class="mb-6 flex flex-wrap items-center gap-2">
            <a href="{{ $overlayUrl }}"
               class="px-3 py-1 rounded text-xs font-semibold border border-border text-text-muted hover:text-accent hover:border-accent/40 transition"
               target="_blank"
               rel="noopener noreferrer">
                Podgląd overlay
            </a>
            <p class="w-full text-text-muted text-xs leading-snug">
                Stat panel wyjeżdża nad scorebugiem (~10 s) albo po „Ukryj”.
                Po calloucie 180 panel Maxy pokazuje się automatycznie.
                Tabelka końcowa to osobne źródło OBS — link na stronie meczu.
            </p>
        </div>

        <div
            class="space-y-3"
            x-data="{
                status: '',
                busy: false,
                async send(url, body = null) {
                    if (this.busy) return;
                    this.busy = true;
                    this.status = 'Wysyłanie…';
                    try {
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: body ? JSON.stringify(body) : null,
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            this.status = data.message || 'Nie udało się wysłać.';
                            return;
                        }
                        this.status = body?.type
                            ? ('Wysłano: ' + (body.type || ''))
                            : 'Ukryto panel';
                    } catch (e) {
                        this.status = 'Błąd połączenia.';
                    } finally {
                        this.busy = false;
                    }
                }
            }"
        >
            <h2 class="text-sm font-semibold text-accent uppercase tracking-wide">Stat panel</h2>

            @foreach($panelTypes as $type => $label)
                <button
                    type="button"
                    class="w-full text-left px-4 py-3 rounded-lg border border-border bg-bg-deep hover:border-accent/50 hover:bg-accent/5 transition disabled:opacity-50"
                    x-bind:disabled="busy"
                    x-on:click="send(@js($showUrl), { type: @js($type) })"
                >
                    <span class="font-semibold text-sm">{{ $label }}</span>
                </button>
            @endforeach

            <button
                type="button"
                class="w-full px-4 py-3 rounded-lg border border-danger/40 text-danger hover:bg-danger/10 transition font-semibold text-sm disabled:opacity-50"
                x-bind:disabled="busy"
                x-on:click="send(@js($hideUrl))"
            >
                Ukryj
            </button>

            <p class="text-text-muted text-sm min-h-[1.25rem]" x-text="status"></p>
        </div>
    </div>
@endsection
