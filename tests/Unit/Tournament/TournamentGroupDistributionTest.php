<?php

namespace Tests\Unit\Tournament;

use App\Domain\Tournament\TournamentGroupDistribution;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TournamentGroupDistributionTest extends TestCase
{
    #[DataProvider('groupSizesProvider')]
    public function test_group_sizes(int $playerCount, int $groupsCount, array $expectedSizes): void
    {
        $this->assertSame(
            $expectedSizes,
            TournamentGroupDistribution::groupSizes($playerCount, $groupsCount),
        );
    }

    public static function groupSizesProvider(): array
    {
        return [
            'product example 30 players 8 groups' => [30, 8, [4, 4, 4, 4, 4, 4, 3, 3]],
            '16 players 4 groups' => [16, 4, [4, 4, 4, 4]],
            '5 players 2 groups' => [5, 2, [3, 2]],
            '4 players 2 groups' => [4, 2, [2, 2]],
            '64 players 64 groups' => [64, 64, array_fill(0, 64, 1)],
            '7 players 4 groups' => [7, 4, [2, 2, 2, 1]],
        ];
    }

    public function test_distribute_assigns_every_player_exactly_once(): void
    {
        $playerIds = range(1, 30);

        $groups = TournamentGroupDistribution::distribute($playerIds, 8);

        $this->assertCount(8, $groups);
        $this->assertSame(
            TournamentGroupDistribution::groupSizes(30, 8),
            array_map('count', $groups),
        );

        $flattened = array_merge(...$groups);
        sort($flattened);

        $this->assertSame($playerIds, $flattened);
    }

    public function test_distribute_does_not_use_round_robin_pattern(): void
    {
        // Przy starym algorytmie (% groupsCount) ostatnie grupy były większe.
        // Sprawdzamy rozmiary — niezależnie od losowania muszą być zgodne z groupSizes.
        $playerIds = range(1, 30);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $groups = TournamentGroupDistribution::distribute($playerIds, 8);

            $this->assertSame([4, 4, 4, 4, 4, 4, 3, 3], array_map('count', $groups));
        }
    }

    public function test_strong_players_each_land_in_a_different_group_when_not_more_than_groups(): void
    {
        $playerIds = range(1, 30);
        $strong = [3, 7, 11, 19, 25, 28];

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $groups = TournamentGroupDistribution::distribute($playerIds, 8, $strong);

            $this->assertValidDistribution($playerIds, $groups, 8);

            foreach ($groups as $group) {
                $this->assertLessThanOrEqual(1, count(array_intersect($group, $strong)));
            }
        }
    }

    public function test_strong_players_fill_every_group_when_equal_to_groups_count(): void
    {
        $playerIds = range(1, 16);
        $strong = [1, 2, 3, 4];

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $groups = TournamentGroupDistribution::distribute($playerIds, 4, $strong);

            foreach ($groups as $group) {
                $this->assertCount(1, array_intersect($group, $strong));
            }
        }
    }

    public function test_strong_players_are_spread_evenly_when_more_than_groups(): void
    {
        $playerIds = range(1, 30);
        $strong = range(1, 11);

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $groups = TournamentGroupDistribution::distribute($playerIds, 8, $strong);

            $this->assertValidDistribution($playerIds, $groups, 8);

            $counts = array_map(fn (array $g): int => count(array_intersect($g, $strong)), $groups);
            $this->assertSame(11, array_sum($counts));
            $this->assertLessThanOrEqual(1, max($counts) - min($counts));
        }
    }

    public function test_all_players_strong_keeps_group_sizes(): void
    {
        $playerIds = range(1, 7);

        $groups = TournamentGroupDistribution::distribute($playerIds, 3, $playerIds);

        $this->assertValidDistribution($playerIds, $groups, 3);
    }

    public function test_strong_ids_outside_pool_are_ignored(): void
    {
        $playerIds = range(1, 8);

        $groups = TournamentGroupDistribution::distribute($playerIds, 2, [1, 999]);

        $this->assertValidDistribution($playerIds, $groups, 2);
    }

    public function test_group_sizes_rejects_invalid_groups_count(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TournamentGroupDistribution::groupSizes(4, 0);
    }

    /**
     * @param  list<int>  $playerIds
     * @param  list<list<int>>  $groups
     */
    private function assertValidDistribution(array $playerIds, array $groups, int $groupsCount): void
    {
        $this->assertCount($groupsCount, $groups);
        $this->assertSame(
            TournamentGroupDistribution::groupSizes(count($playerIds), $groupsCount),
            array_map('count', $groups),
        );

        $flattened = array_merge(...$groups);
        sort($flattened);
        $this->assertSame($playerIds, $flattened);
    }
}
