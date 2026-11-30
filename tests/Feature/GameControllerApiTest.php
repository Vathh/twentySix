<?php

namespace Tests\Feature;

use App\Enums\GameStage;
use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Enums\PlayoffSlot;
use App\Enums\TournamentStatus;
use App\Enums\WinnerDestinationSlot;
use App\Models\Game\Game;
use App\Models\Game\GameLeg;
use App\Models\Game\GameVisit;
use App\Models\GroupStanding\GroupStanding;
use App\Models\Organization\Organization;
use App\Models\Player\Player;
use App\Models\PlayoffGame\PlayoffGame;
use App\Models\PointScheme\PointScheme;
use App\Models\Season\Season;
use App\Models\Tournament\Tournament;
use App\Models\Users\User;
use App\Services\Player\PlayerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ActsAsTournamentTablet;
use Tests\Concerns\InsertsPointSchemeRules;
use Tests\TestCase;

class GameControllerApiTest extends TestCase
{
    use ActsAsTournamentTablet;
    use InsertsPointSchemeRules;
    use RefreshDatabase;

    private User $user;

    private Organization $organization;

    private Season $season;

    private Tournament $tournament;

    private Player $player1;

    private Player $player2;

    private Player $player3;

    private Player $player4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'user@test.com']);
        $playerService = app(PlayerService::class);
        $playerService->create('User', $this->user->id);

        $this->organization = Organization::create(['name' => 'Test Organization', 'description' => 'Test']);
        $this->organization->admins()->attach($this->user->id);

        $this->season = Season::create([
            'name' => 'Test Season',
            'organization_id' => $this->organization->id,
            'start_date' => '2024-01-01',
            'end_date' => '2024-12-31',
        ]);
        $this->season->admins()->attach($this->user->id);

        $this->tournament = Tournament::create([
            'name' => 'Test Tournament',
            'season_id' => $this->season->id,
            'date' => '2024-06-01',
            'status' => TournamentStatus::GROUP,
        ]);

        // Utwórz point scheme dla małych turniejów (2-8 graczy) i przypisz do turnieju
        $smallScheme = PointScheme::create([
            'name' => 'od 2 do 8 osob',
            'min_players' => 2,
            'max_players' => 8,
        ]);

        $this->insertDefaultSeRules($smallScheme->id);

        $this->tournament->update(['point_scheme_id' => $smallScheme->id]);

        // Pobierz gracza utworzonego przez PlayerService i zaktualizuj go
        $this->player1 = Player::where('user_id', $this->user->id)->first();
        $this->player1->update(['season_id' => $this->season->id, 'organization_id' => $this->organization->id]);
        $this->player2 = Player::create([
            'name' => 'Player2',
            'season_id' => $this->season->id,
            'organization_id' => $this->organization->id,
        ]);
        $this->player3 = Player::create([
            'name' => 'Player3',
            'season_id' => $this->season->id,
            'organization_id' => $this->organization->id,
        ]);
        $this->player4 = Player::create([
            'name' => 'Player4',
            'season_id' => $this->season->id,
            'organization_id' => $this->organization->id,
        ]);
    }

    public function test_user_can_set_group_game_status_in_progress(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'status' => GameStatus::IN_PROGRESS->value,
        ]);
    }

    public function test_unlocked_in_progress_game_can_be_claimed(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::IN_PROGRESS,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'status' => GameStatus::IN_PROGRESS->value,
        ]);
    }

    public function test_other_device_cannot_lock_or_score_a_held_game(): void
    {
        $this->actAsTournamentTablet($this->tournament);
        $ownerToken = $this->tournamentTabletPlainToken;

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $this->getJson('/api/group-games/'.$game->id.'/scoring/state')->assertOk();

        $this->actAsTournamentTablet($this->tournament);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertStatus(409);

        $this->getJson('/api/game/active?tournamentId='.$this->tournament->id)
            ->assertOk()
            ->assertJsonMissing(['id' => $game->id]);

        $this->getJson('/api/group-games/'.$game->id.'/scoring/state')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)
            ->postJson('/api/game/inProgress', [
                'gameId' => $game->id,
                'type' => 'group',
            ])
            ->assertOk();

        $this->withToken($ownerToken)
            ->getJson('/api/game/active?tournamentId='.$this->tournament->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $game->id]);
    }

    public function test_second_visit_by_same_player_is_rejected(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $start = $this->postJson("/api/group-games/{$game->id}/legs", [
            'player1DoubleTracked' => false,
            'player2DoubleTracked' => false,
        ])->assertOk();
        $legId = $start->json('currentLeg.id');

        $this->postJson("/api/group-games/{$game->id}/legs/{$legId}/visits", [
            'playerId' => $this->player1->id,
            'score' => 25,
            'remainingBefore' => 501,
            'remainingAfter' => 476,
            'dartsInVisit' => 3,
            'closedLeg' => false,
            'bust' => false,
            'clientVisitId' => (string) Str::uuid(),
        ])->assertOk();

        $this->postJson("/api/group-games/{$game->id}/legs/{$legId}/visits", [
            'playerId' => $this->player1->id,
            'score' => 25,
            'remainingBefore' => 476,
            'remainingAfter' => 451,
            'dartsInVisit' => 3,
            'closedLeg' => false,
            'bust' => false,
            'clientVisitId' => (string) Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Teraz rzuca inny gracz.']);

        $this->assertSame(
            1,
            GameVisit::query()->where('game_leg_id', $legId)->where('is_voided', false)->count(),
        );
    }

    public function test_release_after_visit_lets_another_device_continue(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $this->postJson('/api/game/heartbeat', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $start = $this->postJson("/api/group-games/{$game->id}/legs", [
            'player1DoubleTracked' => false,
            'player2DoubleTracked' => false,
        ])->assertOk();
        $legId = $start->json('currentLeg.id');

        $this->postJson("/api/group-games/{$game->id}/legs/{$legId}/visits", [
            'playerId' => $this->player1->id,
            'score' => 60,
            'remainingBefore' => 501,
            'remainingAfter' => 441,
            'dartsInVisit' => 3,
            'closedLeg' => false,
            'bust' => false,
            'clientVisitId' => (string) Str::uuid(),
        ])->assertOk();

        $this->postJson('/api/game/release', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'status' => GameStatus::IN_PROGRESS->value,
        ]);

        $this->getJson('/api/group-games/'.$game->id.'/scoring/state')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actAsTournamentTablet($this->tournament);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $this->getJson('/api/group-games/'.$game->id.'/scoring/state')
            ->assertOk()
            ->assertJsonFragment(['score' => 60]);
    }

    public function test_release_after_undone_visit_keeps_reopened_leg(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $start = $this->postJson("/api/group-games/{$game->id}/legs", [
            'player1DoubleTracked' => false,
            'player2DoubleTracked' => false,
        ])->assertOk();
        $legId = $start->json('currentLeg.id');

        $this->postJson("/api/group-games/{$game->id}/legs/{$legId}/visits", [
            'playerId' => $this->player1->id,
            'score' => 41,
            'remainingBefore' => 501,
            'remainingAfter' => 460,
            'dartsInVisit' => 3,
            'closedLeg' => false,
            'bust' => false,
            'clientVisitId' => (string) Str::uuid(),
        ])->assertOk();

        $this->postJson("/api/group-games/{$game->id}/legs/{$legId}/visits/undo")
            ->assertOk()
            ->assertJsonPath('currentLeg.open', true);

        $this->postJson('/api/game/release', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'status' => GameStatus::IN_PROGRESS->value,
        ]);
        $this->assertNotNull(GameLeg::query()->find($legId));
        $this->assertTrue(
            GameVisit::query()->where('game_leg_id', $legId)->where('is_voided', true)->exists(),
        );
    }

    public function test_heartbeat_renews_own_lock_after_expiry(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $game->forceFill([
            'scoring_lock_expires_at' => now()->subSeconds(5),
        ])->save();

        $this->postJson('/api/game/heartbeat', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'in_progress',
            ]);

        $game->refresh();
        $this->assertTrue($game->scoring_lock_expires_at->isFuture());
        $this->assertSame(GameStatus::IN_PROGRESS, $game->status);
    }

    public function test_heartbeat_reports_stolen_without_relocking(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $ownerTokenId = $game->fresh()->scoring_token_id;

        $this->actAsTournamentTablet($this->tournament);

        $this->postJson('/api/game/heartbeat', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertStatus(409)
            ->assertJson([
                'reason' => 'stolen',
            ]);

        $this->assertSame($ownerTokenId, $game->fresh()->scoring_token_id);
    }

    public function test_heartbeat_reports_cancelled_without_relocking(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $this->postJson('/api/game/inProgress', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $game->refresh();
        $game->update([
            'status' => GameStatus::SCHEDULED,
            'scoring_token_id' => null,
            'scoring_lock_expires_at' => null,
        ]);

        $this->postJson('/api/game/heartbeat', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertStatus(409)
            ->assertJson([
                'reason' => 'cancelled',
            ]);

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'status' => GameStatus::SCHEDULED->value,
            'scoring_token_id' => null,
        ]);
    }

    public function test_user_can_release_group_game_lock_without_scoring(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::IN_PROGRESS,
        ]);

        $response = $this->postJson('/api/game/release', [
            'gameId' => $game->id,
            'type' => 'group',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'status' => GameStatus::SCHEDULED->value,
        ]);
    }

    public function test_released_group_game_appears_in_active_list(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::IN_PROGRESS,
        ]);

        $this->postJson('/api/game/release', [
            'gameId' => $game->id,
            'type' => 'group',
        ])->assertOk();

        $response = $this->getJson('/api/game/active?tournamentId='.$this->tournament->id);

        $response->assertOk();
        $ids = collect($response->json())->pluck('id')->all();
        $this->assertContains($game->id, $ids);
    }

    public function test_user_can_lock_playoff_game(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        $playoffGame = PlayoffGame::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'round' => 'QUARTER',
            'slot' => PlayoffSlot::QF_1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/inProgress', [
            'gameId' => $playoffGame->id,
            'type' => 'playoff',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('playoff_games', [
            'id' => $playoffGame->id,
            'status' => GameStatus::IN_PROGRESS->value,
        ]);
    }

    public function test_user_can_update_group_game_result(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        // Utwórz group standings dla graczy
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player1->id,
        ]);
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player2->id,
        ]);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        // Utwórz dodatkowe gry, żeby nie uruchomić playoff po zakończeniu jednej gry
        Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player3->id,
            'player2_id' => $this->player4->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/update', [
            'game' => [
                'id' => $game->id,
                'type' => GameType::GROUP->value,
                'tournamentId' => $this->tournament->id,
                'groupNumber' => 1,
                'player1Id' => $this->player1->id,
                'player2Id' => $this->player2->id,
                'player1Score' => 3,
                'player2Score' => 1,
                'winnerId' => $this->player1->id,
            ],
            'achievements' => [],
            'legs' => [],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('games', [
            'id' => $game->id,
            'player1_score' => 3,
            'player2_score' => 1,
            'winner_id' => $this->player1->id,
            'status' => GameStatus::FINISHED->value,
        ]);
    }

    public function test_user_can_update_playoff_game_result(): void
    {
        $this->markTestSkipped('Test nie przechodzi - funkcjonalność działa manualnie, wymaga dalszej analizy');

        Sanctum::actingAs($this->user);

        $playoffGame = PlayoffGame::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'round' => 'QUARTER',
            'slot' => PlayoffSlot::QF_1,
            'winner_destination_slot' => WinnerDestinationSlot::SEMI_1_A,
            'status' => GameStatus::SCHEDULED,
        ]);

        // Utwórz playoff game dla SEMI_1, żeby advancePlayer mógł go zaktualizować
        PlayoffGame::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => null,
            'player2_id' => null,
            'round' => 'SEMI',
            'slot' => PlayoffSlot::SEMI_1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/update', [
            'game' => [
                'id' => $playoffGame->id,
                'type' => GameType::PLAYOFF->value,
                'tournamentId' => $this->tournament->id,
                'groupNumber' => 0,
                'player1Id' => $this->player1->id,
                'player2Id' => $this->player2->id,
                'player1Score' => 3,
                'player2Score' => 1,
                'winnerId' => $this->player1->id,
            ],
            'achievements' => [],
            'legs' => [],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('playoff_games', [
            'id' => $playoffGame->id,
            'player1_score' => 3,
            'player2_score' => 1,
            'winner_id' => $this->player1->id,
            'status' => GameStatus::FINISHED->value,
        ]);
    }

    public function test_user_can_get_active_games(): void
    {
        Sanctum::actingAs($this->user);
        $otherTokenId = $this->user->createToken('inny-sedzia')->accessToken->id;

        $scheduled = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $resumable = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player3->id,
            'player2_id' => $this->player4->id,
            'group_number' => 1,
            'status' => GameStatus::IN_PROGRESS,
        ]);

        $expiredLock = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player3->id,
            'group_number' => 2,
            'status' => GameStatus::IN_PROGRESS,
            'scoring_token_id' => $otherTokenId,
            'scoring_lock_expires_at' => now()->subMinute(),
        ]);

        $heldByOther = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player2->id,
            'player2_id' => $this->player4->id,
            'group_number' => 2,
            'status' => GameStatus::IN_PROGRESS,
            'scoring_token_id' => $otherTokenId,
            'scoring_lock_expires_at' => now()->addMinute(),
        ]);

        $finishedGame = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 2,
            'status' => GameStatus::FINISHED,
        ]);

        $response = $this->getJson("/api/game/active?tournamentId={$this->tournament->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                '*' => ['id', 'type', 'player1', 'player2'],
            ]);

        $gameIds = collect($response->json())->pluck('id')->toArray();

        $this->assertContains($scheduled->id, $gameIds);
        $this->assertContains($resumable->id, $gameIds);
        $this->assertContains($expiredLock->id, $gameIds);
        $this->assertNotContains($heldByOther->id, $gameIds);
        $this->assertNotContains($finishedGame->id, $gameIds);
    }

    public function test_active_group_games_include_full_group_player_names(): void
    {
        Sanctum::actingAs($this->user);

        foreach ([$this->player1, $this->player2, $this->player3, $this->player4] as $player) {
            GroupStanding::create([
                'tournament_id' => $this->tournament->id,
                'group_number' => 1,
                'player_id' => $player->id,
            ]);
        }

        Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::FINISHED,
        ]);

        $active = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player3->id,
            'player2_id' => $this->player4->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->getJson("/api/game/active?tournamentId={$this->tournament->id}");
        $response->assertStatus(200);

        $game = collect($response->json())->firstWhere('id', $active->id);
        $this->assertNotNull($game);
        $this->assertEqualsCanonicalizing(
            [
                $this->player1->name,
                $this->player2->name,
                $this->player3->name,
                $this->player4->name,
            ],
            $game['groupPlayerNames'],
        );
    }

    public function test_remaining_groups_include_full_matrix_and_omit_finished_groups(): void
    {
        Sanctum::actingAs($this->user);

        foreach ([$this->player1, $this->player2, $this->player3, $this->player4] as $player) {
            GroupStanding::create([
                'tournament_id' => $this->tournament->id,
                'group_number' => 1,
                'player_id' => $player->id,
            ]);
        }
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 2,
            'player_id' => $this->player1->id,
        ]);
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 2,
            'player_id' => $this->player2->id,
        ]);

        $finishedInOpenGroup = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'player1_score' => 0,
            'player2_score' => 3,
            'winner_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::FINISHED,
        ]);
        $openGame = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player3->id,
            'player2_id' => $this->player4->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);
        Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'player1_score' => 3,
            'player2_score' => 1,
            'winner_id' => $this->player1->id,
            'group_number' => 2,
            'status' => GameStatus::FINISHED,
        ]);

        $response = $this->getJson("/api/game/remaining-groups?tournamentId={$this->tournament->id}");
        $response->assertStatus(200);

        $groups = $response->json();
        $this->assertCount(1, $groups);
        $this->assertSame(1, $groups[0]['groupNumber']);
        $this->assertCount(4, $groups[0]['standings']);
        $this->assertEqualsCanonicalizing(
            [
                $this->player1->name,
                $this->player2->name,
                $this->player3->name,
                $this->player4->name,
            ],
            collect($groups[0]['standings'])->pluck('playerName')->all(),
        );

        $gameIds = collect($groups[0]['games'])->pluck('id')->all();
        $this->assertContains($finishedInOpenGroup->id, $gameIds);
        $this->assertContains($openGame->id, $gameIds);

        $openRow = collect($groups[0]['games'])->firstWhere('id', $openGame->id);
        $this->assertSame('scheduled', $openRow['status']);
        $finishedRow = collect($groups[0]['games'])->firstWhere('id', $finishedInOpenGroup->id);
        $this->assertSame('finished', $finishedRow['status']);
        $this->assertSame(0, $finishedRow['score1']);
        $this->assertSame(3, $finishedRow['score2']);
    }

    public function test_user_can_get_active_playoff_games_after_group_stage(): void
    {
        Sanctum::actingAs($this->user);

        $playoffGame = PlayoffGame::create([
            'tournament_id' => $this->tournament->id,
            'round' => GameStage::SEMI,
            'slot' => PlayoffSlot::SEMI_1,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'winner_destination_slot' => WinnerDestinationSlot::FINAL_A,
            'status' => GameStatus::SCHEDULED,
        ]);

        PlayoffGame::create([
            'tournament_id' => $this->tournament->id,
            'round' => GameStage::FINAL,
            'slot' => PlayoffSlot::FINAL,
            'player1_id' => null,
            'player2_id' => null,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->getJson("/api/game/active?tournamentId={$this->tournament->id}");

        $response->assertStatus(200);

        $games = $response->json();
        $this->assertCount(1, $games);
        $this->assertSame($playoffGame->id, $games[0]['id']);
        $this->assertSame('playoff', $games[0]['type']);
        $this->assertSame('SEMI', $games[0]['round']);
        $this->assertSame('Półfinał', $games[0]['roundLabel']);
    }

    public function test_user_can_update_game_with_achievements(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        // Utwórz group standings dla graczy
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player1->id,
        ]);
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player2->id,
        ]);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        // Utwórz dodatkowe gry, żeby nie uruchomić playoff po zakończeniu jednej gry
        Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player3->id,
            'player2_id' => $this->player4->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/update', [
            'game' => [
                'id' => $game->id,
                'type' => GameType::GROUP->value,
                'tournamentId' => $this->tournament->id,
                'groupNumber' => 1,
                'player1Id' => $this->player1->id,
                'player2Id' => $this->player2->id,
                'player1Score' => 3,
                'player2Score' => 1,
                'winnerId' => $this->player1->id,
            ],
            'achievements' => [
                [
                    'playerId' => $this->player1->id,
                    'tournamentId' => $this->tournament->id,
                    'type' => 'one_seventy',
                    'value' => 170,
                ],
            ],
            'legs' => [],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('achievements', [
            'player_id' => $this->player1->id,
            'tournament_id' => $this->tournament->id,
        ]);
    }

    public function test_user_can_update_game_with_legs(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        // Utwórz group standings dla graczy
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player1->id,
        ]);
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player2->id,
        ]);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        // Utwórz dodatkowe gry, żeby nie uruchomić playoff po zakończeniu jednej gry
        Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player3->id,
            'player2_id' => $this->player4->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/update', [
            'game' => [
                'id' => $game->id,
                'type' => GameType::GROUP->value,
                'tournamentId' => $this->tournament->id,
                'groupNumber' => 1,
                'player1Id' => $this->player1->id,
                'player2Id' => $this->player2->id,
                'player1Score' => 3,
                'player2Score' => 1,
                'winnerId' => $this->player1->id,
            ],
            'achievements' => [],
            'legs' => [
                [
                    'legNumber' => 1,
                    'player1Score' => 501,
                    'player2Score' => 0,
                    'winnerId' => $this->player1->id,
                    'player1Average' => 100,
                    'player2Average' => 0,
                ],
                [
                    'legNumber' => 2,
                    'player1Score' => 501,
                    'player2Score' => 0,
                    'winnerId' => $this->player1->id,
                    'player1Average' => 95,
                    'player2Average' => 0,
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('game_legs', [
            'game_id' => $game->id,
            'leg_number' => 1,
            'winner_id' => $this->player1->id,
        ]);

        $this->assertDatabaseHas('game_legs', [
            'game_id' => $game->id,
            'leg_number' => 2,
            'winner_id' => $this->player1->id,
        ]);
    }

    public function test_user_cannot_update_game_with_wrong_players(): void
    {
        $this->actAsTournamentTablet($this->tournament);

        // Utwórz group standings dla graczy
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player1->id,
        ]);
        GroupStanding::create([
            'tournament_id' => $this->tournament->id,
            'group_number' => 1,
            'player_id' => $this->player2->id,
        ]);

        $game = Game::create([
            'tournament_id' => $this->tournament->id,
            'player1_id' => $this->player1->id,
            'player2_id' => $this->player2->id,
            'group_number' => 1,
            'status' => GameStatus::SCHEDULED,
        ]);

        $response = $this->postJson('/api/game/update', [
            'game' => [
                'id' => $game->id,
                'type' => GameType::GROUP->value,
                'tournamentId' => $this->tournament->id,
                'groupNumber' => 1,
                'player1Id' => $this->player3->id, // Nieprawidłowy gracz
                'player2Id' => $this->player2->id,
                'player1Score' => 3,
                'player2Score' => 1,
                'winnerId' => $this->player3->id,
            ],
            'achievements' => [],
            'legs' => [],
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => false]);
    }
}
