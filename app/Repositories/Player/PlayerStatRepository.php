<?php

namespace App\Repositories\Player;

use App\Models\Player\PlayerStat;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlayerStatRepository
{
    /**
     * Zwraca zapisane statystyki gracza z tabeli player_stats.
     */
    public function findByPlayerId(int $playerId): ?PlayerStat
    {
        return PlayerStat::query()->where('player_id', $playerId)->first();
    }

    /**
     * Zapisuje lub aktualizuje statystyki gracza w player_stats.
     *
     * @param  array{games: int, avg_three_darts: ?float, highest_hf: ?int, fastest_qf: ?int, count_max: int, count_170_plus: int, count_hf: int, count_qf: int}  $quickStats
     * @param  array{games: int, avg_three_darts: ?float, highest_hf: ?int, fastest_qf: ?int, count_max: int, count_170_plus: int, count_hf: int, count_qf: int}  $tournamentStats
     */
    public function upsert(int $playerId, array $quickStats, array $tournamentStats): void
    {
        PlayerStat::query()->updateOrCreate(
            ['player_id' => $playerId],
            [
                'quick_games' => $quickStats['games'],
                'quick_avg_three_darts' => $quickStats['avg_three_darts'],
                'quick_highest_hf' => $quickStats['highest_hf'],
                'quick_fastest_qf' => $quickStats['fastest_qf'],
                'quick_count_max' => $quickStats['count_max'],
                'quick_count_170_plus' => $quickStats['count_170_plus'],
                'quick_count_hf' => $quickStats['count_hf'],
                'quick_count_qf' => $quickStats['count_qf'],
                'tournament_games' => $tournamentStats['games'],
                'tournament_avg_three_darts' => $tournamentStats['avg_three_darts'],
                'tournament_highest_hf' => $tournamentStats['highest_hf'],
                'tournament_fastest_qf' => $tournamentStats['fastest_qf'],
                'tournament_count_max' => $tournamentStats['count_max'],
                'tournament_count_170_plus' => $tournamentStats['count_170_plus'],
                'tournament_count_hf' => $tournamentStats['count_hf'],
                'tournament_count_qf' => $tournamentStats['count_qf'],
            ]
        );
    }

    /**
     * Dane do wyliczenia statystyk quick (quick_game_results + achievements bez tournament_id).
     *
     * @return array{results: object|null, achievements: Collection<int, object>}
     */
    public function getDataForQuickStats(int $playerId): array
    {
        $results = DB::table('quick_game_results')
            ->where('player_id', $playerId)
            ->selectRaw('COUNT(*) as games, AVG(average) as avg_average')
            ->first();

        $achievements = DB::table('achievements')
            ->where('player_id', $playerId)
            ->whereNull('tournament_id')
            ->get();

        return ['results' => $results, 'achievements' => $achievements];
    }

    /**
     * Dane do wyliczenia statystyk turniejowych.
     *
     * Średnia / max / HF / QF z scoring API (game_leg_player_stats + game_visits).
     * Achievementy — legacy / uzupełnienie gdy brak danych scoringu.
     *
     * @return array{
     *     games_count: int,
     *     avg_from_legs: float|null,
     *     has_scoring_data: bool,
     *     scoring: array{
     *         count_max: int,
     *         count_170_plus: int,
     *         count_hf: int,
     *         count_qf: int,
     *         highest_hf: ?int,
     *         fastest_qf: ?int
     *     }
     * }
     */
    public function getDataForTournamentStats(int $playerId): array
    {
        $gamesCount = DB::table('games')
            ->join('tournaments', 'tournaments.id', '=', 'games.tournament_id')
            ->where(function ($q) use ($playerId) {
                $q->where('games.player1_id', $playerId)->orWhere('games.player2_id', $playerId);
            })
            ->where('games.status', 'finished')
            ->where('tournaments.visibility', 'public')
            ->whereNull('tournaments.deleted_at')
            ->count();

        $gamesCount += DB::table('playoff_games')
            ->join('tournaments', 'tournaments.id', '=', 'playoff_games.tournament_id')
            ->where(function ($q) use ($playerId) {
                $q->where('playoff_games.player1_id', $playerId)->orWhere('playoff_games.player2_id', $playerId);
            })
            ->where('playoff_games.status', 'finished')
            ->where('tournaments.visibility', 'public')
            ->whereNull('tournaments.deleted_at')
            ->count();

        $scoring = $this->getTournamentScoringAggregates($playerId);
        $avgFromLegs = $scoring['avg_three_darts']
            ?? $this->getLegacyTournamentAverageFromLegs($playerId);

        return [
            'games_count' => $gamesCount,
            'avg_from_legs' => $avgFromLegs,
            'has_scoring_data' => $scoring['has_scoring_data'],
            'scoring' => [
                'count_max' => $scoring['count_max'],
                'count_170_plus' => $scoring['count_170_plus'],
                'count_hf' => $scoring['count_hf'],
                'count_qf' => $scoring['count_qf'],
                'highest_hf' => $scoring['highest_hf'],
                'fastest_qf' => $scoring['fastest_qf'],
            ],
        ];
    }

    /**
     * Najlepsze oficjalne QF i HF z turnieju, playoffu i ligi przez całe konto.
     *
     * QF: wygrany, skończony leg w mniej niż 20 lotek.
     * HF: checkout zwycięzcy od 100 w górę.
     *
     * @return array{fastest_qf: ?int, highest_hf: ?int}
     */
    public function competitionCareerHighlights(int $playerId): array
    {
        $fastestQf = $this->competitionLegStats($playerId)
            ->whereNotNull('glps.darts_thrown')
            ->where('glps.darts_thrown', '<', 20)
            ->min('glps.darts_thrown');

        $highestHf = $this->competitionLegStats($playerId)
            ->whereNotNull('glps.highest_finish')
            ->where('glps.highest_finish', '>=', 100)
            ->max('glps.highest_finish');

        return [
            'fastest_qf' => $fastestQf !== null ? (int) $fastestQf : null,
            'highest_hf' => $highestHf !== null ? (int) $highestHf : null,
        ];
    }

    private function competitionLegStats(int $playerId): Builder
    {
        return DB::table('game_leg_player_stats as glps')
            ->join('game_legs as gl', 'gl.id', '=', 'glps.game_leg_id')
            ->leftJoin('games', 'games.id', '=', 'gl.game_id')
            ->leftJoin('playoff_games', 'playoff_games.id', '=', 'gl.playoff_game_id')
            ->leftJoin('tournaments as t_group', 't_group.id', '=', 'games.tournament_id')
            ->leftJoin('tournaments as t_playoff', 't_playoff.id', '=', 'playoff_games.tournament_id')
            ->where('glps.player_id', $playerId)
            ->whereColumn('gl.winner_id', 'glps.player_id')
            ->whereNotNull('gl.finished_at')
            ->where(function ($query) {
                $query->where(function ($group) {
                    $group->whereNotNull('gl.game_id')
                        ->where('t_group.visibility', 'public')
                        ->whereNull('t_group.deleted_at');
                })->orWhere(function ($playoff) {
                    $playoff->whereNotNull('gl.playoff_game_id')
                        ->where('t_playoff.visibility', 'public')
                        ->whereNull('t_playoff.deleted_at');
                })->orWhereNotNull('gl.league_game_id');
            });
    }

    /**
     * Agregaty z wizyt / średnich legów scoringu (grupa + playoff).
     *
     * @return array{
     *     has_scoring_data: bool,
     *     avg_three_darts: ?float,
     *     count_max: int,
     *     count_170_plus: int,
     *     count_hf: int,
     *     count_qf: int,
     *     highest_hf: ?int,
     *     fastest_qf: ?int
     * }
     */
    private function getTournamentScoringAggregates(int $playerId): array
    {
        $empty = [
            'has_scoring_data' => false,
            'avg_three_darts' => null,
            'count_max' => 0,
            'count_170_plus' => 0,
            'count_hf' => 0,
            'count_qf' => 0,
            'highest_hf' => null,
            'fastest_qf' => null,
        ];

        $avg = DB::table('game_leg_player_stats as glps')
            ->join('game_legs as gl', 'gl.id', '=', 'glps.game_leg_id')
            ->leftJoin('games', 'games.id', '=', 'gl.game_id')
            ->leftJoin('playoff_games', 'playoff_games.id', '=', 'gl.playoff_game_id')
            ->leftJoin('tournaments as t_group', 't_group.id', '=', 'games.tournament_id')
            ->leftJoin('tournaments as t_playoff', 't_playoff.id', '=', 'playoff_games.tournament_id')
            ->where('glps.player_id', $playerId)
            ->whereNotNull('glps.leg_average')
            ->whereNotNull('gl.finished_at')
            ->where(function ($q) {
                $q->where(function ($group) {
                    $group->whereNotNull('gl.game_id')
                        ->where('t_group.visibility', 'public')
                        ->whereNull('t_group.deleted_at');
                })->orWhere(function ($playoff) {
                    $playoff->whereNotNull('gl.playoff_game_id')
                        ->where('t_playoff.visibility', 'public')
                        ->whereNull('t_playoff.deleted_at');
                });
            })
            ->avg('glps.leg_average');

        $visitRows = DB::table('game_visits as gv')
            ->join('game_legs as gl', 'gl.id', '=', 'gv.game_leg_id')
            ->leftJoin('games', 'games.id', '=', 'gl.game_id')
            ->leftJoin('playoff_games', 'playoff_games.id', '=', 'gl.playoff_game_id')
            ->leftJoin('tournaments as t_group', 't_group.id', '=', 'games.tournament_id')
            ->leftJoin('tournaments as t_playoff', 't_playoff.id', '=', 'playoff_games.tournament_id')
            ->where('gv.player_id', $playerId)
            ->where('gv.is_voided', false)
            ->where('gv.bust', false)
            ->where(function ($q) {
                $q->where(function ($group) {
                    $group->whereNotNull('gl.game_id')
                        ->where('t_group.visibility', 'public')
                        ->whereNull('t_group.deleted_at');
                })->orWhere(function ($playoff) {
                    $playoff->whereNotNull('gl.playoff_game_id')
                        ->where('t_playoff.visibility', 'public')
                        ->whereNull('t_playoff.deleted_at');
                });
            })
            ->select('gv.score', 'gv.closed_leg')
            ->get();

        $qfDarts = DB::table('game_leg_player_stats as glps')
            ->join('game_legs as gl', 'gl.id', '=', 'glps.game_leg_id')
            ->leftJoin('games', 'games.id', '=', 'gl.game_id')
            ->leftJoin('playoff_games', 'playoff_games.id', '=', 'gl.playoff_game_id')
            ->leftJoin('tournaments as t_group', 't_group.id', '=', 'games.tournament_id')
            ->leftJoin('tournaments as t_playoff', 't_playoff.id', '=', 'playoff_games.tournament_id')
            ->where('glps.player_id', $playerId)
            ->whereColumn('gl.winner_id', 'glps.player_id')
            ->whereNotNull('glps.darts_thrown')
            ->where('glps.darts_thrown', '<', 20)
            ->whereNotNull('gl.finished_at')
            ->where(function ($q) {
                $q->where(function ($group) {
                    $group->whereNotNull('gl.game_id')
                        ->where('t_group.visibility', 'public')
                        ->whereNull('t_group.deleted_at');
                })->orWhere(function ($playoff) {
                    $playoff->whereNotNull('gl.playoff_game_id')
                        ->where('t_playoff.visibility', 'public')
                        ->whereNull('t_playoff.deleted_at');
                });
            })
            ->pluck('glps.darts_thrown');

        $hasScoringData = $avg !== null || $visitRows->isNotEmpty() || $qfDarts->isNotEmpty();
        if (! $hasScoringData) {
            return $empty;
        }

        $countMax = 0;
        $count170 = 0;
        $countHf = 0;
        $highestHf = null;

        foreach ($visitRows as $row) {
            $score = (int) $row->score;
            if ($score === 180) {
                $countMax++;
            } elseif ($score >= 170 && $score < 180) {
                $count170++;
            }
            if ($row->closed_leg && $score >= 100) {
                $countHf++;
                if ($highestHf === null || $score > $highestHf) {
                    $highestHf = $score;
                }
            }
        }

        $fastestQf = $qfDarts->isEmpty() ? null : (int) $qfDarts->min();

        return [
            'has_scoring_data' => true,
            'avg_three_darts' => $avg !== null ? (float) $avg : null,
            'count_max' => $countMax,
            'count_170_plus' => $count170,
            'count_hf' => $countHf,
            'count_qf' => $qfDarts->count(),
            'highest_hf' => $highestHf,
            'fastest_qf' => $fastestQf,
        ];
    }

    /**
     * Legacy: średnie z kolumn game_legs.player*_average (bulk finish sprzed scoring API).
     */
    private function getLegacyTournamentAverageFromLegs(int $playerId): ?float
    {
        $fromGames = $this->getLegAveragesFromGames($playerId);
        $fromPlayoff = $this->getLegAveragesFromPlayoff($playerId);
        $all = $fromGames->merge($fromPlayoff)->filter();
        if ($all->isEmpty()) {
            return null;
        }

        return (float) $all->avg();
    }

    private function getLegAveragesFromGames(int $playerId): Collection
    {
        $p1 = DB::table('game_legs')
            ->join('games', 'game_legs.game_id', '=', 'games.id')
            ->join('tournaments', 'tournaments.id', '=', 'games.tournament_id')
            ->where('games.player1_id', $playerId)
            ->where('tournaments.visibility', 'public')
            ->whereNull('tournaments.deleted_at')
            ->whereNotNull('game_legs.player1_average')
            ->pluck('game_legs.player1_average');
        $p2 = DB::table('game_legs')
            ->join('games', 'game_legs.game_id', '=', 'games.id')
            ->join('tournaments', 'tournaments.id', '=', 'games.tournament_id')
            ->where('games.player2_id', $playerId)
            ->where('tournaments.visibility', 'public')
            ->whereNull('tournaments.deleted_at')
            ->whereNotNull('game_legs.player2_average')
            ->pluck('game_legs.player2_average');

        return $p1->merge($p2);
    }

    private function getLegAveragesFromPlayoff(int $playerId): Collection
    {
        $p1 = DB::table('game_legs')
            ->join('playoff_games', 'game_legs.playoff_game_id', '=', 'playoff_games.id')
            ->join('tournaments', 'tournaments.id', '=', 'playoff_games.tournament_id')
            ->where('playoff_games.player1_id', $playerId)
            ->where('tournaments.visibility', 'public')
            ->whereNull('tournaments.deleted_at')
            ->whereNotNull('game_legs.player1_average')
            ->pluck('game_legs.player1_average');
        $p2 = DB::table('game_legs')
            ->join('playoff_games', 'game_legs.playoff_game_id', '=', 'playoff_games.id')
            ->join('tournaments', 'tournaments.id', '=', 'playoff_games.tournament_id')
            ->where('playoff_games.player2_id', $playerId)
            ->where('tournaments.visibility', 'public')
            ->whereNull('tournaments.deleted_at')
            ->whereNotNull('game_legs.player2_average')
            ->pluck('game_legs.player2_average');

        return $p1->merge($p2);
    }
}
