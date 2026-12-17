@extends('layouts.app')

@section('title', 'Trening — katalog')

@section('content')
<div
    class="max-w-xl mx-auto"
    x-data="structuredTrainingCatalog(@js([
        'apiToken' => $apiToken,
        'kind' => $kind,
        'exerciseBaseUrl' => url('/graj/trening/cwiczenie'),
        'challengeBaseUrl' => url('/graj/trening/wyzwanie'),
    ]))"
    x-init="init()"
>
    <a href="{{ route('play.training.home') }}" class="link-back mb-4 inline-block">← Trening</a>
    <h1 class="text-2xl font-bold mb-4" style="font-family: 'Space Grotesk', sans-serif;" x-text="title"></h1>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
    <p class="text-text-muted text-sm" x-show="busy">Ładowanie…</p>
    <p class="text-text-muted text-sm" x-show="!busy && !items.length">Brak pozycji w katalogu.</p>

    <ul class="space-y-2">
        <template x-for="item in items" :key="item.id">
            <li>
                <button type="button" class="play-tile w-full text-left" @click="openItem(item)">
                    <span class="play-tile-title" x-text="item.name || item.title"></span>
                    <span class="play-tile-hint" x-text="item.summary || item.description || ''"></span>
                </button>
            </li>
        </template>
    </ul>
</div>
@endsection
