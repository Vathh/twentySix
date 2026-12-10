@extends('layouts.app')

@section('title', 'Logowanie')

@section('content')
    <div class="auth-shell">
        <div class="auth-card">
            <form action="{{ route('login') }}" method="POST">
                @csrf
                <div class="flex flex-col items-stretch">
                    @include('pages.partials.auth-brand', [
                        'title' => 'Zaloguj się',
                        'lead' => 'Wejdź do wyników, turniejów i swojej historii gry.',
                    ])

                    <label class="form-label" for="login">Email</label>
                    <input class="mb-3 input-field"
                           type="email"
                           placeholder="Wprowadź email"
                           name="email"
                           value="{{ old('email') }}"
                           required>

                    <label class="form-label" for="password">Hasło</label>
                    <input class="mb-3 input-field"
                           type="password"
                           placeholder="Wprowadź hasło"
                           name="password"
                           id="password"
                           required>

                    <label class="mb-1 flex items-center gap-2 text-sm text-text-secondary cursor-pointer">
                        <input type="hidden" name="remember" value="0">
                        <input class="ui-check"
                               type="checkbox"
                               name="remember"
                               value="1"
                               @checked((string) old('remember', '1') === '1')>
                        Zapamiętaj mnie
                    </label>

                    <button class="btn btn-primary mt-3" type="submit" name="loginBtn">Zaloguj</button>

                    <p class="text-center mt-3">
                        <a href="{{ route('password.request') }}" class="text-accent text-sm hover:underline">Nie pamiętam hasła</a>
                    </p>

                    <x-errors/>
                </div>
            </form>
            <p class="auth-footer-link">
                Nie masz jeszcze konta?
                <a href="{{ route('pages.registerPanel') }}">Zarejestruj się</a>
            </p>
        </div>
    </div>
@endsection
