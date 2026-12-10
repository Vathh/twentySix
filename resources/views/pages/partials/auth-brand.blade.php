@props([
    'title',
    'lead' => null,
])

<div class="auth-brand">
    <img
        src="{{ asset('images/logotyp.svg') }}"
        alt=""
        class="auth-brand-mark"
        width="72"
        height="45"
        aria-hidden="true"
    >
    <h1 class="auth-title">{{ $title }}</h1>
    @if($lead)
        <p class="auth-lead">{{ $lead }}</p>
    @endif
</div>
