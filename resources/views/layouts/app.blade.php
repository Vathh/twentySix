<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'twentySix')</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/favicon.svg') }}">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    @auth
        <script>
            try {
                var storedRail = localStorage.getItem('friends-rail');
                var narrowRail = window.matchMedia('(max-width: 767px)').matches;
                if (storedRail === '1' || (storedRail === null && narrowRail)) {
                    document.documentElement.classList.add('friends-rail-collapsed');
                }
            } catch (e) {}
        </script>
    @endauth
    @yield('head')
    @vite('resources/css/app.css')
    @vite('resources/js/app.js')
    @php
        $guestLanding = request()->routeIs('pages.home') && auth()->guest();
        $signedInHome = request()->routeIs('pages.home') && auth()->check();
        $authBleed = request()->routeIs([
            'pages.loginPanel',
            'pages.registerPanel',
            'password.request',
            'password.reset',
            'verification.notice',
        ]);
        // Atmosphere nav wszędzie poza landingiem gościa i stronami auth.
        $navAtmosphere = ! $guestLanding && ! $authBleed;
        $playPage = request()->routeIs('play.*');
        $fullBleedMain = $guestLanding || $authBleed || $signedInHome || $playPage;
    @endphp
</head>
<body @class([
    'app-shell flex flex-col min-h-screen text-text',
    'landing-page' => $guestLanding,
    'home-signed' => $signedInHome,
    'nav-atmosphere' => $navAtmosphere,
    'auth-page' => $authBleed,
    'play-page' => $playPage,
]) @auth x-data="friendsPanel({ url: '{{ route('friends.panel') }}' })" @endauth>

    @include('components.notifications')

    @include('layouts.header')

    <div class="app-frame">
        <main @class([
            'flex-grow min-w-0',
            'w-full' => $fullBleedMain,
            'container mx-auto py-4 px-4' => ! $fullBleedMain,
        ])>
            @yield('content')
        </main>

        @auth
            <div
                class="friends-rail-backdrop"
                x-show="!collapsed"
                x-cloak
                @click="toggle()"
                aria-hidden="true"
            ></div>
            <aside id="friends-panel" class="friends-rail" :class="{ 'is-collapsed': collapsed }">
                <button
                    type="button"
                    class="friends-rail-toggle"
                    @click="toggle()"
                    :aria-expanded="(!collapsed).toString()"
                    :aria-label="collapsed ? 'Pokaż znajomych' : 'Schowaj znajomych'"
                >
                    <svg class="friends-rail-chevron" viewBox="0 0 20 20" aria-hidden="true">
                        <path d="M12.5 4.5 7 10l5.5 5.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                <div class="friends-rail-body">
                    <div class="friends-panel-header">
                        <h2 class="text-lg font-bold text-text truncate">Znajomi</h2>
                        <span class="text-sm text-text-muted tabular-nums">{{ $friendsCount }}</span>
                    </div>
                    <div class="flex-1 overflow-y-auto p-4 space-y-6">
                        <p x-show="loading" x-cloak class="text-sm text-text-muted">Ładowanie…</p>
                        <p x-show="error" x-cloak class="text-sm text-text-muted">Nie udało się załadować listy znajomych.</p>
                        <div x-show="!loading && !error" x-html="html"></div>
                    </div>
                </div>
            </aside>
        @endauth
    </div>

    @include('layouts.footer')
    @include('components.report-dialog')

    <script>
        window.feedEngagement = {
            signedIn: @json(auth()->check()),
            userId: @json(auth()->id()),
            loginUrl: @json(route('pages.loginPanel')),
            termsAccepted: @json(auth()->check() && auth()->user()->hasAcceptedTerms()),
            termsUrl: @json(route('account.terms.accept')),
        };
    </script>

    @yield('scripts')
</body>
</html>
