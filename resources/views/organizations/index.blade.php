@extends('layouts.app')

@section('title', 'Organizacje')

@section('content')

    <x-catalog-index
        :items="$items"
        :has-more="$hasMore"
        :url="route('organizations.index')"
        kind="organization"
        heading="Organizacje"
        lead="Kluby i struktury, które prowadzą sezony, turnieje i rankingi."
        placeholder="Nazwa organizacji…"
        empty-title="Brak organizacji na liście"
        empty-description="Gdy pojawią się publiczne organizacje, zobaczysz je tutaj. Masz prawo tworzenia? Dodaj pierwszą i zaproś graczy."
        :query="$query"
        :summary="$summary"
        :page="$page"
        :sort="$sort"
        :create-url="auth()->check() && auth()->user()->can_create_organizations ? route('organizations.create') : null"
        create-label="Dodaj organizację"
    />

@endsection
