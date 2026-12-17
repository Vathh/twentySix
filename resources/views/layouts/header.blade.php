@php
    $currentPlayer = request()->routeIs('players.show', 'players.edit') ? request()->route('player') : null;
    $isMyProfile = Auth::check()
        && Auth::user()->player
        && $currentPlayer
        && (int) $currentPlayer->id === (int) Auth::user()->player->id;
    $kontoActive = $isMyProfile || request()->routeIs('me.*', 'settings.*', 'invitations.*');
    $playActive = request()->routeIs('play.*');
    $rozgrywkiActive = request()->routeIs('organizations.*', 'seasons.*', 'tournaments.*', 'leagues.*', 'league-seasons.*', 'league-games.*')
        && ! $kontoActive
        && ! $playActive;
    $navInvitationCount = (int) ($navInvitationCount ?? 0);
    $navAtmosphere = (bool) ($navAtmosphere ?? false);
@endphp
<header
    class="site-header"
    x-data="{ navOpen: false }"
    x-effect="document.documentElement.classList.toggle('nav-menu-open', navOpen)"
>
    @if($navAtmosphere)
        <div class="site-header-atmosphere" aria-hidden="true">
            <img
                src="{{ asset('images/home/atmosphere-band.jpg') }}"
                alt=""
                class="site-header-atmosphere-image"
                width="1920"
                height="400"
            >
            <div class="site-header-atmosphere-shade"></div>
        </div>
    @endif
    <div class="site-header-inner container mx-auto flex flex-col gap-3 px-4 md:flex-row md:flex-wrap md:items-center md:justify-between">
        <div class="site-header-bar flex w-full min-w-0 flex-nowrap items-center gap-2 md:w-auto">
            <a href="{{ route('pages.home') }}" class="flex shrink-0 items-center no-underline hover:opacity-95 transition" @auth title="Strona główna" @endauth>
                <img
                    class="brand-logo"
                    src="{{ asset('images/logo.svg') }}"
                    alt="twentySix"
                    width="209"
                    height="44"
                >
            </a>
            @auth
                <span class="site-header-sep shrink-0" aria-hidden="true">/</span>
                @if(Auth::user()->player)
                    <a href="{{ route('players.show', Auth::user()->player) }}"
                       class="site-header-player flex min-w-0 flex-1 items-center gap-2 no-underline transition md:flex-none md:max-w-[14rem]"
                       @if($isMyProfile) aria-current="page" @endif
                       title="{{ Auth::user()->player->name }}">
                        <x-player-avatar :player="Auth::user()->player" size="sm" />
                        <span class="site-header-player-name min-w-0 truncate">
                            {{ Auth::user()->player->name }}
                        </span>
                    </a>
                @else
                    <span class="site-header-player-name min-w-0 truncate">Użytkownik</span>
                @endif
            @endauth
            <button type="button"
                    class="ml-auto inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-border/70 text-text-secondary hover:text-accent hover:border-accent/40 transition md:hidden"
                    @click="navOpen = !navOpen"
                    :aria-expanded="navOpen.toString()"
                    aria-controls="site-nav"
                    aria-label="Menu">
                <span class="text-xl leading-none" x-text="navOpen ? '✕' : '☰'"></span>
            </button>
        </div>

        <nav id="site-nav"
             class="site-nav w-full md:w-auto md:flex md:flex-wrap md:items-center md:gap-0.5"
             :class="navOpen ? 'site-nav--open' : 'site-nav--closed'">
            @guest
                <a href="{{ route('play.hub') }}" class="nav-btn {{ $playActive ?? false ? 'active' : '' }}" @click="navOpen = false">Graj</a>
                <a href="{{ route('tournaments.index') }}" class="nav-btn {{ request()->routeIs('tournaments.*') ? 'active' : '' }}" @click="navOpen = false">Turnieje</a>
                <a href="{{ route('organizations.index') }}" class="nav-btn {{ request()->routeIs('organizations.*') ? 'active' : '' }}" @click="navOpen = false">Organizacje</a>
                <a href="{{ route('referee.login') }}" class="nav-btn {{ request()->routeIs('referee.*') ? 'active' : '' }}" @click="navOpen = false">Sędziowanie</a>
                <a href="{{ route('pages.loginPanel') }}" class="nav-btn" @click="navOpen = false">Zaloguj się</a>
                <a href="{{ route('pages.registerPanel') }}" class="nav-btn nav-btn-cta" @click="navOpen = false">Dołącz</a>
            @endguest

            @auth
                <a href="{{ route('play.hub') }}" class="nav-btn nav-btn-cta {{ $playActive ? 'active' : '' }}" @click="navOpen = false">Graj</a>
                <div class="relative w-full md:w-auto"
                     x-data="{ open: false }"
                     @click.outside="open = false"
                     @keydown.escape.window="open = false">
                    <button type="button"
                            class="nav-btn inline-flex items-center gap-1 w-full md:w-auto {{ $rozgrywkiActive ? 'active' : '' }}"
                            @click="open = !open"
                            :aria-expanded="open.toString()"
                            aria-haspopup="true"
                            aria-controls="nav-rozgrywki-menu">
                        <span>Rozgrywki</span>
                        <span class="nav-btn-caret" aria-hidden="true" x-text="open ? '▴' : '▾'"></span>
                    </button>
                    <div id="nav-rozgrywki-menu"
                         x-show="open"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 -translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0"
                         x-transition:leave-end="opacity-0 -translate-y-1"
                         class="nav-dropdown"
                         role="menu">
                        <div class="nav-dropdown-panel">
                            <a href="{{ route('organizations.index') }}"
                               class="nav-dropdown-item {{ request()->routeIs('organizations.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">Organizacje</a>
                            <a href="{{ route('seasons.index') }}"
                               class="nav-dropdown-item {{ request()->routeIs('seasons.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">Sezony</a>
                            <a href="{{ route('tournaments.index') }}"
                               class="nav-dropdown-item {{ request()->routeIs('tournaments.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">Turnieje</a>
                        </div>
                    </div>
                </div>

                <a href="{{ route('players.search') }}" class="nav-btn {{ request()->routeIs('players.*') && ! $isMyProfile ? 'active' : '' }}" @click="navOpen = false">Szukaj graczy</a>

                @platformAdmin
                    <a href="{{ route('admin.dashboard') }}" class="nav-btn {{ request()->routeIs('admin.*') ? 'active' : '' }}" @click="navOpen = false">Panel</a>
                @endplatformAdmin

                <div class="relative w-full md:w-auto"
                     x-data="{ open: false }"
                     @click.outside="open = false"
                     @keydown.escape.window="open = false">
                    <button type="button"
                            class="nav-btn inline-flex items-center gap-1.5 w-full md:w-auto {{ $kontoActive ? 'active' : '' }}"
                            @click="open = !open"
                            :aria-expanded="open.toString()"
                            aria-haspopup="true"
                            aria-controls="nav-konto-menu">
                        <span>Konto</span>
                        @if($navInvitationCount > 0)
                            <span class="nav-badge" aria-label="{{ $navInvitationCount }} zaproszeń">{{ $navInvitationCount }}</span>
                        @endif
                        <span class="nav-btn-caret" aria-hidden="true" x-text="open ? '▴' : '▾'"></span>
                    </button>
                    <div id="nav-konto-menu"
                         x-show="open"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 -translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0"
                         x-transition:leave-end="opacity-0 -translate-y-1"
                         class="nav-dropdown md:right-0 md:left-auto"
                         role="menu">
                        <div class="nav-dropdown-panel">
                            @if(Auth::user()->player)
                                <a href="{{ route('players.show', Auth::user()->player) }}"
                                   class="nav-dropdown-item {{ $isMyProfile ? 'active' : '' }}"
                                   role="menuitem"
                                   @click="navOpen = false; open = false">Mój profil</a>
                            @endif
                            <a href="{{ route('me.index') }}"
                               class="nav-dropdown-item {{ request()->routeIs('me.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">Gdzie gram</a>
                            <a href="{{ route('invitations.index') }}"
                               class="nav-dropdown-item {{ request()->routeIs('invitations.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">
                                <span class="inline-flex w-full items-center justify-between gap-3">
                                    <span>Zaproszenia</span>
                                    @if($navInvitationCount > 0)
                                        <span class="nav-badge">{{ $navInvitationCount }}</span>
                                    @endif
                                </span>
                            </a>
                            <a href="{{ route('settings.index') }}"
                               class="nav-dropdown-item {{ request()->routeIs('settings.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">Ustawienia</a>
                            <a href="{{ route('referee.login') }}"
                               class="nav-dropdown-item nav-dropdown-item--muted {{ request()->routeIs('referee.*') ? 'active' : '' }}"
                               role="menuitem"
                               @click="navOpen = false; open = false">Sędziowanie</a>
                            <form action="{{ route('logout') }}" method="POST" class="m-0">
                                @csrf
                                <button class="nav-dropdown-item nav-dropdown-item-button" type="submit" role="menuitem">Wyloguj się</button>
                            </form>
                        </div>
                    </div>
                </div>
            @endauth
        </nav>
    </div>
    <div
        class="site-nav-backdrop"
        x-show="navOpen"
        x-cloak
        @click="navOpen = false"
        aria-hidden="true"
    ></div>
</header>
