@if($canReopenGame ?? false)
    @php
        $reopenMax = max(0, ($scoreToWin ?? 2) - 1);
        $reopenHasErrors = $errors->has('current_password') || $errors->has('player1_score') || $errors->has('player2_score');
    @endphp
    <div
        class="bg-bg-deep rounded-lg p-6 mb-8 border border-warning/40"
        x-data="{ reopenGameOpen: {{ $reopenHasErrors ? 'true' : 'false' }} }"
    >
        <h2 class="text-lg font-semibold text-warning mb-1">Otwórz ponownie / ustaw wynik częściowy</h2>
        <p class="text-text-muted text-sm mb-4">
            Zakończony mecz wróci do rozgrywania z wynikiem częściowym (np. 2:1), bez zwycięzcy.
            Wizyty, legi i osiągnięcia z tego meczu zostaną usunięte, a tabela / drabinka cofnięte.
            Wynik 0–{{ $reopenMax }} ({{ $scoreUnit ?? 'legi' }}) na gracza (0:0 = jak anulowanie).
        </p>
        <button type="button" class="btn btn-secondary" @click="reopenGameOpen = true">Otwórz ponownie</button>

        <div
            x-show="reopenGameOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
            @keydown.escape.window="reopenGameOpen = false"
            @click.self="reopenGameOpen = false"
        >
            <div class="w-full max-w-md rounded-xl border border-warning/40 bg-bg-deep p-6" @click.stop>
                <h2 class="text-lg font-semibold text-warning mb-2">Otworzyć mecz ponownie?</h2>
                <p class="text-text-muted text-sm mb-4">
                    Legi, wizyty i osiągnięcia znikną. Tej operacji nie da się cofnąć.
                </p>
                <form method="POST" action="{{ route('games.reopen', ['type' => $kind, 'id' => $gameId]) }}" class="space-y-4">
                    @csrf
                    <div class="grid sm:grid-cols-2 gap-4">
                        <label class="block">
                            <span class="form-label">{{ $player1->name }}</span>
                            <input class="input-field" type="number" name="player1_score" min="0" max="{{ $reopenMax }}"
                                   value="{{ old('player1_score', 0) }}" required>
                        </label>
                        <label class="block">
                            <span class="form-label">{{ $player2->name }}</span>
                            <input class="input-field" type="number" name="player2_score" min="0" max="{{ $reopenMax }}"
                                   value="{{ old('player2_score', 0) }}" required>
                        </label>
                    </div>
                    <label class="block">
                        <span class="form-label">Hasło Twojego konta</span>
                        <input class="input-field" type="password" name="current_password" autocomplete="current-password" required>
                    </label>
                    <x-errors/>
                    <div class="flex flex-col sm:flex-row gap-3 pt-2">
                        <button type="submit" class="btn btn-primary flex-1">Otwórz ponownie</button>
                        <button type="button" class="btn btn-secondary flex-1" @click="reopenGameOpen = false">Powrót</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
