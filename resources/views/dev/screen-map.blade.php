@extends('layouts.app')

@section('title', 'Dev · Mapa ekranów')

@section('content')
    <div class="mx-auto max-w-5xl px-4 py-6 sm:py-8">
        <div class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">Dev · local only</p>
                <h1 class="mt-1 text-2xl font-bold text-accent sm:text-3xl">Mapa ekranów</h1>
                <p class="mt-2 max-w-2xl text-sm text-text-secondary">
                    Podgląd widoków z <code class="text-accent">docs/screen-map.json</code>.
                    Klikalne linki = jump bez wymaganych parametrów. Reszta — ścieżka / jak wejść.
                </p>
            </div>
            <p class="text-xs text-text-muted">
                v{{ $map['version'] ?? '?' }} · {{ $map['updated'] ?? '—' }}
                · {{ count($map['surfaces'] ?? []) }} powierzchni
            </p>
        </div>

        <div class="mb-6 flex flex-wrap gap-2" role="tablist" aria-label="Platforma">
            @foreach (['all' => 'Wszystkie', 'web' => 'Web', 'mobile' => 'Mobile'] as $key => $label)
                <a href="{{ route('dev.screen-map', ['platform' => $key === 'all' ? null : $key]) }}"
                   class="rounded-lg border px-3 py-1.5 text-sm font-semibold transition
                          {{ $platformFilter === $key
                              ? 'border-accent bg-accent/15 text-accent'
                              : 'border-border text-text-secondary hover:border-accent/40 hover:text-accent' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>

        @foreach ($grouped as $platform => $groups)
            <section class="mb-10">
                <h2 class="mb-4 text-lg font-bold uppercase tracking-wide text-text-muted">
                    {{ $platform }}
                </h2>

                @foreach ($groups as $groupName => $surfaces)
                    <div class="mb-6 overflow-hidden rounded-xl border border-border bg-bg-elevated">
                        <div class="border-b border-border px-4 py-2.5">
                            <h3 class="text-sm font-bold text-accent">{{ $groupName }}</h3>
                        </div>
                        <ul class="divide-y divide-border">
                            @foreach ($surfaces as $surface)
                                <li class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-text">{{ $surface['title'] }}</span>
                                            <code class="text-[11px] text-text-muted">{{ $surface['id'] }}</code>
                                            @if (!empty($surface['params_required']))
                                                <span class="rounded bg-danger-muted px-1.5 py-0.5 text-[10px] font-semibold uppercase text-danger-text">params</span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 text-xs text-text-muted">
                                            @if (!empty($surface['route']))
                                                <span class="text-text-secondary">{{ $surface['route'] }}</span>
                                                @if (!empty($surface['route_name']))
                                                    <span aria-hidden="true"> · </span>
                                                    <span>{{ $surface['route_name'] }}</span>
                                                @endif
                                            @elseif (!empty($surface['screen']))
                                                <span class="text-text-secondary">{{ $surface['screen'] }}</span>
                                                @if (!empty($surface['tab']))
                                                    <span aria-hidden="true"> · </span>
                                                    <span>tab {{ $surface['tab'] }}</span>
                                                @endif
                                            @endif
                                        </p>
                                        <p class="mt-1 text-sm text-text-secondary">{{ $surface['entry'] ?? '' }}</p>
                                        @if (!empty($surface['note']))
                                            <p class="mt-1 text-xs text-text-muted">{{ $surface['note'] }}</p>
                                        @endif
                                    </div>
                                    <div class="shrink-0 pt-1 sm:pt-0">
                                        @if (!empty($surface['href']))
                                            <a href="{{ $surface['href'] }}"
                                               class="inline-flex items-center rounded-lg border border-accent/40 px-2.5 py-1 text-xs font-semibold text-accent transition hover:bg-accent/10">
                                                Otwórz
                                            </a>
                                        @elseif (($surface['jumpable'] ?? false) === false)
                                            <span class="text-xs text-text-muted">bez jump</span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </section>
        @endforeach

        @if (empty($grouped))
            <p class="text-text-secondary">Brak wpisów dla wybranego filtra.</p>
        @endif
    </div>
@endsection
