<?php

namespace App\Repositories\Tournament;

use App\Domain\Tournament\TournamentResultDomain;
use App\Enums\GameStage;
use App\Models\Tournament\TournamentResult;
use Illuminate\Support\Collection;

class TournamentResultRepository
{
    /**
     * Surowe modele wyników turnieju (do przeliczeń miejsc końcowych).
     *
     * @return Collection<int, TournamentResult>
     */
    public function hasEliminationStage(int $tournamentId, GameStage $stage): bool
    {
        return TournamentResult::query()
            ->where('tournament_id', $tournamentId)
            ->where('elimination_stage', $stage->value)
            ->exists();
    }

    public function getAllForTournament(int $tournamentId): Collection
    {
        return TournamentResult::where('tournament_id', $tournamentId)->get();
    }

    public function updatePlace(int $tournamentId, int $playerId, int $place): void
    {
        TournamentResult::where('tournament_id', $tournamentId)
            ->where('player_id', $playerId)
            ->update(['place' => $place]);
    }

    public function updatePoints(int $tournamentId, int $playerId, ?int $points): void
    {
        TournamentResult::where('tournament_id', $tournamentId)
            ->where('player_id', $playerId)
            ->update(['points' => $points]);
    }

    public function updatePlaceAndPoints(int $tournamentId, int $playerId, int $place, ?int $points): void
    {
        TournamentResult::where('tournament_id', $tournamentId)
            ->where('player_id', $playerId)
            ->update(['place' => $place, 'points' => $points]);
    }

    public function countForTournament(int $tournamentId): int
    {
        return TournamentResult::where('tournament_id', $tournamentId)->count();
    }

    public function setSeasonId(int $tournamentId, int $seasonId): void
    {
        TournamentResult::where('tournament_id', $tournamentId)->update(['season_id' => $seasonId]);
    }

    /** Odpięcie od sezonu: wyniki zostają (miejsca), ale bez sezonu i punktów sezonowych. */
    public function clearSeasonPoints(int $tournamentId): void
    {
        TournamentResult::where('tournament_id', $tournamentId)->update(['season_id' => null, 'points' => null]);
    }

    public function createMany(array $tournamentResults): void
    {
        $mapped = array_map(fn (TournamentResultDomain $result) => [
            'season_id' => $result->seasonId,
            'tournament_id' => $result->tournamentId,
            'player_id' => $result->playerId,
            'points' => $result->points,
            'place' => $result->place,
            'elimination_stage' => $result->eliminationStage?->value,
            'created_at' => now(),
            'updated_at' => now(),
        ], $tournamentResults);

        TournamentResult::insert($mapped);
    }

    public function create(TournamentResultDomain $tournamentResult): void
    {
        $this->createMany([$tournamentResult]);
    }

    public function upsertForPlayer(
        ?int $seasonId,
        int $tournamentId,
        int $playerId,
        ?int $points,
        ?int $place,
        GameStage $stage,
    ): void {
        TournamentResult::updateOrCreate(
            [
                'tournament_id' => $tournamentId,
                'player_id' => $playerId,
            ],
            [
                'season_id' => $seasonId,
                'points' => $points,
                'place' => $place,
                'elimination_stage' => $stage->value,
            ],
        );
    }

    public function championPlayerId(int $tournamentId): ?int
    {
        $playerId = TournamentResult::query()
            ->where('tournament_id', $tournamentId)
            ->where('place', 1)
            ->value('player_id');

        return $playerId === null ? null : (int) $playerId;
    }

    /**
     * Usuwa wyniki eliminacji playoff (nie grupowe) wskazanych graczy w turnieju.
     *
     * @param  list<int>  $playerIds
     */
    public function deletePlayoffResultsForPlayers(int $tournamentId, array $playerIds): void
    {
        TournamentResult::where('tournament_id', $tournamentId)
            ->whereIn('player_id', $playerIds)
            ->where('elimination_stage', '!=', GameStage::GROUP->value)
            ->delete();
    }

    public function clearPodiumStage(int $tournamentId, GameStage $stage): void
    {
        TournamentResult::where('tournament_id', $tournamentId)
            ->where('elimination_stage', $stage->value)
            ->whereNotNull('place')
            ->delete();
    }
}
