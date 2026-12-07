<?php

namespace App\Services\GameScoring;

use App\Enums\GameKind;
use App\Enums\GameStatus;
use App\Models\Game\Game;
use App\Models\League\LeagueGame;
use App\Models\PlayoffGame\PlayoffGame;
use App\Models\QuickGame\QuickGame;
use App\Repositories\Game\GameLegPlayerStatRepository;
use App\Repositories\Game\GameLegRepository;
use App\Repositories\Game\GameRepository;
use App\Repositories\Game\GameVisitRepository;
use App\Repositories\League\LeagueGameRepository;
use App\Repositories\PlayoffGame\PlayoffGameRepository;
use App\Repositories\QuickGame\QuickGameFfaSessionRepository;
use App\Repositories\QuickGame\QuickGameFfaVisitRepository;
use App\Repositories\QuickGame\QuickGameRepository;
use App\Services\Game\HeadToHeadService;
use App\Services\Tournament\TournamentAccessService;
use App\Support\GameScoring\GameLegsSetGrouper;
use App\Support\GameScoring\GameScoringContext;
use App\Support\GameScoring\GameStatisticsCalculator;
use App\Support\GameScoring\H2hLegVisitRows;
use App\Support\Tournament\PlayoffRoundLabel;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class GameDetailService
{
    public function __construct(
        private GameRepository $gameRepository,
        private PlayoffGameRepository $playoffGameRepository,
        private QuickGameRepository $quickGameRepository,
        private LeagueGameRepository $leagueGameRepository,
        private GameLegRepository $gameLegRepository,
        private GameVisitRepository $gameVisitRepository,
        private GameLegPlayerStatRepository $gameLegPlayerStatRepository,
        private GameAuthorizationService $gameAuthorizationService,
        private QuickGameFfaSessionRepository $ffaSessionRepository,
        private QuickGameFfaVisitRepository $ffaVisitRepository,
        private HeadToHeadService $headToHeadService,
        private TournamentAccessService $tournamentAccessService,
    ) {}

    /**
     * Pełny detal (strona meczu) — wizyty + stats.
     *
     * @return array<string, mixed>
     */
    public function build(GameKind $kind, int $id): array
    {
        [$context, $game, $label, $subtitle, $backUrl] = $this->resolveDisplay($kind, $id);

        return $this->assemble($context, $game, $label, $subtitle, $backUrl, withVisitDetail: true);
    }

    /**
     * Ten sam detal co strona WWW, w kształcie JSON dla aplikacji.
     *
     * @return array<string, mixed>
     */
    public function buildForApi(GameKind $kind, int $id): array
    {
        $payload = GameDetailApiPayload::from($this->build($kind, $id));
        if ($kind !== GameKind::QUICK || ($payload['sets'] ?? []) !== []) {
            return $payload;
        }

        return $this->mergeQuickFfaDetail($id, $payload);
    }

    /**
     * Kolejna porcja listy spotkań H2H (po 5), bez bieżącego meczu.
     *
     * @return array{recent: list<array<string, mixed>>, hasMore: bool}
     */
    public function headToHeadRecent(GameKind $kind, int $id, int $offset): array
    {
        [$context] = $this->resolveDisplay($kind, $id);
        $page = $this->headToHeadService->recent(
            (int) $context->player1Id,
            (int) $context->player2Id,
            $context->kind->value,
            (int) $context->gameId,
            $offset,
        );

        return $page ?? ['recent' => [], 'hasMore' => false];
    }

    /**
     * Metadane live/overlay bez wizyt. Scoring state ładuje się osobno z tego samego `$game`.
     *
     * @return array{0: array<string, mixed>, 1: GameScoringContext, 2: Game|PlayoffGame|QuickGame|LeagueGame}
     */
    public function buildShell(GameKind $kind, int $id): array
    {
        [$context, $game, $label, $subtitle, $backUrl] = $this->resolveDisplay($kind, $id);

        return [
            $this->assemble($context, $game, $label, $subtitle, $backUrl, withVisitDetail: false),
            $context,
            $game,
        ];
    }

    /**
     * @return array{0: GameScoringContext, 1: Game|PlayoffGame|QuickGame|LeagueGame, 2: string, 3: ?string, 4: string}
     */
    private function resolveDisplay(GameKind $kind, int $id): array
    {
        return match ($kind) {
            GameKind::GROUP => $this->displayFromGroupGame(
                $this->gameRepository->findModel($id, ['player1', 'player2', 'tournament.season.organization']),
            ),
            GameKind::PLAYOFF => $this->displayFromPlayoffGame(
                $this->playoffGameRepository->findModel($id, ['player1', 'player2', 'tournament.season.organization']),
            ),
            GameKind::QUICK => $this->displayFromQuickGame(
                $this->quickGameRepository->findModel($id, ['player1', 'player2']),
            ),
            GameKind::LEAGUE => $this->displayFromLeagueGame(
                $this->leagueGameRepository->findForPlay($id),
            ),
        };
    }

    /**
     * @return array{0: GameScoringContext, 1: Game, 2: string, 3: ?string, 4: string}
     */
    private function displayFromGroupGame(Game $game): array
    {
        if ($game->tournament === null) {
            throw (new ModelNotFoundException)->setModel(Game::class, [$game->id]);
        }

        $this->tournamentAccessService->assertCanViewCurrentUser($game->tournament);

        return [
            GameScoringContext::fromGroupGame($game),
            $game,
            'Turniejowy — grupa',
            $game->tournament?->name,
            $game->tournament
                ? route('tournaments.show', ['tournament' => $game->tournament_id, 'tab' => 'groups'])
                : route('pages.home'),
        ];
    }

    /**
     * @return array{0: GameScoringContext, 1: PlayoffGame, 2: string, 3: ?string, 4: string}
     */
    private function displayFromPlayoffGame(PlayoffGame $game): array
    {
        if ($game->tournament === null) {
            throw (new ModelNotFoundException)->setModel(PlayoffGame::class, [$game->id]);
        }

        $this->tournamentAccessService->assertCanViewCurrentUser($game->tournament);

        return [
            GameScoringContext::fromPlayoffGame($game),
            $game,
            'Turniejowy — '.PlayoffRoundLabel::listLabel((string) $game->round),
            $game->tournament?->name,
            $game->tournament
                ? route('tournaments.show', ['tournament' => $game->tournament_id, 'tab' => 'playoff'])
                : route('pages.home'),
        ];
    }

    /**
     * @return array{0: GameScoringContext, 1: QuickGame, 2: string, 3: ?string, 4: string}
     */
    private function displayFromQuickGame(QuickGame $game): array
    {
        return [
            GameScoringContext::fromQuickGame($game),
            $game,
            'Towarzyski',
            'Szybki mecz',
            route('pages.home'),
        ];
    }

    /**
     * @return array{0: GameScoringContext, 1: LeagueGame, 2: string, 3: ?string, 4: string}
     */
    private function displayFromLeagueGame(LeagueGame $game): array
    {
        return [
            GameScoringContext::fromLeagueGame($game),
            $game,
            'Liga',
            $game->season?->league?->name,
            $game->season
                ? route('league-seasons.show', $game->season)
                : route('pages.home'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function assemble(
        GameScoringContext $context,
        Game|PlayoffGame|QuickGame|LeagueGame $game,
        string $label,
        ?string $subtitle,
        string $backUrl,
        bool $withVisitDetail,
    ): array {
        $legs = $withVisitDetail ? $this->gameLegRepository->getForContext($context) : collect();
        $legIds = $legs->pluck('id')->all();
        $visits = $withVisitDetail
            ? $this->gameVisitRepository->getActiveForGameLegs($legIds)
            : collect();
        $legStats = $withVisitDetail
            ? $this->gameLegPlayerStatRepository->getForLegIds($legIds)
            : collect();

        $openLeg = $legs->first(fn ($leg) => $leg->isOpen());

        $players = $withVisitDetail ? [
            $this->playerDetail(
                $context->player1Id,
                $game->player1?->name ?? '—',
                $legStats,
                $visits,
                $legs,
                $openLeg?->id,
            ),
            $this->playerDetail(
                $context->player2Id,
                $game->player2?->name ?? '—',
                $legStats,
                $visits,
                $legs,
                $openLeg?->id,
            ),
        ] : [];

        $legsDetail = $legs->map(function ($leg) use ($visits, $legStats) {
            $legVisits = $visits->where('game_leg_id', $leg->id);
            $stats = $legStats->where('game_leg_id', $leg->id);

            return [
                'leg' => $leg,
                'visits' => $legVisits,
                'playerStats' => $stats,
            ];
        });

        $legsBySet = $withVisitDetail
            ? GameLegsSetGrouper::group(
                $legsDetail,
                $context->matchFormat,
                $context->player1Id,
                $context->player2Id,
            )
            : [];

        $tournamentId = ($game instanceof Game || $game instanceof PlayoffGame)
            ? (int) $game->tournament_id
            : null;
        $status = $game->status instanceof \BackedEnum ? $game->status->value : (string) $game->status;
        $leagueFields = $game instanceof LeagueGame
            ? $this->leaguePageFields($game, $status)
            : $this->emptyLeaguePageFields();
        $canCorrectResult = $this->gameAuthorizationService->canCorrectTournamentGame(
            $tournamentId,
            $context->kind,
        );

        return [
            'kind' => $context->kind->value,
            'gameId' => $context->gameId,
            'label' => $label,
            'subtitle' => $subtitle,
            'backUrl' => $backUrl,
            'tournamentId' => $tournamentId,
            'groupNumber' => $game instanceof Game ? (int) $game->group_number : null,
            'playoffRound' => $game instanceof PlayoffGame ? (string) $game->round : null,
            'matchFormat' => $context->matchFormat->toArray(),
            'formatLabel' => $context->matchFormat->formatLabel(),
            'scoreUnit' => $context->matchFormat->scoreUnit(),
            'scoreToWin' => $context->matchFormat->scoreToWin(),
            'walkoverScoreLine' => $context->matchFormat->walkoverScoreLine(),
            'usesSetScore' => $context->matchFormat->usesSetScore(),
            'canCorrectResult' => $canCorrectResult,
            'canCancelGame' => $leagueFields['canCancelLeague'] || ($canCorrectResult && $status === GameStatus::IN_PROGRESS->value),
            'canReopenGame' => $canCorrectResult && $status === GameStatus::FINISHED->value,
            'status' => $status,
            'player1' => $game->player1,
            'player2' => $game->player2,
            'player1Score' => (int) $game->player1_score,
            'player2Score' => (int) $game->player2_score,
            'winnerId' => $game->winner_id,
            'players' => $players,
            'legsDetail' => $legsDetail,
            'legsBySet' => $legsBySet,
            ...$leagueFields,
            'broadcastChannel' => $context->broadcastChannelName(),
            'isLive' => $status === GameStatus::IN_PROGRESS->value,
            'headToHead' => $this->headToHeadService->between(
                (int) $context->player1Id,
                (int) $context->player2Id,
                $context->kind->value,
                (int) $context->gameId,
            ),
        ];
    }

    /**
     * @return array{leagueMatchdayLabel: null, leagueDeadline: null, leagueOverdue: false, leagueWalkoverLabel: null, canManageLeague: false, canCancelLeague: false}
     */
    private function emptyLeaguePageFields(): array
    {
        return [
            'leagueMatchdayLabel' => null,
            'leagueDeadline' => null,
            'leagueOverdue' => false,
            'leagueWalkoverLabel' => null,
            'canManageLeague' => false,
            'canCancelLeague' => false,
        ];
    }

    /**
     * @return array{leagueMatchdayLabel: ?string, leagueDeadline: ?string, leagueOverdue: bool, leagueWalkoverLabel: ?string, canManageLeague: bool, canCancelLeague: bool}
     */
    private function leaguePageFields(LeagueGame $game, string $status): array
    {
        $game->loadMissing(['matchday', 'season.league.organization.admins']);
        $isAdmin = Auth::check() && Gate::allows('update', $game);
        $seasonOpen = $game->season?->status?->isOpen() ?? false;
        $walkover = $game->walkover_type instanceof \BackedEnum
            ? $game->walkover_type->value
            : (string) ($game->walkover_type ?? 'none');

        return [
            'leagueMatchdayLabel' => $game->matchday
                ? 'Kolejka '.$game->matchday->round_number.' · '.$game->matchday->windowLabel()
                : null,
            'leagueDeadline' => $game->deadline_at?->format('Y-m-d'),
            'leagueOverdue' => $status === 'scheduled'
                && $game->deadline_at !== null
                && $game->deadline_at->isPast(),
            'leagueWalkoverLabel' => match ($walkover) {
                'single' => 'Walkower',
                'both' => 'Walkower obustronny',
                default => null,
            },
            'canManageLeague' => $seasonOpen
                && $isAdmin
                && $status !== 'voided'
                && ! in_array($status, ['lobby', 'in_progress'], true),
            'canCancelLeague' => $seasonOpen
                && $isAdmin
                && in_array($status, ['lobby', 'in_progress'], true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function playerDetail(
        int $playerId,
        string $name,
        Collection $legStats,
        Collection $visits,
        Collection $legs,
        ?int $openLegId,
    ): array {
        return array_merge(
            GameStatisticsCalculator::playerMatchStats($visits, $legs, $legStats, $playerId, $openLegId),
            [
                'id' => $playerId,
                'name' => $name,
                'hf' => $this->highFinishesInGame($visits, $playerId),
                'qf' => $this->quickFinishesInGame($legs, $legStats, $playerId),
            ],
        );
    }

    /**
     * HF w tym meczu: checkouty ≥ 100.
     *
     * @return list<int>
     */
    private function highFinishesInGame(Collection $visits, int $playerId): array
    {
        return $visits
            ->where('player_id', $playerId)
            ->where('bust', false)
            ->where('closed_leg', true)
            ->filter(fn ($v) => (int) $v->score >= 100)
            ->map(fn ($v) => (int) $v->score)
            ->values()
            ->all();
    }

    /**
     * QF w tym meczu: wygrane legi w mniej niż 20 lotek.
     *
     * @return list<int>
     */
    private function quickFinishesInGame(Collection $legs, Collection $legStats, int $playerId): array
    {
        $wonLegIds = $legs
            ->whereNotNull('finished_at')
            ->where('winner_id', $playerId)
            ->pluck('id')
            ->all();

        if ($wonLegIds === []) {
            return [];
        }

        return $legStats
            ->where('player_id', $playerId)
            ->whereIn('game_leg_id', $wonLegIds)
            ->filter(fn ($s) => $s->darts_thrown !== null && (int) $s->darts_thrown < 20)
            ->map(fn ($s) => (int) $s->darts_thrown)
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Szybki mecz FFA nie zapisuje legów w game_legs — wizyty są przy sesji.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mergeQuickFfaDetail(int $quickGameId, array $payload): array
    {
        $session = $this->ffaSessionRepository->findByQuickGameId($quickGameId);
        if ($session === null) {
            return $payload;
        }

        $results = $this->quickGameRepository->getResultsForGame($quickGameId);
        $names = [];
        $roster = [];
        foreach ($results as $result) {
            $playerId = (int) $result->player_id;
            $name = (string) ($result->player->name ?? '—');
            $names[$playerId] = $name;
            $roster[] = [
                'id' => $playerId,
                'name' => $name,
                'score' => (int) $result->score,
                'place' => (int) $result->place,
                'average' => $result->average !== null ? (float) $result->average : null,
            ];
        }
        if ($roster !== []) {
            $payload['roster'] = $roster;
        }

        $visits = $this->ffaVisitRepository->getActiveForSession($session);
        if ($visits->isEmpty()) {
            return $payload;
        }

        $player1Id = (int) ($payload['player1']['id'] ?? 0);
        $player2Id = (int) ($payload['player2']['id'] ?? 0);
        $headToHead = count($roster) <= 2 && $player1Id > 0 && $player2Id > 0;

        $legs = collect();
        $visitCopies = collect();
        $setsLegs = [];
        foreach ($visits->groupBy(fn ($visit) => (int) $visit->leg_number) as $legNumber => $legVisits) {
            $closer = $legVisits->first(fn ($visit) => (bool) $visit->closed_leg);
            $winnerId = $closer ? (int) $closer->player_id : null;
            $leg = (object) [
                'id' => (int) $legNumber,
                'finished_at' => $closer ? $session->finished_at ?? now() : null,
                'winner_id' => $winnerId,
            ];
            $legs->push($leg);

            $copies = $legVisits->map(fn ($visit) => (object) [
                'id' => (int) $visit->id,
                'player_id' => (int) $visit->player_id,
                'score' => (int) $visit->score,
                'bust' => (bool) $visit->bust,
                'game_leg_id' => (int) $legNumber,
                'visit_number' => (int) $visit->visit_number,
                'darts_in_visit' => (int) $visit->darts_in_visit,
                'closed_leg' => (bool) $visit->closed_leg,
                'remaining_before' => $visit->remaining_before,
                'remaining_after' => $visit->remaining_after,
            ]);
            $visitCopies = $visitCopies->concat($copies);

            $block = [
                'legNumber' => (int) $legNumber,
                'legInSetNumber' => (int) $legNumber,
                'finished' => $closer !== null,
                'winnerId' => $winnerId,
                'winnerName' => $winnerId !== null ? ($names[$winnerId] ?? null) : null,
                'playerStats' => [],
                'visits' => [],
                'turns' => [],
            ];
            if ($headToHead) {
                $block['visits'] = H2hLegVisitRows::fromVisits($copies, $player1Id, $player2Id);
            } else {
                $block['turns'] = $copies->map(fn ($visit) => [
                    'playerId' => (int) $visit->player_id,
                    'name' => $names[(int) $visit->player_id] ?? '—',
                    'thrown' => $visit->bust ? 'Bust' : (string) $visit->score,
                    'remaining' => $visit->remaining_after !== null && $visit->remaining_after !== ''
                        ? (string) $visit->remaining_after
                        : ($visit->bust && $visit->remaining_before !== null ? (string) $visit->remaining_before : '-'),
                    'bust' => (bool) $visit->bust,
                    'darts' => (int) $visit->darts_in_visit,
                ])->values()->all();
            }
            $setsLegs[] = $block;
        }

        if ($setsLegs !== []) {
            $payload['sets'] = [[
                'setNumber' => 1,
                'legs' => $setsLegs,
            ]];
        }

        if ($headToHead) {
            $payload['players'] = [
                $this->ffaPlayerDetail($visitCopies, $legs, $player1Id, $names[$player1Id] ?? ($payload['player1']['name'] ?? '—')),
                $this->ffaPlayerDetail($visitCopies, $legs, $player2Id, $names[$player2Id] ?? ($payload['player2']['name'] ?? '—')),
            ];
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function ffaPlayerDetail(Collection $visits, Collection $legs, int $playerId, string $name): array
    {
        $stats = GameStatisticsCalculator::playerMatchStats($visits, $legs, collect(), $playerId, null);
        $playerVisits = $visits->where('player_id', $playerId);
        $hf = $playerVisits
            ->where('bust', false)
            ->where('closed_leg', true)
            ->filter(fn ($visit) => (int) $visit->score >= 100)
            ->map(fn ($visit) => (int) $visit->score)
            ->values()
            ->all();
        $qf = [];
        foreach ($legs as $leg) {
            if ($leg->finished_at === null || (int) $leg->winner_id !== $playerId) {
                continue;
            }
            $darts = (int) $playerVisits->where('game_leg_id', $leg->id)->sum('darts_in_visit');
            if ($darts > 0 && $darts < 20) {
                $qf[] = $darts;
            }
        }
        sort($qf);

        return array_merge($stats, [
            'id' => $playerId,
            'name' => $name,
            'hf' => $hf,
            'qf' => $qf,
        ]);
    }

    public static function kindFromRoute(string $type): GameKind
    {
        return match ($type) {
            'group' => GameKind::GROUP,
            'playoff' => GameKind::PLAYOFF,
            'quick' => GameKind::QUICK,
            'league' => GameKind::LEAGUE,
            default => throw new DomainException('Nieznany typ meczu.'),
        };
    }
}
