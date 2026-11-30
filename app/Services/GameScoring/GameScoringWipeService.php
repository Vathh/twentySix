<?php

namespace App\Services\GameScoring;

use App\Events\GameScoringCancelled;
use App\Repositories\Career\PlayerGameSnapshotRepository;
use App\Repositories\Game\GameLegPlayerStatRepository;
use App\Repositories\Game\GameLegRepository;
use App\Repositories\Game\GameVisitRepository;
use App\Services\Badge\BadgeAwardService;
use App\Support\GameScoring\GameScoringContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Kasuje cały przebieg sędziowania meczu (osiągnięcia, wizyty, statystyk legów, legi, snapshoty kariery).
 * Wspólne dla anulowania meczu w trakcie i ponownego otwarcia zakończonego meczu.
 */
class GameScoringWipeService
{
    public function __construct(
        private GameLegRepository $gameLegRepository,
        private GameVisitRepository $gameVisitRepository,
        private GameLegPlayerStatRepository $gameLegPlayerStatRepository,
        private PlayerGameSnapshotRepository $playerGameSnapshotRepository,
        private BadgeAwardService $badgeAwardService,
    ) {}

    public function wipe(GameScoringContext $context, Model $sourceable): void
    {
        $this->badgeAwardService->retractForGame($context->kind, $context->gameId);

        $legIds = $this->gameLegRepository->getForContext($context)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->gameVisitRepository->deleteForLegIds($legIds);
        $this->gameLegPlayerStatRepository->deleteForLegIds($legIds);
        $this->gameLegRepository->deleteForContext($context);
        $this->playerGameSnapshotRepository->deleteForSourceable($sourceable);
    }

    public function broadcastWiped(GameScoringContext $context): void
    {
        $run = static function () use ($context): void {
            broadcast(new GameScoringCancelled($context));
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($run);
        } else {
            $run();
        }
    }
}
