<?php

namespace Tests\Feature;

use App\Enums\GameStage;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\Organization\Organization;
use App\Models\Player\Player;
use App\Models\PointScheme\PointScheme;
use App\Models\Season\Season;
use App\Models\Tournament\Tournament;
use App\Models\Tournament\TournamentResult;
use App\Models\Users\User;
use App\Repositories\Stats\TournamentAggregateRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentSeasonMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_organization_admin_can_open_and_use_the_tool(): void
    {
        [, $organization, $season, $tournament] = $this->oneOffFinishedTournament();

        $this->get(route('organizations.tournament-seasons.edit', $organization))->assertForbidden();

        $stranger = User::factory()->create();
        $this->actingAs($stranger)
            ->get(route('organizations.tournament-seasons.edit', $organization))
            ->assertForbidden();
        $this->actingAs($stranger)
            ->post(route('organizations.tournament-seasons.attach', $organization), [
                'tournament_id' => $tournament->id,
                'season_id' => $season->id,
            ])
            ->assertForbidden();
    }

    public function test_admin_sees_one_off_tournaments_and_seasons(): void
    {
        [$admin, $organization, $season, $tournament] = $this->oneOffFinishedTournament();

        $this->actingAs($admin)
            ->get(route('organizations.tournament-seasons.edit', $organization))
            ->assertOk()
            ->assertSee($tournament->name)
            ->assertSee($season->name)
            ->assertSee('Przypisz do sezonu');
    }

    public function test_attach_moves_one_off_into_season_and_recalculates_points(): void
    {
        [$admin, $organization, $season, $tournament, $players] = $this->oneOffFinishedTournament();

        $this->actingAs($admin)
            ->post(route('organizations.tournament-seasons.attach', $organization), [
                'tournament_id' => $tournament->id,
                'season_id' => $season->id,
            ])
            ->assertRedirect(route('organizations.tournament-seasons.edit', $organization))
            ->assertSessionHas('success');

        $tournament->refresh();
        $this->assertSame($season->id, $tournament->season_id);
        $this->assertNull($tournament->organization_id);

        $results = TournamentResult::query()->where('tournament_id', $tournament->id)->get()->keyBy('player_id');
        foreach ($players as $player) {
            $this->assertSame($season->id, $results[$player->id]->season_id);
            $this->assertNotNull($results[$player->id]->points);
        }
        $this->assertGreaterThanOrEqual($results[$players[1]->id]->points, $results[$players[0]->id]->points);

        $totals = app(TournamentAggregateRepository::class)->getPointsByPlayerForTournaments([$tournament->id]);
        $this->assertSame((int) $results[$players[0]->id]->points, $totals[$players[0]->id]);
        $this->assertSame([$tournament->id], app(TournamentAggregateRepository::class)->getTournamentIdsForSeason($season->id));
    }

    public function test_attach_backfills_missing_point_scheme(): void
    {
        [$admin, $organization, $season, $tournament] = $this->oneOffFinishedTournament(pointSchemeId: null);

        $this->actingAs($admin)
            ->post(route('organizations.tournament-seasons.attach', $organization), [
                'tournament_id' => $tournament->id,
                'season_id' => $season->id,
            ])
            ->assertSessionHas('success');

        $tournament->refresh();
        $this->assertNotNull($tournament->point_scheme_id);
        $this->assertNotNull(
            TournamentResult::query()->where('tournament_id', $tournament->id)->where('place', 1)->value('points'),
        );
    }

    public function test_attach_rejects_season_of_another_organization(): void
    {
        [$admin, $organization, , $tournament] = $this->oneOffFinishedTournament();
        $otherSeason = Season::create([
            'name' => 'Obcy sezon',
            'organization_id' => Organization::create(['name' => 'Inna org', 'description' => ''])->id,
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31',
        ]);

        $this->actingAs($admin)
            ->post(route('organizations.tournament-seasons.attach', $organization), [
                'tournament_id' => $tournament->id,
                'season_id' => $otherSeason->id,
            ])
            ->assertSessionHas('error');

        $this->assertNull($tournament->fresh()->season_id);
    }

    public function test_attach_rejects_tournament_in_progress(): void
    {
        [$admin, $organization, $season, $tournament] = $this->oneOffFinishedTournament(status: TournamentStatus::PLAYOFF);

        $this->actingAs($admin)
            ->post(route('organizations.tournament-seasons.attach', $organization), [
                'tournament_id' => $tournament->id,
                'season_id' => $season->id,
            ])
            ->assertSessionHas('error');

        $this->assertNull($tournament->fresh()->season_id);
    }

    public function test_detach_returns_tournament_to_one_off_and_clears_points(): void
    {
        [$admin, $organization, $season, $tournament, $players] = $this->oneOffFinishedTournament();

        $this->actingAs($admin)->post(route('organizations.tournament-seasons.attach', $organization), [
            'tournament_id' => $tournament->id,
            'season_id' => $season->id,
        ]);

        $this->actingAs($admin)
            ->post(route('organizations.tournament-seasons.detach', $organization), [
                'tournament_id' => $tournament->id,
            ])
            ->assertRedirect(route('organizations.tournament-seasons.edit', $organization))
            ->assertSessionHas('success');

        $tournament->refresh();
        $this->assertNull($tournament->season_id);
        $this->assertSame($organization->id, $tournament->organization_id);

        $results = TournamentResult::query()->where('tournament_id', $tournament->id)->get();
        $this->assertCount(count($players), $results);
        foreach ($results as $result) {
            $this->assertNull($result->season_id);
            $this->assertNull($result->points);
            $this->assertNotNull($result->place);
        }
        $this->assertSame([], app(TournamentAggregateRepository::class)->getTournamentIdsForSeason($season->id));
    }

    public function test_detach_rejects_one_off_tournament(): void
    {
        [$admin, $organization, , $tournament] = $this->oneOffFinishedTournament();

        $this->actingAs($admin)
            ->post(route('organizations.tournament-seasons.detach', $organization), [
                'tournament_id' => $tournament->id,
            ])
            ->assertSessionHas('error');
    }

    /**
     * @return array{0: User, 1: Organization, 2: Season, 3: Tournament, 4: list<Player>}
     */
    private function oneOffFinishedTournament(
        ?int $pointSchemeId = -1,
        TournamentStatus $status = TournamentStatus::FINISHED,
    ): array {
        $admin = User::factory()->create(['can_create_organizations' => true]);
        Player::create(['name' => 'Admin org', 'user_id' => $admin->id]);
        $organization = Organization::create(['name' => 'Org sezon', 'description' => '']);
        $organization->admins()->attach($admin->id);

        $season = Season::create([
            'name' => 'Sezon docelowy',
            'organization_id' => $organization->id,
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31',
        ]);

        if ($pointSchemeId === -1) {
            $pointSchemeId = PointScheme::query()
                ->where('min_players', 4)
                ->where('max_players', 8)
                ->firstOrFail()
                ->id;
        }

        $tournament = Tournament::create([
            'name' => 'Turniej jednorazowy',
            'organization_id' => $organization->id,
            'date' => '2024-06-01',
            'status' => $status,
            'format' => TournamentFormat::GroupsPlayoff,
            'point_scheme_id' => $pointSchemeId,
        ]);

        $players = [];
        foreach (range(1, 4) as $place) {
            $player = Player::create(['name' => "G{$place}", 'organization_id' => $organization->id]);
            TournamentResult::create([
                'tournament_id' => $tournament->id,
                'player_id' => $player->id,
                'place' => $place,
                'elimination_stage' => $place <= 2 ? GameStage::FINAL : GameStage::SEMI,
            ]);
            $players[] = $player;
        }

        return [$admin, $organization, $season, $tournament, $players];
    }
}
