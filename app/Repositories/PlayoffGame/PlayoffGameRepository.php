<?php

namespace App\Repositories\PlayoffGame;

use App\Domain\Game\PlayoffGameDomain;
use App\Domain\Game\WinnerDestination;
use App\Domain\GameScoring\MatchFormat;
use App\DTO\GameResultDTO;
use App\Enums\BracketSide;
use App\Enums\GameStatus;
use App\Models\PlayoffGame\PlayoffGame;
use App\Support\GameScoring\ScoringLock;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlayoffGameRepository
{
    public function slotExists(int $tournamentId, string $slot): bool
    {
        return PlayoffGame::query()
            ->where('tournament_id', $tournamentId)
            ->where('slot', $slot)
            ->exists();
    }

    public function existsForTournament(int $tournamentId, ?BracketSide $side = null): bool
    {
        $query = PlayoffGame::query()->where('tournament_id', $tournamentId);
        if ($side !== null) {
            $query->where('bracket_side', $side);
        }

        return $query->exists();
    }

    /**
     * @return Collection<int, PlayoffGame>
     */
    public function mainRoundGames(int $tournamentId, string $round): Collection
    {
        return $this->roundGames($tournamentId, $round, BracketSide::Main);
    }

    /**
     * @return Collection<int, PlayoffGame>
     */
    public function roundGames(int $tournamentId, string $round, BracketSide $side): Collection
    {
        return PlayoffGame::query()
            ->where('tournament_id', $tournamentId)
            ->where('bracket_side', $side)
            ->where('round', $round)
            ->get()
            ->sortBy(function (PlayoffGame $game): int {
                $slot = (string) $game->slot;
                if (! str_contains($slot, '_')) {
                    return 0;
                }

                return (int) substr($slot, (int) strrpos($slot, '_') + 1);
            })
            ->values();
    }

    public function replaceScheduledPlayers(PlayoffGame $game, ?int $player1Id, ?int $player2Id): void
    {
        if ($game->status !== GameStatus::SCHEDULED) {
            return;
        }

        if ((int) $game->player1_id === (int) $player1Id && (int) $game->player2_id === (int) $player2Id) {
            if ($player1Id !== null || $game->player1_id === null) {
                if ($player2Id !== null || $game->player2_id === null) {
                    return;
                }
            }
        }

        $game->player1_id = $player1Id;
        $game->player2_id = $player2Id;
        $game->save();
    }

    /** Mecz główny albo pocieszenia, który już wystartował albo się skończył. */
    public function groupPlayerInStartedMainGame(int $tournamentId, array $playerIds): bool
    {
        if ($playerIds === []) {
            return false;
        }

        return PlayoffGame::query()
            ->where('tournament_id', $tournamentId)
            ->where('status', '!=', GameStatus::SCHEDULED)
            ->where(function ($query) use ($playerIds) {
                $query->whereIn('player1_id', $playerIds)
                    ->orWhereIn('player2_id', $playerIds);
            })
            ->exists();
    }

    /**
     * @param  Collection<PlayoffGameDomain>  $games
     * @param  array<string, MatchFormat>  $formatsByStage
     */
    public function createMany(Collection $games, array $formatsByStage = []): void
    {
        foreach ($games as $game) {
            $format = $formatsByStage[$game->round] ?? MatchFormat::default();

            PlayoffGame::create(array_merge([
                'tournament_id' => $game->tournamentId,
                'bracket_side' => $game->bracketSide,
                'round' => $game->round,
                'slot' => $game->slot,
                'player1_id' => $game->player1Id ?: null,
                'player2_id' => $game->player2Id ?: null,
                'winner_destination_slot' => $game->winnerDestinationSlot ?: null,
                'loser_destination_slot' => $game->loserDestinationSlot ?: null,
            ], $format->toDatabaseColumns()));
        }
    }

    public function finish(GameResultDTO $dto): void
    {
        DB::table('playoff_games')
            ->where('id', $dto->gameId)
            ->update([
                'player1_score' => $dto->player1Score,
                'player2_score' => $dto->player2Score,
                'player1_legs_in_set' => 0,
                'player2_legs_in_set' => 0,
                'current_set_number' => 1,
                'winner_id' => $dto->winnerId,
                'status' => GameStatus::FINISHED,
                'finished_at' => DB::raw('COALESCE(finished_at, NOW())'),
            ]);
    }

    public function tryLockScheduled(int $gameId, int $tokenId): bool
    {
        $query = PlayoffGame::query()
            ->where('id', $gameId)
            ->whereNotNull('player1_id')
            ->whereNotNull('player2_id')
            ->whereHas('player1', fn ($q) => $q->where('is_bye', false))
            ->whereHas('player2', fn ($q) => $q->where('is_bye', false));
        ScoringLock::constrainClaimable($query, $tokenId);

        $query->update([
            'status' => GameStatus::IN_PROGRESS,
            'scoring_token_id' => $tokenId,
            'scoring_lock_expires_at' => ScoringLock::until(),
        ]);

        return $this->holdsFreshLock($gameId, $tokenId);
    }

    public function tryRenewLock(int $gameId, int $tokenId): bool
    {
        DB::table('playoff_games')
            ->where('id', $gameId)
            ->where('status', GameStatus::IN_PROGRESS)
            ->where('scoring_token_id', $tokenId)
            ->update(['scoring_lock_expires_at' => ScoringLock::until()]);

        return $this->holdsFreshLock($gameId, $tokenId);
    }

    public function tryExpireLock(int $gameId, int $tokenId): bool
    {
        return DB::table('playoff_games')
            ->where('id', $gameId)
            ->where('status', GameStatus::IN_PROGRESS)
            ->where('scoring_token_id', $tokenId)
            ->update([
                'scoring_token_id' => null,
                'scoring_lock_expires_at' => ScoringLock::releasedAt(),
            ]) === 1;
    }

    private function holdsFreshLock(int $gameId, int $tokenId): bool
    {
        return DB::table('playoff_games')
            ->where('id', $gameId)
            ->where('status', GameStatus::IN_PROGRESS)
            ->where('scoring_token_id', $tokenId)
            ->where('scoring_lock_expires_at', '>', now())
            ->exists();
    }

    public function tryUnlockInProgress(int $gameId, int $tokenId): bool
    {
        return DB::table('playoff_games')
            ->where('id', $gameId)
            ->where('status', GameStatus::IN_PROGRESS)
            ->where(function ($query) use ($tokenId) {
                $query->where('scoring_token_id', $tokenId)
                    ->orWhereNull('scoring_token_id');
            })
            ->update([
                'status' => GameStatus::SCHEDULED,
                'scoring_token_id' => null,
                'scoring_lock_expires_at' => null,
            ]) === 1;
    }

    public function isInProgress(int $gameId): bool
    {
        return PlayoffGame::query()
            ->where('id', $gameId)
            ->where('status', GameStatus::IN_PROGRESS)
            ->exists();
    }

    /**
     * @return Collection<PlayoffGameDomain>
     */
    public function getActive(int $tournamentId, ?int $scoringTokenId = null): Collection
    {
        $query = PlayoffGame::with(['tournament', 'player1', 'player2'])
            ->where('tournament_id', $tournamentId);
        ScoringLock::constrainAvailable($query, $scoringTokenId);

        return $query
            ->whereNotNull('player1_id')
            ->whereNotNull('player2_id')
            ->whereHas('player1', fn ($q) => $q->where('is_bye', false))
            ->whereHas('player2', fn ($q) => $q->where('is_bye', false))
            ->get()
            ->map(fn ($game) => PlayoffGameDomain::fromEloquent($game, ['tournament', 'player1', 'player2']));
    }

    /**
     * @return Collection<PlayoffGameDomain>
     */
    public function getAllForTournament(int $tournamentId): Collection
    {
        return PlayoffGame::with(['player1', 'player2'])
            ->where('tournament_id', $tournamentId)
            ->get()
            ->map(fn ($game) => PlayoffGameDomain::fromEloquent($game, ['player1', 'player2']));
    }

    public function find(int $id): ?PlayoffGameDomain
    {
        return PlayoffGameDomain::fromEloquent(PlayoffGame::where('id', $id)->firstOrFail());
    }

    /**
     * @param  string[]  $relations
     */
    public function findModel(int $gameId, array $relations = []): PlayoffGame
    {
        return PlayoffGame::with($relations)->findOrFail($gameId);
    }

    public function findModelOrNull(int $gameId): ?PlayoffGame
    {
        return PlayoffGame::query()->find($gameId);
    }

    public function save(PlayoffGame $game): void
    {
        $game->save();
    }

    /**
     * Mecz wraca do oczekujących. Wynik startowy domyślnie 0:0; przy ponownym otwarciu
     * zakończonego meczu można podać wynik częściowy, od którego gra jest kontynuowana.
     */
    public function resetToScheduled(
        PlayoffGame $game,
        int $player1Score = 0,
        int $player2Score = 0,
        int $currentSetNumber = 1,
    ): void {
        $game->status = GameStatus::SCHEDULED;
        $game->player1_score = $player1Score;
        $game->player2_score = $player2Score;
        $game->player1_legs_in_set = 0;
        $game->player2_legs_in_set = 0;
        $game->current_set_number = $currentSetNumber;
        $game->winner_id = null;
        $game->finished_at = null;
        $game->scoring_token_id = null;
        $game->scoring_lock_expires_at = null;
        $this->save($game);
    }

    public function setPlayer1Slot(int $tournamentId, string $slot, int $playerId): void
    {
        $this->assignPlayerToSlot($tournamentId, $slot, $playerId, 'player1_id');
    }

    public function setPlayer2Slot(int $tournamentId, string $slot, int $playerId): void
    {
        $this->assignPlayerToSlot($tournamentId, $slot, $playerId, 'player2_id');
    }

    private function assignPlayerToSlot(int $tournamentId, string $slot, int $playerId, string $column): void
    {
        $game = PlayoffGame::where('tournament_id', $tournamentId)
            ->where('slot', $slot)
            ->first();

        if ($game === null) {
            throw new \DomainException("Brak meczu w slocie {$slot}.");
        }

        if ($game->status !== GameStatus::SCHEDULED) {
            throw new \DomainException("Nie można wpisać zawodnika do meczu, który nie jest oczekujący ({$slot}).");
        }

        $game->{$column} = $playerId;
        $game->save();
    }

    public function clearPlayerSlot(int $tournamentId, string $slot, \App\Enums\PlayerSlot $playerSlot): void
    {
        $game = $this->findModelByTournamentSlot($tournamentId, $slot);
        if ($game === null) {
            return;
        }

        $column = $playerSlot === \App\Enums\PlayerSlot::A ? 'player1_id' : 'player2_id';
        $game->{$column} = null;
        $game->save();
    }

    public function resetFinishedBranchFromSlot(int $tournamentId, string $slot): void
    {
        $game = PlayoffGame::where('tournament_id', $tournamentId)
            ->where('slot', $slot)
            ->first();

        if ($game === null || $game->status !== GameStatus::FINISHED) {
            return;
        }

        $destinationSlot = null;
        if ($game->winner_destination_slot !== null) {
            $destinationSlot = WinnerDestination::parse((string) $game->winner_destination_slot)->playoffSlot;
        }

        $game->update([
            'player1_score' => 0,
            'player2_score' => 0,
            'winner_id' => null,
            'finished_at' => null,
            'status' => GameStatus::SCHEDULED,
        ]);

        if ($destinationSlot !== null) {
            $this->resetFinishedBranchFromSlot($tournamentId, $destinationSlot);
        }
    }

    /**
     * @return Collection<string, int>
     */
    public function countByRoundForTournament(int $tournamentId): Collection
    {
        return PlayoffGame::where('tournament_id', $tournamentId)
            ->where('bracket_side', '!=', \App\Enums\BracketSide::Consolation->value)
            ->get()
            ->countBy(fn (PlayoffGame $game) => $game->round instanceof \App\Enums\GameStage
                ? $game->round->value
                : (string) $game->round);
    }

    /**
     * @return Collection<int, PlayoffGame>
     */
    public function findInProgressForPlayer(int $playerId): Collection
    {
        return PlayoffGame::query()
            ->with(['player1:id,name', 'player2:id,name', 'tournament:id,name'])
            ->where('status', GameStatus::IN_PROGRESS)
            ->where(function ($q) use ($playerId) {
                $q->where('player1_id', $playerId)->orWhere('player2_id', $playerId);
            })
            ->get();
    }

    /**
     * Bye vs BYE oraz gracz vs BYE — oba sloty wypełnione, co najmniej jeden to BYE.
     *
     * @return Collection<int, PlayoffGameDomain>
     */
    public function getScheduledByeGames(int $tournamentId, int $byePlayerId): Collection
    {
        return PlayoffGame::query()
            ->where('tournament_id', $tournamentId)
            ->where('status', GameStatus::SCHEDULED)
            ->whereNotNull('player1_id')
            ->whereNotNull('player2_id')
            ->where(function ($q) use ($byePlayerId) {
                $q->where('player1_id', $byePlayerId)->orWhere('player2_id', $byePlayerId);
            })
            ->orderBy('id')
            ->get()
            ->map(fn (PlayoffGame $game) => PlayoffGameDomain::fromEloquent($game));
    }

    /**
     * Surowy mecz playoff po slocie (np. GF2), albo null.
     */
    public function findModelByTournamentSlot(int $tournamentId, string $slot): ?PlayoffGame
    {
        return PlayoffGame::query()
            ->where('tournament_id', $tournamentId)
            ->where('slot', $slot)
            ->first();
    }

    /**
     * Mecze playoff na pasek overlay: w trakcie oraz świeżo zakończone.
     *
     * @return Collection<int, PlayoffGame>
     */
    public function listForOverlayTicker(int $tournamentId, DateTimeInterface $finishedSince): Collection
    {
        return PlayoffGame::query()
            ->with(['player1:id,name,is_bye', 'player2:id,name,is_bye'])
            ->where('tournament_id', $tournamentId)
            ->where(function ($query) use ($finishedSince): void {
                $query->where('status', GameStatus::IN_PROGRESS)
                    ->orWhere(function ($finished) use ($finishedSince): void {
                        $finished->where('status', GameStatus::FINISHED)
                            ->where('finished_at', '>=', $finishedSince);
                    });
            })
            ->whereNotNull('player1_id')
            ->whereNotNull('player2_id')
            ->whereHas('player1', fn ($query) => $query->where('is_bye', false))
            ->whereHas('player2', fn ($query) => $query->where('is_bye', false))
            ->orderBy('slot')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, PlayoffGame>
     */
    public function listFinished(): Collection
    {
        return PlayoffGame::query()
            ->where('status', GameStatus::FINISHED)
            ->whereNotNull('player1_id')
            ->whereNotNull('player2_id')
            ->orderBy('id')
            ->get();
    }
}
