<?php

namespace Tests\Unit\GameScoring;

use App\Support\GameScoring\H2hLegVisitRows;
use PHPUnit\Framework\TestCase;

class H2hLegVisitRowsTest extends TestCase
{
    public function test_pairs_visits_into_joint_rounds_newest_first(): void
    {
        $visits = [
            (object) ['id' => 1, 'visit_number' => 1, 'player_id' => 10, 'score' => 60, 'bust' => false, 'remaining_after' => 441],
            (object) ['id' => 2, 'visit_number' => 2, 'player_id' => 20, 'score' => 80, 'bust' => false, 'remaining_after' => 421],
            (object) ['id' => 3, 'visit_number' => 3, 'player_id' => 10, 'score' => 57, 'bust' => false, 'remaining_after' => 384],
            (object) ['id' => 4, 'visit_number' => 4, 'player_id' => 20, 'score' => 0, 'bust' => true, 'remaining_before' => 421, 'remaining_after' => 421],
        ];

        $rows = H2hLegVisitRows::fromVisits($visits, 10, 20);

        $this->assertSame([
            [
                'leftThrown' => '57',
                'leftRemaining' => '384',
                'darts' => 6,
                'rightRemaining' => '421',
                'rightThrown' => 'Bust',
                'leftBust' => false,
                'rightBust' => true,
            ],
            [
                'leftThrown' => '60',
                'leftRemaining' => '441',
                'darts' => 3,
                'rightRemaining' => '421',
                'rightThrown' => '80',
                'leftBust' => false,
                'rightBust' => false,
            ],
        ], $rows);
    }

    public function test_consecutive_same_side_visits_leave_opponent_cells_empty(): void
    {
        // Symulacja dziury: lewy rzucił dwa razy z rzędu (brak wizyty prawego).
        $visits = [
            (object) ['id' => 1, 'visit_number' => 1, 'player_id' => 10, 'score' => 52, 'bust' => false, 'remaining_after' => 449],
            (object) ['id' => 2, 'visit_number' => 2, 'player_id' => 20, 'score' => 54, 'bust' => false, 'remaining_after' => 447],
            (object) ['id' => 3, 'visit_number' => 3, 'player_id' => 10, 'score' => 25, 'bust' => false, 'remaining_after' => 424],
            (object) ['id' => 4, 'visit_number' => 4, 'player_id' => 10, 'score' => 25, 'bust' => false, 'remaining_after' => 399],
            (object) ['id' => 5, 'visit_number' => 5, 'player_id' => 20, 'score' => 22, 'bust' => false, 'remaining_after' => 425],
        ];

        $rows = H2hLegVisitRows::fromVisits($visits, 10, 20);

        // Najnowsza runda: druga wizyta lewego sparowana z prawym.
        $this->assertSame('25', $rows[0]['leftThrown']);
        $this->assertSame('22', $rows[0]['rightThrown']);
        $this->assertSame(9, $rows[0]['darts']);

        // Środkowa runda: dziura po stronie prawego (brak wizyty w DB).
        $this->assertSame('25', $rows[1]['leftThrown']);
        $this->assertSame('-', $rows[1]['rightThrown']);
        $this->assertSame('-', $rows[1]['rightRemaining']);
        $this->assertSame(6, $rows[1]['darts']);
    }
}
