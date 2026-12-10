<?php

namespace App\Http\Controllers;

use App\Services\Activity\FeedService;
use App\Services\Home\HomeHubService;
use App\Services\Landing\LandingPageService;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;

class PagesController extends Controller
{
    public function __construct(
        private FeedService $feed,
        private LandingPageService $landing,
        private HomeHubService $homeHub,
    ) {}

    public function showHomePage(): Factory|View|JsonResponse|Response
    {
        if (request()->expectsJson()) {
            abort_unless(Auth::check(), 401);

            return response()->json($this->feed->home(Auth::user(), request()->query('cursor')));
        }

        if (Auth::check()) {
            $layout = $this->resolveHomeLayout();

            return response()
                ->view('pages.home', [
                    'feed' => $this->feed->home(Auth::user(), null),
                    'hub' => $this->homeHub->forUser(Auth::user()),
                    'homeLayout' => $layout,
                ])
                ->cookie('home_layout', $layout, 60 * 24 * 30);
        }

        $highlights = $this->landing->highlights();

        return view('pages.home', [
            'feed' => null,
            'hub' => null,
            'homeLayout' => null,
            'landingTournaments' => $highlights['tournaments'],
            'landingOrganizations' => $highlights['organizations'],
        ]);
    }

    /**
     * Tymczasowy A/B: ?home=stack|split, potem cookie. Domyślnie stack.
     */
    private function resolveHomeLayout(): string
    {
        $fromQuery = request()->query('home');
        if (in_array($fromQuery, ['stack', 'split'], true)) {
            return $fromQuery;
        }

        $fromCookie = request()->cookie('home_layout');
        if (in_array($fromCookie, ['stack', 'split'], true)) {
            return $fromCookie;
        }

        return 'stack';
    }

    public function showLoginPage(): Response
    {
        return $this->noCacheView('pages.login');
    }

    public function showRegisterPage(): Response
    {
        return $this->noCacheView('pages.register');
    }

    public function showPrivacyPage(): View
    {
        return view('pages.privacy');
    }

    public function showTermsPage(): View
    {
        return view('pages.terms');
    }

    public function showVerifyEmailNoticePage(): Response
    {
        return $this->noCacheView('pages.verify-email-sent');
    }

    private function noCacheView(string $view): Response
    {
        return response()
            ->view($view)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function showTournamentsPage(): Factory|View
    {
        return view('tournament.tournaments');
    }

    public function showCheckoutWheel(): Factory|View
    {
        abort_unless(app()->environment('local'), 404);

        return view('dev.checkout-wheel');
    }

    public function showScreenMap(): Factory|View
    {
        abort_unless(Auth::check() && Auth::user()->isPlatformAdmin(), 404);

        $path = base_path('docs/screen-map.json');
        abort_unless(File::isFile($path), 404);

        /** @var array{version?: int|string, updated?: string, surfaces?: list<array<string, mixed>>} $map */
        $map = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);

        $platformFilter = request()->query('platform');
        if (! in_array($platformFilter, ['web', 'mobile'], true)) {
            $platformFilter = 'all';
        }

        $surfaces = collect($map['surfaces'] ?? [])
            ->when($platformFilter !== 'all', fn ($c) => $c->where('platform', $platformFilter))
            ->map(function (array $surface): array {
                $surface['href'] = $this->screenMapHref($surface);

                return $surface;
            });

        $grouped = $surfaces
            ->groupBy('platform')
            ->map(fn ($platformSurfaces) => $platformSurfaces->groupBy(fn ($s) => $s['group'] ?? 'Inne'));

        return view('dev.screen-map', [
            'map' => $map,
            'grouped' => $grouped,
            'platformFilter' => $platformFilter,
        ]);
    }

    /**
     * @param  array<string, mixed>  $surface
     */
    private function screenMapHref(array $surface): ?string
    {
        if (($surface['platform'] ?? null) !== 'web') {
            return null;
        }

        if (! ($surface['jumpable'] ?? false)) {
            return null;
        }

        $routeName = $surface['route_name'] ?? null;
        if (is_string($routeName) && $routeName !== '' && \Illuminate\Support\Facades\Route::has($routeName)) {
            try {
                return route($routeName);
            } catch (\Throwable) {
                // Route needs params — fall through to raw path if static.
            }
        }

        $route = $surface['route'] ?? null;
        if (! is_string($route) || $route === '' || str_contains($route, '{')) {
            return null;
        }

        return url($route);
    }
}
