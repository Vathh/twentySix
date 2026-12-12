<footer class="site-footer text-text-muted py-3 text-center text-xs">
    <p class="flex flex-wrap items-center justify-center gap-x-1 gap-y-1">
        <a href="{{ route('pages.privacy') }}" class="text-accent hover:underline">Polityka prywatności</a>
        <span aria-hidden="true"> · </span>
        <a href="{{ route('pages.terms') }}" class="text-accent hover:underline">Regulamin</a>
        @if(config('mobile.apk_download_url'))
            <span aria-hidden="true"> · </span>
            <a
                href="{{ \App\Support\MobileApkDownloadUrl::href(config('mobile.apk_download_url')) }}"
                class="text-accent hover:underline"
                target="_blank"
                rel="noopener noreferrer"
            >Pobierz aplikację</a>
        @endif
        @platformAdmin
            <span aria-hidden="true"> · </span>
            <a href="{{ route('dev.screen-map') }}" class="text-accent hover:underline">Dev · mapa</a>
        @endplatformAdmin
        <span aria-hidden="true"> · </span>
        <span>&copy; {{ date('Y') }} twentySix</span>
    </p>
</footer>
