@php
    /** @var list<array<string, mixed>> $landingTournaments */
    /** @var list<array<string, mixed>> $landingOrganizations */
    $landingTournaments = $landingTournaments ?? [];
    $landingOrganizations = $landingOrganizations ?? [];
    $hasLive = count($landingTournaments) > 0 || count($landingOrganizations) > 0;
@endphp

<section class="landing-section landing-live" aria-labelledby="landing-live-heading">
    <div class="landing-section-inner">
        <div class="landing-live-intro">
            <p class="landing-kicker">Na żywo</p>
            <h2 id="landing-live-heading" class="landing-title">Teraz w twentySix</h2>
            <p class="landing-text">
                Publiczne turnieje i organizacje — bez konta możesz przeglądać wyniki i rankingi.
            </p>
        </div>

        @if($hasLive)
            @if(count($landingTournaments) > 0)
                <div class="landing-live-block">
                    <div class="landing-live-heading-row">
                        <h3 class="landing-live-label">Turnieje</h3>
                        <a href="{{ route('tournaments.index') }}" class="landing-live-more">Wszystkie turnieje</a>
                    </div>
                    <ul class="landing-live-grid">
                        @foreach($landingTournaments as $item)
                            <li>
                                <a href="{{ $item['url'] }}" class="landing-live-card">
                                    <div class="landing-live-card-top">
                                        @if(!empty($item['context']))
                                            <p class="landing-live-context">{{ $item['context'] }}</p>
                                        @endif
                                        <span class="landing-live-badges">
                                            @if(!empty($item['status_label']))
                                                <span @class([
                                                    'inline-flex items-center gap-1',
                                                    'badge-planned' => ($item['status_variant'] ?? null) === 'planned',
                                                    'badge-status-live' => ($item['status_variant'] ?? null) === 'live',
                                                    'badge-finished' => ($item['status_variant'] ?? null) === 'finished',
                                                ])>
                                                    @if(($item['status_variant'] ?? null) === 'live')
                                                        <span class="place-live-dot" aria-hidden="true"></span>
                                                    @endif
                                                    {{ $item['status_label'] }}
                                                </span>
                                            @endif
                                        </span>
                                    </div>
                                    <p class="landing-live-name">{{ $item['name'] ?? $item['title'] }}</p>
                                    @if(!empty($item['meta']))
                                        <p class="landing-live-meta">{{ $item['meta'] }}</p>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(count($landingOrganizations) > 0)
                <div class="landing-live-block">
                    <div class="landing-live-heading-row">
                        <h3 class="landing-live-label">Organizacje</h3>
                        <a href="{{ route('organizations.index') }}" class="landing-live-more">Wszystkie organizacje</a>
                    </div>
                    <ul class="landing-live-grid">
                        @foreach($landingOrganizations as $item)
                            <li>
                                <a href="{{ $item['url'] }}" class="landing-live-card">
                                    <div class="landing-live-card-identity">
                                        @if(!empty($item['initials']))
                                            <span class="player-avatar player-avatar--sm">
                                                @if(!empty($item['logoUrl']))
                                                    <img src="{{ $item['logoUrl'] }}" alt="">
                                                @else
                                                    <span class="player-avatar-fallback">{{ $item['initials'] }}</span>
                                                @endif
                                            </span>
                                        @endif
                                        <p class="landing-live-name">{{ $item['name'] ?? $item['title'] }}</p>
                                    </div>
                                    @if(!empty($item['subtitle']))
                                        <p class="landing-live-meta">{{ $item['subtitle'] }}</p>
                                    @elseif(!empty($item['activity']))
                                        <p class="landing-live-meta">{{ $item['activity'] }}</p>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @else
            <div class="landing-live-empty">
                <p class="landing-text">
                    Gdy pojawią się publiczne turnieje i organizacje, zobaczysz je tutaj.
                </p>
                <div class="landing-inline-actions">
                    <a href="{{ route('tournaments.index') }}" class="btn btn-secondary">Przeglądaj turnieje</a>
                    <a href="{{ route('organizations.index') }}" class="btn btn-secondary">Organizacje</a>
                </div>
            </div>
        @endif
    </div>
</section>
