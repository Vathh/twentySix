<?php

namespace App\Domain\QuickGame;

use App\Models\QuickGame\QuickGameFfaPresence;
use DomainException;

/**
 * Reguły stanu sesji FFA niezwiązane z rotacją tur: walkower przy opuszczeniu meczu,
 * efektywny status obecności, filtrowanie graczy śledzonych heartbeatem.
 *
 * Czyste reguły domenowe — bez Eloquent, bez HTTP (poza stałymi statusów z modelu).
 */
final class FfaSessionRulesDomain
{
    /** Auto-`left` gracza na turze po długotrwałym disconnect (gdy ktoś jeszcze czeka). */
    public const TURN_DISCONNECT_LEFT_SECONDS = 360;

    /** Abort sesji, gdy wszyscy śledzeni gracze są offline. */
    public const ALL_OFFLINE_ABORT_SECONDS = 900;

    /**
     * 2-osobowy each_own kończy się walkowerem natychmiast po opuszczeniu meczu
     * przez jednego z graczy — nie ma z kim kontynuować.
     */
    public static function shouldForfeitOnLeave(string $scoringMode, int $playerCount, bool $isInProgress): bool
    {
        return $scoringMode === 'each_own' && $playerCount === 2 && $isInProgress;
    }

    /**
     * Porzucona sesja each_own: wszyscy aktywni (nie-left) tracked gracze są disconnected
     * i ich last_seen_at jest starsze niż próg.
     *
     * @param  array<int, int>  $trackedPlayerIds
     * @param  array<int, array{status: string, last_seen_at: mixed}>  $presenceByPlayerId
     */
    public static function shouldAbortAllOffline(
        string $scoringMode,
        bool $isInProgress,
        array $trackedPlayerIds,
        array $presenceByPlayerId,
        \DateTimeInterface $now,
        int $abortAfterSeconds = self::ALL_OFFLINE_ABORT_SECONDS,
    ): bool {
        if ($scoringMode !== 'each_own' || ! $isInProgress || $trackedPlayerIds === []) {
            return false;
        }

        $activeTracked = [];
        foreach ($trackedPlayerIds as $playerId) {
            $row = $presenceByPlayerId[$playerId] ?? null;
            $status = $row['status'] ?? QuickGameFfaPresence::STATUS_CONNECTED;
            if ($status === QuickGameFfaPresence::STATUS_LEFT) {
                continue;
            }
            $activeTracked[] = $playerId;
        }

        if ($activeTracked === []) {
            return false;
        }

        $cutoff = (new \DateTimeImmutable('@'.$now->getTimestamp()))
            ->modify('-'.$abortAfterSeconds.' seconds');

        foreach ($activeTracked as $playerId) {
            $row = $presenceByPlayerId[$playerId] ?? null;
            $status = $row['status'] ?? QuickGameFfaPresence::STATUS_CONNECTED;
            if ($status !== QuickGameFfaPresence::STATUS_DISCONNECTED) {
                return false;
            }
            if (! self::isLastSeenOlderThan($row['last_seen_at'] ?? null, $cutoff)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Current player długo disconnected, a co najmniej jeden inny tracked jest connected
     * → traktuj jak świadome left (unikamy walkowera gdy wszyscy są offline).
     *
     * @param  array<int, int>  $trackedPlayerIds
     * @param  array<int, array{status: string, last_seen_at: mixed}>  $presenceByPlayerId
     */
    public static function shouldAutoLeftCurrentPlayer(
        string $scoringMode,
        bool $isInProgress,
        int $currentPlayerId,
        array $trackedPlayerIds,
        array $presenceByPlayerId,
        \DateTimeInterface $now,
        int $leftAfterSeconds = self::TURN_DISCONNECT_LEFT_SECONDS,
    ): bool {
        if ($scoringMode !== 'each_own' || ! $isInProgress || $currentPlayerId <= 0) {
            return false;
        }

        if (! in_array($currentPlayerId, $trackedPlayerIds, true)) {
            return false;
        }

        $current = $presenceByPlayerId[$currentPlayerId] ?? null;
        $currentStatus = $current['status'] ?? QuickGameFfaPresence::STATUS_CONNECTED;
        if ($currentStatus !== QuickGameFfaPresence::STATUS_DISCONNECTED) {
            return false;
        }

        $cutoff = (new \DateTimeImmutable('@'.$now->getTimestamp()))
            ->modify('-'.$leftAfterSeconds.' seconds');
        if (! self::isLastSeenOlderThan($current['last_seen_at'] ?? null, $cutoff)) {
            return false;
        }

        $someoneConnected = false;
        foreach ($trackedPlayerIds as $playerId) {
            if ($playerId === $currentPlayerId) {
                continue;
            }
            $row = $presenceByPlayerId[$playerId] ?? null;
            $status = $row['status'] ?? QuickGameFfaPresence::STATUS_CONNECTED;
            if ($status === QuickGameFfaPresence::STATUS_CONNECTED) {
                $someoneConnected = true;
                break;
            }
        }

        return $someoneConnected;
    }

    private static function isLastSeenOlderThan(mixed $lastSeenAt, \DateTimeInterface $cutoff): bool
    {
        if ($lastSeenAt === null) {
            return true;
        }

        if ($lastSeenAt instanceof \DateTimeInterface) {
            return $lastSeenAt < $cutoff;
        }

        try {
            $parsed = new \DateTimeImmutable((string) $lastSeenAt);
        } catch (\Exception) {
            return true;
        }

        return $parsed < $cutoff;
    }

    /**
     * one_device: host sędziuje wszystkich na jednym urządzeniu — `left` nie ma sensu
     * (nie przekazujemy hosta, gra czeka na powrót albo skasowanie).
     */
    public static function allowsPresenceLeft(string $scoringMode): bool
    {
        return $scoringMode !== 'one_device';
    }

    public static function assertHostCanAbort(int $hostUserId, int $actorUserId, bool $lobbyStarted, bool $sessionInProgress): void
    {
        if ($hostUserId !== $actorUserId) {
            throw new DomainException('Tylko host może skasować grę.');
        }
        if (! $lobbyStarted || ! $sessionInProgress) {
            throw new DomainException('Nie ma trwającej gry do skasowania.');
        }
    }

    /**
     * @param  array<int, int>  $playerIds
     */
    public static function resolveForfeitWinnerId(array $playerIds, int $leavingPlayerId): int
    {
        foreach ($playerIds as $playerId) {
            if ($playerId !== $leavingPlayerId) {
                return $playerId;
            }
        }

        throw new DomainException('Nie można ustalić zwycięzcy walkoweru.');
    }

    /**
     * Mecz 3+ graczy jest rozstrzygnięty walkowerem, gdy zostaje mniej niż 2 aktywnych graczy.
     *
     * @param  array<int, int>  $activePlayerIds
     */
    public static function isDecidedByForfeit(array $activePlayerIds): bool
    {
        return count($activePlayerIds) < 2;
    }

    /**
     * @param  array<int, int>  $activePlayerIds
     */
    public static function soleRemainingPlayerId(array $activePlayerIds): ?int
    {
        return $activePlayerIds[0] ?? null;
    }

    /**
     * ID graczy śledzonych heartbeatem (bez gości lokalnych bez konta).
     *
     * @param  array<int, int>  $playerIds
     * @param  array<int, int>  $guestPlayerIds
     * @return array<int, int>
     */
    public static function heartbeatTrackedPlayerIds(array $playerIds, array $guestPlayerIds): array
    {
        if ($playerIds === []) {
            return [];
        }

        return array_values(array_diff($playerIds, $guestPlayerIds));
    }

    /**
     * Goście lokalni bez konta nie łączą się z apką — zawsze traktuj jako connected,
     * niezależnie od zapisanego (nieaktualizowanego) statusu.
     */
    public static function effectivePresenceStatus(bool $isGuestWithoutAccount, string $status): string
    {
        if ($isGuestWithoutAccount && $status === QuickGameFfaPresence::STATUS_DISCONNECTED) {
            return QuickGameFfaPresence::STATUS_CONNECTED;
        }

        return $status;
    }
}
