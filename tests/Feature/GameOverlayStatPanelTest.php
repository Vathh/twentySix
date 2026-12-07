<?php

namespace Tests\Feature;

use App\Domain\GameScoring\MatchFormat;
use App\Enums\GameStatus;
use App\Enums\TournamentStatus;
use App\Events\GameOverlayStatPanelUpdated;
use App\Models\Game\GameLeg;
use App\Models\Game\GameVisit;
use App\Models\Player\Player;
use App\Models\PlayoffGame\PlayoffGame;
use App\Models\Tournament\Tournament;
use App\Models\Users\User;
use App\Services\Game\GameOverlayStatPanelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GameOverlayStatPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guest_cannot_open_overlay_controls(): void
    {
        $game = $this->playoffGame();

        $this->get(route('games.overlay-controls', ['type' => 'playoff', 'id' => $game->id]))
            ->assertRedirect();
    }

    public function test_non_admin_gets_403_on_overlay_controls(): void
    {
        $game = $this->playoffGame();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('games.overlay-controls', ['type' => 'playoff', 'id' => $game->id]))
            ->assertForbidden();
    }

    public function test_admin_can_open_overlay_controls_and_see_link_on_show(): void
    {
        [$admin, $game] = $this->playoffGameWithAdmin();

        $this->actingAs($admin)
            ->get(route('games.overlay-controls', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertSee('Sterownia Overlay OBS')
            ->assertSee('Lotki na lega')
            ->assertSee('Maxy (180)')
            ->assertSee('Ukryj')
            ->assertDontSee('Kopiuj link podsumowania');

        $this->actingAs($admin)
            ->get(route('games.show', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertSee('Sterownia overlay')
            ->assertSee('Kopiuj link podsumowania')
            ->assertSee(route('games.overlay-controls', ['type' => 'playoff', 'id' => $game->id]), false)
            ->assertSee(route('games.overlay-summary', ['type' => 'playoff', 'id' => $game->id]), false);
    }

    public function test_show_scoring_buckets_broadcasts_payload(): void
    {
        Event::fake([GameOverlayStatPanelUpdated::class]);
        [$admin, $game] = $this->playoffGameWithAdmin();
        $this->seedTwoFinishedLegs($game);

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_SCORING_BUCKETS,
            ])
            ->assertOk()
            ->assertJsonPath('action', 'show')
            ->assertJsonPath('type', 'scoring_buckets')
            ->assertJsonPath('panel.rows.0.label', '60+')
            ->assertJsonPath('panel.rows.0.left', 1)
            ->assertJsonPath('panel.rows.1.left', 2)
            ->assertJsonPath('panel.rows.2.left', 1)
            ->assertJsonPath('panel.rows.4.label', '180')
            ->assertJsonPath('panel.rows.4.left', 1)
            ->assertJsonPath('panel.rows.4.right', 0);

        Event::assertDispatched(GameOverlayStatPanelUpdated::class, function (GameOverlayStatPanelUpdated $event) use ($game) {
            return $event->broadcastAs() === 'overlay.stat_panel'
                && $event->payload['action'] === 'show'
                && $event->context->gameId === (int) $game->id;
        });
    }

    public function test_show_leg_darts_only_on_winner_side(): void
    {
        Event::fake([GameOverlayStatPanelUpdated::class]);
        [$admin, $game] = $this->playoffGameWithAdmin();
        $this->seedTwoFinishedLegs($game);

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_LEG_DARTS,
            ])
            ->assertOk()
            ->assertJsonPath('panel.legs.0.legNumber', 1)
            ->assertJsonPath('panel.legs.0.left', 15)
            ->assertJsonPath('panel.legs.0.right', null)
            ->assertJsonPath('panel.legs.1.legNumber', 2)
            ->assertJsonPath('panel.legs.1.left', null)
            ->assertJsonPath('panel.legs.1.right', 18);
    }

    public function test_show_checkouts_and_highest_include_below_100(): void
    {
        Event::fake([GameOverlayStatPanelUpdated::class]);
        [$admin, $game] = $this->playoffGameWithAdmin();
        $this->seedTwoFinishedLegs($game);

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_CHECKOUTS,
            ])
            ->assertOk()
            ->assertJsonPath('panel.left.0', 81)
            ->assertJsonPath('panel.right.0', 40);

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_HIGHEST_CHECKOUT,
            ])
            ->assertOk()
            ->assertJsonPath('panel.left.value', 81)
            ->assertJsonPath('panel.right.value', 40);
    }

    public function test_show_first_nine_and_hide(): void
    {
        Event::fake([GameOverlayStatPanelUpdated::class]);
        [$admin, $game] = $this->playoffGameWithAdmin();
        $this->seedTwoFinishedLegs($game);

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_FIRST_NINE,
            ])
            ->assertOk()
            ->assertJsonPath('type', 'first_nine')
            ->assertJsonPath('panel.left.display', '113.33')
            ->assertJsonPath('panel.right.display', '100.00');

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.hide', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertJsonPath('action', 'hide');

        Event::assertDispatched(GameOverlayStatPanelUpdated::class, function (GameOverlayStatPanelUpdated $event) {
            return ($event->payload['action'] ?? null) === 'hide';
        });
    }

    public function test_show_max_180_broadcasts_counts(): void
    {
        Event::fake([GameOverlayStatPanelUpdated::class]);
        [$admin, $game] = $this->playoffGameWithAdmin();
        $this->seedTwoFinishedLegs($game);

        $this->actingAs($admin)
            ->get(route('games.overlay-controls', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertSee('Maxy (180)');

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_MAX_180,
            ])
            ->assertOk()
            ->assertJsonPath('action', 'show')
            ->assertJsonPath('type', 'max_180')
            ->assertJsonPath('panel.title', 'Maxy')
            ->assertJsonPath('panel.left.value', 1)
            ->assertJsonPath('panel.right.value', 0);

        Event::assertDispatched(GameOverlayStatPanelUpdated::class, function (GameOverlayStatPanelUpdated $event) {
            return ($event->payload['type'] ?? null) === GameOverlayStatPanelService::TYPE_MAX_180
                && ($event->payload['panel']['left']['value'] ?? null) === 1;
        });
    }

    public function test_overlay_markup_includes_stat_panel_container(): void
    {
        $game = $this->playoffGame();

        $this->get(route('games.overlay', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertSee('game-overlay-stat-panel', false)
            ->assertDontSee('game-overlay-match-summary')
            ->assertSee('statPanel', false);
    }

    public function test_guest_can_view_live_match_summary_overlay(): void
    {
        $game = $this->playoffGame();
        $this->seedTwoFinishedLegs($game);

        $this->get(route('games.overlay-summary', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertSee('game-overlay-match-summary', false)
            ->assertSee('gameOverlaySummary', false)
            ->assertSee('Panel Alice')
            ->assertSee('Panel Bob');

        $response = $this->getJson(route('games.overlay-summary.state', ['type' => 'playoff', 'id' => $game->id]))
            ->assertOk()
            ->assertJsonPath('panel.score.left', 1)
            ->assertJsonPath('panel.score.right', 1)
            ->assertJsonPath('panel.rows.0.label', 'ŚREDNIA')
            ->assertJsonPath('panel.rows.1.label', 'NAJWYŻSZE ZAMKNIĘCIE')
            ->assertJsonPath('panel.rows.1.left', '81')
            ->assertJsonPath('panel.rows.1.right', '40')
            ->assertJsonPath('panel.rows.2.label', '60+')
            ->assertJsonPath('panel.rows.2.left', '5')
            ->assertJsonPath('panel.rows.3.left', '2')
            ->assertJsonPath('panel.rows.4.left', '1')
            ->assertJsonPath('panel.rows.5.left', '1');

        $meta = $response->json('panel.meta');
        $this->assertIsString($meta);
        $this->assertStringContainsString('Stat Panel Cup', $meta);
        $this->assertStringContainsString('FIRST TO', $meta);
    }

    public function test_operator_cannot_trigger_match_summary_via_sterownia(): void
    {
        [$admin, $game] = $this->playoffGameWithAdmin();

        $this->actingAs($admin)
            ->postJson(route('games.overlay-controls.show', ['type' => 'playoff', 'id' => $game->id]), [
                'type' => GameOverlayStatPanelService::TYPE_MATCH_SUMMARY,
            ])
            ->assertStatus(422);
    }

    /**
     * @return array{0: User, 1: PlayoffGame}
     */
    private function playoffGameWithAdmin(): array
    {
        $admin = User::factory()->create();
        $game = $this->playoffGame();
        $game->tournament->admins()->attach($admin->id);

        return [$admin, $game];
    }

    private function playoffGame(): PlayoffGame
    {
        $tournament = Tournament::create([
            'name' => 'Stat Panel Cup',
            'season_id' => null,
            'date' => '2024-06-01',
            'status' => TournamentStatus::PLAYOFF,
            'tournament_format' => 'double_elimination',
            'groups_count' => null,
            'playoff_bracket_size' => 4,
            'tablets_count' => 1,
        ]);

        $p1 = Player::create(['name' => 'Panel Alice']);
        $p2 = Player::create(['name' => 'Panel Bob']);
        $format = MatchFormat::default()->toDatabaseColumns();

        return PlayoffGame::create(array_merge([
            'tournament_id' => $tournament->id,
            'round' => 'W0',
            'slot' => 'W0-0',
            'player1_id' => $p1->id,
            'player2_id' => $p2->id,
            'status' => GameStatus::IN_PROGRESS,
            'player1_score' => 1,
            'player2_score' => 1,
        ], $format));
    }

    private function seedTwoFinishedLegs(PlayoffGame $game): void
    {
        $leg1 = GameLeg::create([
            'playoff_game_id' => $game->id,
            'leg_number' => 1,
            'started_at' => now()->subMinutes(10),
            'finished_at' => now()->subMinutes(8),
            'winner_id' => $game->player1_id,
        ]);
        $leg2 = GameLeg::create([
            'playoff_game_id' => $game->id,
            'leg_number' => 2,
            'started_at' => now()->subMinutes(7),
            'finished_at' => now()->subMinutes(5),
            'winner_id' => $game->player2_id,
        ]);

        // P1: 15 darts, checkout 81, first9 = (180+60+100)/9*3 = 113.33
        GameVisit::create([
            'game_leg_id' => $leg1->id,
            'player_id' => $game->player1_id,
            'visit_number' => 1,
            'score' => 180,
            'remaining_before' => 501,
            'remaining_after' => 321,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l1-1',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg1->id,
            'player_id' => $game->player1_id,
            'visit_number' => 2,
            'score' => 60,
            'remaining_before' => 321,
            'remaining_after' => 261,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l1-2',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg1->id,
            'player_id' => $game->player1_id,
            'visit_number' => 3,
            'score' => 100,
            'remaining_before' => 261,
            'remaining_after' => 161,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l1-3',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg1->id,
            'player_id' => $game->player1_id,
            'visit_number' => 4,
            'score' => 80,
            'remaining_before' => 161,
            'remaining_after' => 81,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l1-4',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg1->id,
            'player_id' => $game->player1_id,
            'visit_number' => 5,
            'score' => 81,
            'remaining_before' => 81,
            'remaining_after' => 0,
            'darts_in_visit' => 3,
            'closed_leg' => true,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l1-5',
        ]);
        // P2: 18 darts, checkout 40, first9 = 100.00
        GameVisit::create([
            'game_leg_id' => $leg2->id,
            'player_id' => $game->player2_id,
            'visit_number' => 1,
            'score' => 100,
            'remaining_before' => 501,
            'remaining_after' => 401,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l2-1',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg2->id,
            'player_id' => $game->player2_id,
            'visit_number' => 2,
            'score' => 100,
            'remaining_before' => 401,
            'remaining_after' => 301,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l2-2',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg2->id,
            'player_id' => $game->player2_id,
            'visit_number' => 3,
            'score' => 100,
            'remaining_before' => 301,
            'remaining_after' => 201,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l2-3',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg2->id,
            'player_id' => $game->player2_id,
            'visit_number' => 4,
            'score' => 80,
            'remaining_before' => 201,
            'remaining_after' => 121,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l2-4',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg2->id,
            'player_id' => $game->player2_id,
            'visit_number' => 5,
            'score' => 81,
            'remaining_before' => 121,
            'remaining_after' => 40,
            'darts_in_visit' => 3,
            'closed_leg' => false,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l2-5',
        ]);
        GameVisit::create([
            'game_leg_id' => $leg2->id,
            'player_id' => $game->player2_id,
            'visit_number' => 6,
            'score' => 40,
            'remaining_before' => 40,
            'remaining_after' => 0,
            'darts_in_visit' => 3,
            'closed_leg' => true,
            'bust' => false,
            'is_voided' => false,
            'client_visit_id' => 'sp-l2-6',
        ]);
    }
}
