<?php

namespace App\Services\GameScoring;

use App\Domain\GameScoring\VisitRecorder;
use App\Models\Game\Game;
use App\Models\Game\GameLeg;
use App\Models\League\LeagueGame;
use App\Models\PlayoffGame\PlayoffGame;
use App\Models\QuickGame\QuickGame;
use App\Repositories\Game\GameLegPlayerStatRepository;
use App\Repositories\Game\GameLegRepository;
use App\Repositories\Game\GameVisitRepository;
use App\Support\GameScoring\GameScoringContext;
use App\Support\GameScoring\GameStatisticsCalculator;
use App\Support\GameScoring\ScoringStateContract;

class GameScoringStateBuilder
{
    public function __construct(
        private GameLegRepository $gameLegRepository,
        private GameVisitRepository $gameVisitRepository,
        private GameLegPlayerStatRepository $gameLegPlayerStatRepository,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(GameScoringContext $context, Game|PlayoffGame|QuickGame|LeagueGame $game): array
    {
        $legs = $this->gameLegRepository->getForContext($context);
        $legIds = $legs->pluck('id')->all();
        $allVisits = $this->gameVisitRepository->getActiveForGameLegs($legIds);
        $allLegStats = $this->gameLegPlayerStatRepository->getForLegIds($legIds);

        $openLeg = $legs->first(fn (GameLeg $leg) => $leg->isOpen());

        $player1MatchScore = (int) ($game->player1_score ?? 0);
        $player2MatchScore = (int) ($game->player2_score ?? 0);
        $isSingleSet = $context->matchFormat->isSingleSet();

        $players = [
            $this->buildPlayerState(
                $context->player1Id,
                $game->player1?->name ?? 'Gracz 1',
                $openLeg,
                $allVisits,
                $allLegStats,
                $context,
                $isSingleSet ? $player1MatchScore : (int) ($game->player1_legs_in_set ?? 0),
                $isSingleSet ? 0 : $player1MatchScore,
            ),
            $this->buildPlayerState(
                $context->player2Id,
                $game->player2?->name ?? 'Gracz 2',
                $openLeg,
                $allVisits,
                $allLegStats,
                $context,
                $isSingleSet ? $player2MatchScore : (int) ($game->player2_legs_in_set ?? 0),
                $isSingleSet ? 0 : $player2MatchScore,
            ),
        ];

        $playerIds = [$context->player1Id, $context->player2Id];
        $status = $game->status instanceof \BackedEnum ? $game->status->value : (string) $game->status;
        $legOpenerIndex = 0;
        if ($openLeg) {
            $legOpenerIndex = VisitRecorder::legOpenerIndexForLeg(
                $allVisits,
                $playerIds,
                (int) $openLeg->id,
                (int) $openLeg->leg_number,
            );
        } elseif ($status !== 'finished' && $legs->isNotEmpty()) {
            $legOpenerIndex = VisitRecorder::legOpenerIndexForLeg(
                $allVisits,
                $playerIds,
                null,
                $legs->count() + 1,
            );
        }

        $finishedLegs = $legs->whereNotNull('finished_at')->values();
        $lastFinished = $finishedLegs->sortByDesc('leg_number')->first();
        $lastLegClose = null;
        if ($lastFinished instanceof GameLeg && $lastFinished->close_reason) {
            $winnerId = $lastFinished->winner_id ? (int) $lastFinished->winner_id : null;
            $lastLegClose = [
                'reason' => $lastFinished->close_reason,
                'winnerId' => $winnerId,
                'loserId' => $winnerId === $context->player1Id
                    ? $context->player2Id
                    : ($winnerId === $context->player2Id ? $context->player1Id : null),
                'legId' => (int) $lastFinished->id,
                'legNumber' => (int) $lastFinished->leg_number,
            ];
        }

        return ScoringStateContract::enrichH2h([
            'stateVersion' => $this->gameVisitRepository->scoringStateVersionForGameLegs($legIds),
            'legOpenerIndex' => $legOpenerIndex,
            'game' => [
                'id' => $context->gameId,
                'kind' => $context->kind->value,
                'status' => $status,
                'tournamentId' => $context->tournamentId,
                'startingScore' => $context->startingScore(),
                'player1LegsWon' => $isSingleSet ? $player1MatchScore : (int) ($game->player1_legs_in_set ?? 0),
                'player2LegsWon' => $isSingleSet ? $player2MatchScore : (int) ($game->player2_legs_in_set ?? 0),
                'player1SetsWon' => $isSingleSet ? 0 : $player1MatchScore,
                'player2SetsWon' => $isSingleSet ? 0 : $player2MatchScore,
                'player1LegsInSet' => (int) ($game->player1_legs_in_set ?? 0),
                'player2LegsInSet' => (int) ($game->player2_legs_in_set ?? 0),
                'currentSetNumber' => (int) ($game->current_set_number ?? 1),
                'matchFormat' => $context->matchFormat->toArray(),
            ],
            'players' => $players,
            'currentLeg' => $openLeg ? [
                'id' => $openLeg->id,
                'legNumber' => $openLeg->leg_number,
                'open' => true,
            ] : null,
            'legs' => $finishedLegs->map(fn (GameLeg $leg) => [
                'id' => $leg->id,
                'legNumber' => $leg->leg_number,
                'winnerId' => $leg->winner_id,
                'closeReason' => $leg->close_reason,
                'finishedAt' => $leg->finished_at?->toIso8601String(),
            ])->values()->all(),
            'lastLegClose' => $lastLegClose,
            'visits' => $openLeg
                ? $allVisits->where('game_leg_id', $openLeg->id)->map(
                    fn ($visit) => $this->serializeVisit($visit),
                )->values()->all()
                : [],
            'lastEvent' => $this->lastEventFromVisits($allVisits),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPlayerState(
        int $playerId,
        string $name,
        ?GameLeg $openLeg,
        $allVisits,
        $allLegStats,
        GameScoringContext $context,
        int $legsWonInSet,
        int $setsWon,
    ): array {
        $gameVisits = $allVisits->where('player_id', $playerId);
        $openLegVisits = $openLeg
            ? $gameVisits->where('game_leg_id', $openLeg->id)
            : collect();

        $remaining = VisitRecorder::remainingFromLegVisits($openLegVisits, $context->startingScore());

        $finishedLegs = $allVisits
            ->groupBy('game_leg_id')
            ->filter(function ($legVisits, $legId) use ($openLeg) {
                return $openLeg === null || (int) $legId !== (int) $openLeg->id;
            });

        $legByLegScores = [];
        $legsAverages = [];
        $dartsPerLeg = [];

        foreach ($finishedLegs as $legAllVisits) {
            $playerLegVisits = $legAllVisits->where('player_id', $playerId);
            if ($playerLegVisits->isEmpty()) {
                continue;
            }

            $scored = $playerLegVisits->where('bust', false);
            $legByLegScores[] = $scored->pluck('score')->values()->all();
            $avg = GameStatisticsCalculator::legAverage($playerLegVisits);
            if ($avg !== null) {
                $legsAverages[] = $avg;
            }

            $closed = $playerLegVisits->contains(fn ($v) => (bool) $v->closed_leg);
            if ($closed) {
                $darts = GameStatisticsCalculator::dartsThrown($playerLegVisits);
                if ($darts > 0) {
                    $dartsPerLeg[] = $darts;
                }
            }
        }

        return [
            'playerId' => $playerId,
            'name' => $name,
            'legsWon' => $context->matchFormat->isSingleSet() ? $legsWonInSet : $setsWon,
            'legsWonInSet' => $legsWonInSet,
            'setsWon' => $setsWon,
            'remaining' => $remaining,
            'dartsThrownInLeg' => GameStatisticsCalculator::dartsThrown($openLegVisits),
            'legAverage' => GameStatisticsCalculator::legAverage($openLegVisits),
            'gameAverage' => GameStatisticsCalculator::gameAverage($gameVisits),
            'firstNineAverage' => GameStatisticsCalculator::firstNineAverage($openLegVisits),
            'matchFirstNineAverage' => GameStatisticsCalculator::matchFirstNineAverage($gameVisits),
            'max180' => $gameVisits->where('bust', false)->filter(fn ($visit) => (int) $visit->score === 180)->count(),
            'doublePercent' => GameStatisticsCalculator::gameDoublePercent($allLegStats, $playerId),
            'legByLegScores' => $legByLegScores,
            'legsAverages' => $legsAverages,
            'dartsPerLeg' => $dartsPerLeg,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVisit(object $visit): array
    {
        return [
            'id' => $visit->id,
            'playerId' => $visit->player_id,
            'visitNumber' => $visit->visit_number,
            'score' => $visit->score,
            'remainingBefore' => $visit->remaining_before,
            'remainingAfter' => $visit->remaining_after,
            'dartsInVisit' => $visit->darts_in_visit,
            'closedLeg' => (bool) $visit->closed_leg,
            'bust' => (bool) $visit->bust,
        ];
    }

    /**
     * Ostatnia wizyta w całym meczu (także po zamknięciu lega) — overlay / callout.
     *
     * @return array<string, mixed>|null
     */
    private function lastEventFromVisits($allVisits): ?array
    {
        $last = $allVisits
            ->sortBy([
                ['id', 'asc'],
            ])
            ->last();

        if ($last === null) {
            return null;
        }

        $event = $this->serializeVisit($last);

        if ((bool) $last->closed_leg) {
            $event['legDarts'] = GameStatisticsCalculator::dartsThrown(
                $allVisits
                    ->where('game_leg_id', $last->game_leg_id)
                    ->where('player_id', $last->player_id)
            );
        }

        return $event;
    }
}
