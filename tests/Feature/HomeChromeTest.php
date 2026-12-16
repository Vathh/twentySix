<?php

namespace Tests\Feature;

use App\Models\Users\User;
use App\Services\Player\PlayerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeChromeTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_home_shows_split_hub_feed_and_history(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Ala', $user->id);

        $html = $this->actingAs($user)->get(route('pages.home'))->assertOk()->getContent();

        $this->assertStringContainsString('home-auth--split', $html);
        $this->assertStringContainsString('home-signed', $html);
        $this->assertStringContainsString('Cześć, Ala', $html);
        $this->assertStringNotContainsString('>Strona główna</a>', $html);
        $this->assertStringContainsString('Nadchodzące', $html);
        $this->assertStringContainsString('Kartkówką z darta', $html);
        $this->assertStringContainsString('promo-kartkowka-16x9.jpg', $html);
        $this->assertStringContainsString('punktacja', $html);
        $this->assertStringContainsString('Szukaj w aplikacji', $html);
        $this->assertStringContainsString('site-header-atmosphere', $html);
        $this->assertStringContainsString('atmosphere-band.jpg', $html);
        $this->assertStringContainsString('dartboard-mark.svg', $html);
        $this->assertStringContainsString('Historia meczów', $html);
        $this->assertStringNotContainsString('Zagraj w aplikacji', $html);
        $this->assertStringNotContainsString('scorowanie', $html);
        $this->assertStringContainsString('Gdzie gram', $html);
        $this->assertStringContainsString('Z bańki', $html);
        $this->assertStringContainsString('Na razie cisza', $html);
        $this->assertStringContainsString('friends-rail', $html);
        $this->assertStringContainsString('Schowaj znajomych', $html);
        $this->assertStringNotContainsString('Znajomi (', $html);
        $this->assertStringNotContainsString('home-auth--stack', $html);
        $this->assertStringNotContainsString('Podgląd layoutu', $html);
        $this->assertStringNotContainsString('home-hub-action-label">Sędziowanie', $html);
        $this->assertStringNotContainsString('home-hub-action-label">Pobierz aplikację', $html);
    }

    public function test_signed_in_home_ignores_legacy_layout_query_and_cookie(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Bartek', $user->id);

        $html = $this->actingAs($user)
            ->withCookie('home_layout', 'stack')
            ->get(route('pages.home', ['home' => 'stack']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('home-auth--split', $html);
        $this->assertStringNotContainsString('home-auth--stack', $html);
        $this->assertStringNotContainsString('Podgląd layoutu', $html);
    }

    public function test_signed_in_home_preview_query_shows_live_pulse_and_ambience(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Celina', $user->id);

        $html = $this->actingAs($user)
            ->get(route('pages.home', [
                'ambience' => 'tournament_day',
                'live' => 1,
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('home-auth-shell--ambience-tournament_day', $html);
        $this->assertStringContainsString('home-live-pulse', $html);
        $this->assertStringContainsString('Na żywo', $html);
        $this->assertStringContainsString('Piątkowe Granie', $html);
    }

    public function test_guest_home_keeps_landing_without_hub(): void
    {
        $html = $this->get(route('pages.home'))->assertOk()->getContent();

        $this->assertStringContainsString('Organizacje, turnieje i aplikacja do scoringu', $html);
        $this->assertStringNotContainsString('friends-rail', $html);
        $this->assertStringNotContainsString('Podgląd layoutu', $html);
        $this->assertStringNotContainsString('home-auth--stack', $html);
        $this->assertStringNotContainsString('home-auth--split', $html);
        $this->assertStringNotContainsString('Z bańki', $html);
        $this->assertStringNotContainsString('site-header-atmosphere', $html);
        $this->assertStringNotContainsString('nav-atmosphere', $html);
    }

    public function test_guest_catalog_uses_atmosphere_nav(): void
    {
        $html = $this->get(route('tournaments.index'))->assertOk()->getContent();

        $this->assertStringContainsString('nav-atmosphere', $html);
        $this->assertStringContainsString('site-header-atmosphere', $html);
        $this->assertStringContainsString('atmosphere-band.jpg', $html);
    }

    public function test_signed_in_catalog_uses_atmosphere_nav(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Ewa', $user->id);

        $html = $this->actingAs($user)->get(route('tournaments.index'))->assertOk()->getContent();

        $this->assertStringContainsString('nav-atmosphere', $html);
        $this->assertStringContainsString('site-header-atmosphere', $html);
        $this->assertStringContainsString('atmosphere-band.jpg', $html);
        $this->assertStringNotContainsString('home-signed', $html);
    }

    public function test_guest_auth_keeps_bleed_nav_without_atmosphere(): void
    {
        $html = $this->get(route('pages.loginPanel'))->assertOk()->getContent();

        $this->assertStringContainsString('auth-page', $html);
        $this->assertStringNotContainsString('site-header-atmosphere', $html);
        $this->assertStringNotContainsString('nav-atmosphere', $html);
    }

    public function test_apk_download_lives_in_footer_not_hub(): void
    {
        config([
            'mobile.apk_download_url' => 'https://dartscore.studiokam.pl/downloads/twentysix-1.0.23.apk',
        ]);

        $user = User::factory()->create();
        app(PlayerService::class)->create('Darek', $user->id);

        $html = $this->actingAs($user)->get(route('pages.home'))->assertOk()->getContent();

        $this->assertStringContainsString('href="/downloads/twentysix-1.0.23.apk"', $html);
        $this->assertStringContainsString('>Pobierz aplikację</a>', $html);
        $this->assertStringNotContainsString('dartscore.studiokam.pl', $html);
        $this->assertStringNotContainsString('Pobierz aplikację mobilną', $html);

        $footerAt = strpos($html, 'site-footer');
        $downloadAt = strpos($html, '>Pobierz aplikację</a>');
        $this->assertNotFalse($footerAt);
        $this->assertNotFalse($downloadAt);
        $this->assertGreaterThan($footerAt, $downloadAt);
    }
}
