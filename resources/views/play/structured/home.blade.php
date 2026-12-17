@extends('layouts.app')

@section('title', 'Trening')

@section('content')
<div
    class="max-w-xl mx-auto"
    x-data="structuredTrainingHome(@js(['apiToken' => $apiToken]))"
    x-init="init()"
>
    <a href="{{ route('play.hub') }}" class="link-back mb-4 inline-block">← Graj</a>
    <h1 class="text-2xl font-bold mb-1" style="font-family: 'Space Grotesk', sans-serif;">Trening</h1>
    <p class="text-text-muted text-sm mb-6">Plany, ćwiczenia, wyzwania i wolna gra</p>

    <a href="{{ route('play.training.setup') }}" class="play-tile play-tile--primary mb-6">
        <span class="play-tile-title">Wolna gra</span>
        <span class="play-tile-hint">Lokalny mecz FFA w przeglądarce</span>
    </a>

    <p class="text-xs font-semibold uppercase tracking-wider text-text-muted mb-2">Katalog</p>
    <div class="grid grid-cols-2 gap-3">
        <a href="{{ route('play.training.catalog', 'exercises') }}" class="play-tile">
            <span class="play-tile-title">Ćwiczenia</span>
        </a>
        <a href="{{ route('play.training.catalog', 'plans') }}" class="play-tile">
            <span class="play-tile-title">Plany</span>
        </a>
        <a href="{{ route('play.training.catalog', 'challenges') }}" class="play-tile">
            <span class="play-tile-title">Wyzwania</span>
        </a>
        <a href="{{ route('play.training.catalog', 'events') }}" class="play-tile">
            <span class="play-tile-title">Eventy</span>
        </a>
    </div>
</div>
@endsection
