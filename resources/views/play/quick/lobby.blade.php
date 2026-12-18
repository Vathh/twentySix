@extends('layouts.app')

@section('title', 'Szybka gra — lobby')

@section('content')
<div
    class="play-stage play-stage--wide"
    x-data="quickLobby(@js([
        'apiToken' => $apiToken,
        'lobbyId' => $lobbyId,
        'player' => $player ? ['id' => $player->id, 'name' => $player->name, 'userId' => Auth::id()] : null,
        'scoreUrl' => route('play.quick.score'),
        'hubUrl' => route('play.hub'),
        'reverb' => $reverb,
    ]))"
    x-init="init()"
>
    @include('play.partials.masthead', [
        'image' => asset('images/play/ph-quick.jpg'),
        'kicker' => 'Online',
        'title' => 'Szybka gra',
        'lead' => 'FFA ze znajomymi · zaproszenia · start hosta',
    ])

    <div class="play-stage-body">
        <div class="play-toolbar">
            <button type="button" class="link-back" @click="leave()">← Graj</button>
            <div class="play-lobby-pills" x-show="lobby?.id" x-cloak>
                <span class="play-format-pill" x-text="formatSummary"></span>
                <span class="play-format-pill" x-text="'Lobby #' + lobby.id"></span>
            </div>
        </div>

        <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>
        <p class="text-text-muted text-sm" x-show="!lobby && !error">Otwieranie lobby…</p>

        <div class="play-lobby" x-show="lobby" x-cloak>
            <section class="play-panel play-lobby-roster">
                <div class="play-lobby-head">
                    <h2>Skład</h2>
                    <span class="play-lobby-count" x-text="seatLabel"></span>
                </div>

                <p class="play-lobby-note play-lobby-note--order" x-show="canReorder" x-cloak>
                    Kolejność rzucania od góry. Przeciągnij uchwyt albo użyj „Kolejność losowa”.
                </p>

                <ul class="play-lobby-list">
                    <template x-for="(m, i) in members" :key="m.id">
                        <li
                            class="play-lobby-player"
                            :class="{
                                'play-lobby-player--order': canReorder,
                                'is-dragging': dragFrom === i,
                                'is-drop': dragOver === i && dragFrom !== i,
                            }"
                            :data-order-index="canReorder ? i : null"
                            :draggable="canReorder"
                            @dragstart="startHtmlDrag(i, $event)"
                            @dragover.prevent="dragOver = i"
                            @drop.prevent="dropHtmlDrag(i)"
                            @dragend="dropHtmlDrag(dragOver ?? i)"
                        >
                            <button
                                type="button"
                                class="play-lobby-handle"
                                x-show="canReorder"
                                draggable="false"
                                @pointerdown="startOrderDrag(i, $event)"
                                aria-label="Przeciągnij, żeby zmienić kolejność"
                            >≡</button>
                            <span class="play-lib-mark" x-text="initials(m.name)"></span>
                            <span class="play-lib-copy">
                                <span class="play-lib-title" x-text="m.name"></span>
                                <span class="play-lib-meta" x-text="memberRole(m, i)"></span>
                            </span>
                            <span
                                class="play-chip"
                                :class="memberState(m) === 'gotowy' ? 'play-chip--ready' : 'play-chip--wait'"
                                x-text="memberState(m)"
                            ></span>
                        </li>
                    </template>
                    <template x-for="invite in pendingInvites" :key="'inv-' + invite.id">
                        <li class="play-lobby-player play-lobby-player--pending">
                            <span class="play-lib-mark" x-text="initials(invite.name)"></span>
                            <span class="play-lib-copy">
                                <span class="play-lib-title" x-text="invite.name"></span>
                                <span class="play-lib-meta">Zaproszenie</span>
                            </span>
                            <span class="play-chip play-chip--wait">wysłane</span>
                        </li>
                    </template>
                    <li class="play-lobby-seat" x-show="acceptedCount < 2">
                        <span class="play-lobby-seat-mark">+</span>
                        <span>Wolne miejsce · zaproś albo dodaj gościa</span>
                    </li>
                </ul>

                <button
                    type="button"
                    class="btn btn-secondary play-lobby-wide play-lobby-shuffle"
                    x-show="canReorder"
                    @click="shuffleOrder()"
                    x-cloak
                >Kolejność losowa</button>

                <template x-if="isHost">
                    <div class="play-lobby-recruit">
                        <button
                            type="button"
                            class="btn btn-secondary play-lobby-wide"
                            @click="inviteOpen = !inviteOpen"
                            x-text="inviteOpen ? 'Schowaj znajomych' : 'Zaproś znajomego'"
                        ></button>
                        <div class="play-lobby-friends" x-show="inviteOpen" x-cloak>
                            <template x-for="f in friends" :key="f.playerId">
                                <button
                                    type="button"
                                    class="play-lobby-friend"
                                    @click="invite(f.playerId)"
                                    :disabled="busy || friendInLobby(f)"
                                >
                                    <span class="play-lib-mark" x-text="initials(f.name)"></span>
                                    <span class="play-lobby-friend-name" x-text="f.name"></span>
                                    <span class="play-lobby-friend-go" x-text="friendState(f)"></span>
                                </button>
                            </template>
                            <p class="play-lobby-empty" x-show="!friends.length">Brak znajomych do zaproszenia.</p>
                        </div>
                        <div class="play-lobby-guest">
                            <input
                                type="text"
                                class="input-field"
                                placeholder="Gość przy tarczy"
                                x-model="guestName"
                                @keydown.enter.prevent="addGuest()"
                            >
                            <button type="button" class="btn btn-secondary" @click="addGuest()" :disabled="busy || !guestName.trim()">Dodaj gościa</button>
                        </div>
                    </div>
                </template>
            </section>

            <template x-if="isHost">
                <section class="play-panel play-lobby-rules">
                    <div class="play-lobby-head">
                        <h2>Zasady</h2>
                        <span class="play-lobby-count" x-text="formatSummary"></span>
                    </div>

                    <p class="play-lobby-label">Liczenie</p>
                    <div class="play-lobby-modes">
                        <button
                            type="button"
                            class="play-lobby-choice"
                            :class="scoringMode === 'one_device' ? 'is-active' : ''"
                            @click="setScoringMode('one_device')"
                        >
                            <span class="play-lobby-choice-title">Jedno urządzenie</span>
                            <span class="play-lobby-choice-hint">Host wpisuje wszystkich przy tarczy</span>
                        </button>
                        <button
                            type="button"
                            class="play-lobby-choice"
                            :class="scoringMode === 'each_own' ? 'is-active' : ''"
                            @click="setScoringMode('each_own')"
                        >
                            <span class="play-lobby-choice-title">Każdy na swoim</span>
                            <span class="play-lobby-choice-hint">Każdy wpisuje swoją turę na telefonie</span>
                        </button>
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
                            <select class="input-field" x-model.number="format.startingScore" @change="saveSettings()">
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
            </template>

            <template x-if="!isHost && lobby">
                <section class="play-panel play-lobby-rules">
                    <div class="play-lobby-head">
                        <h2>Zasady</h2>
                        <span class="play-lobby-count" x-text="formatSummary"></span>
                    </div>
                    <p class="play-lobby-readonly" x-text="deviceLabel"></p>
                    <p class="play-lobby-note">Host ustawia format. Ty czekasz na start i możesz dać znać, że jesteś gotowy.</p>
                </section>
            </template>

            <template x-if="isHost">
                <div class="play-lobby-dock">
                    <div>
                        <p class="play-lobby-dock-kicker" x-text="deviceLabel"></p>
                        <p class="play-lobby-dock-hint" x-text="startHint"></p>
                    </div>
                    <button type="button" class="btn btn-primary" @click="start()" :disabled="!canStart">
                        Start meczu
                    </button>
                </div>
            </template>

            <template x-if="!isHost && lobby">
                <div class="play-lobby-dock">
                    <div>
                        <p class="play-lobby-dock-kicker">Gotowość</p>
                        <p class="play-lobby-dock-hint">Host startuje, gdy skład będzie gotowy.</p>
                    </div>
                    <button type="button" class="btn btn-primary" @click="setReady(true)" :disabled="busy">Jestem gotowy</button>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection
