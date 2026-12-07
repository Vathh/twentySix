@extends('layouts.app')

@section('title', $tournament ? $tournament->name : 'Szczegóły')

@section('content')

    <div
        @if($tournament->isLiveOnWeb())
            x-data="tournamentPageLive(@js([
                'cancelOpen' => $errors->has('current_password'),
                'channel' => 'tournament.'.$tournament->id,
                'reverb' => \App\Support\Broadcasting\ReverbClientConfig::forWeb(),
            ]))"
        @else
            x-data="{ cancelOpen: {{ $errors->has('current_password') ? 'true' : 'false' }} }"
        @endif
    >
    <div class="detail-layout">

        @if($canManageTournament)
            @include('tournaments.partials.admin-sidebar')
        @endif

        <div class="detail-main">
            <div class="detail-content">

                <x-place-bar
                    current="tournament"
                    :organization-name="$organizationName"
                    :organization-url="$organizationUrl"
                    :season-name="$season?->name"
                    :season-url="$season ? route('seasons.show', $season->id) : null"
                    :tournament-name="$tournament->name"
                    :tournament-status-label="$tournament->status->label()"
                    :tournament-status-variant="$tournament->status->badgeVariant()"
                    :tournament-visibility-label="$tournament->visibility->badgeLabel()"
                    :one-off="$season === null"
                    :current-meta="$tournament->getPlayDateFormatted() ?? 'Data nieustalona'"
                />

                @if($tournament->visibility->informalNotice())
                    <p class="tournament-visibility-note">{{ $tournament->visibility->informalNotice() }}</p>
                @endif

                @if(filled($tournament->description) || ($threeDartAverages->tournamentAverage() !== null && $tournament->isStarted()))
                    <div class="mt-4 mb-2 space-y-2 text-sm text-text-secondary">
                        @if($threeDartAverages->tournamentAverage() !== null && $tournament->isStarted())
                            <p>
                                <span class="font-semibold text-text">Średnia turnieju:</span>
                                {{ \App\Support\AverageFormat::display($threeDartAverages->tournamentAverage()) }}
                            </p>
                        @endif
                        @if(filled($tournament->description))
                            <div class="tournament-description whitespace-pre-wrap break-words">{{ $tournament->description }}</div>
                        @endif
                    </div>
                @endif

                @if($canManageTournament && $tournament->isStarted() && !empty($loginCode))
                    @include('tournaments.partials.login-codes', [
                        'loginCode' => $loginCode,
                        'loginUrl' => $loginUrl,
                        'tournamentId' => $tournament->id,
                    ])
                @endif

                @if(! $tournament->isStarted())
                    @if(is_array($roster))
                        @include('tournaments.partials.roster', $roster)
                    @endif
                    <p class="text-center text-text-muted mt-10">
                        Turniej jeszcze się nie rozpoczął. Wyniki i tabele pojawią się po starcie.
                    </p>
                    <p class="text-center mt-4 flex flex-wrap items-center justify-center gap-4">
                        <a href="{{ route('tournaments.board', $tournament->id) }}" target="_blank" rel="noopener" class="text-sm font-semibold text-accent hover:underline">
                            Tablica na ekran
                        </a>
                        <a href="{{ route('tournaments.overlay-ticker', $tournament->id) }}" target="_blank" rel="noopener" class="text-sm font-semibold text-accent hover:underline">
                            Pasek na ekran
                        </a>
                    </p>
                @else
                    <nav class="tournament-show-tabs" aria-label="Zakładki turnieju">
                        @php
                            $isEliminationOnly = $tournament->format->isEliminationOnly();
                            if ($isEliminationOnly && $tab === 'groups') {
                                $tab = 'playoff';
                            }
                            $tabs = [];
                            foreach ($tournament->allowedShowTabs() as $key) {
                                $tabs[$key] = match ($key) {
                                    'results' => 'Wyniki',
                                    'playoff' => $isEliminationOnly ? 'Drabinka' : 'Playoff',
                                    'groups' => 'Grupy',
                                    'achievements' => 'Osiągnięcia',
                                    default => $key,
                                };
                            }
                        @endphp

                        @foreach($tabs as $key => $label)
                            <a href="{{ route('tournaments.show', [$tournament->id, 'tab' => $key]) }}"
                               class="{{ $tab === $key ? 'is-active' : '' }}">
                                {{ $label }}
                            </a>
                        @endforeach
                        <span class="tournament-screen-links">
                            <a href="{{ route('tournaments.board', $tournament->id) }}" target="_blank" rel="noopener" class="board-open-link">
                                Tablica na ekran
                            </a>
                            <a href="{{ route('tournaments.overlay-ticker', $tournament->id) }}" target="_blank" rel="noopener" class="board-open-link">
                                Pasek na ekran
                            </a>
                        </span>
                    </nav>

                    @if($tab === 'playoff')
                        @if($tournament->showsBracketPreview())
                            @include('tournaments.tabs.playoff', [
                                'playoffGames' => $playoffGames,
                                'bracketHeading' => $isEliminationOnly ? 'Drabinka' : 'Playoff',
                            ])
                        @endif
                    @elseif($tab === 'groups' && ! $isEliminationOnly)
                        @include('tournaments.tabs.groups', ['groupNumbers' => $groupNumbers,
                                                            'players' => $players,
                                                            'games' => $games,
                                                            'groupStandings' => $groupStandings,
                                                            'groupPlayoffHighlights' => $groupPlayoffHighlights])
                    @elseif($tab === 'results')
                        @include('tournaments.tabs.results', [
                            'showPointsColumn' => $tournament->tracksSeasonPoints(),
                            'showStageColumn' => $tournament->format !== \App\Enums\TournamentFormat::DoubleElimination,
                            'organizationInvite' => $organizationInvite ?? null,
                        ])
                    @elseif($tab === 'achievements')
                        @include('tournaments.tabs.achievements', ['achievements' => $achievements])
                    @endif
                @endif
            </div>
        </div>

    </div>

    @if($canManageTournament && $tournament->canCancelPlay())
        <div
            x-show="cancelOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
            @keydown.escape.window="cancelOpen = false"
            @click.self="cancelOpen = false"
        >
            <div class="w-full max-w-md rounded-xl border border-danger/40 bg-bg-deep p-6" @click.stop>
                <h2 class="text-lg font-semibold text-danger mb-2">Na pewno anulować rozgrywki?</h2>
                <p class="text-text-muted text-sm mb-4">
                    Znikną mecze, drabinka, tabele i wyniki. Zaproszenia i goście zostaną.
                    Tej operacji nie da się cofnąć.
                </p>
                <form method="POST" action="{{ route('tournaments.cancel', $tournament->id) }}" class="space-y-4">
                    @csrf
                    <label class="block">
                        <span class="form-label">Hasło Twojego konta</span>
                        <input class="input-field" type="password" name="current_password" autocomplete="current-password" required>
                    </label>
                    <x-errors/>
                    <div class="flex flex-col sm:flex-row gap-3 pt-2">
                        <button type="submit" class="btn btn-danger flex-1">Anuluj rozgrywki</button>
                        <button type="button" class="btn btn-secondary flex-1" @click="cancelOpen = false">Powrót</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>

@endsection
