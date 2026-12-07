<?php

namespace Tests\Feature;

use App\Enums\TournamentInvitationStatus;
use App\Enums\TournamentVisibility;
use App\Models\Organization\Organization;
use App\Models\Tournament\Tournament;
use App\Models\Tournament\TournamentInvitation;
use App\Models\Users\User;
use App\Services\Organization\OrganizationService;
use App\Services\Player\PlayerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TournamentVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_tournament_is_hidden_from_strangers_on_list_and_show(): void
    {
        [$admin, $organization, $tournament] = $this->createRestrictedTournament(
            TournamentVisibility::Organization,
            'Zamknięty org',
        );

        $member = User::factory()->create();
        app(PlayerService::class)->create('Członek', $member->id);
        $organization->relatedUsers()->attach($member->id);

        $stranger = User::factory()->create();
        app(PlayerService::class)->create('Obcy', $stranger->id);

        Sanctum::actingAs($stranger);
        $this->getJson('/api/tournaments')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Zamknięty org']);

        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertForbidden();

        Sanctum::actingAs($member);
        $this->getJson('/api/tournaments')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Zamknięty org']);

        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertOk()
            ->assertJsonPath('tournament.visibility', 'organization');

        Sanctum::actingAs($admin);
        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertOk();
    }

    public function test_invite_only_requires_pending_or_accepted_invitation(): void
    {
        [$admin, $organization, $tournament] = $this->createRestrictedTournament(
            TournamentVisibility::InviteOnly,
            'Tylko zaproszeni',
        );

        $invitee = User::factory()->create();
        app(PlayerService::class)->create('Zaproszony', $invitee->id);
        $organization->relatedUsers()->attach($invitee->id);

        Sanctum::actingAs($invitee);
        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertForbidden();

        TournamentInvitation::create([
            'tournament_id' => $tournament->id,
            'user_id' => $invitee->id,
            'invited_by' => $admin->id,
            'status' => TournamentInvitationStatus::PENDING,
        ]);

        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertOk()
            ->assertJsonPath('tournament.visibility', 'invite_only');
    }

    public function test_pending_join_request_does_not_unlock_show(): void
    {
        [$admin, , $tournament] = $this->createRestrictedTournament(
            TournamentVisibility::InviteOnly,
            'Kodowy',
        );

        $outsider = User::factory()->create();
        app(PlayerService::class)->create('Z kodem', $outsider->id);

        $tournament->join_code = 'ABCD12';
        $tournament->join_code_enabled = true;
        $tournament->save();

        Sanctum::actingAs($outsider);
        $this->postJson('/api/tournaments/join/ABCD12')
            ->assertOk();

        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertForbidden();

        Sanctum::actingAs($admin);
        $requestId = $tournament->joinRequests()->where('user_id', $outsider->id)->value('id');
        $this->postJson('/api/tournaments/'.$tournament->id.'/join-requests/'.$requestId.'/approve')
            ->assertOk();

        Sanctum::actingAs($outsider);
        $this->getJson('/api/tournaments/'.$tournament->id)
            ->assertOk();
    }

    public function test_guest_web_gets_403_for_restricted_tournament(): void
    {
        [, , $tournament] = $this->createRestrictedTournament(
            TournamentVisibility::Organization,
            'Bez gości',
        );

        Auth::logout();

        $this->get(route('tournaments.show', $tournament))
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Organization, 2: Tournament}
     */
    private function createRestrictedTournament(TournamentVisibility $visibility, string $name): array
    {
        $admin = User::factory()->create();
        app(PlayerService::class)->create('Admin', $admin->id);
        $organizationDomain = app(OrganizationService::class)->create('Klub', null, $admin->id);
        $organization = Organization::query()->findOrFail($organizationDomain->id);

        $this->actingAs($admin)
            ->post(route('tournaments.store'), [
                'organizationId' => $organization->id,
                'tournamentName' => $name,
                'date' => '2026-12-01',
                'visibility' => $visibility->value,
            ])
            ->assertRedirect();

        $tournament = Tournament::query()->where('name', $name)->firstOrFail();
        $this->assertSame($visibility, $tournament->visibility);

        return [$admin, $organization, $tournament];
    }
}
