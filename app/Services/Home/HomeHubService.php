<?php

namespace App\Services\Home;

use App\Models\Users\User;
use App\Services\Friends\FriendshipService;
use App\Services\League\LeagueGamePlayService;
use App\Services\League\LeagueInvitationService;
use App\Services\Organization\OrganizationInvitationService;
use App\Services\QuickGame\QuickGameLobbyService;
use App\Services\Tournament\TournamentInvitationService;
use App\Services\User\UserCompetitionsService;

class HomeHubService
{
    private const PLACE_CHIP_LIMIT = 4;

    public function __construct(
        private FriendshipService $friendshipService,
        private TournamentInvitationService $tournamentInvitationService,
        private OrganizationInvitationService $organizationInvitationService,
        private LeagueInvitationService $leagueInvitationService,
        private QuickGameLobbyService $quickGameLobbyService,
        private LeagueGamePlayService $leagueGamePlayService,
        private UserCompetitionsService $userCompetitionsService,
    ) {}

    /**
     * @return array{
     *     playerName: string,
     *     invitationCount: int,
     *     places: list<array{label: string, url: string, kind: string}>,
     *     placesTotal: int
     * }
     */
    public function forUser(User $user): array
    {
        $user->loadMissing('player');

        $competitions = $this->userCompetitionsService->forUser($user, withUrls: true);
        $places = $this->placeChips($competitions);

        return [
            'playerName' => $user->player?->name ?: 'Graczu',
            'invitationCount' => $this->invitationCount($user),
            'places' => $places['items'],
            'placesTotal' => $places['total'],
        ];
    }

    private function invitationCount(User $user): int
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
     * @return array{items: list<array{label: string, url: string, kind: string}>, total: int}
     */
    private function placeChips(array $competitions): array
    {
        $sources = [
            ['kind' => 'organization', 'rows' => $competitions['organizations']],
            ['kind' => 'tournament', 'rows' => $competitions['tournaments']],
            ['kind' => 'season', 'rows' => $competitions['seasons']],
            ['kind' => 'league', 'rows' => $competitions['leagues']],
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
                    'label' => (string) $row['name'],
                    'url' => (string) $row['url'],
                    'kind' => $source['kind'],
                ];
            }
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }
}
