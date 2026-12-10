<div class="home-auth home-auth--stack">
    @include('pages.partials.home-preview-switch')
    <div class="home-auth-inner">
        @include('pages.partials.home-hub', ['hub' => $hub])
        @include('pages.partials.home-feed-section', ['feed' => $feed])
    </div>
</div>
