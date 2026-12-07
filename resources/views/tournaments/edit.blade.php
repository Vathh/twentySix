@extends('layouts.app')

@section('title', 'Edycja turnieju '.$tournament->name)

@section('content')

    <div class="flex justify-center items-center min-h-[70vh] px-4">
        <form class="form-card"
              action="{{ route('tournaments.update', $tournament->id) }}"
              method="POST">
            @csrf
            @method('PUT')

            <div class="flex flex-col items-stretch">
                <h1 class="page-title text-center">Edycja turnieju</h1>
                <p class="card-description text-center mb-6">
                    @if($tournament->canEditDate())
                        Nazwa, opis i data rozgrywek.
                    @else
                        Po starcie można zmienić nazwę i opis. Datę zmienisz po anulowaniu rozgrywek.
                    @endif
                </p>

                <label class="form-label text-accent" for="tournamentName">Nazwa turnieju</label>
                <input
                    class="mb-3 input-field"
                    type="text"
                    id="tournamentName"
                    name="tournamentName"
                    value="{{ old('tournamentName', $tournament->name) }}"
                    maxlength="25"
                    required
                >

                @if($tournament->canEditDate())
                    <label class="form-label text-accent" for="date">Data wydarzenia</label>
                    <input
                        class="mb-3 input-field"
                        type="date"
                        id="date"
                        name="date"
                        value="{{ old('date', $tournament->getDate()) }}"
                        required
                    >
                @else
                    <p class="form-label text-accent">Data wydarzenia</p>
                    <p class="mb-3 text-text-secondary">{{ $tournament->getPlayDateFormatted() }}</p>
                @endif

                <label class="form-label text-accent" for="description">Opis</label>
                <textarea
                    class="mb-3 input-field"
                    id="description"
                    name="description"
                    rows="4"
                    maxlength="2000"
                    placeholder="Np. link do transmisji na YouTube…"
                >{{ old('description', $tournament->description) }}</textarea>

                <label class="form-label text-accent" for="visibility">Widoczność</label>
                @php($visibility = old('visibility', $tournament->visibility->value))
                <select class="mb-3 input-field" id="visibility" name="visibility">
                    <option value="public" @selected($visibility === 'public')>Publiczny</option>
                    <option value="organization" @selected($visibility === 'organization')>Tylko organizacja</option>
                    <option value="invite_only" @selected($visibility === 'invite_only')>Tylko zaproszeni</option>
                </select>
                <p class="mb-3 text-sm text-text-secondary">
                    Turnieje niepubliczne nie liczą się do oficjalnych statystyk i historii meczów na profilu.
                </p>

                <button class="btn btn-primary" type="submit">Zapisz zmiany</button>
                <a href="{{ route('tournaments.show', $tournament->id) }}" class="btn btn-secondary mt-4 text-center">Powrót</a>

                <x-errors/>
            </div>
        </form>
    </div>

@endsection
