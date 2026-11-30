<div class="table-wrap mt-10">
    <p class="text-center mb-3 text-text-secondary">Wyniki</p>
    <table class="table-surface table-striped">
        <thead>
        <tr>
            <th class="px-2 py-2 text-center w-16">Miejsce</th>
            <th class="px-3 py-2 text-left sticky-player">Zawodnik</th>
            <th class="px-2 py-2 text-center">Średnia</th>
            @if($showPointsColumn ?? false)
                <th class="px-2 py-2 text-center">Punkty</th>
            @endif
            @if($showStageColumn ?? true)
                <th class="px-2 py-2 text-center">Etap</th>
            @endif
        </tr>
        </thead>

        <tbody class="divide-y divide-border">
        @php
            $colCount = 3
                + (($showPointsColumn ?? false) ? 1 : 0)
                + (($showStageColumn ?? true) ? 1 : 0);
        @endphp
        @forelse($results as $index => $result)
            <tr>
                <td class="px-2 py-2 text-center tabular-nums">
                    @if($index === 0 || ($result['place'] ?? null) !== ($results[$index - 1]['place'] ?? null))
                        {{ $result['place'] ?? '—' }}
                    @endif
                </td>
                <td class="px-3 py-2 font-medium text-text sticky-player">
                    @php
                        $playerUserId = $result['player']->userId ? (int) $result['player']->userId : null;
                        $playerId = (int) $result['player']->id;
                        $inviteState = $playerUserId && is_array($organizationInvite ?? null)
                            ? ($organizationInvite['states'][$playerUserId] ?? null)
                            : null;
                        $guestState = ! $playerUserId && is_array($organizationInvite ?? null)
                            ? (($organizationInvite['guestStates'][$playerId] ?? null))
                            : null;
                    @endphp
                    <div class="flex flex-col items-start gap-1">
                        @if($playerUserId)
                            <a href="{{ route('players.show', $result['player']->id) }}" class="text-text hover:text-accent hover:underline transition-colors">
                                {{ $result['player']->name }}
                            </a>
                        @else
                            {{ $result['player']->name }}
                        @endif
                        @if($inviteState === 'invitable')
                            <form method="POST" action="{{ route('tournaments.organization-invite', $tournament->id) }}">
                                @csrf
                                <input type="hidden" name="user_id" value="{{ $playerUserId }}">
                                <button type="submit" class="text-xs font-semibold text-accent hover:underline">Zaproś do organizacji</button>
                            </form>
                        @elseif($inviteState === 'pending')
                            <span class="text-xs text-text-muted">Oczekuje</span>
                        @elseif($inviteState === 'member')
                            <span class="text-xs text-text-muted">W organizacji</span>
                        @elseif($guestState === 'attachable')
                            <form method="POST" action="{{ route('tournaments.organization-attach-guest', $tournament->id) }}">
                                @csrf
                                <input type="hidden" name="player_id" value="{{ $playerId }}">
                                <button type="submit" class="text-xs font-semibold text-accent hover:underline">Dodaj do gości organizacji</button>
                            </form>
                        @elseif($guestState === 'member')
                            <span class="text-xs text-text-muted">Gość organizacji</span>
                        @endif
                    </div>
                </td>
                <td class="px-2 py-2 text-center tabular-nums text-text-muted">
                    {{ \App\Support\AverageFormat::display($threeDartAverages->tournamentPlayerAverage((int) ($result['player']->id ?? 0))) }}
                </td>
                @if($showPointsColumn ?? false)
                    <td class="px-2 py-2 text-center tabular-nums">{{ $result['points'] ?? '—' }}</td>
                @endif
                @if($showStageColumn ?? true)
                    <td class="px-2 py-2 text-center flex-wrap">{{ $result['stageLabel'] ?? $result['stage']?->label() ?? '—' }}</td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="{{ $colCount }}"
                    class="px-3 py-4 text-center text-text-muted">
                    Brak wyników — pojawią się po odpadnięciu zawodników z turnieju.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>
