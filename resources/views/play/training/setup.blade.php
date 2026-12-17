@extends('layouts.app')

@section('title', 'Wolna gra — twentySix')

@section('content')
<div
    class="max-w-xl mx-auto"
    x-data="localTrainingSetup(@js([
        'player' => $player ? ['id' => $player->id, 'name' => $player->name] : null,
        'scoreUrl' => route('play.training.score'),
        'hubUrl' => route('play.hub'),
    ]))"
>
    <a href="{{ route('play.hub') }}" class="link-back mb-4 inline-block">← Graj</a>
    <h1 class="text-2xl font-bold mb-1" style="font-family: 'Space Grotesk', sans-serif;">Wolna gra</h1>
    <p class="text-text-muted text-sm mb-6">Lokalnie w przeglądarce · 1–8 graczy · bez zapisu online</p>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <section class="mb-6">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-text-muted mb-2">Gracze</h2>
        <ul class="space-y-2 mb-3">
            <template x-for="(p, i) in players" :key="i">
                <li class="flex items-center gap-2 rounded-lg border border-border bg-bg-elevated/40 px-3 py-2">
                    <span class="flex-1 font-medium truncate" x-text="p.name"></span>
                    <button type="button" class="text-text-muted hover:text-accent text-sm" @click="movePlayer(i, -1)">↑</button>
                    <button type="button" class="text-text-muted hover:text-accent text-sm" @click="movePlayer(i, 1)">↓</button>
                    <button type="button" class="text-danger text-sm" @click="removePlayer(i)">Usuń</button>
                </li>
            </template>
        </ul>
        <div class="flex gap-2">
            <input type="text" class="input-field flex-1" placeholder="Imię" x-model="newName" @keydown.enter.prevent="addPlayer()">
            <button type="button" class="btn btn-secondary !py-2" @click="addPlayer()">Dodaj</button>
        </div>
    </section>

    <section class="mb-6">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-text-muted mb-2">Format</h2>
        <label class="block text-sm mb-1">Typ gry</label>
        <select class="input-field mb-3" x-model="format.gameType" @change="setGameType(format.gameType)">
            <option value="x01">501 / X01</option>
            <option value="cricket">Cricket</option>
            <option value="bob27">Bob's 27</option>
            <option value="atc">Around the Clock</option>
            <option value="catch40">Catch 40</option>
            <option value="cricket56">Cricket 60</option>
        </select>

        <div x-show="showX01Options" x-cloak class="space-y-3">
            <div>
                <label class="block text-sm mb-1">Start</label>
                <select class="input-field" x-model.number="format.startingScore" @change="persist()">
                    <option value="101">101</option>
                    <option value="201">201</option>
                    <option value="301">301</option>
                    <option value="401">401</option>
                    <option value="501">501</option>
                    <option value="601">601</option>
                    <option value="701">701</option>
                    <option value="801">801</option>
                    <option value="901">901</option>
                    <option value="1001">1001</option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm mb-1">Legi do seta</label>
                    <input type="number" min="1" max="9" class="input-field" x-model.number="format.legsToWinSet" @change="persist()">
                </div>
                <div>
                    <label class="block text-sm mb-1">Sety do meczu</label>
                    <input type="number" min="1" max="9" class="input-field" x-model.number="format.setsToWinMatch" @change="persist()">
                </div>
            </div>
        </div>
    </section>

    <button type="button" class="btn btn-primary w-full" @click="start()" :disabled="!canStart">Start</button>
</div>
@endsection
