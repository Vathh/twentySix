<?php

namespace App\Services\GameScoring;

use App\Domain\GameScoring\GameLegScoreValidator;
use App\Domain\GameScoring\MatchFormat;
use App\Enums\GameKind;
use App\Enums\GameStatus;
use App\Enums\TournamentStatus;
use App\Repositories\Game\GameRepository;
use App\Repositories\Player\PlayerRepository;
use App\Repositories\PlayoffGame\PlayoffGameRepository;
use App\Repositories\Tournament\TournamentRepository;
use App\Services\Activity\ActivityRecorder;
use App\Services\Badge\CareerBadgeService;
use App\Services\GroupStanding\GroupStandingService;
use App\Services\Player\PlayerOverviewService;
use App\Services\Player\PlayerStatsService;
use App\Services\PlayoffGame\PlayoffService;
use App\Services\Tournament\TournamentGroupMatrixLiveService;
use App\Services\Tournament\TournamentPlayoffBracketLiveService;
use App\Services\Tournament\TournamentResultService;
use App\Support\GameScoring\GameScoringContext;
use App\Support\Http\DomainExceptionHttp;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ponowne otwarcie ZAKOŃCZONEGO meczu turniejowego (grupa / playoff) z wynikiem częściowym (np. 3:0 → 2:1).
 *
 * Kasuje cały przebieg sędziowania (wizyty, legi, osiągnięcia, snapshoty), cofa tabele grup / awans w drabince,
 * zostawia mecz jako SCHEDULED bez zwycięzcy, ale z już wpisanym wynikiem. Silnik scoringu liczy legi z pól
 * player*_score (nie z wierszy game_legs), więc sędziowanie rusza od ustawionego wyniku.
 */
class GameReopenService
{
    public function __construct(
        private GameRepository $gameRepository,
        private PlayoffGameRepository $playoffGameRepository,
        private TournamentRepository $tournamentRepository,
        private PlayerRepository $playerRepository,
        private GameScoringWipeService $scoringWipeService,
        private GroupStandingService $groupStandingService,
        private PlayoffService $playoffService,
        private TournamentResultService $tournamentResultService,
        private TournamentGroupMatrixLiveService $groupMatrixLiveService,
        private TournamentPlayoffBracketLiveService $playoffBracketLiveService,
        private CareerBadgeService $careerBadgeService,
        private PlayerStatsService $playerStatsService,
        private PlayerOverviewService $playerOverviewService,
        private ActivityRecorder $activityRecorder,
    ) {}

    public function reopen(GameKind $kind, int $gameId, int $player1Score, int $player2Score): void
    {
        match ($kind) {
            GameKind::GROUP => $this->reopenGroup($gameId, $player1Score, $player2Score),
            GameKind::PLAYOFF => $this->reopenPlayoff($gameId, $player1Score, $player2Score),
            GameKind::QUICK, GameKind::LEAGUE => throw new DomainException(
                'Ponowne otwarcie dotyczy tylko meczów turniejowych.',
            ),
        };
    }

    private function reopenGroup(int $gameId, int $player1Score, int $player2Score): void
    {
        $game = $this->gameRepository->findModel($gameId);
        $this->assertFinished($game->status);

        if (! $game->player1_id || ! $game->player2_id) {
            throw new DomainException('Mecz nie ma przypisanych graczy.');
        }

        $tournamentId = (int) $game->tournament_id;
        $groupNumber = (int) $game->group_number;
        $player1Id = (int) $game->player1_id;
        $player2Id = (int) $game->player2_id;

        $tournament = $this->tournamentRepository->findModel($tournamentId);
        if (in_array($tournament->status, [TournamentStatus::PLAYOFF, TournamentStatus::FINISHED], true)) {
            throw new DomainException(
                'Nie można otworzyć meczu grupowego ponownie — turniej jest już w fazie playoff albo zakończony.',
                DomainExceptionHttp::UNPROCESSABLE,
            );
        }
        $this->playoffService->assertGroupCorrectionAllowed($tournamentId, $groupNumber);

        $format = MatchFormat::fromRecord($game);
        GameLegScoreValidator::assertPartialScore($player1Score, $player2Score, $format);

        $context = GameScoringContext::fromGroupGame($game);

        DB::transaction(function () use ($context, $game, $player1Score, $player2Score, $format, $tournamentId, $groupNumber) {
            $this->scoringWipeService->wipe($context, $game);
            $this->gameRepository->resetToScheduled(
                $game,
                $player1Score,
                $player2Score,
                $this->currentSetNumber($format, $player1Score, $player2Score),
            );
            $this->groupStandingService->recalculateGroupFromFinishedGames($tournamentId, $groupNumber);
        });

        $this->scoringWipeService->broadcastWiped($context);

        $fresh = $this->gameRepository->findModelOrNull($gameId);
        if ($fresh !== null) {
            $this->groupMatrixLiveService->pushFromGroupGame($fresh, true);
        }

        $this->playoffService->syncEarlyMainSlots($tournamentId, clearUnknownSlots: true);
        try {
            $this->playoffService->syncEarlyConsolationSlots($tournamentId);
        } catch (Throwable $e) {
            \Log::error('Consolation bracket sync failed', [
                'tournamentId' => $tournamentId,
                'error' => $e->getMessage(),
            ]);
        }

        $this->refreshPlayerDerivedData($tournamentId, $player1Id, $player2Id, false);
    }

    private function reopenPlayoff(int $gameId, int $player1Score, int $player2Score): void
    {
        $game = $this->playoffGameRepository->findModel($gameId);
        $this->assertFinished($game->status);

        if (! $game->player1_id || ! $game->player2_id) {
            throw new DomainException('Mecz playoff nie ma przypisanych graczy.');
        }

        $tournamentId = (int) $game->tournament_id;
        $player1Id = (int) $game->player1_id;
        $player2Id = (int) $game->player2_id;

        $tournament = $this->tournamentRepository->findModel($tournamentId);
        if ($tournament->status === TournamentStatus::FINISHED) {
            throw new DomainException(
                'Nie można otworzyć meczu ponownie — turniej jest zakończony.',
                DomainExceptionHttp::UNPROCESSABLE,
            );
        }

        $format = MatchFormat::fromRecord($game);
        GameLegScoreValidator::assertPartialScore($player1Score, $player2Score, $format);

        $domain = $this->playoffGameRepository->find($gameId);
        $context = GameScoringContext::fromPlayoffGame($game);

        DB::transaction(function () use ($context, $game, $domain, $player1Score, $player2Score, $format, $tournamentId, $player1Id, $player2Id) {
            // Najpierw sprawdzenie i cofnięcie awansu — rzuca, gdy kolejny mecz już wystartował.
            $this->playoffService->retractAdvancement($domain);
            $this->tournamentResultService->retractPlayoffGameResults($tournamentId, $player1Id, $player2Id);
            $this->scoringWipeService->wipe($context, $game);
            $this->playoffGameRepository->resetToScheduled(
                $game,
                $player1Score,
                $player2Score,
                $this->currentSetNumber($format, $player1Score, $player2Score),
            );
        });

        $this->scoringWipeService->broadcastWiped($context);
        $this->playoffBracketLiveService->pushTournament($tournamentId);

        $this->refreshPlayerDerivedData($tournamentId, $player1Id, $player2Id, true);
    }

    private function assertFinished(GameStatus $status): void
    {
        if ($status !== GameStatus::FINISHED) {
            throw new DomainException(
                'Ponownie otworzyć można tylko zakończony mecz.',
                DomainExceptionHttp::UNPROCESSABLE,
            );
        }
    }

    /**
     * Przy wielu setach wynik meczu to sety; kolejny set to liczba rozstrzygniętych setów + 1.
     */
    private function currentSetNumber(MatchFormat $format, int $player1Score, int $player2Score): int
    {
        return $format->isSingleSet() ? 1 : $player1Score + $player2Score + 1;
    }

    /**
     * Statystyki, osiągnięcia kariery i aktywność zależą od zakończonych meczów / wizyt — przelicz po wipe.
     */
    private function refreshPlayerDerivedData(int $tournamentId, int $player1Id, int $player2Id, bool $isPlayoff): void
    {
        foreach ([$player1Id, $player2Id] as $playerId) {
            $this->activityRecorder->syncPlayerFirst180($playerId);
        }

        $this->careerBadgeService->syncAfterTournamentGame($tournamentId, $player1Id, $player2Id, $isPlayoff);

        try {
            foreach ([$player1Id, $player2Id] as $playerId) {
                $player = $this->playerRepository->findById($playerId);
                if ($player !== null && $player->userId !== null) {
                    $this->playerStatsService->recalculateAndSave($player->id);
                }
            }
            $this->playerOverviewService->rebuildRegistered([$player1Id, $player2Id]);
        } catch (Throwable) {
            // Statystyki nie powinny blokować ponownego otwarcia meczu.
        }
    }
}
