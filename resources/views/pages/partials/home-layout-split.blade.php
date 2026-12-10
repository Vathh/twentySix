<div class="home-auth home-auth--split">
    @include('pages.partials.home-preview-switch')
    <div class="home-auth-inner home-split-grid">
        <div class="home-split-hub">
            @include('pages.partials.home-hub', ['hub' => $hub])
        </div>
        <div class="home-split-feed">
            @include('pages.partials.home-feed-section', ['feed' => $feed])
        </div>
    </div>
</div>
