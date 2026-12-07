<?php

namespace App\Services\Game;

use App\Enums\GameKind;
use App\Events\GameOverlayStatPanelUpdated;
use App\Models\Game\Game;
use App\Models\Game\GameVisit;
use App\Models\PlayoffGame\PlayoffGame;
use App\Repositories\Game\GameLegRepository;
use App\Repositories\Game\GameVisitRepository;
use App\Repositories\Tournament\TournamentRepository;
use App\Services\GameScoring\GameAuthorizationService;
use App\Services\GameScoring\GameScoringService;
use App\Support\AverageFormat;
use App\Support\GameScoring\GameScoringContext;
use App\Support\GameScoring\GameStatisticsCalculator;
use App\Support\Tournament\PlayoffRoundLabel;
use DomainException;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class GameOverlayStatPanelService
{
    public const TYPE_SCORING_BUCKETS = 'scoring_buckets';

    public const TYPE_LEG_DARTS = 'leg_darts';

    public const TYPE_CHECKOUTS = 'checkouts';

    public const TYPE_HIGHEST_CHECKOUT = 'highest_checkout';

    public const TYPE_FIRST_NINE = 'first_nine';

    public const TYPE_MAX_180 = 'max_180';

    public const TYPE_MATCH_SUMMARY = 'match_summary';

    /** Typy odpalane ze sterowni (bez osobnego OBS podsumowania). */
    /** @var list<string> */
    public const TYPES = [
        self::TYPE_SCORING_BUCKETS,
        self::TYPE_LEG_DARTS,
        self::TYPE_CHECKOUTS,
        self::TYPE_HIGHEST_CHECKOUT,
        self::TYPE_FIRST_NINE,
        self::TYPE_MAX_180,
    ];

    public function __construct(
        private GameScoringService $gameScoringService,
        private GameAuthorizationService $gameAuthorizationService,
        private TournamentRepository $tournamentRepository,
        private GameLegRepository $gameLegRepository,
        private GameVisitRepository $gameVisitRepository,
    ) {}

    /**
     * @return array{context: GameScoringContext, game: Game|PlayoffGame, player1Name: string, player2Name: string}
     */
    public function resolveTournamentGame(GameKind $kind, int $gameId): array
    {
        if ($kind !== GameKind::GROUP && $kind !== GameKind::PLAYOFF) {
            throw new DomainException('Sterownia overlay działa tylko dla meczów turniejowych.');
        }

        $resolved = $this->resolveGame($kind, $gameId);

        if ($resolved['context']->tournamentId === null) {
            abort(404);
        }

        $tournament = $this->tournamentRepository->findModelOrNull($resolved['context']->tournamentId);
        if ($tournament === null) {
            abort(404);
        }

        $this->gameAuthorizationService->authorizeManageTournament($tournament);

        return $resolved;
    }

    /**
     * Publiczne podsumowanie OBS (bez auth) — aktualne statystyki meczu.
     *
     * @return array<string, mixed>
     */
    public function matchSummary(GameKind $kind, int $gameId): array
    {
        if ($kind !== GameKind::GROUP && $kind !== GameKind::PLAYOFF) {
            throw new DomainException('Podsumowanie overlay działa tylko dla meczów turniejowych.');
        }

        $resolved = $this->resolveGame($kind, $gameId);

        return $this->buildPanel(
            $resolved['context'],
            $resolved['game'],
            self::TYPE_MATCH_SUMMARY,
            $resolved['player1Name'],
            $resolved['player2Name'],
        );
    }

    /**
     * @return array{context: GameScoringContext, game: Game|PlayoffGame, player1Name: string, player2Name: string}
     */
    private function resolveGame(GameKind $kind, int $gameId): array
    {
        [$context, $game] = match ($kind) {
            GameKind::GROUP => $this->gameScoringService->resolveGroupGame($gameId),
            GameKind::PLAYOFF => $this->gameScoringService->resolvePlayoffGame($gameId),
            default => throw new DomainException('Nieobsługiwany typ meczu.'),
        };

        $game->loadMissing(['player1', 'player2']);

        return [
            'context' => $context,
            'game' => $game,
            'player1Name' => (string) ($game->player1?->name ?? '—'),
            'player2Name' => (string) ($game->player2?->name ?? '—'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(GameKind $kind, int $gameId, string $type): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Nieznany typ stat panel.');
        }

        $resolved = $this->resolveTournamentGame($kind, $gameId);
        $panel = $this->buildPanel(
            $resolved['context'],
            $resolved['game'],
            $type,
            $resolved['player1Name'],
            $resolved['player2Name'],
        );

        $payload = [
            'action' => 'show',
            'type' => $type,
            'shownAt' => now()->toIso8601String(),
            'panel' => $panel,
        ];

        broadcast(new GameOverlayStatPanelUpdated($resolved['context'], $payload));

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function hide(GameKind $kind, int $gameId): array
    {
        $resolved = $this->resolveTournamentGame($kind, $gameId);
        $payload = [
            'action' => 'hide',
            'shownAt' => now()->toIso8601String(),
        ];

        broadcast(new GameOverlayStatPanelUpdated($resolved['context'], $payload));

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPanel(
        GameScoringContext $context,
        Game|PlayoffGame $game,
        string $type,
        string $player1Name,
        string $player2Name,
    ): array {
        $legs = $this->gameLegRepository->getForContext($context);
        $visits = $this->gameVisitRepository->getActiveForGameLegs($legs->pluck('id')->all());
        $openLegId = $legs->first(fn ($leg) => $leg->isOpen())?->id;

        $stats1 = GameStatisticsCalculator::playerMatchStats(
            $visits,
            $legs,
            collect(),
            $context->player1Id,
            $openLegId,
        );
        $stats2 = GameStatisticsCalculator::playerMatchStats(
            $visits,
            $legs,
            collect(),
            $context->player2Id,
            $openLegId,
        );

        return match ($type) {
            self::TYPE_SCORING_BUCKETS => $this->scoringBucketsPanel($player1Name, $player2Name, $stats1, $stats2),
            self::TYPE_LEG_DARTS => $this->legDartsPanel($context, $player1Name, $player2Name, $legs, $visits),
            self::TYPE_CHECKOUTS => $this->checkoutsPanel($context, $player1Name, $player2Name, $visits),
            self::TYPE_HIGHEST_CHECKOUT => $this->highestCheckoutPanel($context, $player1Name, $player2Name, $visits),
            self::TYPE_FIRST_NINE => $this->firstNinePanel($player1Name, $player2Name, $stats1, $stats2),
            self::TYPE_MAX_180 => $this->max180Panel($player1Name, $player2Name, $stats1, $stats2),
            self::TYPE_MATCH_SUMMARY => $this->matchSummaryPanel(
                $context,
                $game,
                $player1Name,
                $player2Name,
                $stats1,
                $stats2,
                $visits,
            ),
            default => throw new InvalidArgumentException('Nieznany typ stat panel.'),
        };
    }

    /**
     * @param  array<string, mixed>  $stats1
     * @param  array<string, mixed>  $stats2
     * @return array<string, mixed>
     */
    private function scoringBucketsPanel(string $player1Name, string $player2Name, array $stats1, array $stats2): array
    {
        return [
            'title' => 'Scoring',
            'players' => [
                'left' => $player1Name,
                'right' => $player2Name,
            ],
            'rows' => [
                ['label' => '60+', 'left' => (int) $stats1['plus60'], 'right' => (int) $stats2['plus60']],
                ['label' => '80+', 'left' => (int) $stats1['plus80'], 'right' => (int) $stats2['plus80']],
                ['label' => '100+', 'left' => (int) $stats1['plus100'], 'right' => (int) $stats2['plus100']],
                ['label' => '140+', 'left' => (int) $stats1['plus140'], 'right' => (int) $stats2['plus140']],
                ['label' => '180', 'left' => (int) $stats1['max180'], 'right' => (int) $stats2['max180']],
            ],
        ];
    }

    /**
     * @param  Collection<int, mixed>  $legs
     * @param  Collection<int, GameVisit>  $visits
     * @return array<string, mixed>
     */
    private function legDartsPanel(
        GameScoringContext $context,
        string $player1Name,
        string $player2Name,
        Collection $legs,
        Collection $visits,
    ): array {
        $finished = $legs
            ->filter(fn ($leg) => $leg->finished_at !== null && $leg->winner_id !== null)
            ->sortBy(fn ($leg) => (int) $leg->leg_number)
            ->values();

        $rows = [];
        foreach ($finished as $leg) {
            $winnerId = (int) $leg->winner_id;
            $darts = (int) $visits
                ->where('game_leg_id', $leg->id)
                ->where('player_id', $winnerId)
                ->sum('darts_in_visit');

            $left = $winnerId === $context->player1Id && $darts > 0 ? $darts : null;
            $right = $winnerId === $context->player2Id && $darts > 0 ? $darts : null;

            $rows[] = [
                'legNumber' => (int) $leg->leg_number,
                'left' => $left,
                'right' => $right,
            ];
        }

        return [
            'title' => 'Lotki na lega',
            'players' => [
                'left' => $player1Name,
                'right' => $player2Name,
            ],
            'legs' => $rows,
        ];
    }

    /**
     * @param  Collection<int, GameVisit>  $visits
     * @return array<string, mixed>
     */
    private function checkoutsPanel(
        GameScoringContext $context,
        string $player1Name,
        string $player2Name,
        Collection $visits,
    ): array {
        return [
            'title' => 'Checkouty',
            'players' => [
                'left' => $player1Name,
                'right' => $player2Name,
            ],
            'left' => $this->checkoutValues($visits, $context->player1Id),
            'right' => $this->checkoutValues($visits, $context->player2Id),
        ];
    }

    /**
     * @param  Collection<int, GameVisit>  $visits
     * @return array<string, mixed>
     */
    private function highestCheckoutPanel(
        GameScoringContext $context,
        string $player1Name,
        string $player2Name,
        Collection $visits,
    ): array {
        $leftValues = $this->checkoutValues($visits, $context->player1Id);
        $rightValues = $this->checkoutValues($visits, $context->player2Id);

        return [
            'title' => 'Najwyższy checkout',
            'left' => [
                'name' => $player1Name,
                'value' => $leftValues === [] ? null : max($leftValues),
            ],
            'right' => [
                'name' => $player2Name,
                'value' => $rightValues === [] ? null : max($rightValues),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $stats1
     * @param  array<string, mixed>  $stats2
     * @return array<string, mixed>
     */
    private function firstNinePanel(string $player1Name, string $player2Name, array $stats1, array $stats2): array
    {
        return [
            'title' => 'First 9',
            'left' => [
                'name' => $player1Name,
                'value' => $stats1['matchFirstNineAverage'],
                'display' => AverageFormat::display($stats1['matchFirstNineAverage']),
            ],
            'right' => [
                'name' => $player2Name,
                'value' => $stats2['matchFirstNineAverage'],
                'display' => AverageFormat::display($stats2['matchFirstNineAverage']),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $stats1
     * @param  array<string, mixed>  $stats2
     * @return array<string, mixed>
     */
    private function max180Panel(string $player1Name, string $player2Name, array $stats1, array $stats2): array
    {
        return [
            'title' => 'Maxy',
            'left' => [
                'name' => $player1Name,
                'value' => (int) $stats1['max180'],
            ],
            'right' => [
                'name' => $player2Name,
                'value' => (int) $stats2['max180'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $stats1
     * @param  array<string, mixed>  $stats2
     * @param  Collection<int, GameVisit>  $visits
     * @return array<string, mixed>
     */
    private function matchSummaryPanel(
        GameScoringContext $context,
        Game|PlayoffGame $game,
        string $player1Name,
        string $player2Name,
        array $stats1,
        array $stats2,
        Collection $visits,
    ): array {
        $leftCheckouts = $this->checkoutValues($visits, $context->player1Id);
        $rightCheckouts = $this->checkoutValues($visits, $context->player2Id);
        $leftBuckets = $this->cumulativeScoringBuckets($stats1);
        $rightBuckets = $this->cumulativeScoringBuckets($stats2);

        return [
            'title' => 'Podsumowanie',
            'meta' => $this->matchSummaryMeta($context, $game),
            'players' => [
                'left' => $player1Name,
                'right' => $player2Name,
            ],
            'score' => [
                'left' => (int) ($game->player1_score ?? 0),
                'right' => (int) ($game->player2_score ?? 0),
            ],
            'rows' => [
                [
                    'label' => 'ŚREDNIA',
                    'left' => AverageFormat::display($stats1['matchAverage']),
                    'right' => AverageFormat::display($stats2['matchAverage']),
                ],
                [
                    'label' => 'NAJWYŻSZE ZAMKNIĘCIE',
                    'left' => $leftCheckouts === [] ? '—' : (string) max($leftCheckouts),
                    'right' => $rightCheckouts === [] ? '—' : (string) max($rightCheckouts),
                ],
                [
                    'label' => '60+',
                    'left' => (string) $leftBuckets['plus60'],
                    'right' => (string) $rightBuckets['plus60'],
                ],
                [
                    'label' => '100+',
                    'left' => (string) $leftBuckets['plus100'],
                    'right' => (string) $rightBuckets['plus100'],
                ],
                [
                    'label' => '140+',
                    'left' => (string) $leftBuckets['plus140'],
                    'right' => (string) $rightBuckets['plus140'],
                ],
                [
                    'label' => '180',
                    'left' => (string) $leftBuckets['max180'],
                    'right' => (string) $rightBuckets['max180'],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $stats
     * @return array{plus60: int, plus100: int, plus140: int, max180: int}
     */
    private function cumulativeScoringBuckets(array $stats): array
    {
        $max180 = (int) ($stats['max180'] ?? 0);
        $plus140 = (int) ($stats['plus140'] ?? 0) + $max180;
        $plus100 = (int) ($stats['plus100'] ?? 0) + $plus140;
        $plus60 = (int) ($stats['plus60'] ?? 0) + (int) ($stats['plus80'] ?? 0) + $plus100;

        return [
            'plus60' => $plus60,
            'plus100' => $plus100,
            'plus140' => $plus140,
            'max180' => $max180,
        ];
    }

    private function matchSummaryMeta(GameScoringContext $context, Game|PlayoffGame $game): string
    {
        $tournament = $this->tournamentRepository->findModelOrNull(
            (int) $context->tournamentId,
            ['season.organization'],
        );

        $parts = [];
        $organizationName = trim((string) ($tournament?->season?->organization?->name ?? ''));
        $tournamentName = trim((string) ($tournament?->name ?? ''));
        if ($organizationName !== '') {
            $parts[] = $organizationName;
        }
        if ($tournamentName !== '' && $tournamentName !== $organizationName) {
            $parts[] = $tournamentName;
        }

        $round = match ($context->kind) {
            GameKind::GROUP => 'Faza grupowa'
                .(! empty($game->group_number) ? ' · Grupa '.(int) $game->group_number : ''),
            GameKind::PLAYOFF => PlayoffRoundLabel::broadcastLabel((string) ($game->round ?? '')),
            default => '',
        };
        if ($round !== '') {
            $parts[] = $round;
        }

        $head = implode(' · ', $parts);
        $distance = $context->matchFormat->broadcastDistanceLabel();

        if ($head === '') {
            return $distance;
        }

        return $head.' — '.$distance;
    }

    /**
     * @param  Collection<int, GameVisit>  $visits
     * @return list<int>
     */
    private function checkoutValues(Collection $visits, int $playerId): array
    {
        return $visits
            ->where('player_id', $playerId)
            ->where('bust', false)
            ->where('closed_leg', true)
            ->filter(fn ($visit) => (int) $visit->remaining_after === 0)
            ->sortBy(fn ($visit) => [(int) $visit->game_leg_id, (int) $visit->visit_number, (int) $visit->id])
            ->values()
            ->map(fn ($visit) => (int) $visit->score)
            ->all();
    }
}
