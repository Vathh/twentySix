<?php

namespace Tests\Feature;

use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlayHubWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_open_play_hub_and_wolna_gra(): void
    {
        $this->get(route('play.hub'))->assertOk();
        $this->get(route('play.training.setup'))->assertOk();
        $this->get(route('play.training.score'))->assertOk();
    }

    public function test_guest_cannot_open_quick_or_league(): void
    {
        $this->get(route('play.quick.lobby'))->assertRedirect();
        $this->get(route('play.league.index'))->assertRedirect();
        $this->get(route('play.training.home'))->assertRedirect();
    }

    public function test_auth_user_can_open_play_surfaces(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('play.hub'))->assertOk();
        $this->get(route('play.quick.lobby'))->assertOk();
        $this->get(route('play.league.index'))->assertOk();
        $this->get(route('play.training.home'))->assertOk();
        $this->get(route('play.training.exercise', 'loose_throws'))->assertOk();
        $this->get(route('play.training.challenge', 1))->assertOk();
        $this->get(route('play.training.exercise', '4'))
            ->assertRedirect(route('play.training.challenge', 4));
    }
}
