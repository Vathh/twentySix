<?php

namespace App\Services\PlayoffGame;

use App\Domain\Game\PlayoffBye;
use App\Domain\Game\PlayoffGameDomain;
use App\Domain\Game\WinnerDestination;
use App\Domain\GameScoring\MatchFormat;
use App\Domain\Tournament\DoubleEliminationMatchFormatMap;
use App\Domain\Tournament\PlayoffConsolationSeeding;
use App\Domain\Tournament\PlayoffFirstRoundSeeding;
use App\DTO\GameResultDTO;
use App\Enums\BracketSide;
use App\Enums\GameType;
use App\Enums\GrandFinalMode;
use App\Enums\PlayerSlot;
use App\Factories\DoubleEliminationBracketFactory;
use App\Factories\PlayoffBracketFactory;
use App\Enums\TournamentFormat;
use App\Repositories\Game\GameRepository;
use App\Repositories\GroupStanding\GroupStandingRepository;
use App\Repositories\Player\PlayerRepository;
use App\Repositories\PlayoffGame\PlayoffGameRepository;
use App\Repositories\Tournament\TournamentMatchFormatRepository;
use App\Repositories\Tournament\TournamentRepository;
use App\Support\Tournament\PlayoffByePairing;
use App\Support\Tournament\PlayoffSlotIds;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class PlayoffService
{
    private bool $resolvingByes = false;

    public function __construct(
        private PlayoffBracketFactory $bracketFactory,
        private DoubleEliminationBracketFactory $doubleElimFactory,
        private PlayoffGameRepository $gameRepository,
        private GameRepository $groupGameRepository,
        private PlayerRepository $playerRepository,
        private GroupStandingRepository $groupStandingRepository,
        private TournamentRepository $tournamentRepository,
        private TournamentMatchFormatRepository $matchFormatRepository,
    ) {}

    public function generateBracket(int $tournamentId): void
    {
        if ($this->gameRepository->existsForTournament($tournamentId, BracketSide::Main)) {
            return;
        }

        $advancesByGroup = $this->tournamentRepository->getGroupAdvancesByGroupNumber($tournamentId);

        $advancingPlayers = $this->groupStandingRepository
            ->getAdvancingPlayersWithGroups($tournamentId, $advancesByGroup)
            ->all();

        $bracketSize = $this->tournamentRepository->getBracketSize($tournamentId);

        $firstRoundPairs = PlayoffFirstRoundSeeding::pair($advancingPlayers);

        $playoffGames = $this->bracketFactory->create($tournamentId, $bracketSize, $firstRoundPairs);

        $this->gameRepository->createMany(
            $playoffGames,
            $this->formatsByStage($tournamentId, BracketSide::Main),
        );
    }

    /**
     * Gdy sąsiednia para grup jest już rozstrzygnięta, tworzy drabinkę główną
     * (albo uzupełnia oczekujące sloty). Status turnieju zostaje przy grupach.
     *
     * $clearUnknownSlots: gdy grupa przestała być rozstrzygnięta (ponownie otwarty mecz grupowy),
     * oczekujące sloty jej par wracają do TBD zamiast zostać z nieaktualnym graczem.
     */
    public function syncEarlyMainSlots(int $tournamentId, bool $clearUnknownSlots = false): void
    {
        $tournament = $this->tournamentRepository->findModel($tournamentId);
        if ($tournament->format !== TournamentFormat::GroupsPlayoff) {
            return;
        }

        $rawAdvances = $tournament->group_advances;
        if (! is_array($rawAdvances) || $rawAdvances === []) {
            return;
        }

        $advancesByGroup = [];
        foreach (array_values($rawAdvances) as $index => $count) {
            $advancesByGroup[$index + 1] = (int) $count;
        }
        if (! PlayoffFirstRoundSeeding::supportsEarlyRelease($advancesByGroup)) {
            return;
        }

        $groupNumbers = array_keys($advancesByGroup);
        sort($groupNumbers);
        $perGroup = (int) reset($advancesByGroup);
        $finished = array_flip($this->groupGameRepository->finishedGroupNumbers($tournamentId));

        $playersByGroup = [];
        foreach ($groupNumbers as $groupNumber) {
            $playersByGroup[$groupNumber] = isset($finished[$groupNumber]) ? [] : null;
        }

        foreach ($this->groupStandingRepository->getAdvancingPlayersWithGroups($tournamentId, $advancesByGroup) as $player) {
            $groupNumber = (int) $player['group_number'];
            if ($playersByGroup[$groupNumber] === null) {
                continue;
            }
            $playersByGroup[$groupNumber][] = $player;
        }

        $pairs = PlayoffFirstRoundSeeding::pairKnownSlots($playersByGroup, $groupNumbers, $perGroup);
        $hasKnownSide = false;
        foreach ($pairs as $pair) {
            if ($pair[0] !== null || $pair[1] !== null) {
                $hasKnownSide = true;
                break;
            }
        }
        $bracketExists = $this->gameRepository->existsForTournament($tournamentId, BracketSide::Main);
        if (! $hasKnownSide && ! ($clearUnknownSlots && $bracketExists)) {
            return;
        }

        if (! $bracketExists) {
            $bracketSize = $this->tournamentRepository->getBracketSize($tournamentId);
            $playoffGames = $this->bracketFactory->create($tournamentId, $bracketSize, $pairs);
            $this->gameRepository->createMany(
                $playoffGames,
                $this->formatsByStage($tournamentId, BracketSide::Main),
            );

            return;
        }

        $bracketSize = $this->tournamentRepository->getBracketSize($tournamentId);
        $round = \App\Support\Tournament\PlayoffSlotIds::stageForFirstRoundMatchCount(intdiv($bracketSize, 2))->value;
        $games = $this->gameRepository->mainRoundGames($tournamentId, $round);
        foreach ($pairs as $index => $pair) {
            $game = $games->get($index);
            if ($game === null || (! $clearUnknownSlots && $pair[0] === null && $pair[1] === null)) {
                continue;
            }
            $this->gameRepository->replaceScheduledPlayers($game, $pair[0], $pair[1]);
        }
    }

    public function assertGroupCorrectionAllowed(int $tournamentId, int $groupNumber): void
    {
        $playerIds = $this->groupStandingRepository
            ->getByGroupNumberAndTournamentId($groupNumber, $tournamentId)
            ->map(fn ($standing) => $standing->player?->id)
            ->filter()
            ->all();

        if ($this->gameRepository->groupPlayerInStartedMainGame($tournamentId, $playerIds)) {
            throw new \DomainException('Nie można zmienić wyniku grupy — mecz playoff z tymi zawodnikami już trwa albo jest zakończony.');
        }
    }

    /**
     * Pary pocieszenia są slotami miejsc, znanymi od startu. Nazwisko wchodzi,
     * gdy grupa tego miejsca jest skończona; wolny los jest znany od razu.
     */
    public function syncEarlyConsolationSlots(int $tournamentId): void
    {
        $tournament = $this->tournamentRepository->findModel($tournamentId);
        if ($tournament->format !== TournamentFormat::GroupsPlayoff || ! $tournament->has_consolation_bracket) {
            return;
        }

        $consolationSize = (int) ($tournament->consolation_bracket_size ?? 0);
        if ($consolationSize < 2) {
            return;
        }

        try {
            $pairs = $this->knownConsolationPairs($tournamentId, $consolationSize);
            if ($pairs === null) {
                return;
            }

            $includeThird = (bool) $tournament->has_consolation_third_place && $consolationSize >= 4;

            if (! $this->gameRepository->existsForTournament($tournamentId, BracketSide::Consolation)) {
                $playoffGames = $this->bracketFactory->create(
                    $tournamentId,
                    $consolationSize,
                    $pairs,
                    BracketSide::Consolation,
                    PlayoffSlotIds::CONSOLATION_PREFIX,
                    $includeThird,
                );
                $this->gameRepository->createMany(
                    $playoffGames,
                    $this->formatsByStage($tournamentId, BracketSide::Consolation),
                );
                $this->resolveScheduledByes($tournamentId);

                return;
            }

            $round = PlayoffSlotIds::stageForFirstRoundMatchCount(intdiv($consolationSize, 2))->value;
            $games = $this->gameRepository->roundGames($tournamentId, $round, BracketSide::Consolation);
            foreach ($pairs as $index => $pair) {
                $game = $games->get($index);
                if ($game === null || ($pair[0] === null && $pair[1] === null)) {
                    continue;
                }
                $this->gameRepository->replaceScheduledPlayers($game, $pair[0], $pair[1]);
            }

            $this->resolveScheduledByes($tournamentId);
        } catch (Throwable $e) {
            \Log::error('Consolation bracket sync failed', [
                'tournamentId' => $tournamentId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<array{0: int|null, 1: int|null}>|null null, gdy żadna para nie jest jeszcze kompletna
     */
    private function knownConsolationPairs(int $tournamentId, int $consolationSize): ?array
    {
        $advancesByGroup = $this->tournamentRepository->getGroupAdvancesByGroupNumber($tournamentId);
        $slots = [];

        foreach ($this->groupStandingRepository->rosterSizesByGroup($tournamentId) as $groupNumber => $rosterSize) {
            $advance = (int) ($advancesByGroup[$groupNumber] ?? 0);
            for ($place = $advance + 1; $place <= $rosterSize; $place++) {
                $slots[] = [
                    'player_id' => -($groupNumber * 1000 + $place),
                    'group_number' => $groupNumber,
                    'place' => $place,
                ];
            }
        }

        if (count($slots) < 2 || count($slots) > $consolationSize) {
            return null;
        }

        $byeId = $this->playerRepository->byePlayerId();
        try {
            $rawPairs = PlayoffConsolationSeeding::pair($slots, $consolationSize, $byeId);
        } catch (InvalidArgumentException|RuntimeException $e) {
            \Log::info('Consolation pairs skipped', [
                'tournamentId' => $tournamentId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
        $finished = array_flip($this->groupGameRepository->finishedGroupNumbers($tournamentId));
        $playersBySlot = $this->groupStandingRepository->playerIdsByGroupPlace(
            $tournamentId,
            array_map('intval', array_keys($finished)),
        );

        $pairs = [];
        $hasKnownSide = false;
        foreach ($rawPairs as [$left, $right]) {
            $resolved = [
                $this->resolveConsolationSide($left, $byeId, $playersBySlot),
                $this->resolveConsolationSide($right, $byeId, $playersBySlot),
            ];
            if ($resolved[0] !== null || $resolved[1] !== null) {
                $hasKnownSide = true;
            }
            $pairs[] = $resolved;
        }

        return $hasKnownSide ? $pairs : null;
    }

    /**
     * @param  array<string, int>  $playersBySlot
     */
    private function resolveConsolationSide(int $side, int $byeId, array $playersBySlot): ?int
    {
        if ($side === $byeId) {
            return $byeId;
        }

        if ($side >= 0) {
            return null;
        }

        $value = -$side;
        $key = intdiv($value, 1000).':'.($value % 1000);

        return $playersBySlot[$key] ?? null;
    }

    public function generateConsolationBracket(int $tournamentId): void
    {
        $tournament = $this->tournamentRepository->findModel($tournamentId);
        if (! $tournament->has_consolation_bracket) {
            return;
        }

        $consolationSize = (int) ($tournament->consolation_bracket_size ?? 0);
        if ($consolationSize < 2) {
            return;
        }

        if ($this->gameRepository->existsForTournament($tournamentId, BracketSide::Consolation)) {
            return;
        }

        $advancesByGroup = $this->tournamentRepository->getGroupAdvancesByGroupNumber($tournamentId);
        $remaining = $this->groupStandingRepository
            ->getGroupLosers($tournamentId, $advancesByGroup)
            ->map(fn ($standing) => [
                'player_id' => $standing->player->id,
                'group_number' => $standing->groupNumber,
                'place' => $standing->place,
            ])
            ->values()
            ->all();

        if (count($remaining) < 2) {
            return;
        }

        $firstRoundPairs = $this->pairConsolationFirstRound($remaining, $consolationSize);
        $includeThird = (bool) $tournament->has_consolation_third_place && $consolationSize >= 4;
        $playoffGames = $this->bracketFactory->create(
            $tournamentId,
            $consolationSize,
            $firstRoundPairs,
            BracketSide::Consolation,
            PlayoffSlotIds::CONSOLATION_PREFIX,
            $includeThird,
        );

        $this->gameRepository->createMany(
            $playoffGames,
            $this->formatsByStage($tournamentId, BracketSide::Consolation),
        );
        $this->resolveScheduledByes($tournamentId);
    }

    /**
     * @param  list<array{player_id: int, group_number: int, place: int}>  $remaining
     * @return list<array{0: int, 1: int}>
     */
    private function pairConsolationFirstRound(array $remaining, int $bracketSize): array
    {
        return PlayoffConsolationSeeding::pair(
            $remaining,
            $bracketSize,
            $this->playerRepository->byePlayerId(),
        );
    }

    /**
     * @return array<string, MatchFormat>
     */
    private function formatsByStage(int $tournamentId, BracketSide $side): array
    {
        return $this->matchFormatRepository->getForTournament($tournamentId, $side)
            ->mapWithKeys(fn ($row) => [$row->stage => $row->toMatchFormat()])
            ->all();
    }

    /**
     * @param  list<int>  $playerIds
     */
    public function generateSingleEliminationBracket(int $tournamentId, array $playerIds): void
    {
        $bracketSize = $this->tournamentRepository->getBracketSize($tournamentId);
        $firstRoundPairs = PlayoffByePairing::pair(
            $playerIds,
            $bracketSize,
            $this->playerRepository->byePlayerId(),
        );
        $playoffGames = $this->bracketFactory->create($tournamentId, $bracketSize, $firstRoundPairs);

        $this->gameRepository->createMany(
            $playoffGames,
            $this->formatsByStage($tournamentId, BracketSide::Main),
        );
        $this->resolveScheduledByes($tournamentId);
    }

    /**
     * @param  list<int>  $playerIds
     */
    public function generateDoubleEliminationBracket(int $tournamentId, array $playerIds): void
    {
        $bracketSize = $this->tournamentRepository->getBracketSize($tournamentId);
        $tournament = $this->tournamentRepository->findModel($tournamentId);
        $reset = ($tournament->grand_final_mode?->value ?? GrandFinalMode::Reset->value)
            === GrandFinalMode::Reset->value;

        $firstRoundPairs = PlayoffByePairing::pair(
            $playerIds,
            $bracketSize,
            $this->playerRepository->byePlayerId(),
        );
        $playoffGames = $this->doubleElimFactory->create(
            $tournamentId,
            $bracketSize,
            $firstRoundPairs,
            $reset,
        );

        $formatsByStage = $this->formatsByStage($tournamentId, BracketSide::Main);

        $this->gameRepository->createMany(
            $playoffGames,
            $this->formatsForDoubleEliminationRounds($playoffGames, $formatsByStage, $bracketSize),
        );
        $this->resolveScheduledByes($tournamentId);
    }

    /**
     * Zamyka mecze z jawnym BYE (gracz vs BYE oraz BYE vs BYE) i kaskaduje awanse.
     * Puste sloty (null) to TBD — czekają na feedera, nie są walkowerem.
     */
    public function resolveScheduledByes(int $tournamentId): void
    {
        if ($this->resolvingByes) {
            return;
        }

        $this->resolvingByes = true;

        try {
            $byePlayerId = $this->playerRepository->byePlayerId();

            for ($guard = 0; $guard < 128; $guard++) {
                $progress = false;

                foreach ($this->gameRepository->getScheduledByeGames($tournamentId, $byePlayerId) as $game) {
                    $winnerId = $game->byeAdvanceWinnerId($byePlayerId);
                    if ($winnerId === null || $game->id === null) {
                        continue;
                    }

                    $byeVsBye = PlayoffBye::isByeId($game->player1Id, $byePlayerId)
                        && PlayoffBye::isByeId($game->player2Id, $byePlayerId);

                    $dto = new GameResultDTO(
                        gameId: $game->id,
                        type: GameType::PLAYOFF,
                        player1Id: $game->player1Id ?? 0,
                        player2Id: $game->player2Id ?? 0,
                        player1Score: $byeVsBye ? 0 : ($winnerId === $game->player1Id ? 1 : 0),
                        player2Score: $byeVsBye ? 0 : ($winnerId === $game->player2Id ? 1 : 0),
                        winnerId: $winnerId,
                        tournamentId: $tournamentId,
                    );

                    $this->gameRepository->finish($dto);
                    $this->propagateResult($dto, $game);
                    $progress = true;
                }

                if (! $progress) {
                    break;
                }
            }
        } finally {
            $this->resolvingByes = false;
        }
    }

    public function update(GameResultDTO $dto, PlayoffGameDomain $gameToUpdate): void
    {
        $this->gameRepository->finish($dto);
        $this->applyWinnerAdvancement($dto, $gameToUpdate);
    }

    public function applyWinnerAdvancement(GameResultDTO $dto, PlayoffGameDomain $gameToUpdate): void
    {
        $this->propagateResult($dto, $gameToUpdate);
        $this->resolveScheduledByes($gameToUpdate->tournamentId);
    }

    /**
     * Cofa awans graczy z zakończonego meczu playoff (przy ponownym otwarciu meczu).
     * Sloty docelowe muszą być jeszcze oczekujące — inaczej drabinka już poszła dalej.
     */
    public function retractAdvancement(PlayoffGameDomain $game): void
    {
        $targets = $this->advancementTargets($game);

        foreach ($targets as [$slot, $playerSlot]) {
            $target = $this->gameRepository->findModelByTournamentSlot($game->tournamentId, $slot);
            if ($target !== null && $target->status !== \App\Enums\GameStatus::SCHEDULED) {
                throw new \DomainException(
                    'Nie można otworzyć meczu ponownie — kolejny mecz drabinki już trwa albo jest zakończony. '
                    .'Najpierw otwórz ponownie lub anuluj mecz następny.',
                    \App\Support\Http\DomainExceptionHttp::UNPROCESSABLE,
                );
            }
        }

        foreach ($targets as [$slot, $playerSlot]) {
            $this->gameRepository->clearPlayerSlot($game->tournamentId, $slot, $playerSlot);
        }
    }

    /**
     * Sloty, do których wynik meczu mógł skierować graczy (lustro propagateResult).
     *
     * @return list<array{0: string, 1: PlayerSlot}>
     */
    private function advancementTargets(PlayoffGameDomain $game): array
    {
        if ($game->slot === 'GF1') {
            if (! $this->gameRepository->slotExists($game->tournamentId, 'GF2')) {
                return [];
            }

            return [['GF2', PlayerSlot::A], ['GF2', PlayerSlot::B]];
        }

        if ($game->slot === 'GF2' || PlayoffSlotIds::isTerminal($game->slot)) {
            return [];
        }

        $targets = [];
        $winnerDestination = null;

        if ($game->winnerDestinationSlot !== null) {
            $winnerDestination = WinnerDestination::parse($game->winnerDestinationSlot);
            $targets[] = [$winnerDestination->playoffSlot, $winnerDestination->playerSlot];
        }

        if ($game->loserDestinationSlot !== null) {
            $loserDestination = WinnerDestination::parse($game->loserDestinationSlot);
            $targets[] = [$loserDestination->playoffSlot, $loserDestination->playerSlot];
        } elseif ($winnerDestination !== null && PlayoffSlotIds::isFinalSlot($winnerDestination->playoffSlot)) {
            $thirdSlot = PlayoffSlotIds::thirdSlotForFinal($winnerDestination->playoffSlot);
            if ($this->gameRepository->slotExists($game->tournamentId, $thirdSlot)) {
                $targets[] = [$thirdSlot, $winnerDestination->playerSlot];
            }
        }

        return $targets;
    }

    private function propagateResult(GameResultDTO $dto, PlayoffGameDomain $gameToUpdate): void
    {
        if ($gameToUpdate->slot === 'GF1') {
            $this->advanceGrandFinal($dto, $gameToUpdate);

            return;
        }

        if ($gameToUpdate->slot === 'GF2' || PlayoffSlotIds::isTerminal($gameToUpdate->slot)) {
            return;
        }

        if ($gameToUpdate->winnerDestinationSlot !== null) {
            $winnerDestination = WinnerDestination::parse($gameToUpdate->winnerDestinationSlot);
            $this->advancePlayer(
                $gameToUpdate->tournamentId,
                $winnerDestination->playoffSlot,
                $dto->winnerId,
                $winnerDestination->playerSlot,
            );
        }

        $loserId = $dto->winnerId === $dto->player1Id ? $dto->player2Id : $dto->player1Id;

        if ($loserId > 0 && $gameToUpdate->loserDestinationSlot !== null) {
            $loserDestination = WinnerDestination::parse($gameToUpdate->loserDestinationSlot);
            $this->advancePlayer(
                $gameToUpdate->tournamentId,
                $loserDestination->playoffSlot,
                $loserId,
                $loserDestination->playerSlot,
            );
        } elseif (
            $loserId > 0
            && $gameToUpdate->winnerDestinationSlot !== null
            && PlayoffSlotIds::isFinalSlot(WinnerDestination::parse($gameToUpdate->winnerDestinationSlot)->playoffSlot)
        ) {
            $winnerDestination = WinnerDestination::parse($gameToUpdate->winnerDestinationSlot);
            $thirdSlot = PlayoffSlotIds::thirdSlotForFinal($winnerDestination->playoffSlot);
            if (! $this->gameRepository->slotExists($gameToUpdate->tournamentId, $thirdSlot)) {
                return;
            }
            $this->advancePlayer(
                $gameToUpdate->tournamentId,
                $thirdSlot,
                $loserId,
                $winnerDestination->playerSlot,
            );
        }
    }

    private function advanceGrandFinal(GameResultDTO $dto, PlayoffGameDomain $game): void
    {
        $tournament = $this->tournamentRepository->findModelOrNull($game->tournamentId);
        if ($tournament === null) {
            return;
        }

        $mode = $tournament->grand_final_mode ?? GrandFinalMode::Single;
        if ($mode !== GrandFinalMode::Reset) {
            return;
        }

        // Slot A = mistrz WB, B = mistrz LB. Reset tylko gdy wygra LB (player2).
        if ($dto->winnerId !== $dto->player2Id) {
            return;
        }

        $this->advancePlayer($game->tournamentId, 'GF2', $dto->player1Id, PlayerSlot::A);
        $this->advancePlayer($game->tournamentId, 'GF2', $dto->player2Id, PlayerSlot::B);
    }

    public function advancePlayer(int $tournamentId, string $playoffSlot, int $winnerId, PlayerSlot $playerSlot): void
    {
        match ($playerSlot) {
            PlayerSlot::A => $this->gameRepository->setPlayer1Slot($tournamentId, $playoffSlot, $winnerId),
            PlayerSlot::B => $this->gameRepository->setPlayer2Slot($tournamentId, $playoffSlot, $winnerId),
        };
    }

    /**
     * @param  Collection<int, PlayoffGameDomain>  $games
     * @param  array<string, MatchFormat>  $formatsByStage
     * @return array<string, MatchFormat>
     */
    private function formatsForDoubleEliminationRounds(Collection $games, array $formatsByStage, int $bracketSize): array
    {
        $byRound = [];

        foreach ($games as $game) {
            if (isset($byRound[$game->round])) {
                continue;
            }

            $stage = DoubleEliminationMatchFormatMap::stageForRound($game->round, $bracketSize);
            $byRound[$game->round] = $formatsByStage[$game->round]
                ?? $formatsByStage[$stage->value]
                ?? MatchFormat::default();
        }

        return $byRound;
    }
}
