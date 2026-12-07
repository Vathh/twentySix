<?php

namespace Tests\Unit\QuickGame;

use App\Domain\QuickGame\FfaSessionRulesDomain;
use App\Models\QuickGame\QuickGameFfaPresence;
use DomainException;
use PHPUnit\Framework\TestCase;

class FfaSessionRulesDomainTest extends TestCase
{
    public function test_should_forfeit_on_leave_only_for_two_player_each_own_in_progress(): void
    {
        $this->assertTrue(FfaSessionRulesDomain::shouldForfeitOnLeave('each_own', 2, true));
        $this->assertFalse(FfaSessionRulesDomain::shouldForfeitOnLeave('each_own', 2, false));
        $this->assertFalse(FfaSessionRulesDomain::shouldForfeitOnLeave('each_own', 3, true));
        $this->assertFalse(FfaSessionRulesDomain::shouldForfeitOnLeave('one_device', 2, true));
    }

    public function test_resolve_forfeit_winner_id_returns_the_other_player(): void
    {
        $winnerId = FfaSessionRulesDomain::resolveForfeitWinnerId([10, 20], 10);

        $this->assertSame(20, $winnerId);
    }

    public function test_resolve_forfeit_winner_id_throws_when_no_other_player(): void
    {
        $this->expectException(DomainException::class);

        FfaSessionRulesDomain::resolveForfeitWinnerId([10], 10);
    }

    public function test_is_decided_by_forfeit_when_fewer_than_two_active_players(): void
    {
        $this->assertTrue(FfaSessionRulesDomain::isDecidedByForfeit([10]));
        $this->assertTrue(FfaSessionRulesDomain::isDecidedByForfeit([]));
        $this->assertFalse(FfaSessionRulesDomain::isDecidedByForfeit([10, 20]));
    }

    public function test_sole_remaining_player_id(): void
    {
        $this->assertSame(10, FfaSessionRulesDomain::soleRemainingPlayerId([10]));
        $this->assertNull(FfaSessionRulesDomain::soleRemainingPlayerId([]));
    }

    public function test_heartbeat_tracked_player_ids_excludes_guests(): void
    {
        $tracked = FfaSessionRulesDomain::heartbeatTrackedPlayerIds([10, 20, 30], [20]);

        $this->assertSame([10, 30], $tracked);
    }

    public function test_effective_presence_status_forces_connected_for_guest_without_account(): void
    {
        $status = FfaSessionRulesDomain::effectivePresenceStatus(true, QuickGameFfaPresence::STATUS_DISCONNECTED);

        $this->assertSame(QuickGameFfaPresence::STATUS_CONNECTED, $status);
    }

    public function test_effective_presence_status_keeps_status_for_real_account(): void
    {
        $status = FfaSessionRulesDomain::effectivePresenceStatus(false, QuickGameFfaPresence::STATUS_DISCONNECTED);

        $this->assertSame(QuickGameFfaPresence::STATUS_DISCONNECTED, $status);
    }

    public function test_effective_presence_status_keeps_left_status_for_guest(): void
    {
        $status = FfaSessionRulesDomain::effectivePresenceStatus(true, QuickGameFfaPresence::STATUS_LEFT);

        $this->assertSame(QuickGameFfaPresence::STATUS_LEFT, $status);
    }

    public function test_allows_presence_left_only_outside_one_device(): void
    {
        $this->assertTrue(FfaSessionRulesDomain::allowsPresenceLeft('each_own'));
        $this->assertFalse(FfaSessionRulesDomain::allowsPresenceLeft('one_device'));
    }

    public function test_assert_host_can_abort_rejects_non_host_and_idle_lobby(): void
    {
        FfaSessionRulesDomain::assertHostCanAbort(5, 5, true, true);

        $this->expectException(DomainException::class);
        FfaSessionRulesDomain::assertHostCanAbort(5, 9, true, true);
    }

    public function test_assert_host_can_abort_rejects_when_game_not_in_progress(): void
    {
        $this->expectException(DomainException::class);
        FfaSessionRulesDomain::assertHostCanAbort(5, 5, true, false);
    }

    public function test_should_auto_left_current_player_when_disconnected_long_and_someone_connected(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:10:00');
        $presence = [
            10 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
            20 => [
                'status' => QuickGameFfaPresence::STATUS_CONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:09:50'),
            ],
        ];

        $this->assertTrue(FfaSessionRulesDomain::shouldAutoLeftCurrentPlayer(
            'each_own',
            true,
            10,
            [10, 20],
            $presence,
            $now,
        ));
    }

    public function test_should_not_auto_left_when_all_disconnected(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:10:00');
        $presence = [
            10 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
            20 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
        ];

        $this->assertFalse(FfaSessionRulesDomain::shouldAutoLeftCurrentPlayer(
            'each_own',
            true,
            10,
            [10, 20],
            $presence,
            $now,
        ));
    }

    public function test_should_not_auto_left_before_timeout(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:02:00');
        $presence = [
            10 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
            20 => [
                'status' => QuickGameFfaPresence::STATUS_CONNECTED,
                'last_seen_at' => $now,
            ],
        ];

        $this->assertFalse(FfaSessionRulesDomain::shouldAutoLeftCurrentPlayer(
            'each_own',
            true,
            10,
            [10, 20],
            $presence,
            $now,
        ));
    }

    public function test_should_abort_all_offline_after_threshold(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:20:00');
        $presence = [
            10 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
            20 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:01:00'),
            ],
        ];

        $this->assertTrue(FfaSessionRulesDomain::shouldAbortAllOffline(
            'each_own',
            true,
            [10, 20],
            $presence,
            $now,
        ));
    }

    public function test_should_not_abort_all_offline_before_threshold(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:10:00');
        $presence = [
            10 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
            20 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
        ];

        $this->assertFalse(FfaSessionRulesDomain::shouldAbortAllOffline(
            'each_own',
            true,
            [10, 20],
            $presence,
            $now,
        ));
    }

    public function test_should_not_abort_all_offline_for_one_device(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 12:20:00');
        $presence = [
            10 => [
                'status' => QuickGameFfaPresence::STATUS_DISCONNECTED,
                'last_seen_at' => new \DateTimeImmutable('2026-01-01 12:00:00'),
            ],
        ];

        $this->assertFalse(FfaSessionRulesDomain::shouldAbortAllOffline(
            'one_device',
            true,
            [10],
            $presence,
            $now,
        ));
    }
}
