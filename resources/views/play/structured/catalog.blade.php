@extends('layouts.app')

@section('title', 'Trening — katalog')

@php
    $catalogTitles = [
        'exercises' => 'Ćwiczenia',
        'plans' => 'Plany',
        'challenges' => 'Wyzwania',
        'events' => 'Eventy',
    ];
    $catalogLeads = [
        'exercises' => 'Biblioteka z wariantami · czas, lotki i cel ćwiczenia',
        'plans' => 'Gotowe sesje od rozgrzewki do zamknięcia',
        'challenges' => 'Wynik, ranking i publikacja próby',
        'events' => 'Okna czasowe, próby i odznaczenia',
    ];
    $catalogTitle = $catalogTitles[$kind] ?? 'Katalog';
    $catalogLead = $catalogLeads[$kind] ?? null;
@endphp

@section('content')
<div
    class="play-stage play-stage--wide"
    x-data="structuredTrainingCatalog(@js([
        'apiToken' => $apiToken,
        'kind' => $kind,
        'exerciseBaseUrl' => url('/graj/trening/cwiczenie'),
        'challengeBaseUrl' => url('/graj/trening/wyzwanie'),
    ]))"
    x-init="init()"
>
    @include('play.partials.masthead', [
        'image' => asset('images/play/ph-catalog.jpg'),
        'kicker' => 'Katalog',
        'title' => $catalogTitle,
        'lead' => $catalogLead,
    ])

    <div class="play-stage-body">
        <a href="{{ route('play.training.home') }}" class="link-back mb-4 inline-block">← Trening</a>

        <div class="play-lib-toolbar">
            <label class="play-lib-search">
                <span class="sr-only">Szukaj w katalogu</span>
                <input
                    type="search"
                    class="input-field"
                    placeholder="Szukaj po nazwie albo celu"
                    x-model="query"
                    autocomplete="off"
                >
            </label>
            <p class="play-lib-count" x-show="!busy && items.length" x-text="countLabel" x-cloak></p>
        </div>

        <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
        <p class="text-text-muted text-sm" x-show="busy">Ładowanie…</p>
        <p class="text-text-muted text-sm" x-show="!busy && !items.length">Brak pozycji w katalogu.</p>
        <p class="text-text-muted text-sm" x-show="!busy && items.length && !visibleItems.length" x-cloak>
            Nic nie pasuje do wyszukiwania.
        </p>

        <ul class="play-lib-list">
            <template x-for="item in visibleItems" :key="item.id">
                <li>
                    <button type="button" class="play-lib-card" @click="openItem(item)">
                        <span class="play-lib-mark" x-text="itemMark(item)"></span>
                        <span class="play-lib-copy">
                            <span class="play-lib-title" x-text="item.name || item.title"></span>
                            <span class="play-lib-meta" x-show="itemMeta(item)" x-text="itemMeta(item)"></span>
                            <span class="play-lib-hint" x-show="itemHint(item)" x-text="itemHint(item)"></span>
                        </span>
                        <span class="play-lib-go" aria-hidden="true">→</span>
                    </button>
                </li>
            </template>
        </ul>
    </div>
</div>
@endsection
