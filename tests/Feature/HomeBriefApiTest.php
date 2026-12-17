<?php

namespace Tests\Feature;

use App\Models\Users\User;
use App\Services\Player\PlayerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HomeBriefApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_fetch_home_brief(): void
    {
        $this->getJson('/api/home/brief')->assertUnauthorized();
    }

    public function test_signed_in_user_gets_player_name_and_invitation_count(): void
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create('Ada', $user->id);
        $user = $user->fresh();

        Sanctum::actingAs($user);

        $this->getJson('/api/home/brief')
            ->assertOk()
            ->assertJsonPath('playerName', 'Ada')
            ->assertJsonPath('invitationCount', 0);
    }
}
