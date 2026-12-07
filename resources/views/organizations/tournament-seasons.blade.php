@extends('layouts.app')

@section('title', 'Turnieje i sezony')

@section('content')
    <div class="container mx-auto py-5 max-w-5xl">
        <h1 class="page-title">Turnieje i sezony: {{ $organization->name }}</h1>

        <p class="text-text-secondary text-sm mb-6">
            Przypisz turniej jednorazowy do sezonu — punkty i miejsca zostaną przeliczone według schematu punktowego organizacji.
            Odpięcie zamienia turniej sezonu z powrotem w jednorazowy i zeruje jego punkty sezonowe (miejsca zostają).
            Zmiany są możliwe tylko dla turniejów niewystartowanych lub zakończonych.
        </p>

        <x-errors/>

        <div class="card mb-6">
            <h2 class="section-title text-accent">Turnieje jednorazowe</h2>
            @if($oneOff === [])
                <p class="text-text-secondary text-sm">Brak turniejów jednorazowych.</p>
            @elseif($seasons === [])
                <p class="text-text-secondary text-sm">Organizacja nie ma jeszcze sezonu, do którego można przypisać turniej.</p>
            @else
                <div class="flex flex-col gap-3">
                    @foreach($oneOff as $tournament)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <a href="{{ route('tournaments.show', ['tournament' => $tournament['id']]) }}" class="font-semibold">{{ $tournament['name'] }}</a>
                                <p class="text-text-muted text-xs">
                                    {{ $tournament['meta'] }} · {{ $tournament['statusLabel'] }}
                                    @if(! empty($tournament['visibilityLabel']))
                                        · <span class="text-accent">{{ $tournament['visibilityLabel'] }}</span>
                                    @endif
                                </p>
                            </div>
                            @if($tournament['canChange'])
                                <form method="POST" action="{{ route('organizations.tournament-seasons.attach', $organization->id) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="tournament_id" value="{{ $tournament['id'] }}">
                                    <select class="select-field" name="season_id" required>
                                        @foreach($seasons as $season)
                                            <option value="{{ $season['id'] }}">{{ $season['name'] }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-secondary">Przypisz do sezonu</button>
                                </form>
                            @else
                                <span class="text-text-muted text-sm">Turniej w trakcie</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card mb-6">
            <h2 class="section-title text-accent">Turnieje sezonów</h2>
            @if($inSeason === [])
                <p class="text-text-secondary text-sm">Brak turniejów w sezonach.</p>
            @else
                <div class="flex flex-col gap-3">
                    @foreach($inSeason as $tournament)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <a href="{{ route('tournaments.show', ['tournament' => $tournament['id']]) }}" class="font-semibold">{{ $tournament['name'] }}</a>
                                <p class="text-text-muted text-xs">
                                    {{ $tournament['seasonName'] }} · {{ $tournament['meta'] }} · {{ $tournament['statusLabel'] }}
                                    @if(! empty($tournament['visibilityLabel']))
                                        · <span class="text-accent">{{ $tournament['visibilityLabel'] }}</span>
                                    @endif
                                </p>
                            </div>
                            @if($tournament['canChange'])
                                <form method="POST" action="{{ route('organizations.tournament-seasons.detach', $organization->id) }}"
                                      onsubmit="return confirm('Odpiąć turniej od sezonu? Punkty sezonowe z tego turnieju zostaną usunięte.');">
                                    @csrf
                                    <input type="hidden" name="tournament_id" value="{{ $tournament['id'] }}">
                                    <button type="submit" class="btn-mini-danger">Odepnij od sezonu</button>
                                </form>
                            @else
                                <span class="text-text-muted text-sm">Turniej w trakcie</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="flex justify-center">
            <a href="{{ route('organizations.show', $organization->id) }}" class="btn btn-secondary">Powrót</a>
        </div>
    </div>
@endsection
