<?php

namespace App\Domain\Tournament;

use InvalidArgumentException;

final class TournamentGroupDistribution
{
    /**
     * Losuje zawodników i dzieli do grup od nr 1 w górę.
     * Większe grupy mają niższe numery (wcześniejsze), mniejsze — wyższe.
     *
     * „Koszyk mocnych” ($strongPlayerIds): mocni trafiają do różnych grup (po jednym na grupę),
     * a gdy jest ich więcej niż grup — rozkładani są możliwie równomiernie. Rozmiary grup
     * zawsze zgodne z {@see groupSizes}. Id spoza $playerIds są ignorowane.
     *
     * @param  list<int>  $playerIds
     * @param  list<int>  $strongPlayerIds
     * @return list<list<int>>
     */
    public static function distribute(array $playerIds, int $groupsCount, array $strongPlayerIds = []): array
    {
        if ($groupsCount < 1) {
            throw new InvalidArgumentException('Liczba grup musi być co najmniej 1.');
        }

        $playerIds = array_values($playerIds);
        $sizes = self::groupSizes(count($playerIds), $groupsCount);

        $strong = array_values(array_intersect($playerIds, $strongPlayerIds));
        $weak = array_values(array_diff($playerIds, $strong));
        shuffle($strong);
        shuffle($weak);

        $result = array_fill(0, $groupsCount, []);

        foreach ($strong as $playerId) {
            $result[self::pickGroupForStrongPlayer($result, $sizes)][] = $playerId;
        }

        foreach ($result as $groupIndex => $group) {
            $free = $sizes[$groupIndex] - count($group);
            if ($free > 0) {
                $result[$groupIndex] = array_merge($group, array_splice($weak, 0, $free));
            }
            shuffle($result[$groupIndex]);
        }

        return $result;
    }

    /**
     * Grupa z wolnym miejscem i najmniejszą liczbą mocnych; remis rozstrzyga losowanie.
     *
     * @param  list<list<int>>  $groups  dotychczasowe obsady (tylko mocni)
     * @param  list<int>  $sizes
     */
    private static function pickGroupForStrongPlayer(array $groups, array $sizes): int
    {
        $candidates = [];
        $min = PHP_INT_MAX;

        foreach ($groups as $groupIndex => $group) {
            $count = count($group);
            if ($count >= $sizes[$groupIndex]) {
                continue;
            }
            if ($count < $min) {
                $min = $count;
                $candidates = [];
            }
            if ($count === $min) {
                $candidates[] = $groupIndex;
            }
        }

        return $candidates[array_rand($candidates)];
    }

    /**
     * Rozmiary grup bez losowania (grupa 1 = indeks 0).
     *
     * @return list<int>
     */
    public static function groupSizes(int $playerCount, int $groupsCount): array
    {
        if ($groupsCount < 1) {
            throw new InvalidArgumentException('Liczba grup musi być co najmniej 1.');
        }

        if ($playerCount < 0) {
            throw new InvalidArgumentException('Liczba zawodników nie może być ujemna.');
        }

        $baseSize = intdiv($playerCount, $groupsCount);
        $remainder = $playerCount % $groupsCount;

        $sizes = [];

        for ($i = 0; $i < $groupsCount; $i++) {
            $sizes[] = $baseSize + ($i < $remainder ? 1 : 0);
        }

        return $sizes;
    }
}
