{{-- Hub lewej kolumny (Split). Oczekuje $hub. --}}
@php
    /** @var array{
     *   playerName: string,
     *   playerId: int|null,
     *   invitationCount: int,
     *   todos: list<array{kind: string, kindLabel: string, label: string, meta: string, url: string, badge: int|null, accent: bool}>,
     *   places: list<array{kind: string, kindLabel: string, label: string, meta: string, url: string}>,
     *   placesTotal: int,
     *   gameHistoryItems: list<array<string, mixed>>,
     *   gameHistoryHasMore: bool
     * } $hub
     */
    $todos = $hub['todos'] ?? [];
    $places = $hub['places'] ?? [];
    $placesTotal = (int) ($hub['placesTotal'] ?? 0);
    $playerId = $hub['playerId'] ?? null;
@endphp

<section class="home-hub" aria-label="Twój hub">
    <header class="home-hub-welcome">
        <p class="home-hub-kicker">twentySix</p>
        <h1 class="home-hub-title">Cześć, {{ $hub['playerName'] }}</h1>
    </header>

    <section class="home-hub-block" aria-labelledby="home-hub-todo">
        <h2 id="home-hub-todo" class="home-hub-block-title">Nadchodzące</h2>
        @if(count($todos) === 0)
            <p class="home-hub-empty">Nic pilnego — zerknij na tablicę albo
                <a href="{{ route('tournaments.index') }}">przeglądaj turnieje</a>.
            </p>
        @else
            <div class="home-hub-actions">
                @foreach($todos as $todo)
                    <a
                        href="{{ $todo['url'] }}"
                        class="home-hub-action home-hub-action--{{ $todo['kind'] }} {{ ! empty($todo['accent']) ? 'home-hub-action--accent' : '' }}"
                        data-kind="{{ $todo['kind'] }}"
                    >
                        <span class="home-hub-action-text">
                            <span class="home-hub-action-kind">{{ $todo['kindLabel'] ?? '' }}</span>
                            <span class="home-hub-action-label">{{ $todo['label'] }}</span>
                            @if(($todo['meta'] ?? '') !== '')
                                <span class="home-hub-action-meta home-hub-action-meta--block">{{ $todo['meta'] }}</span>
                            @endif
                        </span>
                        @if(! empty($todo['badge']))
                            <span class="home-hub-action-badge">{{ $todo['badge'] }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    @if($playerId !== null)
        <section class="home-hub-block" aria-labelledby="home-hub-history">
            <h2 id="home-hub-history" class="home-hub-block-title">Historia meczów</h2>
            @include('players.partials.game-history', ['showHeading' => false])
        </section>
    @endif

    <section class="home-hub-block" aria-labelledby="home-hub-places">
        <div class="home-hub-block-head">
            <h2 id="home-hub-places" class="home-hub-block-title">Gdzie gram</h2>
            @if($placesTotal > 0)
                <a href="{{ route('me.index') }}" class="home-hub-more">Wszystkie</a>
            @endif
        </div>

        @if(count($places) === 0)
            <p class="home-hub-empty">
                Nie jesteś jeszcze w żadnej organizacji ani turnieju.
                <a href="{{ route('tournaments.index') }}">Zobacz turnieje</a>
                albo
                <a href="{{ route('players.search') }}">szukaj graczy</a>.
            </p>
        @else
            <ul class="home-hub-places">
                @foreach($places as $place)
                    <li>
                        <a
                            href="{{ $place['url'] }}"
                            class="home-hub-place home-hub-place--{{ $place['kind'] }}"
                            data-kind="{{ $place['kind'] }}"
                        >
                            <span class="home-hub-place-text">
                                <span class="home-hub-place-kind">{{ $place['kindLabel'] }}</span>
                                <span class="home-hub-place-label">{{ $place['label'] }}</span>
                                @if(($place['meta'] ?? '') !== '')
                                    <span class="home-hub-place-meta">{{ $place['meta'] }}</span>
                                @endif
                            </span>
                            <span class="home-hub-place-chevron" aria-hidden="true">›</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
