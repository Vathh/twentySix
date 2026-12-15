@extends('layouts.app')

@section('title', $organization ? $organization->name : 'Szczegóły')

@section('content')

    <div class="detail-layout">

        @organizationAdmin($organization)
            <aside class="admin-sidebar">
                <h2 class="admin-sidebar-title">⚙️ Zarządzanie organizacją</h2>

                <nav class="flex flex-col space-y-3">
                    <a href="{{ route('organizations.admins', $organization->id) }}" class="admin-sidebar-link">
                        💼 Administratorzy
                    </a>
                    <a href="{{ route('organizations.edit', ['organization' => $organization->id]) }}" class="admin-sidebar-link">
                        ✏️ Edytuj organizację
                    </a>
                    <a href="{{ route('organizations.point-scheme.edit', $organization->id) }}" class="admin-sidebar-link">
                        🏆 Punktacja turniejowa
                    </a>
                    <a href="{{ route('organizations.tournament-seasons.edit', $organization->id) }}" class="admin-sidebar-link">
                        🔀 Turnieje i sezony
                    </a>
                    <a href="{{ route('organizations.relatedUsers', $organization->id) }}" class="admin-sidebar-link">
                        👥 Członkowie
                    </a>
                    <a href="{{ route('organizations.guests', $organization->id) }}" class="admin-sidebar-link">
                        👤 Goście
                    </a>
                    <x-delete-application-entity
                        :action="route('organizations.destroy', $organization->id)"
                        :name="$organization->name"
                        label="organizację"
                        hint="Znikną też jej sezony, turnieje, ligi i sezony ligowe. Przez 90 dni przywrócić może je operator platformy."
                    />
                </nav>
            </aside>
        @endorganizationAdmin

        <div class="detail-main">
            <div class="detail-content">

                <nav class="place-bar" aria-label="Gdzie jesteś">
                    <div class="place-slot place-slot--organization is-current org-hero" aria-current="page">
                        <div class="org-hero-copy">
                            <span class="place-kind">Organizacja</span>
                            <h1 class="place-name">{{ $organization->name }}</h1>
                            @if(filled($organization->description))
                                <p class="place-lead org-hero-lead">{{ $organization->description }}</p>
                            @endif
                        </div>
                        <x-player-avatar :name="$organization->name" :avatar-url="$logoUrl" size="lg" />
                    </div>
                </nav>

                @php
                    $seasonCount = $seasons->count();
                    $leagueCount = $leagues->count();
                    $tournamentCount = $seasons->sum(fn ($season) => (int) ($season->tournamentCount ?? 0))
                        + count($oneOffTournaments);
                    $relatedUsersUrl = route('organizations.relatedUsers', $organization->id);
                    $guestsUrl = route('organizations.guests', $organization->id);
                @endphp
                <div class="place-facts place-facts--strip" role="group" aria-label="Podsumowanie organizacji">
                    <section class="place-fact-group">
                        <p class="place-fact-group-label">Daty</p>
                        <div class="place-fact-group-items">
                            <x-place-stat icon="calendar" label="Utworzono">{{ $organization->createdAt->locale(app()->getLocale())->translatedFormat('j F Y') }}</x-place-stat>
                            <x-place-stat icon="activity" label="Ostatnia aktywność">{{ $organization->getUpdatedAtFormatted() }}</x-place-stat>
                        </div>
                    </section>
                    <section class="place-fact-group">
                        <p class="place-fact-group-label">Rozgrywki</p>
                        <div class="place-fact-group-items place-fact-group-items--inline">
                            <x-place-stat icon="seasons" label="Sezony"><span class="score-num">{{ $seasonCount }}</span></x-place-stat>
                            <x-place-stat icon="leagues" label="Ligi"><span class="score-num">{{ $leagueCount }}</span></x-place-stat>
                            <x-place-stat icon="tournaments" label="Turnieje"><span class="score-num">{{ $tournamentCount }}</span></x-place-stat>
                        </div>
                    </section>
                    <section class="place-fact-group">
                        <p class="place-fact-group-label">Społeczność</p>
                        <div class="place-fact-group-items">
                            <x-people-counts
                                :related-count="$organization->relatedUserCount"
                                :guest-count="$organization->guestCount"
                                :related-url="$relatedUsersUrl"
                                :guests-url="$guestsUrl"
                            />
                        </div>
                    </section>
                </div>

                <div class="place-actions">
                    @auth
                        @if(!empty($follow['allowed']))
                            <form method="POST" action="{{ $follow['following']
                                ? route('organizations.unfollow', $organization->id)
                                : route('organizations.follow', $organization->id) }}">
                                @csrf
                                @if($follow['following'])
                                    @method('DELETE')
                                @endif
                                <button type="submit" class="btn-outline {{ $follow['following'] ? 'btn-outline-neutral' : 'btn-outline-accent' }}">
                                    <x-moderation-icon :name="$follow['following'] ? 'unfollow' : 'follow'" />{{ $follow['following'] ? 'Przestań obserwować' : 'Obserwuj' }}
                                </button>
                            </form>
                        @endif
                    @endauth

                    @if(Auth::check())
                        @if(!empty($join['alreadyMember']))
                            <p class="text-text-secondary text-sm m-0">Jesteś członkiem tej organizacji.</p>
                        @elseif(!empty($join['alreadyPending']))
                            <p class="text-text-secondary text-sm m-0">Zgłoszenie wysłane. Czekasz na decyzję organizatora.</p>
                        @elseif(!empty($join['hasInvitation']))
                            <p class="text-text-secondary text-sm m-0">Masz zaproszenie do tej organizacji.</p>
                        @elseif(!empty($join['canApply']))
                            <form method="POST" action="{{ route('organizations.join-requests.store', $organization->id) }}">
                                @csrf
                                <button type="submit" class="btn-outline btn-outline-accent">Zgłoś się</button>
                            </form>
                        @elseif(!empty($join['reason']))
                            <p class="text-text-secondary text-sm m-0">{{ $join['reason'] }}</p>
                        @endif
                    @else
                        <a href="{{ route('pages.loginPanel') }}" class="btn-outline btn-outline-accent">Zaloguj się, aby się zgłosić</a>
                    @endif
                </div>

                <x-section-head title="Sezony turniejowe" class="mt-8">
                    <x-slot:action>
                        @organizationAdmin($organization)
                            @if($seasons->isNotEmpty())
                                <x-add-action :href="route('seasons.create').'?organizationId='.$organization->id">Dodaj sezon</x-add-action>
                            @endif
                        @endorganizationAdmin
                    </x-slot:action>
                </x-section-head>
                @if($seasons->isEmpty())
                    <x-empty-state
                        class="!py-10"
                        title="Brak sezonów"
                        description="Sezon zbiera turnieje rozgrywane w jednym okresie."
                    >
                        @organizationAdmin($organization)
                            <x-add-action :href="route('seasons.create').'?organizationId='.$organization->id">Dodaj sezon</x-add-action>
                        @endorganizationAdmin
                    </x-empty-state>
                @else
                    <div class="place-grid">
                        @foreach($seasons as $season)
                            @php
                                $seasonMeta = collect([$season->getPlayDatesFormatted(), $season->tournamentCountLabel()])
                                    ->filter()
                                    ->implode(' · ');
                            @endphp
                            <x-place-card
                                kind="season"
                                :href="route('seasons.show', ['season' => $season->id])"
                                :name="$season->name"
                                :meta="$seasonMeta !== '' ? $seasonMeta : null"
                            />
                        @endforeach
                    </div>
                @endif

                <x-section-head title="Ligi" class="mt-12 mb-1">
                    <x-slot:action>
                        @organizationAdmin($organization)
                            @if($leagues->isNotEmpty())
                                <x-add-action :href="route('leagues.create', $organization->id)">Dodaj ligę</x-add-action>
                            @endif
                        @endorganizationAdmin
                    </x-slot:action>
                </x-section-head>
                <p class="text-text-muted text-sm mb-3">Piramida szczebli z sezonami ligowymi — osobno od sezonów turniejowych.</p>
                @if($leagues->isEmpty())
                    <x-empty-state
                        class="!py-10"
                        title="Brak lig"
                        description="Liga to piramida szczebli z własnymi sezonami ligowymi."
                    >
                        @organizationAdmin($organization)
                            <x-add-action :href="route('leagues.create', $organization->id)">Dodaj ligę</x-add-action>
                        @endorganizationAdmin
                    </x-empty-state>
                @else
                    <div class="place-grid">
                        @foreach($leagues as $league)
                            <x-place-card
                                kind="league"
                                :href="route('leagues.show', $league)"
                                :name="$league->name"
                                :meta="$league->divisions->count().' '.($league->divisions->count() === 1 ? 'szczebel' : 'szczeble')"
                            />
                        @endforeach
                    </div>
                @endif

                <x-section-head title="Turnieje jednorazowe" class="mt-12 mb-1">
                    <x-slot:action>
                        @organizationAdmin($organization)
                            @if($oneOffTournaments !== [])
                                <x-add-action :href="route('tournaments.create').'?organizationId='.$organization->id">Dodaj turniej</x-add-action>
                            @endif
                        @endorganizationAdmin
                    </x-slot:action>
                </x-section-head>
                <p class="text-text-muted text-sm mb-3">Pojedyncze turnieje tej organizacji — poza sezonem.</p>
                @if($oneOffTournaments === [])
                    <x-empty-state
                        class="!py-10"
                        title="Brak turniejów jednorazowych"
                        description="Turniej jednorazowy należy do organizacji, ale nie wchodzi do sezonu."
                    >
                        @organizationAdmin($organization)
                            <x-add-action :href="route('tournaments.create').'?organizationId='.$organization->id">Dodaj turniej</x-add-action>
                        @endorganizationAdmin
                    </x-empty-state>
                @else
                    <div class="place-grid">
                        @foreach($oneOffTournaments as $tournament)
                            <x-place-card
                                kind="tournament"
                                :href="route('tournaments.show', ['tournament' => $tournament['id']])"
                                :name="$tournament['name']"
                                :meta="$tournament['meta']"
                                :status-label="$tournament['statusLabel']"
                                :status-variant="$tournament['statusVariant']"
                                :visibility-label="$tournament['visibilityLabel'] ?? null"
                            />
                        @endforeach
                    </div>
                @endif

            </div>
        </div>

    </div>

@endsection
