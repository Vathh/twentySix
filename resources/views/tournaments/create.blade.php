@extends('layouts.app')

@section('title', 'Tworzenie nowego turnieju')

@section('content')

    <div class="flex justify-center items-center min-h-[70vh] px-4">
        <form class="form-card"
              action="{{ route('tournaments.store') }}"
              method="POST">
            @csrf
            @if($seasonId)
                <input type="hidden" name="seasonId" value="{{ $seasonId }}">
            @elseif($organizationId)
                <input type="hidden" name="organizationId" value="{{ $organizationId }}">
            @endif
            <div class="flex flex-col items-stretch">
                <h1 class="page-title text-center">Tworzenie nowego turnieju</h1>

                @if($seasonId)
                    <p class="card-description text-center mb-6">Turniej zostanie dodany do wybranego sezonu.</p>
                @else
                    <p class="card-description text-center mb-6">Turniej jednorazowy organizacji {{ $organizationName }}. Nie wchodzi do żadnego sezonu.</p>
                @endif

                <label class="form-label text-accent" for="tournamentName">Nazwa turnieju</label>
                <input class="mb-3 input-field"
                       id="tournamentName"
                       type="text"
                       placeholder="Wprowadź nazwę turnieju"
                       name="tournamentName"
                       value="{{ old('tournamentName') }}"
                       required>

                <label class="form-label text-accent" for="date">Data wydarzenia</label>
                <input class="mb-3 input-field"
                       id="date"
                       type="date"
                       name="date"
                       value="{{ old('date') }}"
                       required>

                <label class="form-label text-accent" for="description">Opis (opcjonalnie)</label>
                <textarea class="mb-3 input-field"
                          id="description"
                          name="description"
                          rows="4"
                          maxlength="2000"
                          placeholder="Np. regulamin, lokalizacja, link do transmisji…">{{ old('description') }}</textarea>

                <label class="form-label text-accent" for="visibility">Widoczność</label>
                <select class="mb-3 input-field" id="visibility" name="visibility">
                    @php($visibility = old('visibility', 'public'))
                    <option value="public" @selected($visibility === 'public')>Publiczny</option>
                    <option value="organization" @selected($visibility === 'organization')>Tylko organizacja</option>
                    <option value="invite_only" @selected($visibility === 'invite_only')>Tylko zaproszeni</option>
                </select>
                <p class="mb-3 text-sm text-text-secondary">
                    Turnieje niepubliczne nie trafiają do katalogu dla obcych i nie liczą się do oficjalnych statystyk graczy.
                </p>

                <button class="btn btn-primary mt-2" type="submit">Stwórz turniej</button>

                @if($seasonId)
                    <a href="{{ route('seasons.show', ['season' => $seasonId]) }}" class="btn btn-secondary mt-4 text-center">Powrót do sezonu</a>
                @else
                    <a href="{{ route('organizations.show', ['organization' => $organizationId]) }}" class="btn btn-secondary mt-4 text-center">Powrót do organizacji</a>
                @endif

                <x-errors/>
            </div>
        </form>
    </div>

@endsection
