<?php

namespace Tests\Feature;

use App\Models\Users\User;
use App\Services\Player\PlayerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeChromeTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_home_shows_hub_feed_and_preview_switch_in_stack(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Ala', $user->id);

        $html = $this->actingAs($user)->get(route('pages.home'))->assertOk()->getContent();

        $this->assertStringContainsString('home-auth--stack', $html);
        $this->assertStringContainsString('Cześć, Ala', $html);
        $this->assertStringContainsString('Zaproszenia', $html);
        $this->assertStringContainsString('Sędziowanie', $html);
        $this->assertStringContainsString('Pobierz aplikację mobilną', $html);
        $this->assertStringContainsString('Gdzie gram', $html);
        $this->assertStringContainsString('Z bańki', $html);
        $this->assertStringContainsString('Na razie cisza', $html);
        $this->assertStringContainsString('Podgląd layoutu', $html);
        $this->assertStringContainsString('friends-rail', $html);
        $this->assertStringContainsString('Schowaj znajomych', $html);
        $this->assertStringNotContainsString('Znajomi (', $html);

        $downloadAt = strpos($html, 'Pobierz aplikację mobilną');
        $feedAt = strpos($html, 'Z bańki');
        $this->assertNotFalse($downloadAt);
        $this->assertNotFalse($feedAt);
        $this->assertLessThan($feedAt, $downloadAt);
    }

    public function test_signed_in_home_split_layout_via_query(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Bartek', $user->id);

        $html = $this->actingAs($user)
            ->get(route('pages.home', ['home' => 'split']))
            ->assertOk()
            ->assertCookie('home_layout', 'split')
            ->getContent();

        $this->assertStringContainsString('home-auth--split', $html);
        $this->assertStringContainsString('Cześć, Bartek', $html);
        $this->assertStringContainsString('Z bańki', $html);
        $this->assertStringContainsString('Podgląd layoutu', $html);
    }

    public function test_signed_in_home_remembers_layout_cookie(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Celina', $user->id);

        $html = $this->actingAs($user)
            ->withCookie('home_layout', 'split')
            ->get(route('pages.home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('home-auth--split', $html);
    }

    public function test_guest_home_keeps_landing_without_hub_switch(): void
    {
        $html = $this->get(route('pages.home'))->assertOk()->getContent();

        $this->assertStringContainsString('Organizacje, turnieje i aplikacja do scoringu', $html);
        $this->assertStringNotContainsString('friends-rail', $html);
        $this->assertStringNotContainsString('Podgląd layoutu', $html);
        $this->assertStringNotContainsString('home-auth--stack', $html);
        $this->assertStringNotContainsString('Z bańki', $html);
    }

    public function test_hosted_apk_download_stays_on_the_current_site(): void
    {
        config([
            'mobile.apk_download_url' => 'https://dartscore.studiokam.pl/downloads/twentysix-1.0.23.apk',
        ]);

        $user = User::factory()->create();
        app(PlayerService::class)->create('Darek', $user->id);

        $html = $this->actingAs($user)->get(route('pages.home'))->assertOk()->getContent();

        $this->assertStringContainsString('href="/downloads/twentysix-1.0.23.apk"', $html);
        $this->assertStringNotContainsString('dartscore.studiokam.pl', $html);
    }
}
