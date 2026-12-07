<?php

namespace App\Services\Tournament;

use App\Domain\GameScoring\MatchFormat;
use App\Domain\Tournament\GroupRoundRobinSchedule;
use App\Domain\Tournament\TournamentDomain;
use App\Domain\Tournament\TournamentGroupAdvanceDistribution;
use App\Domain\Tournament\TournamentGroupDistribution;
use App\Domain\Tournament\TournamentStartRules;
use App\Enums\GameStage;
use App\Enums\GameStatus;
use App\Enums\GrandFinalMode;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Player\Player;
use App\Models\Tournament\Tournament;
use App\Repositories\Game\GameRepository;
use App\Repositories\GroupStanding\GroupStandingRepository;
use App\Repositories\Organization\OrganizationRepository;
use App\Repositories\Season\SeasonRepository;
use App\Repositories\Tournament\TournamentMatchFormatRepository;
use App\Repositories\Tournament\TournamentRepository;
use App\Services\Activity\ActivityRecorder;
use App\Services\GameScoring\GameAuthorizationService;
use App\Services\Player\PlayerService;
use App\Services\PointScheme\PointSchemeService;
use App\Support\Text\PolishFold;
use App\Support\Tournament\PlayoffByePairing;
use App\Support\Tournament\TournamentMatchFormatRequestParser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class TournamentService
{
    public function __construct(
        private TournamentRepository $tournamentRepository,
        private GameRepository $gameRepository,
        private GroupStandingRepository $groupStandingRepository,
        private LoginCodeService $loginCodeService,
        private PointSchemeService $pointSchemeService,
        private TournamentStartValidator $startValidator,
        private TournamentMatchFormatRepository $matchFormatRepository,
        private GameAuthorizationService $gameAuthorizationService,
        private \App\Services\PlayoffGame\PlayoffService $playoffService,
        private SeasonRepository $seasonRepository,
        private PlayerService $playerService,
        private OrganizationRepository $organizationRepository,
        private ActivityRecorder $activityRecorder,
        private TournamentAccessService $tournamentAccessService,
    ) {}

    public function assertCanCreate(?int $seasonId, ?int $organizationId = null): void
    {
        if ($seasonId !== null) {
            $season = $this->seasonRepository->findModel($seasonId, ['admins']);
            Gate::authorize('update', $season);

            return;
        }

        if ($organizationId !== null) {
            $organization = $this->organizationRepository->findModel($organizationId, ['admins']);
            Gate::authorize('update', $organization);

            return;
        }

        abort(403);
    }

    /**
     * Ładuje turniej (z relacjami do autoryzacji) i weryfikuje, że aktualny użytkownik może nim zarządzać.
     *
     * @param  list<string>  $additionalRelations
     */
    public function loadAndAuthorize(int $tournamentId, array $additionalRelations = []): TournamentDomain
    {
        $allRelations = array_merge($additionalRelations, ['season', 'admins']);
        $eagerLoad = array_unique(array_merge(['admins'], TournamentDomain::eagerLoadRelationsFor($allRelations)));
        $tournament = $this->tournamentRepository->findModel($tournamentId, $eagerLoad);
        $this->gameAuthorizationService->authorizeManageTournament($tournament);

        return TournamentDomain::fromEloquent($tournament, $allRelations);
    }

    /**
     * Surowy model Eloquent — dla przepływów, które muszą przekazać go do innych serwisów
     * (np. TournamentJoinRequestService) lub odczytać pola spoza TournamentDomain.
     */
    public function getModel(int $tournamentId, array $relations = []): Tournament
    {
        return $this->tournamentRepository->findModel($tournamentId, $relations);
    }

    public function getAll(?int $viewerUserId = null): Collection
    {
        return $this->tournamentRepository->getAll($viewerUserId ?? Auth::id())
            ->sortByDesc(
                fn ($tournament) => $tournament->date?->getTimestamp() ?? PHP_INT_MIN,
            )
            ->values();
    }

    /**
     * @return array{items: list<array<string, mixed>>, has_more: bool, total: int, summary: string|null}
     */
    public function getIndexPage(int $page, ?string $search = null, ?string $sort = null, ?string $status = null): array
    {
        $pageData = $this->tournamentRepository->getPage(
            $page,
            $search,
            $sort,
            $status,
            Auth::id(),
        );

        return [
            'items' => $pageData['items']->map(function ($tournament) {
                $date = $tournament->getPlayDateFormatted();
                $host = $tournament->hostOrganizationName();

                return [
                    'id' => $tournament->id,
                    'url' => route('tournaments.show', ['tournament' => $tournament->id]),
                    'title' => $tournament->displayTitle(),
                    'name' => $tournament->name,
                    'logoUrl' => $tournament->hostLogoUrl(),
                    'initials' => $host !== null ? Player::initialsFromName($host) : null,
                    'context' => $host,
                    'description' => null,
                    'meta' => $date ?? 'Data nieustawiona',
                    'subtitle' => $date ? 'Data rozgrywek: '.$date : null,
                    'subtitle_missing' => $date === null,
                    'status_label' => $tournament->status->label(),
                    'status_variant' => $tournament->status->badgeVariant(),
                    'visibility' => $tournament->visibility->value,
                    'visibility_label' => $tournament->visibility->badgeLabel(),
                ];
            })->all(),
            'has_more' => $pageData['has_more'],
            'total' => $pageData['total'],
            'summary' => PolishFold::matchSummary($pageData['total'], $search, 'turniej', 'turnieje', 'turniejów'),
        ];
    }

    public function create(
        ?int $seasonId,
        string $name,
        ?string $date = null,
        ?int $createdByUserId = null,
        ?int $organizationId = null,
        ?string $description = null,
        TournamentVisibility $visibility = TournamentVisibility::Public,
    ): int {
        $tournamentId = $this->tournamentRepository->create(
            $seasonId,
            $name,
            $date,
            $createdByUserId,
            $organizationId,
            $description,
            $visibility,
        );
        $this->activityRecorder->tournamentAnnounced($tournamentId);

        return $tournamentId;
    }

    public function updateDetails(
        int $tournamentId,
        string $name,
        ?string $date,
        ?string $description = null,
        bool $updateDescription = true,
        ?TournamentVisibility $visibility = null,
    ): void {
        $tournament = $this->tournamentRepository->findModel($tournamentId, ['admins', 'season.admins']);
        $this->gameAuthorizationService->authorizeManageTournament($tournament);
        $domain = TournamentDomain::fromEloquent($tournament);

        if (! $domain->canEditDetails()) {
            abort(403, 'Zakończonego turnieju nie można edytować.');
        }

        $this->tournamentRepository->updateDetails(
            $tournamentId,
            $name,
            $domain->canEditDate() ? $date : null,
            $description,
            $updateDescription,
            $visibility,
        );
    }

    public function assertCanView(Tournament $tournament): void
    {
        $this->tournamentAccessService->assertCanViewCurrentUser($tournament);
    }

    public function organizationName(int $organizationId): string
    {
        return $this->organizationRepository->findModel($organizationId)->name;
    }

    /**
     * @return list<array{id: int, name: string, date: ?string, meta: string, statusLabel: string, statusVariant: string}>
     */
    public function oneOffCards(int $organizationId): array
    {
        return $this->tournamentRepository
            ->oneOffForOrganization($organizationId, Auth::id())
            ->map(function (Tournament $tournament) {
                $date = $tournament->date?->locale(app()->getLocale())->translatedFormat('j F Y');

                $visibility = $tournament->visibility ?? TournamentVisibility::Public;

                return [
                    'id' => (int) $tournament->id,
                    'name' => $tournament->name,
                    'date' => $tournament->date?->format('Y-m-d'),
                    'meta' => $date ?? 'Data nieustalona',
                    'statusLabel' => $tournament->status->label(),
                    'statusVariant' => $tournament->status->badgeVariant(),
                    'visibility' => $visibility->value,
                    'visibilityLabel' => $visibility->badgeLabel(),
                ];
            })
            ->all();
    }

    public function addAdmin(int $tournamentId, int $userId): void
    {
        $this->tournamentRepository->addAdmin($tournamentId, $userId);
    }

    public function removeAdmin(int $tournamentId, int $userId): void
    {
        $this->tournamentRepository->removeAdmin($tournamentId, $userId);
    }

    public function getAdmins(int $tournamentId): Collection
    {
        return $this->tournamentRepository->getAdmins($tournamentId);
    }

    /**
     * @throws ValidationException
     */
    public function tryCreateGroupGames(
        int $tournamentId,
        array $playerIds,
        int $groupsCount,
        int $playoffBracketSize,
        array $formatsByStage = [],
        bool $hasConsolationBracket = false,
        ?int $consolationBracketSize = null,
        array $consolationFormatsByStage = [],
        bool $hasConsolationThirdPlace = false,
        array $strongPlayerIds = [],
    ): bool {
        $this->startValidator->validate(
            playerCount: count($playerIds),
            groupsCount: $groupsCount,
            playoffBracketSize: $playoffBracketSize,
        );

        if ($formatsByStage === []) {
            $formatsByStage = \App\Support\Tournament\TournamentMatchFormatRequestParser::defaultsForBracketSize(
                $playoffBracketSize,
            );
        }

        $groupFormat = MatchFormat::fromArray(
            $formatsByStage[GameStage::GROUP->value] ?? MatchFormat::default()->toArray(),
        );

        $playersAmount = count($playerIds);
        $groupSizes = TournamentGroupDistribution::groupSizes($playersAmount, $groupsCount);
        $groupAdvances = TournamentGroupAdvanceDistribution::distribute($groupSizes, $playoffBracketSize);

        $groups = TournamentGroupDistribution::distribute($playerIds, $groupsCount, $strongPlayerIds);

        $gamesToInsert = [];

        foreach ($groups as $groupIndex => $group) {
            foreach ($this->generateGamesForGroup($group) as $game) {
                $gamesToInsert[] = array_merge([
                    'tournament_id' => $tournamentId,
                    'player1_id' => $game['player1_id'],
                    'player2_id' => $game['player2_id'],
                    'player1_score' => 0,
                    'player2_score' => 0,
                    'group_number' => $groupIndex + 1,
                    'sequence' => $game['sequence'],
                    'referee_player_id' => $game['referee_player_id'],
                    'status' => GameStatus::SCHEDULED,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $groupFormat->toDatabaseColumns());
            }
        }

        try {
            return DB::transaction(function () use (
                $tournamentId,
                $gamesToInsert,
                $groups,
                $playersAmount,
                $groupsCount,
                $playoffBracketSize,
                $groupAdvances,
                $formatsByStage,
                $hasConsolationBracket,
                $consolationBracketSize,
                $consolationFormatsByStage,
                $hasConsolationThirdPlace,
            ) {
                if ($this->tournamentRepository->checkIfTournamentCanBeStarted($tournamentId)) {
                    $this->matchFormatRepository->saveForTournament($tournamentId, $formatsByStage);
                    if ($hasConsolationBracket && $consolationFormatsByStage !== []) {
                        $this->matchFormatRepository->saveForTournament(
                            $tournamentId,
                            $consolationFormatsByStage,
                            \App\Enums\BracketSide::Consolation,
                        );
                    }
                    $this->tournamentRepository->saveStartConfiguration(
                        tournamentId: $tournamentId,
                        playoffBracketSize: $playoffBracketSize,
                        tabletsCount: 1,
                        format: \App\Enums\TournamentFormat::GroupsPlayoff,
                        groupsCount: $groupsCount,
                        groupAdvances: $groupAdvances,
                        hasConsolationBracket: $hasConsolationBracket,
                        consolationBracketSize: $consolationBracketSize,
                        hasConsolationThirdPlace: $hasConsolationThirdPlace,
                    );
                    $this->updatePointSchemeId($tournamentId, $playersAmount);
                    $this->groupStandingRepository->createEmptyStandings($tournamentId, $groups);
                    $this->gameRepository->createGames($gamesToInsert);
                    $this->loginCodeService->generateForTournament($tournamentId);
                    $this->tournamentRepository->changeStatus($tournamentId, TournamentStatus::GROUP);

                    return true;
                }

                return false;
            });
        } catch (Throwable $e) {
            $detail = $e->getMessage();
            throw new RuntimeException(
                'Nie udało się stworzyć grup'.($detail !== '' ? ': '.$detail : ''),
                0,
                $e,
            );
        }
    }

    /**
     * Start turnieju single elimination (bez fazy grupowej).
     *
     * @param  list<int>  $playerIds
     * @param  array<string, array<string, int|string>>  $formatsByStage
     *
     * @throws ValidationException
     */
    public function tryStartSingleElimination(
        int $tournamentId,
        array $playerIds,
        array $formatsByStage = [],
    ): bool {
        $playerCount = count($playerIds);

        if ($playerCount < TournamentStartRules::MIN_PLAYERS) {
            throw ValidationException::withMessages([
                'players' => 'Do startu potrzeba co najmniej '.TournamentStartRules::MIN_PLAYERS.' zawodników.',
            ]);
        }

        $bracketSize = \App\Support\Tournament\PlayoffByePairing::nextPowerOfTwo($playerCount);

        if ($bracketSize > TournamentStartRules::MAX_BRACKET_SIZE) {
            throw ValidationException::withMessages([
                'players' => 'Za dużo zawodników na drabinkę (max '.TournamentStartRules::MAX_BRACKET_SIZE.').',
            ]);
        }

        if ($formatsByStage === []) {
            $formatsByStage = TournamentMatchFormatRequestParser::defaultsForEliminationBracketSize($bracketSize);
        }

        try {
            return DB::transaction(function () use (
                $tournamentId,
                $playerIds,
                $playerCount,
                $bracketSize,
                $formatsByStage,
            ) {
                if (! $this->tournamentRepository->checkIfTournamentCanBeStarted($tournamentId)) {
                    return false;
                }

                $this->matchFormatRepository->saveForTournament($tournamentId, $formatsByStage);
                $this->tournamentRepository->saveStartConfiguration(
                    tournamentId: $tournamentId,
                    playoffBracketSize: $bracketSize,
                    tabletsCount: 1,
                    format: \App\Enums\TournamentFormat::SingleElimination,
                    groupsCount: null,
                    groupAdvances: null,
                );
                $this->updatePointSchemeId($tournamentId, $playerCount);
                $this->loginCodeService->generateForTournament($tournamentId);
                $this->tournamentRepository->changeStatus($tournamentId, TournamentStatus::PLAYOFF);

                $this->playoffService->generateSingleEliminationBracket($tournamentId, $playerIds);

                return true;
            });
        } catch (Throwable $e) {
            $detail = $e->getMessage();
            throw new RuntimeException(
                'Nie udało się wystartować single elimination'.($detail !== '' ? ': '.$detail : ''),
                0,
                $e,
            );
        }
    }

    /**
     * Start turnieju double elimination (bez fazy grupowej).
     *
     * @param  list<int>  $playerIds
     * @param  array<string, array<string, int|string>>  $formatsByStage
     *
     * @throws ValidationException
     */
    public function tryStartDoubleElimination(
        int $tournamentId,
        array $playerIds,
        \App\Enums\GrandFinalMode $grandFinalMode,
        array $formatsByStage = [],
    ): bool {
        $playerCount = count($playerIds);

        if ($playerCount < TournamentStartRules::MIN_PLAYERS) {
            throw ValidationException::withMessages([
                'players' => 'Do startu potrzeba co najmniej '.TournamentStartRules::MIN_PLAYERS.' zawodników.',
            ]);
        }

        $bracketSize = \App\Support\Tournament\PlayoffByePairing::nextPowerOfTwo($playerCount);

        if ($bracketSize > TournamentStartRules::MAX_BRACKET_SIZE) {
            throw ValidationException::withMessages([
                'players' => 'Za dużo zawodników na drabinkę (max '.TournamentStartRules::MAX_BRACKET_SIZE.').',
            ]);
        }

        if ($formatsByStage === []) {
            $formatsByStage = TournamentMatchFormatRequestParser::defaultsForEliminationBracketSize(
                $bracketSize,
                includeThird: false,
            );
        }

        try {
            return DB::transaction(function () use (
                $tournamentId,
                $playerIds,
                $playerCount,
                $bracketSize,
                $grandFinalMode,
                $formatsByStage,
            ) {
                if (! $this->tournamentRepository->checkIfTournamentCanBeStarted($tournamentId)) {
                    return false;
                }

                $this->matchFormatRepository->saveForTournament($tournamentId, $formatsByStage);
                $this->tournamentRepository->saveStartConfiguration(
                    tournamentId: $tournamentId,
                    playoffBracketSize: $bracketSize,
                    tabletsCount: 1,
                    format: \App\Enums\TournamentFormat::DoubleElimination,
                    groupsCount: null,
                    groupAdvances: null,
                    grandFinalMode: $grandFinalMode,
                );
                $this->updatePointSchemeId($tournamentId, $playerCount);
                $this->loginCodeService->generateForTournament($tournamentId);
                $this->tournamentRepository->changeStatus($tournamentId, TournamentStatus::PLAYOFF);

                $this->playoffService->generateDoubleEliminationBracket($tournamentId, $playerIds);

                return true;
            });
        } catch (Throwable $e) {
            $detail = $e->getMessage();
            throw new RuntimeException(
                'Nie udało się wystartować double elimination'.($detail !== '' ? ': '.$detail : ''),
                0,
                $e,
            );
        }
    }

    /**
     * Start turnieju z formularza web (format + input formatów meczu).
     *
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $requestAll
     *
     * @throws ValidationException
     * @throws RuntimeException
     */
    public function runFromWeb(int $tournamentId, array $validated, array $requestAll): bool
    {
        $playerIds = $this->playerService
            ->getTournamentStartPool($tournamentId)
            ->pluck('id')
            ->all();

        if ($playerIds === []) {
            throw new RuntimeException(
                'Brak uczestników turnieju — dodaj zaakceptowanych zawodników lub gości',
            );
        }

        $strongPlayerIds = array_map('intval', $validated['strongPlayerIds'] ?? []);
        if (array_diff($strongPlayerIds, $playerIds) !== []) {
            throw ValidationException::withMessages([
                'strongPlayerIds' => 'Koszyk mocnych może zawierać tylko uczestników turnieju.',
            ]);
        }

        $format = TournamentFormat::from($validated['tournamentFormat']);

        if ($format === TournamentFormat::SingleElimination) {
            $bracketSize = PlayoffByePairing::nextPowerOfTwo(count($playerIds));
            $formatsByStage = TournamentMatchFormatRequestParser::fromRunInput(
                $requestAll,
                $bracketSize,
                includeGroupStage: false,
            );

            return $this->tryStartSingleElimination(
                $tournamentId,
                $playerIds,
                $formatsByStage,
            );
        }

        if ($format === TournamentFormat::DoubleElimination) {
            $bracketSize = PlayoffByePairing::nextPowerOfTwo(count($playerIds));
            $formatsByStage = TournamentMatchFormatRequestParser::fromRunInput(
                $requestAll,
                $bracketSize,
                includeGroupStage: false,
                includeThird: false,
            );
            $grandFinalMode = GrandFinalMode::from(
                $validated['grandFinalMode'] ?? GrandFinalMode::Reset->value,
            );

            return $this->tryStartDoubleElimination(
                $tournamentId,
                $playerIds,
                $grandFinalMode,
                $formatsByStage,
            );
        }

        $groupsCount = (int) $validated['groupsCount'];
        $playoffBracketSize = (int) $validated['playoffBracketSize'];
        $formatsByStage = TournamentMatchFormatRequestParser::fromRunInput(
            $requestAll,
            $playoffBracketSize,
        );

        $remaining = count($playerIds) - $playoffBracketSize;
        $hasConsolationBracket = $this->wantsConsolationBracket($validated, $requestAll);
        $consolationBracketSize = null;
        $consolationFormatsByStage = [];
        $hasConsolationThirdPlace = false;

        if ($hasConsolationBracket) {
            if ($remaining < 2) {
                throw ValidationException::withMessages([
                    'hasConsolationBracket' => 'Drabinka pocieszenia wymaga co najmniej 2 zawodników bez awansu.',
                ]);
            }

            $consolationBracketSize = PlayoffByePairing::nextPowerOfTwo($remaining);
            if ($consolationBracketSize > TournamentStartRules::MAX_BRACKET_SIZE) {
                throw ValidationException::withMessages([
                    'hasConsolationBracket' => 'Za dużo zawodników na drabinkę pocieszenia (max '
                        .TournamentStartRules::MAX_BRACKET_SIZE.').',
                ]);
            }

            $hasConsolationThirdPlace = $consolationBracketSize >= 4
                && $this->wantsFlag($validated, $requestAll, 'hasConsolationThirdPlace');
            $rawConsolation = $requestAll['consolationMatchFormats'] ?? [];
            $organizationPresets = $this->organizationPresetsForTournament($tournamentId);
            $consolationFormatsByStage = is_array($rawConsolation) && $rawConsolation !== []
                ? TournamentMatchFormatRequestParser::fromRunInput(
                    ['matchFormats' => $rawConsolation],
                    $consolationBracketSize,
                    includeGroupStage: false,
                    includeThird: $hasConsolationThirdPlace,
                )
                : TournamentMatchFormatRequestParser::defaultsForEliminationBracketSize(
                    $consolationBracketSize,
                    $organizationPresets,
                    $hasConsolationThirdPlace,
                    true,
                );
        }

        return $this->tryCreateGroupGames(
            $tournamentId,
            $playerIds,
            $groupsCount,
            $playoffBracketSize,
            $formatsByStage,
            $hasConsolationBracket,
            $consolationBracketSize,
            $consolationFormatsByStage,
            $hasConsolationThirdPlace,
            $strongPlayerIds,
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $requestAll
     */
    /**
     * @return array<string, mixed>|null
     */
    private function organizationPresetsForTournament(int $tournamentId): ?array
    {
        $tournament = $this->tournamentRepository->findModel($tournamentId, ['organization', 'season.organization']);
        $host = $tournament->organization ?? $tournament->season?->organization;
        $presets = $host?->match_format_presets;

        return is_array($presets) && $presets !== [] ? $presets : null;
    }

    private function wantsConsolationBracket(array $validated, array $requestAll): bool
    {
        return $this->wantsFlag($validated, $requestAll, 'hasConsolationBracket');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $requestAll
     */
    private function wantsFlag(array $validated, array $requestAll, string $key): bool
    {
        $raw = $validated[$key] ?? $requestAll[$key] ?? false;

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  list<int>  $group
     * @return list<array{player1_id: int, player2_id: int, sequence: int, referee_player_id: int}>
     */
    private function generateGamesForGroup(array $group): array
    {
        return GroupRoundRobinSchedule::build(array_values($group));
    }

    private function updatePointSchemeId(int $tournamentId, int $playersAmount): void
    {
        $organizationId = $this->tournamentRepository->getOrganizationIdForTournament($tournamentId);
        $pointScheme = $this->pointSchemeService->findByPlayersAmount($playersAmount, $organizationId);

        $this->tournamentRepository->updatePointSchemeId($tournamentId, $pointScheme->id);
    }
}
