<?php

namespace App\Services\Competition;

use App\Domain\Game\GroupGameDomain;
use App\Domain\Game\PlayoffGameDomain;
use App\Domain\Game\WinnerDestination;
use App\Domain\GroupStandingDomain;
use App\Domain\OrganizationDomain;
use App\Domain\SeasonDomain;
use App\Domain\Stats\ThreeDartAverageSet;
use App\Domain\Tournament\TournamentDomain;
use App\Enums\BracketSide;
use App\Enums\GameStage;
use App\Enums\TournamentStatus;
use App\Models\League\League;
use App\Models\Organization\Organization;
use App\Models\Player\Player;
use App\Models\Season\Season;
use App\Models\Tournament\Tournament;
use App\Queries\GetTournamentData;
use App\Queries\TournamentVisibilityQuery;
use App\Repositories\Tournament\TournamentRepository;
use App\Services\Season\SeasonStatsService;
use App\Services\Stats\CompetitionThreeDartAverageService;
use App\Services\Tournament\PlayoffBracketOutline;
use App\Support\Text\PolishFold;
use App\Support\Tournament\GroupRosterOrder;
use App\Support\Tournament\PlayoffRoundLabel;
use App\ViewModels\TournamentDataViewModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class CompetitionShowSerializer
{
    public function __construct(
        private SeasonStatsService $seasonStatsService,
        private GetTournamentData $getTournamentData,
        private CompetitionThreeDartAverageService $threeDartAverages,
        private PlayoffBracketOutline $playoffBracketOutline,
        private TournamentRepository $tournaments,
        private TournamentVisibilityQuery $visibilityQuery,
    ) {}

    /**
     * @return array{organization: array, seasons: list<array>, leagues: list<array>}
     */
    public function organization(Organization $organization): array
    {
        $organization->load([
            'seasons' => fn ($query) => $query->withCount('tournaments'),
            'leagues.divisions',
            'admins.player',
            'relatedUsers.player',
            'guests',
        ]);
        $organization->loadCount(['relatedUsers', 'guests', 'tournaments', 'oneOffTournaments', 'seasons']);
        $domain = OrganizationDomain::fromEloquent($organization, ['seasons']);
        $seasons = collect($domain->seasons)
            ->sortByDesc(fn (SeasonDomain $season) => $season->updatedAt?->getTimestamp() ?? 0)
            ->values()
            ->map(fn (SeasonDomain $season) => [
                'id' => $season->id,
                'name' => $season->name,
                'startDate' => $season->getStartDate(),
                'endDate' => $season->getEndDate(),
                'dateLabel' => $season->getPlayDatesFormatted(),
                'tournamentCountLabel' => $season->tournamentCountLabel(),
            ])
            ->all();
        $leagues = $organization->leagues
            ->sortBy('name')
            ->values()
            ->map(function (League $league) {
                $divisionCount = $league->divisions->count();

                return [
                    'id' => $league->id,
                    'name' => $league->name,
                    'divisionCount' => $divisionCount,
                    'divisionLabel' => $divisionCount.' '.PolishFold::word($divisionCount, 'szczebel', 'szczeble', 'szczebli'),
                ];
            })
            ->all();
        $oneOffTournaments = $this->tournaments
            ->oneOffForOrganization($organization->id, Auth::id())
            ->map(function (Tournament $tournament) {
                $visibility = $tournament->visibility ?? \App\Enums\TournamentVisibility::Public;

                return [
                    'id' => (int) $tournament->id,
                    'name' => $tournament->name,
                    'date' => $tournament->date?->format('Y-m-d'),
                    'statusLabel' => $tournament->status->label(),
                    'statusVariant' => $tournament->status->badgeVariant(),
                    'visibility' => $visibility->value,
                    'visibilityLabel' => $visibility->badgeLabel(),
                ];
            })
            ->all();

        return [
            'organization' => [
                'id' => $domain->id,
                'name' => $domain->name,
                'description' => $domain->description,
                'createdAt' => $domain->createdAtDate(),
                'updatedAt' => $domain->updatedAtDate(),
                'logoUrl' => $domain->logoUrl(),
                'initials' => Player::initialsFromName($domain->name),
                'relatedUserCount' => $domain->relatedUserCount,
                'guestCount' => $domain->guestCount,
                'seasonCount' => $domain->seasonCount,
                'tournamentCount' => $domain->tournamentCount,
            ],
            'seasons' => $seasons,
            'leagues' => $leagues,
            'oneOffTournaments' => $oneOffTournaments,
            'admins' => $this->userNames($organization->admins),
            'relatedUsers' => $this->userNames($organization->relatedUsers),
            'guests' => $organization->guests
                ->map(fn ($guest) => [
                    'id' => (int) $guest->id,
                    'name' => (string) $guest->name,
                ])
                ->sortBy(fn (array $row) => mb_strtolower($row['name']))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{season: array, organization: ?array{id: int, name: string}, tournaments: list<array>, standings: list<array>, standingsHasMore: bool}
     */
    public function season(Season $season): array
    {
        $season->loadMissing(['organization', 'tournaments', 'admins.player']);
        if ($season->organization !== null) {
            $season->organization->loadCount(['relatedUsers', 'guests']);
        }
        $domain = SeasonDomain::fromEloquent($season, ['organization', 'tournaments']);

        $visibleIds = Tournament::query()
            ->where('season_id', $season->id)
            ->tap(fn ($query) => $this->visibilityQuery->applyVisibleTo($query, Auth::id()))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $tournaments = $domain->tournaments
            ->filter(fn (TournamentDomain $tournament) => in_array($tournament->id, $visibleIds, true))
            ->sortBy(function (TournamentDomain $tournament) {
                $rank = match ($tournament->status) {
                    TournamentStatus::GROUP, TournamentStatus::PLAYOFF => 0,
                    TournamentStatus::CREATED => 1,
                    TournamentStatus::FINISHED => 2,
                };
                $dateKey = PHP_INT_MAX - ($tournament->date?->getTimestamp() ?? 0);

                return sprintf('%d-%010d', $rank, $dateKey);
            })
            ->values()
            ->map(fn (TournamentDomain $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'date' => $t->getDate(),
                'statusLabel' => $t->status->label(),
                'statusVariant' => $t->status->badgeVariant(),
                'visibility' => $t->visibility->value,
                'visibilityLabel' => $t->visibility->badgeLabel(),
            ])
            ->all();

        $standingsPage = $this->seasonStatsService->getStandingsPage($season->id, 1);

        return [
            'season' => [
                'id' => $domain->id,
                'name' => $domain->name,
                'startDate' => $domain->getStartDate(),
                'endDate' => $domain->getEndDate(),
                'updatedAt' => $domain->getUpdatedAtDate(),
            ],
            'organization' => $domain->organization
                ? ['id' => $domain->organization->id, 'name' => $domain->organization->name]
                : null,
            'community' => $domain->organization
                ? [
                    'relatedUserCount' => $domain->organization->relatedUserCount,
                    'guestCount' => $domain->organization->guestCount,
                ]
                : null,
            'admins' => $this->userNames($season->admins),
            'tournaments' => $tournaments,
            'standings' => $this->mapStandingsRows($standingsPage['items']),
            'standingsHasMore' => $standingsPage['has_more'],
        ];
    }

    /**
     * @return array{items: list<array>, has_more: bool}
     */
    public function seasonStandingsPage(Season $season, int $page): array
    {
        $pageData = $this->seasonStatsService->getStandingsPage($season->id, $page);

        return [
            'items' => $this->mapStandingsRows($pageData['items']),
            'has_more' => $pageData['has_more'],
        ];
    }

    /**
     * @param  list<object>  $rows
     * @return list<array<string, mixed>>
     */
    private function mapStandingsRows(array $rows): array
    {
        return array_map(static fn (object $row) => [
            'place' => (int) $row->place,
            'playerId' => (int) $row->player_id,
            'playerName' => (string) $row->player_name,
            'userId' => $row->user_id !== null ? (int) $row->user_id : null,
            'points' => (int) $row->points,
            'countMax' => (int) $row->count_max,
            'count170Plus' => (int) $row->count_170_plus,
            'countQf' => (int) $row->count_qf,
            'countHf' => (int) $row->count_hf,
            'bestQf' => $row->best_qf !== null ? (int) $row->best_qf : null,
            'bestHf' => $row->best_hf !== null ? (int) $row->best_hf : null,
        ], $rows);
    }

    public function tournament(Tournament $tournament): array
    {
        $viewModel = $this->getTournamentData->get($tournament->id);
        $payload = $this->tournamentFromViewModel($viewModel);
        $tournament->loadMissing('admins.player');
        $payload['admins'] = $this->userNames($tournament->admins);

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function tournamentFromViewModel(TournamentDataViewModel $viewModel): array
    {
        $tournament = $viewModel->tournament();
        $season = $viewModel->season();
        $organization = $viewModel->hostOrganization();

        $showStageInResults = $tournament->format !== \App\Enums\TournamentFormat::DoubleElimination;
        $averages = $this->threeDartAverages->forTournamentMatches(
            $viewModel->tournament->games->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $viewModel->tournament->playoffGames->pluck('id')->map(fn ($id) => (int) $id)->all(),
        );

        return [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'date' => $tournament->getDate(),
                'description' => $tournament->description,
                'status' => $tournament->status->value,
                'statusLabel' => $tournament->status->label(),
                'statusVariant' => $tournament->status->badgeVariant(),
                'visibility' => $tournament->visibility->value,
                'visibilityLabel' => $tournament->visibility->label(),
                'visibilityBadgeLabel' => $tournament->visibility->badgeLabel(),
                'informalNotice' => $tournament->visibility->informalNotice(),
                'countsTowardOfficialRecord' => $tournament->visibility->countsTowardOfficialRecord(),
                'isStarted' => $tournament->isStarted(),
                'hasPlayoff' => $tournament->showsBracketPreview(),
                'tracksSeasonPoints' => $tournament->tracksSeasonPoints(),
                'format' => $tournament->format->value,
                'showStageInResults' => $showStageInResults,
                'tournamentAverage' => $averages->tournamentAverage(),
            ],
            'organization' => $organization,
            'season' => $season
                ? ['id' => $season->id, 'name' => $season->name]
                : null,
            'availableTabs' => $this->availableTabs($tournament),
            'results' => $this->mapResults($viewModel->results(), $showStageInResults, $averages),
            'groups' => $this->mapGroups($viewModel, $averages),
            'playoff' => $this->mapPlayoff(
                $mainPlayoff = $this->playoffBracketOutline->fill($viewModel->tournament, $viewModel->playoffGames(), BracketSide::Main),
                $averages,
            ),
            'playoffBrackets' => $this->doubleEliminationBrackets($mainPlayoff, $averages),
            'consolationPlayoff' => $this->mapPlayoff(
                $this->playoffBracketOutline->fill(
                    $viewModel->tournament,
                    $viewModel->playoffGames(BracketSide::Consolation),
                    BracketSide::Consolation,
                ),
                $averages,
            ),
            'achievements' => $this->mapAchievements($viewModel->achievements()),
        ];
    }

    /**
     * @return list<string>
     */
    private function availableTabs(TournamentDomain $tournament): array
    {
        if (! $tournament->isStarted()) {
            return [];
        }

        if ($tournament->format->isEliminationOnly()) {
            return ['results', 'playoff', 'achievements'];
        }

        $tabs = ['results', 'groups', 'achievements'];
        if ($tournament->showsBracketPreview()) {
            array_splice($tabs, 1, 0, ['playoff']);
        }

        return $tabs;
    }

    /**
     * @param  Collection<int, array{player: mixed, place: mixed, points: mixed, stage: mixed, stageLabel?: ?string}>  $results
     * @return list<array<string, mixed>>
     */
    private function mapResults(Collection $results, bool $showStageInResults, ThreeDartAverageSet $averages): array
    {
        return $results->map(function (array $result) use ($showStageInResults, $averages) {
            $player = $result['player'];
            $stage = $result['stage'] ?? null;
            $playerId = $player?->id !== null ? (int) $player->id : 0;

            return [
                'place' => $result['place'] ?? null,
                'playerId' => $player?->id,
                'playerName' => $player?->name ?? '—',
                'userId' => $player?->userId,
                'average' => $playerId > 0 ? $averages->tournamentPlayerAverage($playerId) : null,
                'points' => $result['points'] ?? null,
                'stageLabel' => $showStageInResults
                    ? ($result['stageLabel']
                        ?? (($stage instanceof GameStage) ? $stage->label() : null))
                    : null,
            ];
        })->values()->all();
    }

    /**
     * @return list<array{groupNumber: int, standings: list<array>, games: list<array>}>
     */
    private function mapGroups(TournamentDataViewModel $viewModel, ThreeDartAverageSet $averages): array
    {
        $standingsByGroup = $viewModel->groupStandings();
        $gamesByGroup = $viewModel->games();
        $highlights = $viewModel->groupPlayoffHighlights();
        $groups = [];

        foreach ($viewModel->groupNumbers() as $groupNumber) {
            $groupNumber = (int) $groupNumber;
            /** @var array<int, GroupStandingDomain> $standings */
            $standings = $standingsByGroup[$groupNumber] ?? [];
            $standingRows = array_map(
                fn (GroupStandingDomain $s) => [
                    'playerId' => $s->player?->id,
                    'playerName' => $s->player?->name ?? '—',
                    'userId' => $s->player?->userId,
                    'average' => $s->player?->id !== null
                        ? $averages->groupPlayerAverage((int) $s->player->id)
                        : null,
                    'gamesPlayed' => $s->gamesPlayed,
                    'gamesWon' => $s->gamesWon,
                    'gamesLost' => $s->gamesLost,
                    'matchUnitsDifference' => $s->matchUnitsDifference,
                    'points' => $s->points,
                    'place' => $s->place,
                ],
                GroupRosterOrder::byName($standings, fn (GroupStandingDomain $s) => $s->player?->name),
            );

            $seenGameIds = [];
            $gameRows = [];
            foreach ($gamesByGroup[$groupNumber] ?? [] as $opponents) {
                foreach ($opponents as $game) {
                    if (! $game instanceof GroupGameDomain || isset($seenGameIds[$game->id])) {
                        continue;
                    }
                    $seenGameIds[$game->id] = true;
                    $gameRows[] = $this->mapGame($game, $averages, ThreeDartAverageSet::KIND_GROUP);
                }
            }

            $groups[] = [
                'groupNumber' => $groupNumber,
                'groupAverage' => $averages->averageForPlayers(
                    ThreeDartAverageSet::KIND_GROUP,
                    array_values(array_filter(array_map(
                        fn (array $row) => $row['playerId'] ?? null,
                        $standingRows,
                    ))),
                ),
                'standings' => $standingRows,
                'games' => $gameRows,
                'playoffHighlight' => $highlights[$groupNumber] ?? [
                    'complete' => false,
                    'advanceCount' => 0,
                    'advancingPlayerIds' => [],
                ],
            ];
        }

        return $groups;
    }

    /**
     * @param  array<string, list<PlayoffGameDomain>>  $playoffGames
     * @param  list<string>|null  $order
     * @return list<array{round: string, roundLabel: string, games: list<array>}>
     */
    private function mapPlayoff(array $playoffGames, ThreeDartAverageSet $averages, ?array $order = null): array
    {
        $order ??= [
            GameStage::SIXTYFOUR->value,
            GameStage::THIRTYTWO->value,
            GameStage::SIXTEEN->value,
            GameStage::EIGHT->value,
            GameStage::QUARTER->value,
            GameStage::SEMI->value,
            GameStage::THIRD->value,
            GameStage::FINAL->value,
        ];

        $bySlot = [];
        foreach ($playoffGames as $games) {
            foreach ($games as $game) {
                if ($game instanceof PlayoffGameDomain && $game->slot !== '') {
                    $bySlot[$game->slot] = $game;
                }
            }
        }

        $rounds = [];
        foreach ($order as $roundValue) {
            if (! isset($playoffGames[$roundValue]) || $playoffGames[$roundValue] === []) {
                continue;
            }
            $stage = GameStage::tryFrom($roundValue);
            $sorted = collect($playoffGames[$roundValue])
                ->sortBy(fn (PlayoffGameDomain $game) => $this->slotSortKey($game->slot))
                ->values()
                ->all();
            $rounds[] = [
                'round' => $roundValue,
                'roundLabel' => $stage?->label() ?? PlayoffRoundLabel::label($roundValue),
                'games' => array_map(
                    fn (PlayoffGameDomain $game) => $this->mapPlayoffGame($game, $bySlot, $averages),
                    $sorted,
                ),
            ];
        }

        return $rounds;
    }

    /**
     * Osobny podział drabinki DE. Dla single elimination zwraca null, a `playoff` zostaje jak dotychczas.
     *
     * @param  array<string, list<PlayoffGameDomain>>  $playoffGames
     * @return list<array{key: string, label: string, rounds: list<array{round: string, roundLabel: string, games: list<array>}>}>|null
     */
    private function doubleEliminationBrackets(array $playoffGames, ThreeDartAverageSet $averages): ?array
    {
        $keys = array_map(strval(...), array_keys($playoffGames));
        $isDouble = false;
        foreach ($keys as $key) {
            if (preg_match('/^[WL]\d+$/', $key) === 1 || in_array($key, ['GF', 'GF1', 'GF2'], true)) {
                $isDouble = true;
                break;
            }
        }
        if (! $isDouble) {
            return null;
        }

        $sections = array_values(array_filter([
            $this->bracketSection('winners', 'Wygrani', $playoffGames, $this->roundKeysMatching($keys, '/^W\d+$/'), $averages),
            $this->bracketSection('losers', 'Przegrani', $playoffGames, $this->roundKeysMatching($keys, '/^L\d+$/'), $averages),
            $this->bracketSection('final', 'Finał', $playoffGames, array_values(array_filter(
                ['GF', 'GF1', 'GF2'],
                fn (string $key) => isset($playoffGames[$key]) && $playoffGames[$key] !== [],
            )), $averages),
        ], fn (array $section) => $section['rounds'] !== []));

        return $sections === [] ? null : $sections;
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function roundKeysMatching(array $keys, string $pattern): array
    {
        $matched = array_values(array_filter($keys, fn (string $key) => preg_match($pattern, $key) === 1));
        usort($matched, fn (string $a, string $b) => ((int) substr($a, 1)) <=> ((int) substr($b, 1)));

        return $matched;
    }

    /**
     * @param  array<string, list<PlayoffGameDomain>>  $playoffGames
     * @param  list<string>  $roundKeys
     * @return array{key: string, label: string, rounds: list<array{round: string, roundLabel: string, games: list<array>}>}
     */
    private function bracketSection(
        string $key,
        string $label,
        array $playoffGames,
        array $roundKeys,
        ThreeDartAverageSet $averages,
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'rounds' => $this->mapPlayoff($playoffGames, $averages, $roundKeys),
        ];
    }

    /**
     * @param  array<string, PlayoffGameDomain>  $bySlot
     * @return array<string, mixed>
     */
    private function mapPlayoffGame(PlayoffGameDomain $game, array $bySlot, ThreeDartAverageSet $averages): array
    {
        $row = $this->mapGame($game, $averages, ThreeDartAverageSet::KIND_PLAYOFF);
        $row['slot'] = $game->slot;
        $row['round'] = $game->round;

        $nextSlot = $this->nextSlotFromDestination($game->winnerDestinationSlot);
        $next = $nextSlot !== null ? ($bySlot[$nextSlot] ?? null) : null;
        $row['nextSlot'] = $nextSlot;
        $row['nextGameId'] = $next?->id;
        $row['nextRound'] = $next?->round;

        return $row;
    }

    private function nextSlotFromDestination(?string $destination): ?string
    {
        if ($destination === null || $destination === '') {
            return null;
        }

        try {
            return WinnerDestination::parse($destination)->playoffSlot;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private function slotSortKey(string $slot): int
    {
        if (preg_match('/_(\d+)$/', $slot, $matches) === 1) {
            return (int) $matches[1];
        }

        return 0;
    }

    /**
     * @param  Collection<int, array{player: mixed, max: int, one_seventy: int, qf: list, hf: list}>  $achievements
     * @return list<array<string, mixed>>
     */
    private function mapAchievements(Collection $achievements): array
    {
        return $achievements->map(function (array $row) {
            $player = $row['player'];
            $qfValues = collect($row['qf'] ?? [])
                ->map(fn ($item) => (int) (is_object($item) ? ($item->value ?? 0) : $item))
                ->filter(fn (int $v) => $v > 0)
                ->values()
                ->all();
            $hfValues = collect($row['hf'] ?? [])
                ->map(fn ($item) => (int) (is_object($item) ? ($item->value ?? 0) : $item))
                ->filter(fn (int $v) => $v > 0)
                ->values()
                ->all();

            return [
                'playerId' => $player?->id,
                'playerName' => $player?->name ?? '—',
                'userId' => $player?->userId,
                'max' => (int) ($row['max'] ?? 0),
                'oneSeventy' => (int) ($row['one_seventy'] ?? 0),
                'qf' => $qfValues,
                'hf' => $hfValues,
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapGame(GroupGameDomain|PlayoffGameDomain $game, ThreeDartAverageSet $averages, string $kind): array
    {
        $player1Id = $game->player1?->id !== null ? (int) $game->player1->id : 0;
        $player2Id = $game->player2?->id !== null ? (int) $game->player2->id : 0;
        $gameId = (int) $game->id;

        return [
            'id' => $game->id,
            'player1' => [
                'id' => $game->player1?->id,
                'name' => $game->player1?->name ?? 'TBD',
                'userId' => $game->player1?->userId,
            ],
            'player2' => [
                'id' => $game->player2?->id,
                'name' => $game->player2?->name ?? 'TBD',
                'userId' => $game->player2?->userId,
            ],
            'player1Average' => $player1Id > 0 ? $averages->matchAverage($kind, $gameId, $player1Id) : null,
            'player2Average' => $player2Id > 0 ? $averages->matchAverage($kind, $gameId, $player2Id) : null,
            'score1' => $game->player1Score,
            'score2' => $game->player2Score,
            'winnerId' => $game->winner?->id,
            'status' => $game->status->value,
            'sequence' => $game instanceof GroupGameDomain ? $game->sequence : null,
            'referee' => $game instanceof GroupGameDomain && $game->referee !== null
                ? [
                    'id' => $game->referee->id,
                    'name' => $game->referee->name,
                ]
                : null,
        ];
    }

    /**
     * @param  Collection<int, \App\Models\Users\User>  $users
     * @return list<array{id: int, name: string}>
     */
    private function userNames(Collection $users): array
    {
        return $users
            ->map(fn ($user) => [
                'id' => (int) $user->id,
                'playerId' => $user->player?->id !== null ? (int) $user->player->id : null,
                'name' => $user->player?->name ?? '—',
            ])
            ->sortBy(fn (array $row) => mb_strtolower($row['name']))
            ->values()
            ->all();
    }
}
