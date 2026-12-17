<?php

namespace App\Services\Home;

use App\Enums\TournamentStatus;
use App\Models\Users\User;
use App\Services\Friends\FriendshipService;
use App\Services\League\LeagueGamePlayService;
use App\Services\League\LeagueInvitationService;
use App\Services\Organization\OrganizationInvitationService;
use App\Services\Player\PlayerGameHistoryService;
use App\Services\Player\PlayerLiveGameService;
use App\Services\QuickGame\QuickGameLobbyService;
use App\Services\Tournament\TournamentInvitationService;
use App\Services\User\UserCompetitionsService;
use DomainException;

class HomeHubService
{
    private const PLACE_CHIP_LIMIT = 4;

    private const TODO_LIMIT = 5;

    public function __construct(
        private FriendshipService $friendshipService,
        private TournamentInvitationService $tournamentInvitationService,
        private OrganizationInvitationService $organizationInvitationService,
        private LeagueInvitationService $leagueInvitationService,
        private QuickGameLobbyService $quickGameLobbyService,
        private LeagueGamePlayService $leagueGamePlayService,
        private UserCompetitionsService $userCompetitionsService,
        private PlayerGameHistoryService $playerGameHistoryService,
        private PlayerLiveGameService $playerLiveGameService,
    ) {}

    /**
     * @return array{
     *     playerName: string,
     *     playerId: int|null,
     *     invitationCount: int,
     *     todos: list<array{kind: string, kindLabel: string, label: string, meta: string, url: string, badge: int|null, accent: bool}>,
     *     places: list<array{kind: string, kindLabel: string, label: string, meta: string, url: string}>,
     *     placesTotal: int,
     *     gameHistoryItems: list<array<string, mixed>>,
     *     gameHistoryHasMore: bool,
     *     liveItems: list<array{label: string, meta: string|null, url: string}>,
     *     ambience: 'default'|'tournament_day'|'league_window'
     * }
     */
    public function forUser(User $user): array
    {
        $user->loadMissing('player');

        $competitions = $this->userCompetitionsService->forUser($user, withUrls: true);
        $places = $this->placeChips($competitions);
        $invitationCount = $this->invitationCount($user);
        $playerId = $user->player?->id !== null ? (int) $user->player->id : null;
        $history = $playerId !== null
            ? $this->playerGameHistoryService->getHistoryPage($playerId, 1, true)
            : ['items' => [], 'has_more' => false];
        $leagueGames = $this->leagueGamesForUser($user);

        return [
            'playerName' => $user->player?->name ?: 'Graczu',
            'playerId' => $playerId,
            'invitationCount' => $invitationCount,
            'todos' => $this->todos($invitationCount, $competitions, $leagueGames, $playerId),
            'places' => $places['items'],
            'placesTotal' => $places['total'],
            'gameHistoryItems' => $history['items'],
            'gameHistoryHasMore' => (bool) $history['has_more'],
            'liveItems' => $this->liveItems($playerId, $leagueGames),
            'ambience' => $this->ambience($competitions['tournaments'], $leagueGames),
        ];
    }

    /**
     * @param  array{
     *     tournaments: list<array<string, mixed>>,
     *     seasons: list<array<string, mixed>>,
     *     leagues: list<array<string, mixed>>,
     *     organizations: list<array<string, mixed>>
     * }  $competitions
     * @param  list<array<string, mixed>>  $leagueGames
     * @return list<array{kind: string, kindLabel: string, label: string, meta: string, url: string, badge: int|null, accent: bool}>
     */
    private function todos(int $invitationCount, array $competitions, array $leagueGames, ?int $viewerPlayerId): array
    {
        $items = [];

        if ($invitationCount > 0) {
            $items[] = [
                'kind' => 'invitations',
                'kindLabel' => 'Zaproszenia',
                'label' => $invitationCount === 1 ? 'Masz 1 nowe' : 'Masz '.$invitationCount.' nowych',
                'meta' => 'Znajomi, turnieje, liga, lobby',
                'url' => route('invitations.index'),
                'badge' => $invitationCount,
                'accent' => true,
                'priority' => 10,
            ];
        }

        foreach ($this->leagueTodoRows($leagueGames, $viewerPlayerId) as $row) {
            $items[] = $row;
        }

        foreach ($this->tournamentTodoRows($competitions['tournaments']) as $row) {
            $items[] = $row;
        }

        usort($items, fn (array $a, array $b) => $a['priority'] <=> $b['priority']);

        return array_map(
            static function (array $row): array {
                unset($row['priority']);

                return $row;
            },
            array_slice($items, 0, self::TODO_LIMIT),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function leagueGamesForUser(User $user): array
    {
        if ($user->player === null) {
            return [];
        }

        try {
            return $this->leagueGamePlayService->mine($user)['games'];
        } catch (DomainException) {
            return [];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $leagueGames
     * @return list<array{kind: string, kindLabel: string, label: string, meta: string, url: string, badge: int|null, accent: bool, priority: int}>
     */
    private function leagueTodoRows(array $leagueGames, ?int $viewerPlayerId): array
    {
        if ($viewerPlayerId === null) {
            return [];
        }

        $rows = [];
        $seen = [];

        foreach ($leagueGames as $game) {
            $id = (int) ($game['id'] ?? 0);
            if ($id < 1 || isset($seen[$id])) {
                continue;
            }

            $action = $this->leagueAction($game);
            if ($action === null) {
                continue;
            }

            $seen[$id] = true;
            $opponent = $this->leagueOpponentName($game, $viewerPlayerId);
            $leagueName = (string) ($game['league']['name'] ?? 'Liga');
            $matchday = $game['matchday']['windowLabel'] ?? null;
            $metaParts = array_filter([
                $leagueName,
                is_string($matchday) && $matchday !== '' ? $matchday : null,
                $action['meta'],
            ]);

            $rows[] = [
                'kind' => 'league',
                'kindLabel' => 'Liga',
                'label' => 'vs '.$opponent,
                'meta' => implode(' · ', $metaParts),
                'url' => route('league-games.show', $id),
                'badge' => null,
                'accent' => $action['accent'],
                'priority' => $action['priority'],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $leagueGames
     * @return list<array{label: string, meta: string|null, url: string}>
     */
    private function liveItems(?int $playerId, array $leagueGames): array
    {
        $items = [];

        if ($playerId !== null) {
            foreach ($this->playerLiveGameService->findLiveGamesForPlayer($playerId) as $live) {
                $label = trim((string) ($live['tournamentName'] ?? $live['stageLabel'] ?? 'Mecz'));
                $opponent = (string) ($live['opponentName'] ?? '');
                $items[] = [
                    'label' => $opponent !== '' ? $label.' · vs '.$opponent : $label,
                    'meta' => (string) ($live['stageLabel'] ?? ''),
                    'url' => (string) $live['liveUrl'],
                ];
            }
        }

        foreach ($leagueGames as $game) {
            if (($game['status'] ?? '') !== 'in_progress') {
                continue;
            }
            $id = (int) ($game['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $leagueName = (string) ($game['league']['name'] ?? 'Liga');
            $opponent = $playerId !== null
                ? $this->leagueOpponentName($game, $playerId)
                : 'Rywal';
            $items[] = [
                'label' => $leagueName.' · vs '.$opponent,
                'meta' => 'Mecz ligowy',
                'url' => route('league-games.show', $id),
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @param  list<array<string, mixed>>  $tournaments
     * @param  list<array<string, mixed>>  $leagueGames
     * @return 'default'|'tournament_day'|'league_window'
     */
    private function ambience(array $tournaments, array $leagueGames): string
    {
        $today = now()->toDateString();

        foreach ($tournaments as $tournament) {
            $status = (string) ($tournament['status'] ?? '');
            if (in_array($status, [TournamentStatus::GROUP->value, TournamentStatus::PLAYOFF->value], true)) {
                return 'tournament_day';
            }
            if (($tournament['date'] ?? null) === $today) {
                return 'tournament_day';
            }
        }

        foreach ($leagueGames as $game) {
            $status = (string) ($game['status'] ?? '');
            if ($status === 'finished' || $status === 'voided') {
                continue;
            }
            if (! empty($game['inCurrentWindow'])) {
                return 'league_window';
            }
        }

        return 'default';
    }

    /**
     * @param  array<string, mixed>  $game
     * @return array{meta: string, accent: bool, priority: int}|null
     */
    private function leagueAction(array $game): ?array
    {
        if (! empty($game['canAccept'])) {
            return ['meta' => 'Zaproszenie do meczu', 'accent' => true, 'priority' => 20];
        }
        if (! empty($game['canResumeScoring'])) {
            return ['meta' => 'Mecz w trakcie', 'accent' => true, 'priority' => 25];
        }
        if (! empty($game['canStartScoring'])) {
            return ['meta' => 'Gotowy do startu', 'accent' => true, 'priority' => 30];
        }
        if (! empty($game['canEnterLobby'])) {
            $waiting = empty($game['opponentAccepted']) && ! empty($game['isHost']);

            return [
                'meta' => $waiting ? 'Lobby — czekasz na akceptację' : 'Lobby otwarte',
                'accent' => ! $waiting,
                'priority' => $waiting ? 35 : 32,
            ];
        }
        if (! empty($game['canOpenLobby'])) {
            return ['meta' => 'Możesz rozpocząć', 'accent' => false, 'priority' => 40];
        }

        $status = (string) ($game['status'] ?? '');
        if ($status === 'scheduled' && ! empty($game['inCurrentWindow'])) {
            return ['meta' => 'W oknie kolejki', 'accent' => false, 'priority' => 45];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $game
     */
    private function leagueOpponentName(array $game, int $viewerPlayerId): string
    {
        $p1Id = (int) ($game['player1']['playerId'] ?? 0);
        if ($p1Id === $viewerPlayerId) {
            return (string) ($game['player2']['name'] ?? 'Rywal');
        }

        return (string) ($game['player1']['name'] ?? 'Rywal');
    }

    /**
     * @param  list<array<string, mixed>>  $tournaments
     * @return list<array{kind: string, kindLabel: string, label: string, meta: string, url: string, badge: int|null, accent: bool, priority: int}>
     */
    private function tournamentTodoRows(array $tournaments): array
    {
        $rows = [];

        foreach ($tournaments as $tournament) {
            $status = (string) ($tournament['status'] ?? '');
            if ($status === TournamentStatus::FINISHED->value) {
                continue;
            }
            if (! isset($tournament['url'], $tournament['name'])) {
                continue;
            }

            $priority = match ($status) {
                TournamentStatus::PLAYOFF->value => 50,
                TournamentStatus::GROUP->value => 55,
                TournamentStatus::CREATED->value => 60,
                default => 65,
            };

            $metaParts = array_filter([
                (string) ($tournament['statusLabel'] ?? ''),
                ! empty($tournament['date']) ? (string) $tournament['date'] : null,
                ! empty($tournament['organizationName']) ? (string) $tournament['organizationName'] : null,
            ]);

            $rows[] = [
                'kind' => 'tournament',
                'kindLabel' => 'Turniej',
                'label' => (string) $tournament['name'],
                'meta' => implode(' · ', $metaParts),
                'url' => (string) $tournament['url'],
                'badge' => null,
                'accent' => in_array($status, [TournamentStatus::GROUP->value, TournamentStatus::PLAYOFF->value], true),
                'priority' => $priority,
            ];
        }

        return $rows;
    }

    /**
     * Skrót pod home aplikacji (bez hubu webowego).
     *
     * @return array{playerName: string, invitationCount: int}
     */
    public function briefForApp(User $user): array
    {
        $user->loadMissing('player');

        return [
            'playerName' => $user->player?->name ?: 'Graczu',
            'invitationCount' => $this->invitationCount($user),
        ];
    }

    public function invitationCount(User $user): int
    {
        $userId = (int) $user->id;

        $friendCount = $this->friendshipService->getReceivedInvitations($userId)->count();
        $tournamentCount = $this->tournamentInvitationService->getReceivedForUser($userId)->count();
        $organizationCount = $this->organizationInvitationService->getReceivedForUser($userId)->count();
        $leagueCount = $this->leagueInvitationService->getReceivedForUser($userId)->count();
        $quickGameCount = $this->quickGameLobbyService->getPendingInvitationsForUser($userId)->count();
        $leagueGameCount = $user->player
            ? count($this->leagueGamePlayService->invitations($user)['invitations'])
            : 0;

        return $friendCount
            + $tournamentCount
            + $organizationCount
            + $leagueCount
            + $quickGameCount
            + $leagueGameCount;
    }

    /**
     * @param  array{
     *     tournaments: list<array<string, mixed>>,
     *     seasons: list<array<string, mixed>>,
     *     leagues: list<array<string, mixed>>,
     *     organizations: list<array<string, mixed>>
     * }  $competitions
     * @return array{items: list<array{kind: string, kindLabel: string, label: string, meta: string, url: string}>, total: int}
     */
    private function placeChips(array $competitions): array
    {
        $sources = [
            ['kind' => 'organization', 'kindLabel' => 'Organizacja', 'rows' => $competitions['organizations']],
            ['kind' => 'tournament', 'kindLabel' => 'Turniej', 'rows' => $competitions['tournaments']],
            ['kind' => 'season', 'kindLabel' => 'Sezon', 'rows' => $competitions['seasons']],
            ['kind' => 'league', 'kindLabel' => 'Liga', 'rows' => $competitions['leagues']],
        ];

        $total = 0;
        $items = [];

        foreach ($sources as $source) {
            $total += count($source['rows']);
            foreach ($source['rows'] as $row) {
                if (count($items) >= self::PLACE_CHIP_LIMIT) {
                    continue;
                }
                if (! isset($row['url'], $row['name'])) {
                    continue;
                }
                $items[] = [
                    'kind' => $source['kind'],
                    'kindLabel' => $source['kindLabel'],
                    'label' => (string) $row['name'],
                    'meta' => $this->placeMeta($source['kind'], $row),
                    'url' => (string) $row['url'],
                ];
            }
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function placeMeta(string $kind, array $row): string
    {
        $parts = match ($kind) {
            'organization' => array_filter([
                (string) ($row['roleLabel'] ?? ''),
            ]),
            'tournament' => array_filter([
                (string) ($row['statusLabel'] ?? ''),
                (string) ($row['organizationName'] ?? ''),
                ! empty($row['date']) ? (string) $row['date'] : null,
            ]),
            'season' => array_filter([
                (string) ($row['organizationName'] ?? ''),
                (string) ($row['roleLabel'] ?? ''),
            ]),
            'league' => array_filter([
                (string) ($row['organizationName'] ?? ''),
                (string) ($row['divisionName'] ?? ''),
                (string) ($row['roleLabel'] ?? ''),
            ]),
            default => [],
        };

        return implode(' · ', $parts);
    }
}
