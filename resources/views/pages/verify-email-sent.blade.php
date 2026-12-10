@extends('layouts.app')

@section('title', 'Potwierdź email')

@section('content')
    <div class="auth-shell">
        <div class="auth-card text-center">
            @include('pages.partials.auth-brand', [
                'title' => 'Sprawdź skrzynkę email',
                'lead' => 'Potwierdź adres, a potem wróć do gry.',
            ])

            @if(session('success'))
                <p class="text-text-secondary mb-4">{{ session('success') }}</p>
            @endif

            @if(session('registered_email'))
                <p class="text-text-secondary mb-6">
                    Wysłaliśmy link potwierdzający na adres
                    <strong class="text-text">{{ session('registered_email') }}</strong>.
                </p>
            @else
                <p class="text-text-secondary mb-6">
                    Kliknij link w wiadomości od twentySix, aby aktywować konto.
                </p>
            @endif

            <p class="text-text-muted text-sm mb-8">
                Po potwierdzeniu możesz się zalogować. Link jest ważny przez 60 minut.
            </p>

            @if(session('registered_email'))
                <form action="{{ route('verification.send') }}" method="POST" class="mb-6">
                    @csrf
                    <input type="hidden" name="email" value="{{ session('registered_email') }}">
                    <button type="submit" class="btn btn-mini">Wyślij link ponownie</button>
                </form>
            @endif

            <p class="auth-footer-link">
                <a href="{{ route('pages.loginPanel') }}">Przejdź do logowania</a>
            </p>
        </div>
    </div>
@endsection