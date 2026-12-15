@extends('layouts.app')

@section('title', 'Członkowie')

@section('content')
    <x-people-page
        title="Członkowie"
        kind="Członkowie"
        tone="league"
        :organization-name="$league->organization?->name"
        :organization-url="$league->organization ? route('organizations.show', $league->organization) : null"
        :league-name="$league->name"
        :league-url="route('leagues.show', $league)"
        lead="Konta, z których składasz szczeble."
    >
        <x-related-user-search
            :search-url="route('leagues.relatedUsers', $league)"
            :add-url="route('leagues.relatedUsers.add', $league)"
            :remove-url="route('leagues.relatedUsers.remove', $league)"
            :cancel-url-template="preg_replace('#/invitations/\d+/cancel$#', '/invitations/__ID__/cancel', route('leagues.relatedUsers.invitations.cancel', [$league, 0]))"
            :related="$relatedUsers"
            :pending="$pendingInvitations->map(fn ($invitation) => [
                'id' => $invitation->id,
                'name' => $invitation->userPlayer?->name ?? 'Brak nazwy',
            ])->values()->all()"
            add-label="Zaproś"
            empty-related="Brak członków w tej lidze."
        />
    </x-people-page>
@endsection
