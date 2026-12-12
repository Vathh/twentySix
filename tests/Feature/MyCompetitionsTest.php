<?php

namespace Tests\Feature;

use App\Enums\TournamentInvitationStatus;
use App\Enums\TournamentJoinRequestStatus;
use App\Enums\TournamentStatus;
use App\Models\League\League;
use App\Models\League\LeagueDivision;
use App\Models\League\LeagueDivisionMember;
use App\Models\Organization\Organization;
use App\Models\Player\Player;
use App\Models\Season\Season;
use App\Models\Tournament\Tournament;
use App\Models\Tournament\TournamentInvitation;
use App\Models\Tournament\TournamentJoinRequest;
use App\Models\Users\User;
use App\Services\Player\PlayerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MyCompetitionsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $name = 'Gracz'): User
    {
        $user = User::factory()->create();
        app(PlayerService::class)->create($name, $user->id);

        return $user->fresh();
    }

    public function test_guest_cannot_view_web_hub(): void
    {
        $this->get(route('me.index'))->assertRedirect('/login');
    }

    public function test_guest_cannot_fetch_api_hub(): void
    {
        $this->getJson('/api/me/competitions')->assertUnauthorized();
    }

    public function test_outsider_sees_empty_lists_on_web_and_api(): void
    {
        $outsider = $this->makeUser('Outsider');
        $this->seedForeignCompetition();

        $this->withoutVite();
        $this->actingAs($outsider)
            ->get(route('me.index'))
            ->assertOk()
            ->assertSee('Gdzie gram')
            ->assertSee('Nie masz teraz turnieju do rozegrania ani do prowadzenia.')
            ->assertSee('Nie jesteś powiązany z żadnym trwającym sezonem turniejowym.')
            ->assertSee('Nie jesteś w żadnej lidze piramidowej.')
            ->assertSee('Nie jesteś powiązany z żadną organizacją.')
            ->assertDontSee('Sezon A')
            ->assertDontSee('Liga A')
            ->assertDontSee('Org A');

        Sanctum::actingAs($outsider);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonPath('tournaments', [])
            ->assertJsonPath('seasons', [])
            ->assertJsonPath('leagues', [])
            ->assertJsonPath('organizations', [])
            ->assertJsonMissingPath('seasons.0.url');
    }

    public function test_org_admin_sees_organization_seasons_and_leagues_as_admin(): void
    {
        $admin = $this->makeUser('Admin');
        $org = Organization::create(['name' => 'Klub Admina', 'description' => 'Opis']);
        $org->admins()->attach($admin->id);
        $season = $this->createCurrentSeason($org, 'Sezon klubowy');
        $this->createLeague($org, 'Liga klubowa', 'Ekstraklasa');

        Sanctum::actingAs($admin);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonCount(1, 'seasons')
            ->assertJsonPath('seasons.0.id', $season->id)
            ->assertJsonPath('seasons.0.role', 'admin')
            ->assertJsonPath('seasons.0.roleLabel', 'Admin')
            ->assertJsonCount(1, 'leagues')
            ->assertJsonPath('leagues.0.role', 'admin')
            ->assertJsonPath('leagues.0.roleLabel', 'Admin')
            ->assertJsonCount(1, 'organizations')
            ->assertJsonPath('organizations.0.id', $org->id)
            ->assertJsonPath('organizations.0.role', 'admin')
            ->assertJsonMissingPath('organizations.0.url');

        $this->withoutVite();
        $this->actingAs($admin)
            ->get(route('me.index'))
            ->assertOk()
            ->assertSee('Sezon klubowy')
            ->assertSee('Liga klubowa')
            ->assertSee('Klub Admina')
            ->assertSee(route('seasons.show', $season), false)
            ->assertSee(route('organizations.show', $org), false);
    }

    public function test_related_org_member_sees_organization_but_not_unrelated_seasons(): void
    {
        $member = $this->makeUser('Skład');
        $org = Organization::create(['name' => 'Org składu', 'description' => '']);
        $org->relatedUsers()->attach($member->id);
        $this->createCurrentSeason($org, 'Sezon bez składu');

        Sanctum::actingAs($member);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonPath('seasons', [])
            ->assertJsonPath('leagues', [])
            ->assertJsonCount(1, 'organizations')
            ->assertJsonPath('organizations.0.role', 'member')
            ->assertJsonPath('organizations.0.roleLabel', 'Skład');
    }

    public function test_accepted_tournament_invitation_includes_season_pending_does_not(): void
    {
        $accepted = $this->makeUser('Zaakceptowany');
        $pending = $this->makeUser('Oczekujący');
        $org = Organization::create(['name' => 'Org turnieju', 'description' => '']);
        $season = $this->createCurrentSeason($org, 'Sezon turniejowy');
        $tournament = Tournament::create([
            'season_id' => $season->id,
            'name' => 'Open',
            'date' => '2026-03-01',
        ]);
        TournamentInvitation::create([
            'tournament_id' => $tournament->id,
            'user_id' => $accepted->id,
            'invited_by' => $accepted->id,
            'status' => TournamentInvitationStatus::ACCEPTED,
        ]);
        TournamentInvitation::create([
            'tournament_id' => $tournament->id,
            'user_id' => $pending->id,
            'invited_by' => $accepted->id,
            'status' => TournamentInvitationStatus::PENDING,
        ]);

        Sanctum::actingAs($accepted);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonCount(1, 'seasons')
            ->assertJsonPath('seasons.0.id', $season->id);

        Sanctum::actingAs($pending);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonPath('seasons', []);
    }

    public function test_league_player_sees_league_with_division_not_parent_organization(): void
    {
        $playerUser = $this->makeUser('Zawodnik');
        $player = Player::query()->where('user_id', $playerUser->id)->first();
        $org = Organization::create(['name' => 'Org ligi', 'description' => '']);
        $league = $this->createLeague($org, 'Pucharowa', '1. liga');
        $division = $league->divisions()->first();
        LeagueDivisionMember::create([
            'league_id' => $league->id,
            'league_division_id' => $division->id,
            'player_id' => $player->id,
        ]);

        Sanctum::actingAs($playerUser);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonPath('seasons', [])
            ->assertJsonCount(1, 'leagues')
            ->assertJsonPath('leagues.0.id', $league->id)
            ->assertJsonPath('leagues.0.divisionName', '1. liga')
            ->assertJsonPath('leagues.0.role', 'member')
            ->assertJsonPath('leagues.0.roleLabel', 'Zawodnik')
            ->assertJsonPath('organizations', []);
    }

    public function test_hub_lists_only_seasons_currently_in_progress(): void
    {
        $member = $this->makeUser('Sezonowy');
        $org = Organization::create(['name' => 'Org dat', 'description' => '']);
        $current = $this->createCurrentSeason($org, 'Sezon trwający');
        $finished = Season::create([
            'organization_id' => $org->id,
            'name' => 'Sezon zakończony',
            'start_date' => now()->subYear()->toDateString(),
            'end_date' => now()->subMonth()->toDateString(),
        ]);
        $upcoming = Season::create([
            'organization_id' => $org->id,
            'name' => 'Sezon przyszły',
            'start_date' => now()->addMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
        ]);
        foreach ([$current, $finished, $upcoming] as $season) {
            $tournament = Tournament::create([
                'season_id' => $season->id,
                'name' => 'Turniej '.$season->name,
                'date' => $season->start_date,
                'status' => $season->is($current) ? TournamentStatus::GROUP : TournamentStatus::FINISHED,
            ]);
            TournamentInvitation::create([
                'tournament_id' => $tournament->id,
                'user_id' => $member->id,
                'invited_by' => $member->id,
                'status' => TournamentInvitationStatus::ACCEPTED,
            ]);
        }

        Sanctum::actingAs($member);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonCount(1, 'seasons')
            ->assertJsonPath('seasons.0.id', $current->id)
            ->assertJsonPath('seasons.0.name', 'Sezon trwający')
            ->assertJsonCount(1, 'tournaments')
            ->assertJsonPath('tournaments.0.name', 'Turniej Sezon trwający')
            ->assertJsonPath('tournaments.0.role', 'member');

        $this->withoutVite();
        $this->actingAs($member)
            ->get(route('me.index'))
            ->assertOk()
            ->assertSee('Sezon trwający')
            ->assertSee('Turniej Sezon trwający')
            ->assertDontSee('Sezon zakończony')
            ->assertDontSee('Sezon przyszły')
            ->assertDontSee('Turniej Sezon zakończony')
            ->assertDontSee('Turniej Sezon przyszły');
    }

    public function test_hub_lists_pending_join_request_but_not_finished_tournament(): void
    {
        $applicant = $this->makeUser('Zgłaszający');
        $org = Organization::create(['name' => 'Klub zgłoszeń', 'description' => '']);
        $open = Tournament::create([
            'organization_id' => $org->id,
            'name' => 'Turniej otwarty',
            'date' => now()->addWeek()->toDateString(),
            'status' => TournamentStatus::CREATED,
            'join_code' => 'JOINCODE1',
        ]);
        $finished = Tournament::create([
            'organization_id' => $org->id,
            'name' => 'Turniej skończony',
            'date' => now()->subMonth()->toDateString(),
            'status' => TournamentStatus::FINISHED,
            'join_code' => 'JOINCODE2',
        ]);
        TournamentJoinRequest::create([
            'tournament_id' => $open->id,
            'user_id' => $applicant->id,
            'status' => TournamentJoinRequestStatus::PENDING,
        ]);
        TournamentJoinRequest::create([
            'tournament_id' => $finished->id,
            'user_id' => $applicant->id,
            'status' => TournamentJoinRequestStatus::PENDING,
        ]);
        TournamentInvitation::create([
            'tournament_id' => $finished->id,
            'user_id' => $applicant->id,
            'invited_by' => $applicant->id,
            'status' => TournamentInvitationStatus::ACCEPTED,
        ]);

        Sanctum::actingAs($applicant);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonCount(1, 'tournaments')
            ->assertJsonPath('tournaments.0.id', $open->id)
            ->assertJsonPath('tournaments.0.role', 'applicant')
            ->assertJsonPath('tournaments.0.roleLabel', 'Zgłoszenie');

        $this->withoutVite();
        $this->actingAs($applicant)
            ->get(route('me.index'))
            ->assertOk()
            ->assertSee('Turniej otwarty')
            ->assertSee('Zgłoszenie')
            ->assertDontSee('Turniej skończony');
    }

    public function test_hub_lists_open_tournaments_for_admin_and_accepted_player(): void
    {
        $admin = $this->makeUser('Prowadzący');
        $player = $this->makeUser('Grający');
        $pending = $this->makeUser('Czekający');
        $org = Organization::create(['name' => 'Klub wieczoru', 'description' => '']);
        $org->admins()->attach($admin->id);
        $oneOff = Tournament::create([
            'organization_id' => $org->id,
            'name' => 'Turniej na sali',
            'date' => now()->addDay()->toDateString(),
            'status' => TournamentStatus::GROUP,
        ]);
        $done = Tournament::create([
            'organization_id' => $org->id,
            'name' => 'Turniej archiwalny',
            'date' => now()->subMonth()->toDateString(),
            'status' => TournamentStatus::FINISHED,
        ]);
        $season = $this->createCurrentSeason($org, 'Sezon wieczoru');
        $seasonTournament = Tournament::create([
            'season_id' => $season->id,
            'name' => 'Otwarte',
            'date' => now()->toDateString(),
            'status' => TournamentStatus::CREATED,
        ]);
        TournamentInvitation::create([
            'tournament_id' => $seasonTournament->id,
            'user_id' => $player->id,
            'invited_by' => $admin->id,
            'status' => TournamentInvitationStatus::ACCEPTED,
        ]);
        TournamentInvitation::create([
            'tournament_id' => $seasonTournament->id,
            'user_id' => $pending->id,
            'invited_by' => $admin->id,
            'status' => TournamentInvitationStatus::PENDING,
        ]);

        Sanctum::actingAs($admin);
        $adminHub = $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonCount(2, 'tournaments')
            ->assertJsonPath('tournaments.0.name', 'Otwarte')
            ->assertJsonPath('tournaments.0.seasonName', 'Sezon wieczoru')
            ->assertJsonPath('tournaments.1.name', 'Turniej na sali')
            ->assertJsonPath('tournaments.1.role', 'admin')
            ->assertJsonPath('tournaments.1.roleLabel', 'Admin')
            ->assertJsonPath('tournaments.1.organizationName', 'Klub wieczoru')
            ->assertJsonPath('tournaments.1.statusLabel', 'Grupy')
            ->assertJsonMissingPath('tournaments.0.url');

        $this->assertNotContains($done->id, collect($adminHub->json('tournaments'))->pluck('id'));

        Sanctum::actingAs($player);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonCount(1, 'tournaments')
            ->assertJsonPath('tournaments.0.id', $seasonTournament->id)
            ->assertJsonPath('tournaments.0.role', 'member')
            ->assertJsonPath('tournaments.0.roleLabel', 'Zawodnik');

        Sanctum::actingAs($pending);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonPath('tournaments', []);

        $this->withoutVite();
        $this->actingAs($admin)
            ->get(route('me.index'))
            ->assertOk()
            ->assertSee('Turniej na sali')
            ->assertSee(route('tournaments.show', $oneOff), false)
            ->assertDontSee('Turniej archiwalny')
            ->assertDontSee('Załaduj więcej');
    }

    public function test_hub_puts_the_match_in_progress_ahead_of_a_newer_idle_tournament(): void
    {
        $admin = $this->makeUser('Aktywny');
        $org = Organization::create(['name' => 'Klub aktywności', 'description' => '']);
        $org->admins()->attach($admin->id);
        $format = \App\Domain\GameScoring\MatchFormat::default()->toDatabaseColumns();

        $idle = Tournament::create([
            'organization_id' => $org->id,
            'name' => 'Turniej cichy',
            'date' => now()->subDay()->toDateString(),
            'status' => TournamentStatus::CREATED,
        ]);
        $idle->forceFill([
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ])->save();

        $active = Tournament::create([
            'organization_id' => $org->id,
            'name' => 'Turniej grany',
            'date' => now()->subDays(10)->toDateString(),
            'status' => TournamentStatus::GROUP,
        ]);
        $active->forceFill([
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ])->save();

        $home = Player::create(['name' => 'Ala z meczu']);
        $away = Player::create(['name' => 'Bartek z meczu']);
        \App\Models\Game\Game::create(array_merge([
            'tournament_id' => $active->id,
            'player1_id' => $home->id,
            'player2_id' => $away->id,
            'group_number' => 1,
            'status' => \App\Enums\GameStatus::IN_PROGRESS,
            'player1_score' => 1,
            'player2_score' => 0,
        ], $format));

        foreach (['Turniej trzeci', 'Turniej czwarty'] as $offset => $name) {
            $extra = Tournament::create([
                'organization_id' => $org->id,
                'name' => $name,
                'date' => now()->subDays(20 + $offset)->toDateString(),
                'status' => TournamentStatus::CREATED,
            ]);
            $extra->forceFill([
                'created_at' => now()->subDays(20 + $offset),
                'updated_at' => now()->subDays(20 + $offset),
            ])->save();
        }

        Sanctum::actingAs($admin);
        $this->getJson('/api/me/competitions')
            ->assertOk()
            ->assertJsonPath('tournaments.0.name', 'Turniej grany')
            ->assertJsonPath('tournaments.1.name', 'Turniej cichy')
            ->assertJsonCount(4, 'tournaments');

        $this->withoutVite();
        $this->actingAs($admin)
            ->get(route('me.index'))
            ->assertOk()
            ->assertSeeInOrder(['Turniej grany', 'Turniej cichy', 'Turniej trzeci', 'Turniej czwarty'])
            ->assertSee('Załaduj więcej')
            ->assertSee('shown > 3', false);
    }

    private function seedForeignCompetition(): void
    {
        $org = Organization::create(['name' => 'Org A', 'description' => '']);
        $this->createCurrentSeason($org, 'Sezon A');
        $this->createLeague($org, 'Liga A', 'Ekstraklasa');
    }

    private function createCurrentSeason(Organization $organization, string $name): Season
    {
        return Season::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
        ]);
    }

    private function createLeague(Organization $organization, string $name, string $divisionName): League
    {
        $league = League::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'description' => '',
        ]);
        LeagueDivision::create([
            'league_id' => $league->id,
            'position' => 0,
            'name' => $divisionName,
            'capacity' => 8,
        ]);

        return $league->fresh('divisions');
    }
}
