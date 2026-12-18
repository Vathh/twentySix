<section class="play-masthead" @isset($show) x-show="{{ $show }}" x-cloak @endisset>
    <img
        class="play-masthead-image"
        src="{{ $image }}"
        alt=""
    >
    <div class="play-masthead-shade"></div>
    <div class="play-masthead-copy">
        @isset($kicker)
            <p class="play-kicker">{{ $kicker }}</p>
        @endisset
        <h1>{{ $title }}</h1>
        @isset($lead)
            <p class="play-lead">{{ $lead }}</p>
        @endisset
    </div>
</section>
