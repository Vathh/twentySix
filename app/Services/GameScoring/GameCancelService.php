<?php

namespace App\Services\GameScoring;

use App\Enums\GameKind;
use App\Enums\GameStatus;
use App\Enums\LeagueGameStatus;
use App\Repositories\Game\GameRepository;
use App\Repositories\League\LeagueGameRepository;
use App\Repositories\PlayoffGame\PlayoffGameRepository;
use App\Services\Tournament\TournamentGroupMatrixLiveService;
use App\Services\Tournament\TournamentPlayoffBracketLiveService;
use App\Support\GameScoring\GameScoringContext;
use App\Support\Http\DomainExceptionHttp;
use DomainException;
use Illuminate\Support\Facades\DB;

class GameCancelService
{
    public function __construct(
        private GameRepository $gameRepository,
        private PlayoffGameRepository $playoffGameRepository,
        private LeagueGameRepository $leagueGameRepository,
        private GameScoringWipeService $scoringWipeService,
        private TournamentGroupMatrixLiveService $groupMatrixLiveService,
        private TournamentPlayoffBracketLiveService $playoffBracketLiveService,
    ) {}

    public function cancel(GameKind $kind, int $gameId): void
    {
        match ($kind) {
            GameKind::GROUP => $this->cancelGroup($gameId),
            GameKind::PLAYOFF => $this->cancelPlayoff($gameId),
            GameKind::LEAGUE => $this->cancelLeague($gameId),
            GameKind::QUICK => throw new DomainException(
                'Anulowanie dotyczy tylko meczów turniejowych i ligowych.',
            ),
        };
    }

    private function cancelGroup(int $gameId): void
    {
        $game = $this->gameRepository->findModel($gameId);
        $this->assertTournamentCancellable($game->status);
        $context = GameScoringContext::fromGroupGame($game);

        DB::transaction(function () use ($context, $game) {
            $this->scoringWipeService->wipe($context, $game);
            $this->gameRepository->resetToScheduled($game);
        });

        $this->scoringWipeService->broadcastWiped($context);
        $fresh = $this->gameRepository->findModelOrNull($gameId);
        if ($fresh !== null) {
            $this->groupMatrixLiveService->pushFromGroupGame($fresh, false);
        }
    }

    private function cancelPlayoff(int $gameId): void
    {
        $game = $this->playoffGameRepository->findModel($gameId);
        $this->assertTournamentCancellable($game->status);
        $context = GameScoringContext::fromPlayoffGame($game);
        $tournamentId = (int) $game->tournament_id;

        DB::transaction(function () use ($context, $game) {
            $this->scoringWipeService->wipe($context, $game);
            $this->playoffGameRepository->resetToScheduled($game);
        });

        $this->scoringWipeService->broadcastWiped($context);
        $this->playoffBracketLiveService->pushTournament($tournamentId);
    }

    private function cancelLeague(int $gameId): void
    {
        $game = $this->leagueGameRepository->findForPlay($gameId);
        $this->assertLeagueCancellable($game->status);
        $context = GameScoringContext::fromLeagueGame($game);

        DB::transaction(function () use ($context, $game) {
            $this->scoringWipeService->wipe($context, $game);
            $this->leagueGameRepository->resetToScheduled($game);
        });

        $this->scoringWipeService->broadcastWiped($context);
    }

    private function assertTournamentCancellable(GameStatus $status): void
    {
        if ($status !== GameStatus::IN_PROGRESS) {
            throw new DomainException(
                'Anulować można tylko mecz w trakcie sędziowania.',
                DomainExceptionHttp::UNPROCESSABLE,
            );
        }
    }

    private function assertLeagueCancellable(LeagueGameStatus $status): void
    {
        if (! in_array($status, [LeagueGameStatus::IN_PROGRESS, LeagueGameStatus::LOBBY], true)) {
            throw new DomainException(
                'Anulować można tylko mecz w lobby albo w trakcie sędziowania.',
                DomainExceptionHttp::UNPROCESSABLE,
            );
        }
    }
}
