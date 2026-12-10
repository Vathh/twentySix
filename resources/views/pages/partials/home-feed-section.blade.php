<section class="home-feed-section" aria-labelledby="home-feed-heading">
    <header class="home-feed-header">
        <h2 id="home-feed-heading" class="home-hub-block-title">Z bańki</h2>
        <p class="home-feed-sub">Historie znajomych i obserwowanych organizacji.</p>
    </header>
    <div class="home-feed-body">
        @include('pages.partials.feed', ['feed' => $feed])
    </div>
</section>
