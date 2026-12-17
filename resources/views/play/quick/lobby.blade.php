@extends('layouts.app')

@section('title', 'Szybka gra — lobby')

@section('content')
<div
    class="max-w-xl mx-auto"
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
    <div class="flex items-center justify-between mb-4">
        <button type="button" class="link-back" @click="leave()">← Graj</button>
        <span class="text-xs text-text-muted" x-show="lobby?.id" x-text="'Lobby #' + lobby.id" x-cloak></span>
    </div>

    <h1 class="text-2xl font-bold mb-1" style="font-family: 'Space Grotesk', sans-serif;">Szybka gra</h1>
    <p class="text-text-muted text-sm mb-4">FFA ze znajomymi · zaproszenia · start hosta</p>

    <p class="text-danger text-sm mb-3" x-show="error" x-text="error" x-cloak></p>

    <section class="mb-5">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-text-muted mb-2">Zawodnicy</h2>
        <ul class="space-y-2">
            <template x-for="m in members" :key="m.id">
                <li class="flex items-center justify-between rounded-lg border border-border px-3 py-2 bg-bg-elevated/40">
                    <span class="font-medium truncate" x-text="m.name"></span>
                    <span class="text-xs text-text-muted" x-show="m.isHost">host</span>
                    <span class="text-xs text-accent" x-show="m.ready && !m.isHost">gotowy</span>
                </li>
            </template>
        </ul>
        <template x-if="lobby?.pendingInvites?.length">
            <div class="mt-2 text-sm text-text-muted">
                Zaproszeni:
                <span x-text="lobby.pendingInvites.map(i => i.name).join(', ')"></span>
            </div>
        </template>
    </section>

    <template x-if="isHost">
        <section class="mb-5 space-y-3">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-text-muted">Ustawienia</h2>
            <div>
                <label class="block text-sm mb-1">Tryb urządzeń</label>
                <select class="input-field" x-model="scoringMode" @change="saveSettings()">
                    <option value="one_device">Jedno urządzenie (host wpisuje)</option>
                    <option value="each_own">Każdy na swoim</option>
                </select>
            </div>
            <div>
                <label class="block text-sm mb-1">Typ gry</label>
                <select class="input-field" x-model="format.gameType" @change="saveSettings()">
                    <option value="x01">501 / X01</option>
                    <option value="cricket">Cricket</option>
                    <option value="bob27">Bob's 27</option>
                    <option value="atc">Around the Clock</option>
                    <option value="catch40">Catch 40</option>
                    <option value="cricket56">Cricket 60</option>
                </select>
            </div>
            <div x-show="showX01Options" x-cloak class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-xs mb-1">Start</label>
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
                </div>
                <div>
                    <label class="block text-xs mb-1">Legi</label>
                    <input type="number" min="1" class="input-field" x-model.number="format.legsToWinSet" @change="saveSettings()">
                </div>
                <div>
                    <label class="block text-xs mb-1">Sety</label>
                    <input type="number" min="1" class="input-field" x-model.number="format.setsToWinMatch" @change="saveSettings()">
                </div>
            </div>

            <div class="flex gap-2">
                <input type="text" class="input-field flex-1" placeholder="Gość (imię)" x-model="guestName" @keydown.enter.prevent="addGuest()">
                <button type="button" class="btn btn-secondary !py-2" @click="addGuest()" :disabled="busy">Dodaj</button>
            </div>

            <div>
                <button type="button" class="btn btn-secondary !py-2 w-full mb-2" @click="inviteOpen = !inviteOpen">
                    Zapros znajomego
                </button>
                <div x-show="inviteOpen" x-cloak class="max-h-48 overflow-y-auto space-y-1 rounded-lg border border-border p-2">
                    <template x-for="f in friends" :key="f.playerId">
                        <button
                            type="button"
                            class="w-full text-left px-2 py-1.5 rounded hover:bg-bg-elevated text-sm"
                            @click="invite(f.playerId)"
                            x-text="f.name"
                        ></button>
                    </template>
                    <p class="text-xs text-text-muted px-2" x-show="!friends.length">Brak znajomych.</p>
                </div>
            </div>

            <button type="button" class="btn btn-primary w-full" @click="start()" :disabled="!canStart">
                Start meczu
            </button>
        </section>
    </template>

    <template x-if="!isHost && lobby">
        <div class="space-y-3">
            <p class="text-sm text-text-muted">Czekasz na start hosta. Możesz oznaczyć gotowość.</p>
            <button type="button" class="btn btn-secondary w-full" @click="setReady(true)" :disabled="busy">Jestem gotowy</button>
        </div>
    </template>
</div>
@endsection
