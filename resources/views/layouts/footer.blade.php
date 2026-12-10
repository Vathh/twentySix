<footer class="site-footer text-text-muted py-3 text-center text-xs">
    <p class="whitespace-nowrap">
        <a href="{{ route('pages.privacy') }}" class="text-accent hover:underline">Polityka prywatności</a>
        <span aria-hidden="true"> · </span>
        <a href="{{ route('pages.terms') }}" class="text-accent hover:underline">Regulamin</a>
        @platformAdmin
            <span aria-hidden="true"> · </span>
            <a href="{{ route('dev.screen-map') }}" class="text-accent hover:underline">Dev · mapa</a>
        @endplatformAdmin
        <span aria-hidden="true"> · </span>
        <span>&copy; {{ date('Y') }} twentySix</span>
    </p>
</footer>
