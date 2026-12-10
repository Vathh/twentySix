@extends('layouts.app')

@section('title', 'Nie pamiętam hasła')

@section('content')
    <div class="auth-shell">
        <div class="auth-card">
            <form action="{{ route('password.email') }}" method="POST">
                @csrf
                <div class="flex flex-col items-stretch">
                    @include('pages.partials.auth-brand', [
                        'title' => 'Nie pamiętam hasła',
                        'lead' => 'Podaj email konta — wyślemy link do nowego hasła.',
                    ])

                    <label class="form-label" for="email">Email</label>
                    <input class="mb-3 input-field"
                           type="email"
                           id="email"
                           placeholder="Wprowadź email"
                           name="email"
                           value="{{ old('email') }}"
                           required>

                    <button class="btn btn-primary mt-3" type="submit">Wyślij link</button>

                    <x-errors/>
                </div>
            </form>
            <p class="auth-footer-link">
                <a href="{{ route('pages.loginPanel') }}">Wróć do logowania</a>
            </p>
        </div>
    </div>
@endsection
