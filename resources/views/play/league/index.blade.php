@extends('layouts.app')

@section('title', 'Mecze ligowe')

@section('content')
<div
    class="max-w-xl mx-auto"
    x-data="leagueGamesList(@js([
        'apiToken' => $apiToken,
        'lobbyBaseUrl' => url('/graj/liga'),
    ]))"
    x-init="init()"
>
    <a href="{{ route('play.hub') }}" class="link-back mb-4 inline-block">← Graj</a>
    <h1 class="text-2xl font-bold mb-4" style="font-family: 'Space Grotesk', sans-serif;">Mecze ligowe</h1>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
    <p class="text-text-muted text-sm" x-show="busy && !games.length">Ładowanie…</p>
    <p class="text-text-muted text-sm" x-show="!busy && !games.length">Brak meczów w otwartym oknie kolejki.</p>

    <ul class="space-y-2">
        <template x-for="g in games" :key="g.id">
            <li>
                <button
                    type="button"
                    class="play-tile w-full text-left"
                    @click="open(g)"
                >
                    <span class="play-tile-title" x-text="(g.player1?.name || 'Gracz') + ' vs ' + (g.player2?.name || 'Gracz')"></span>
                    <span class="play-tile-hint" x-text="(g.league?.name || '') + (g.status ? ' · ' + g.status : '')"></span>
                </button>
            </li>
        </template>
    </ul>
</div>
@endsection
