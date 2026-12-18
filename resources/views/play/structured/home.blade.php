@extends('layouts.app')

@section('title', 'Trening')

@section('content')
<div
    class="play-stage play-stage--wide"
    x-data="structuredTrainingHome(@js(['apiToken' => $apiToken]))"
    x-init="init()"
>
    @include('play.partials.masthead', [
        'image' => asset('images/play/ph-training.jpg'),
        'kicker' => 'Biblioteka',
        'title' => 'Trening',
        'lead' => 'Plany, ćwiczenia, wyzwania i wolna gra',
    ])

    <div class="play-stage-body">
        <a href="{{ route('play.hub') }}" class="link-back mb-4 inline-block">← Graj</a>

        <a href="{{ route('play.training.setup') }}" class="play-mode play-mode--featured mb-5">
            <img src="{{ asset('images/play/ph-free.jpg') }}" alt="" width="1600" height="900">
            <span class="play-mode-shade"></span>
            <span class="play-mode-body">
                <span class="play-mode-kicker">Bez zapisu online</span>
                <span class="play-mode-title">Wolna gra</span>
                <span class="play-mode-hint">Lokalny mecz FFA w przeglądarce</span>
                <span class="play-mode-cta">Ustaw skład</span>
            </span>
        </a>

        <div class="play-shelf-head">
            <p class="play-kicker">Katalog</p>
            <p class="play-shelf-lead">Wybierz tor: biblioteka ćwiczeń, gotowy plan, wyzwanie albo event.</p>
        </div>
        <div class="play-shelf">
            <a href="{{ route('play.training.catalog', 'exercises') }}" class="play-shelf-card">
                <span class="play-shelf-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <circle cx="12" cy="12" r="8.25"/>
                        <circle cx="12" cy="12" r="4.25"/>
                        <circle cx="12" cy="12" r="1.15" fill="currentColor" stroke="none"/>
                    </svg>
                </span>
                <span class="play-shelf-copy">
                    <span class="play-shelf-title">Ćwiczenia</span>
                    <span class="play-shelf-hint">Biblioteka z wariantami</span>
                </span>
                <span class="play-shelf-go">Otwórz</span>
            </a>
            <a href="{{ route('play.training.catalog', 'plans') }}" class="play-shelf-card">
                <span class="play-shelf-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round">
                        <path d="M8 6.5h11"/>
                        <path d="M8 12h11"/>
                        <path d="M8 17.5h11"/>
                        <path d="M4.5 6.5h.01"/>
                        <path d="M4.5 12h.01"/>
                        <path d="M4.5 17.5h.01"/>
                    </svg>
                </span>
                <span class="play-shelf-copy">
                    <span class="play-shelf-title">Plany</span>
                    <span class="play-shelf-hint">Gotowe sesje treningowe</span>
                </span>
                <span class="play-shelf-go">Otwórz</span>
            </a>
            <a href="{{ route('play.training.catalog', 'challenges') }}" class="play-shelf-card">
                <span class="play-shelf-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 19.5h14"/>
                        <path d="M7.2 19.5v-6.2h3.3v6.2"/>
                        <path d="M10.5 19.5V8.2h3v11.3"/>
                        <path d="M13.5 19.5v-4.4h3.3v4.4"/>
                    </svg>
                </span>
                <span class="play-shelf-copy">
                    <span class="play-shelf-title">Wyzwania</span>
                    <span class="play-shelf-hint">Wynik i ranking</span>
                </span>
                <span class="play-shelf-go">Otwórz</span>
            </a>
            <a href="{{ route('play.training.catalog', 'events') }}" class="play-shelf-card">
                <span class="play-shelf-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M8 4.5h8v3.2c0 2.4-1.8 4.3-4 4.3s-4-1.9-4-4.3V4.5Z"/>
                        <path d="M8 6.2H5.8A1.8 1.8 0 0 0 4 8c0 1.8 1.3 3.2 3.1 3.5"/>
                        <path d="M16 6.2h2.2A1.8 1.8 0 0 1 20 8c0 1.8-1.3 3.2-3.1 3.5"/>
                        <path d="M12 12v3.2"/>
                        <path d="M8.8 19.5h6.4"/>
                        <path d="M10 15.2h4v1.6a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-1.6Z"/>
                    </svg>
                </span>
                <span class="play-shelf-copy">
                    <span class="play-shelf-title">Eventy</span>
                    <span class="play-shelf-hint">Okna czasowe i próby</span>
                </span>
                <span class="play-shelf-go">Otwórz</span>
            </a>
        </div>
    </div>
</div>
@endsection
