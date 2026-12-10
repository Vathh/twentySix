@extends('layouts.app')

@section('title', 'Turnieje')

@section('content')

    <x-catalog-index
        :items="$items"
        :has-more="$hasMore"
        :url="route('tournaments.index')"
        kind="tournament"
        heading="Turnieje"
        lead="Śledź rozgrywki organizacji — od zaplanowanych wieczorów po wyniki na żywo."
        placeholder="Nazwa turnieju lub organizacji…"
        empty-title="Sala jeszcze pusta"
        empty-description="Gdy organizacje ogłoszą turnieje, pojawią się tutaj. Możesz też zajrzeć do organizacji i zobaczyć, gdzie gra się u Was."
        :query="$query"
        :summary="$summary"
        :page="$page"
        :sort="$sort"
        :status="$status"
        show-status-filter
        show-date-sort
    />

@endsection
