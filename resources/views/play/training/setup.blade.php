@extends('layouts.app')

@section('title', 'Wolna gra — twentySix')

@section('content')
<div
    class="play-stage play-stage--wide"
    x-data="localTrainingSetup(@js([
        'player' => $player ? ['id' => $player->id, 'name' => $player->name] : null,
        'scoreUrl' => route('play.training.score'),
        'hubUrl' => route('play.hub'),
    ]))"
>
    @include('play.partials.masthead', [
        'image' => asset('images/play/ph-free.jpg'),
        'kicker' => 'Lokalnie',
        'title' => 'Wolna gra',
        'lead' => 'W przeglądarce · 1–8 graczy · bez zapisu online',
    ])

    <div class="play-stage-body">
        <div class="play-toolbar">
            <a href="{{ route('play.hub') }}" class="link-back">← Graj</a>
            <div class="play-lobby-pills">
                <span class="play-format-pill" x-text="formatSummary"></span>
                <span class="play-format-pill">Bez zapisu</span>
            </div>
        </div>

        <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

        <div class="play-lobby">
            <section class="play-panel play-lobby-roster">
                <div class="play-lobby-head">
                    <h2>Skład</h2>
                    <span class="play-lobby-count" x-text="seatLabel"></span>
                </div>

                <p class="play-lobby-note play-lobby-note--order" x-show="players.length > 1" x-cloak>
                    Kolejność rzucania od góry. Przeciągnij uchwyt albo użyj „Kolejność losowa”.
                </p>

                <ul class="play-lobby-list">
                    <template x-for="(p, i) in players" :key="p.name">
                        <li
                            class="play-lobby-player play-lobby-player--local"
                            :class="{
                                'play-lobby-player--order': players.length > 1,
                                'is-dragging': dragFrom === i,
                                'is-drop': dragOver === i && dragFrom !== i,
                            }"
                            :data-order-index="players.length > 1 ? i : null"
                            :draggable="players.length > 1"
                            @dragstart="startHtmlDrag(i, $event)"
                            @dragover.prevent="dragOver = i"
                            @drop.prevent="dropHtmlDrag(i)"
                            @dragend="dropHtmlDrag(dragOver ?? i)"
                        >
                            <button
                                type="button"
                                class="play-lobby-handle"
                                x-show="players.length > 1"
                                draggable="false"
                                @pointerdown="startOrderDrag(i, $event)"
                                aria-label="Przeciągnij, żeby zmienić kolejność"
                            >≡</button>
                            <span class="play-lib-mark" x-text="initials(p.name)"></span>
                            <span class="play-lib-copy">
                                <span class="play-lib-title" x-text="p.name"></span>
                                <span class="play-lib-meta" x-text="playerRole(p, i)"></span>
                            </span>
                            <span class="play-lobby-actions">
                                <button type="button" class="play-lobby-icon play-lobby-icon--danger" @click="removePlayer(i)" aria-label="Usuń">×</button>
                            </span>
                        </li>
                    </template>
                    <li class="play-lobby-seat" x-show="players.length < 8">
                        <span class="play-lobby-seat-mark">+</span>
                        <span>Wolne miejsce · dopisz imię</span>
                    </li>
                </ul>

                <button
                    type="button"
                    class="btn btn-secondary play-lobby-wide play-lobby-shuffle"
                    x-show="players.length > 1"
                    @click="shuffleOrder()"
                    x-cloak
                >Kolejność losowa</button>

                <div class="play-lobby-recruit" x-show="players.length < 8">
                    <div class="play-lobby-guest">
                        <input
                            type="text"
                            class="input-field"
                            placeholder="Imię przy tarczy"
                            x-model="newName"
                            @keydown.enter.prevent="addPlayer()"
                        >
                        <button type="button" class="btn btn-secondary" @click="addPlayer()" :disabled="!newName.trim()">Dodaj gracza</button>
                    </div>
                </div>
                <p class="play-lobby-note" x-show="players.length >= 8" x-cloak>Osiągnięto limit 8 graczy.</p>
            </section>

            <section class="play-panel play-lobby-rules">
                <div class="play-lobby-head">
                    <h2>Zasady</h2>
                    <span class="play-lobby-count" x-text="formatSummary"></span>
                </div>

                <p class="play-lobby-label">Typ gry</p>
                <div class="play-lobby-types">
                    <template x-for="type in gameTypes" :key="type.value">
                        <button
                            type="button"
                            class="play-lobby-choice"
                            :class="format.gameType === type.value ? 'is-active' : ''"
                            @click="setGameType(type.value)"
                        >
                            <span class="play-lobby-choice-title" x-text="type.label"></span>
                            <span class="play-lobby-choice-hint" x-text="type.description"></span>
                        </button>
                    </template>
                </div>

                <div class="play-lobby-x01" x-show="showX01Options" x-cloak>
                    <label class="play-lobby-field">
                        <span>Start</span>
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
                    </label>
                    <div class="play-lobby-field">
                        <span>Legi do seta</span>
                        <div class="play-lobby-step">
                            <button type="button" class="play-lobby-step-btn" @click="adjustFormat('legsToWinSet', -1)" aria-label="Mniej legów">−</button>
                            <strong x-text="format.legsToWinSet"></strong>
                            <button type="button" class="play-lobby-step-btn" @click="adjustFormat('legsToWinSet', 1)" aria-label="Więcej legów">+</button>
                        </div>
                    </div>
                    <div class="play-lobby-field">
                        <span>Sety</span>
                        <div class="play-lobby-step">
                            <button type="button" class="play-lobby-step-btn" @click="adjustFormat('setsToWinMatch', -1)" aria-label="Mniej setów">−</button>
                            <strong x-text="format.setsToWinMatch"></strong>
                            <button type="button" class="play-lobby-step-btn" @click="adjustFormat('setsToWinMatch', 1)" aria-label="Więcej setów">+</button>
                        </div>
                    </div>
                </div>
            </section>

            <div class="play-lobby-dock">
                <div>
                    <p class="play-lobby-dock-kicker">Lokalnie</p>
                    <p class="play-lobby-dock-hint" x-text="startHint"></p>
                </div>
                <button type="button" class="btn btn-primary" @click="start()" :disabled="!canStart">
                    Start meczu
                </button>
            </div>
        </div>
    </div>
</div>
@endsection
