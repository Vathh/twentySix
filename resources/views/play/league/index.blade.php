@extends('layouts.app')

@section('title', 'Mecze ligowe')

@section('content')
<div
    class="play-stage"
    x-data="leagueGamesList(@js([
        'apiToken' => $apiToken,
        'lobbyBaseUrl' => url('/graj/liga'),
    ]))"
    x-init="init()"
>
    @include('play.partials.masthead', [
        'image' => asset('images/play/ph-league.jpg'),
        'kicker' => 'Sezon',
        'title' => 'Mecze ligowe',
        'lead' => 'Twoje mecze w otwartym oknie kolejki',
    ])

    <div class="play-stage-body">
    <a href="{{ route('play.hub') }}" class="link-back mb-4 inline-block">← Graj</a>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
    <p class="play-panel text-text-muted text-sm" x-show="busy && !games.length">Ładowanie…</p>
    <p class="play-panel text-text-muted text-sm" x-show="!busy && !games.length">Brak meczów w otwartym oknie kolejki.</p>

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
</div>
@endsection
