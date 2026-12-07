<?php

namespace App\Http\Controllers\Api;

use App\Enums\TournamentStatus;
use App\Http\Controllers\Api\Concerns\MapsIndexPageForApi;
use App\Models\Organization\Organization;
use App\Models\Tournament\Tournament;
use App\Services\Competition\CompetitionShowSerializer;
use App\Services\GameScoring\GameAuthorizationService;
use App\Services\Organization\OrganizationInvitationService;
use App\Services\Tournament\LoginCodeService;
use App\Services\Tournament\TournamentGroupMatrixLiveService;
use App\Services\Tournament\TournamentJoinRequestService;
use App\Services\Tournament\TournamentPlayoffBracketLiveService;
use App\Services\Tournament\TournamentService;
use App\Services\Tournament\TournamentStartPageService;
use App\Support\Catalog\CatalogSort;
use App\Support\Catalog\TournamentCatalogStatus;
use App\Support\Text\PolishFold;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TournamentCatalogController
{
    use MapsIndexPageForApi;

    public function __construct(
        private TournamentService $tournamentService,
        private CompetitionShowSerializer $showSerializer,
        private TournamentGroupMatrixLiveService $groupMatrixLiveService,
        private TournamentPlayoffBracketLiveService $playoffBracketLiveService,
        private GameAuthorizationService $gameAuthorizationService,
        private LoginCodeService $loginCodeService,
        private TournamentStartPageService $startPageService,
        private TournamentJoinRequestService $joinRequestService,
        private OrganizationInvitationService $organizationInvitationService,
    ) {}

    /**
     * GET /api/tournaments?page=&q=&sort=&status=
     */
    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query('page', 1));
        $search = PolishFold::term($request->query('q'));
        $sort = CatalogSort::fromTournament($request->query('sort'));
        $status = TournamentCatalogStatus::from($request->query('status'));

        return response()->json(
            $this->indexPageWithoutUrls($this->tournamentService->getIndexPage($page, $search, $sort, $status)),
        );
    }

    /**
     * GET /api/tournaments/{tournament}
     */
    public function show(Request $request, Tournament $tournament): JsonResponse
    {
        $this->tournamentService->assertCanView($tournament);
        $payload = $this->showSerializer->tournament($tournament);
        $payload['canManage'] = $this->gameAuthorizationService->canManageTournament($tournament);
        $payload['roster'] = null;
        $payload['join'] = null;
        if ($tournament->status === TournamentStatus::CREATED) {
            $tournament = $this->joinRequestService->ensureJoinCode($tournament);
            $payload['roster'] = $this->startPageService->publicRoster($tournament->id);
            $payload['join'] = $this->joinRequestService->statusForUser(
                $tournament,
                $request->user()?->id,
            );
        }
        $payload['tabletLogin'] = null;
        if ($payload['canManage'] && in_array($tournament->status, [TournamentStatus::GROUP, TournamentStatus::PLAYOFF], true)) {
            $code = $this->loginCodeService->getCodeForTournament($tournament->id);
            $payload['tabletLogin'] = $code === null ? null : [
                'code' => $code,
                'url' => $this->loginCodeService->loginUrl($code),
            ];
        }

        $payload['canInviteToOrganization'] = false;
        if ($tournament->status === TournamentStatus::FINISHED && isset($payload['organization']['id'])) {
            $organization = Organization::query()->find($payload['organization']['id']);
            if ($organization !== null && Gate::allows('update', $organization)) {
                $payload['canInviteToOrganization'] = true;
                $userIds = array_values(array_filter(array_map(
                    fn (array $row) => $row['userId'] ?? null,
                    $payload['results'],
                )));
                $states = $this->organizationInvitationService->statesForUsers($organization->id, $userIds);
                foreach ($payload['results'] as $index => $row) {
                    $userId = $row['userId'] ?? null;
                    $payload['results'][$index]['organizationInvite'] = $userId === null
                        ? null
                        : ($states[(int) $userId] ?? 'invitable');
                }
            }
        }

        return response()->json($payload);
    }

    public function groupsLive(Tournament $tournament): JsonResponse
    {
        $this->tournamentService->assertCanView($tournament);

        return response()->json($this->groupMatrixLiveService->snapshot($tournament->id));
    }

    public function playoffLive(Tournament $tournament): JsonResponse
    {
        $this->tournamentService->assertCanView($tournament);

        return response()->json($this->playoffBracketLiveService->snapshot($tournament->id));
    }
}
