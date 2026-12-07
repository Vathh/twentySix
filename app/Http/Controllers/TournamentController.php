<?php

namespace App\Http\Controllers;

use App\Domain\Retention\ApplicationEntityKind;
use App\Domain\Tournament\TournamentDomain;
use App\Domain\Tournament\TournamentStartRules;
use App\Enums\BracketSide;
use App\Enums\TournamentStatus;
use App\Models\Organization\Organization;
use App\Models\Tournament\Tournament;
use App\Models\Users\User;
use App\Queries\GetTournamentData;
use App\ViewModels\TournamentDataViewModel;
use App\Services\GameScoring\GameAuthorizationService;
use App\Services\Organization\OrganizationInvitationService;
use App\Services\Player\PlayerService;
use App\Services\Retention\ApplicationEntityDeletionService;
use App\Services\Stats\CompetitionThreeDartAverageService;
use App\Services\Tournament\LoginCodeService;
use App\Services\Tournament\PlayoffBracketOutline;
use App\Services\Tournament\TournamentCancelService;
use App\Services\Tournament\TournamentGroupMatrixLiveService;
use App\Services\Tournament\TournamentGuestParticipantService;
use App\Services\Tournament\TournamentInvitationService;
use App\Services\Tournament\TournamentJoinRequestService;
use App\Services\Tournament\TournamentPlayoffBracketLiveService;
use App\Services\Tournament\TournamentService;
use App\Services\Tournament\TournamentStartPageService;
use App\Services\User\UserService;
use App\Support\Catalog\CatalogSort;
use App\Support\Catalog\TournamentCatalogStatus;
use App\Support\Retention\ConfirmedEntityDeletion;
use App\Support\Text\PolishFold;
use App\Support\Tournament\TournamentVisibilityRequest;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TournamentController extends Controller
{
    public function __construct(
        private TournamentService $tournamentService,
        private TournamentInvitationService $invitationService,
        private TournamentJoinRequestService $joinRequestService,
        private TournamentGuestParticipantService $guestParticipantService,
        private UserService $userService,
        private GetTournamentData $getTournamentGroupResults,
        private LoginCodeService $loginCodeService,
        private GameAuthorizationService $gameAuthorizationService,
        private TournamentGroupMatrixLiveService $groupMatrixLiveService,
        private TournamentPlayoffBracketLiveService $playoffBracketLiveService,
        private PlayoffBracketOutline $playoffBracketOutline,
        private CompetitionThreeDartAverageService $threeDartAverages,
        private TournamentStartPageService $startPageService,
        private TournamentCancelService $tournamentCancelService,
        private ApplicationEntityDeletionService $applicationEntityDeletionService,
        private OrganizationInvitationService $organizationInvitationService,
        private PlayerService $playerService,
    ) {}

    public function index(Request $request)
    {
        $page = max(1, (int) $request->query('page', 1));
        $search = PolishFold::term($request->query('q'));
        $sort = CatalogSort::fromTournament($request->query('sort'));
        $status = TournamentCatalogStatus::from($request->query('status'));
        $data = $this->tournamentService->getIndexPage($page, $search, $sort, $status);

        if ($request->wantsJson()) {
            return response()->json($data);
        }

        return view('tournaments.index', [
            'items' => $data['items'],
            'hasMore' => $data['has_more'],
            'query' => $search ?? '',
            'summary' => $data['summary'],
            'page' => $page,
            'sort' => $sort,
            'status' => $status ?? '',
        ]);
    }

    public function create(Request $request): Factory|View|RedirectResponse
    {
        [$seasonId, $organizationId] = $this->createTarget($request);
        if ($seasonId === null && $organizationId === null) {
            return redirect()
                ->route('tournaments.index')
                ->with('error', 'Turniej jednorazowy dodaje się wewnątrz organizacji.');
        }

        $this->tournamentService->assertCanCreate($seasonId, $organizationId);

        return view('tournaments.create', [
            'seasonId' => $seasonId,
            'organizationId' => $organizationId,
            'organizationName' => $organizationId === null
                ? null
                : $this->tournamentService->organizationName($organizationId),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(array_merge([
            'tournamentName' => 'required|string|max:25',
            'date' => 'required|date',
            'description' => 'nullable|string|max:2000',
        ], TournamentVisibilityRequest::rules()));

        [$seasonId, $organizationId] = $this->createTarget($request);
        if ($seasonId === null && $organizationId === null) {
            return redirect()
                ->route('tournaments.index')
                ->with('error', 'Turniej jednorazowy dodaje się wewnątrz organizacji.');
        }

        $this->tournamentService->assertCanCreate($seasonId, $organizationId);

        $tournamentId = $this->tournamentService->create(
            $seasonId,
            $validated['tournamentName'],
            $validated['date'],
            Auth::id(),
            $organizationId,
            $this->normalizedDescription($validated['description'] ?? null),
            TournamentVisibilityRequest::fromValidated($validated),
        );

        if ($seasonId !== null) {
            return redirect()
                ->route('seasons.show', ['season' => $seasonId])
                ->with('success', 'Pomyślnie stworzono turniej!');
        }

        return redirect()
            ->route('tournaments.show', ['tournament' => $tournamentId])
            ->with('success', 'Pomyślnie stworzono turniej jednorazowy!');
    }

    public function show(Request $request, Tournament $tournament)
    {
        $this->tournamentService->assertCanView($tournament);
        $viewModel = $this->getTournamentGroupResults->get($tournament->id);
        $season = $viewModel->season();
        $tournamentDomain = $viewModel->tournament();
        $canManageTournament = $this->gameAuthorizationService->canManageTournament($tournament);

        $loginCode = ($canManageTournament && $tournamentDomain->showsTabletLoginCodes())
            ? $this->loginCodeService->getCodeForTournament($tournament->id)
            : null;
        $loginUrl = $loginCode !== null
            ? $this->loginCodeService->loginUrl($loginCode)
            : null;

        $tournament->loadMissing('organization');
        $organizationId = $season?->organization?->id ?? $tournament->organization?->id;
        $roster = null;
        $join = null;
        $participantCount = 0;
        $minPlayers = TournamentStartRules::MIN_PLAYERS;
        if (! $tournamentDomain->isStarted()) {
            $roster = $this->startPageService->build($tournamentDomain, $tournament->id, $request);
            $roster['canManageParticipants'] = $canManageTournament;
            $participantCount = (int) $roster['participantCount'];
            $minPlayers = (int) $roster['minPlayers'];
            $join = $this->joinRequestService->statusForUser($tournament, Auth::id());
        }

        $organizationInvite = $this->organizationInviteForFinishedTournament($tournament, $viewModel);

        return view('tournaments.show', [
            'tournament' => $tournamentDomain,
            'organizationName' => $season?->organization?->name ?? $tournament->organization?->name,
            'organizationUrl' => $organizationId === null ? null : route('organizations.show', $organizationId),
            'season' => $season,
            'groupStandings' => $viewModel->groupStandings(),
            'players' => $viewModel->players(),
            'games' => $viewModel->games(),
            'playoffGames' => $this->playoffBracketOutline->fill(
                $viewModel->tournament,
                $viewModel->playoffGames(),
                BracketSide::Main,
            ),
            'consolationPlayoffGames' => $this->playoffBracketOutline->fill(
                $viewModel->tournament,
                $viewModel->playoffGames(BracketSide::Consolation),
                BracketSide::Consolation,
            ),
            'groupNumbers' => $viewModel->groupNumbers(),
            'groupPlayoffHighlights' => $viewModel->groupPlayoffHighlights(),
            'achievements' => $viewModel->achievements(),
            'results' => $viewModel->results(),
            'threeDartAverages' => $this->threeDartAverages->forTournamentMatches(
                $viewModel->tournament->games->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $viewModel->tournament->playoffGames->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ),
            'tab' => $this->resolveShowTab($tournamentDomain),
            'canManageTournament' => $canManageTournament,
            'loginCode' => $loginCode,
            'loginUrl' => $loginUrl,
            'roster' => $roster,
            'join' => $join,
            'participantCount' => $participantCount,
            'minPlayers' => $minPlayers,
            'organizationInvite' => $organizationInvite,
        ]);
    }

    public function board(Tournament $tournament): View
    {
        $this->tournamentService->assertCanView($tournament);
        $viewModel = $this->getTournamentGroupResults->get($tournament->id);
        $tournamentDomain = $viewModel->tournament();
        $mode = $this->boardMode($tournamentDomain);
        $statusUrl = $mode === 'bracket'
            ? route('tournaments.playoff-live', $tournament->id)
            : route('tournaments.groups-live', $tournament->id);

        return view('tournaments.board', [
            'tournament' => $tournamentDomain,
            'mode' => $mode,
            'statusUrl' => $statusUrl,
            'groupStandings' => $viewModel->groupStandings(),
            'players' => $viewModel->players(),
            'games' => $viewModel->games(),
            'playoffGames' => $this->playoffBracketOutline->fill(
                $viewModel->tournament,
                $viewModel->playoffGames(),
                BracketSide::Main,
            ),
            'consolationPlayoffGames' => $this->playoffBracketOutline->fill(
                $viewModel->tournament,
                $viewModel->playoffGames(BracketSide::Consolation),
                BracketSide::Consolation,
            ),
            'groupNumbers' => $viewModel->groupNumbers(),
            'groupPlayoffHighlights' => $viewModel->groupPlayoffHighlights(),
            'threeDartAverages' => $this->threeDartAverages->forTournamentMatches(
                $viewModel->tournament->games->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $viewModel->tournament->playoffGames->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ),
        ]);
    }

    public function groupsLive(Tournament $tournament): JsonResponse
    {
        $this->tournamentService->assertCanView($tournament);

        return response()->json(
            $this->groupMatrixLiveService->snapshot($tournament->id),
        );
    }

    public function playoffLive(Tournament $tournament): JsonResponse
    {
        $this->tournamentService->assertCanView($tournament);

        return response()->json(
            $this->playoffBracketLiveService->snapshot($tournament->id),
        );
    }

    public function cancel(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->loadAndAuthorize($tournament->id);

        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'Hasło jest nieprawidłowe.',
        ]);

        $this->tournamentCancelService->cancel($tournament->id);

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('success', 'Rozgrywki anulowane. Możesz ułożyć skład i wystartować turniej od nowa.');
    }

    public function joinRequestsLive(Tournament $tournament): JsonResponse
    {
        $this->loadAndAuthorize($tournament->id);

        return response()->json(array_merge(
            $this->joinRequestService->pendingSnapshot($tournament->id),
            $this->startPageService->rosterLiveSnapshot($tournament->id),
        ));
    }

    public function edit(Tournament $tournament): View
    {
        $tournament = $this->tournamentService->loadAndAuthorize($tournament->id);
        if (! $tournament->canEditDetails()) {
            abort(403, 'Zakończonego turnieju nie można edytować.');
        }

        return view('tournaments.edit', ['tournament' => $tournament]);
    }

    public function update(Request $request, Tournament $tournament): RedirectResponse
    {
        $tournamentDomain = $this->tournamentService->loadAndAuthorize($tournament->id);
        if (! $tournamentDomain->canEditDetails()) {
            abort(403, 'Zakończonego turnieju nie można edytować.');
        }

        $rules = array_merge([
            'tournamentName' => 'required|string|max:25',
            'description' => 'nullable|string|max:2000',
        ], TournamentVisibilityRequest::rules());
        if ($tournamentDomain->canEditDate()) {
            $rules['date'] = 'required|date';
        }
        $validated = $request->validate($rules);

        $this->tournamentService->updateDetails(
            $tournament->id,
            $validated['tournamentName'],
            $tournamentDomain->canEditDate() ? $validated['date'] : null,
            $this->normalizedDescription($validated['description'] ?? null),
            true,
            TournamentVisibilityRequest::fromValidated($validated, $tournamentDomain->visibility),
        );

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('success', 'Zapisano dane turnieju.');
    }

    public function destroy(Request $request, Tournament $tournament): RedirectResponse
    {
        $tournament->loadMissing(['admins', 'season.admins']);
        $this->gameAuthorizationService->authorizeManageTournament($tournament);
        ConfirmedEntityDeletion::validate($request, $tournament->name);
        $seasonId = $tournament->season_id;
        $organizationId = $tournament->organization_id;
        $this->applicationEntityDeletionService->hide(
            ApplicationEntityKind::Tournament,
            $tournament->id,
            (int) Auth::id(),
        );

        $back = $seasonId
            ? route('seasons.show', $seasonId)
            : ($organizationId ? route('organizations.show', $organizationId) : route('tournaments.index'));

        return redirect()
            ->to($back)
            ->with('success', 'Turniej został usunięty. Przez 90 dni może go przywrócić operator platformy.');
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function createTarget(Request $request): array
    {
        $seasonRaw = $request->input('seasonId', $request->query('seasonId'));
        $organizationRaw = $request->input('organizationId', $request->query('organizationId'));
        $seasonId = is_numeric($seasonRaw) ? (int) $seasonRaw : null;
        $organizationId = is_numeric($organizationRaw) ? (int) $organizationRaw : null;

        if ($seasonId !== null) {
            return [$seasonId, null];
        }

        return [null, $organizationId];
    }

    public function start(Request $request, int $tournamentId): Factory|View|RedirectResponse
    {
        $tournament = $this->loadAndAuthorize($tournamentId);
        if ($tournament->isStarted()) {
            return redirect()->route('tournaments.show', $tournamentId);
        }

        return view('tournaments.start', $this->startPageService->build($tournament, $tournamentId, $request));
    }

    public function applyJoinRequest(Tournament $tournament): RedirectResponse
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return redirect()->guest(route('pages.loginPanel'));
        }

        try {
            $this->joinRequestService->applyToTournament($tournament, $user);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('tournaments.show', $tournament)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('success', 'Zgłoszenie wysłane — czekaj na akceptację organizatora.');
    }

    public function searchInvitationUsers(Request $request, int $tournamentId): JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $search = trim((string) $request->input('q', $request->input('search', '')));

        try {
            $excludeIds = $this->invitationService->getActiveInvitedUserIds($tournamentId);
            $users = $this->userService->searchForTournamentInvitations($search, $excludeIds);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Nieprawidłowe wyszukiwanie.';

            return response()->json(['message' => $message, 'users' => []], 422);
        }

        return response()->json([
            'users' => $users
                ->map(fn ($user) => [
                    'id' => $user->id,
                    'name' => $user->player?->name ?? '—',
                ])
                ->values()
                ->all(),
        ]);
    }

    public function sendInvitation(Request $request, int $tournamentId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $authId = (int) Auth::id();
        $self = (int) $validated['user_id'] === $authId;
        $message = $self ? 'Dodano Cię do turnieju' : 'Zaproszenie wysłane';

        return $this->respondToAction(
            $request,
            fn () => $this->invitationService->send($tournamentId, (int) $validated['user_id'], $authId),
            $message,
            fn () => $this->invitationActionPayload($tournamentId, $message),
        );
    }

    public function joinSelf(Request $request, int $tournamentId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        return $this->respondToAction(
            $request,
            fn () => $this->invitationService->joinSelf($tournamentId, (int) Auth::id()),
            'Dodano Cię do turnieju',
            fn () => $this->invitationActionPayload($tournamentId, 'Dodano Cię do turnieju'),
        );
    }

    public function sendBulkInvitations(Request $request, int $tournamentId): RedirectResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        $result = $this->invitationService->sendBulk(
            $tournamentId,
            $validated['user_ids'],
            (int) Auth::id(),
        );

        $message = sprintf(
            'Wysłano %d zaproszeń%s',
            $result['sent'],
            $result['skipped'] > 0 ? sprintf(' (%d pominięto)', $result['skipped']) : '',
        );

        return back()->with('success', $message);
    }

    public function cancelInvitation(Request $request, int $tournamentId, int $invitationId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        return $this->respondToAction(
            $request,
            fn () => $this->invitationService->cancel($tournamentId, $invitationId),
            'Zaproszenie anulowane',
            fn () => $this->invitationActionPayload($tournamentId, 'Zaproszenie anulowane'),
        );
    }

    public function removeParticipant(Request $request, int $tournamentId, int $invitationId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        return $this->respondToAction(
            $request,
            fn () => $this->invitationService->removeParticipant($tournamentId, $invitationId),
            'Uczestnik usunięty z turnieju',
            fn () => $this->joinActionPayload($tournamentId, 'Uczestnik usunięty z turnieju'),
        );
    }

    public function regenerateJoinCode(int $tournamentId): RedirectResponse
    {
        $this->loadAndAuthorize($tournamentId);
        $tournament = $this->tournamentService->getModel($tournamentId);

        try {
            $this->joinRequestService->regenerateJoinCode($tournament);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Wygenerowano nowy kod QR');
    }

    public function regenerateTabletLoginCode(int $tournamentId): RedirectResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $this->loginCodeService->regenerateForTournament($tournamentId);

        return back()->with('success', 'Wygenerowano nowy kod logowania tabletu');
    }

    public function toggleJoinCode(Request $request, int $tournamentId): RedirectResponse
    {
        $this->loadAndAuthorize($tournamentId);
        $tournament = $this->tournamentService->getModel($tournamentId);

        $validated = $request->validate([
            'enabled' => 'required|boolean',
        ]);

        try {
            $this->joinRequestService->toggleJoinCode($tournament, (bool) $validated['enabled']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $validated['enabled'] ? 'Przyjmowanie zgłoszeń włączone' : 'Przyjmowanie zgłoszeń wyłączone',
        );
    }

    public function approveJoinRequest(Request $request, int $tournamentId, int $requestId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        return $this->respondToAction(
            $request,
            fn () => $this->joinRequestService->approve($tournamentId, $requestId, (int) Auth::id()),
            'Zawodnik dołączony do turnieju',
            fn () => $this->joinActionPayload($tournamentId, 'Zawodnik dołączony do turnieju'),
        );
    }

    public function rejectJoinRequest(Request $request, int $tournamentId, int $requestId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        return $this->respondToAction(
            $request,
            fn () => $this->joinRequestService->reject($tournamentId, $requestId, (int) Auth::id()),
            'Zgłoszenie odrzucone',
            fn () => $this->joinActionPayload($tournamentId, 'Zgłoszenie odrzucone'),
        );
    }

    public function addGuestParticipant(Request $request, int $tournamentId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);
        $model = $this->tournamentService->getModel($tournamentId, ['organization', 'season.organization']);

        $validated = $request->validate([
            'player_id' => 'required|integer|exists:players,id',
        ]);

        $organization = $model->hostOrganization();
        if ($organization === null) {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'Ten turniej nie jest powiązany z organizacją — dodawaj uczestników przez wyszukiwanie użytkowników.',
                ], 422);
            }

            return back()->with('error', 'Ten turniej nie jest powiązany z organizacją — dodawaj uczestników przez wyszukiwanie użytkowników.');
        }

        return $this->respondToAction(
            $request,
            fn () => $this->guestParticipantService->addFromRelatedPool(
                $tournamentId,
                (int) $validated['player_id'],
                (int) $organization->id,
            ),
            'Gość dodany do turnieju',
            fn () => $this->joinActionPayload($tournamentId, 'Gość dodany do turnieju'),
        );
    }

    public function createGuestParticipant(Request $request, int $tournamentId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'name' => 'required|string|max:20',
        ]);

        return $this->respondToAction(
            $request,
            fn () => $this->guestParticipantService->createAndAdd($tournamentId, $validated['name']),
            'Gość dodany do turnieju',
            fn () => $this->joinActionPayload($tournamentId, 'Gość dodany do turnieju'),
        );
    }

    public function removeGuestParticipant(Request $request, int $tournamentId): RedirectResponse|JsonResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'player_id' => 'required|integer|exists:players,id',
        ]);

        try {
            $this->guestParticipantService->remove($tournamentId, (int) $validated['player_id']);
        } catch (\RuntimeException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json($this->joinActionPayload(
                $tournamentId,
                'Gość usunięty z turnieju',
            ));
        }

        return redirect()
            ->route('tournaments.start', ['tournament' => $tournamentId, 'tab' => 'guests'])
            ->with('success', 'Gość usunięty z turnieju');
    }

    public function runTournament(Request $request, int $tournamentId)
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'tournamentFormat' => ['required', 'string', 'in:groups_playoff,single_elimination,double_elimination'],
            'groupsCount' => ['required_if:tournamentFormat,groups_playoff', 'nullable', 'integer', 'min:2'],
            'playoffBracketSize' => ['required_if:tournamentFormat,groups_playoff', 'nullable', 'integer', 'min:4'],
            'grandFinalMode' => ['required_if:tournamentFormat,double_elimination', 'nullable', 'string', 'in:single,reset'],
            'hasConsolationBracket' => ['sometimes', 'boolean'],
            'hasConsolationThirdPlace' => ['sometimes', 'boolean'],
            'strongPlayerIds' => ['sometimes', 'array'],
            'strongPlayerIds.*' => ['integer', 'distinct'],
        ]);

        try {
            $started = $this->tournamentService->runFromWeb(
                $tournamentId,
                $validated,
                $request->all(),
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if (! $started) {
            return back()->with('error', 'Turniej już wystartował');
        }

        return redirect()->route('tournaments.show', ['tournament' => $tournamentId])
            ->with('success', 'Turniej wystartował!');
    }

    public function admins(Request $request, int $tournamentId): Factory|View
    {
        $tournament = $this->loadAndAuthorize($tournamentId);
        $admins = $this->tournamentService->getAdmins($tournamentId);
        $searchUsers = collect();
        $search = $request->input('search');

        if ($search !== null && trim($search) !== '') {
            $excludeIds = $admins->pluck('id');
            $searchUsers = $this->userService->searchForTournamentInvitations($search, $excludeIds);
        }

        return view('tournaments.admins', [
            'tournament' => $tournament,
            'admins' => $admins,
            'searchUsers' => $searchUsers,
            'search' => $search,
        ]);
    }

    public function addAdmin(Request $request, int $tournamentId): RedirectResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $this->tournamentService->addAdmin($tournamentId, (int) $validated['user_id']);

        return redirect()
            ->route('tournaments.admins', $tournamentId)
            ->with('success', 'Uprawnienie administratora nadano pomyślnie');
    }

    public function removeAdmin(Request $request, int $tournamentId): RedirectResponse
    {
        $this->loadAndAuthorize($tournamentId);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $this->tournamentService->removeAdmin($tournamentId, (int) $validated['user_id']);

        return redirect()
            ->route('tournaments.admins', $tournamentId)
            ->with('success', 'Uprawnienie administratora usunięto pomyślnie');
    }

    public function loadAndAuthorize(int $tournamentId, array $additionalRelations = []): TournamentDomain
    {
        return $this->tournamentService->loadAndAuthorize($tournamentId, $additionalRelations);
    }

    /**
     * Wspólny try/catch + JSON-vs-redirect dla akcji turniejowych zwracających `RuntimeException` na błąd.
     *
     * @param  callable(): mixed  $action
     * @param  callable(): array<string, mixed>  $jsonPayload
     */
    private function respondToAction(
        Request $request,
        callable $action,
        string $successMessage,
        callable $jsonPayload,
    ): RedirectResponse|JsonResponse {
        try {
            $action();
        } catch (\RuntimeException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->wantsJson()) {
            return response()->json($jsonPayload());
        }

        return back()->with('success', $successMessage);
    }

    /**
     * Tablica na telewizor: grupy w fazie grupowej, drabinka od playoffu do końca.
     */
    private function boardMode(TournamentDomain $tournament): string
    {
        if (! $tournament->isStarted()) {
            return 'waiting';
        }

        if ($tournament->format->hasGroupStage() && $tournament->status === TournamentStatus::GROUP) {
            return 'groups';
        }

        return 'bracket';
    }

    public function inviteParticipantToOrganization(Request $request, Tournament $tournament): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $tournament->loadMissing(['organization', 'season.organization']);
        $host = $tournament->hostOrganization();
        abort_unless(
            $host !== null
            && $tournament->status === TournamentStatus::FINISHED
            && Gate::allows('update', $host),
            403,
        );

        $userId = (int) $validated['user_id'];
        $participantIds = $tournament->results()
            ->with('player')
            ->get()
            ->map(fn ($result) => $result->player?->user_id)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();
        abort_unless(in_array($userId, $participantIds, true), 422);

        try {
            $this->organizationInvitationService->send($host->id, $userId, (int) Auth::id());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('tournaments.show', ['tournament' => $tournament->id, 'tab' => 'results'])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('tournaments.show', ['tournament' => $tournament->id, 'tab' => 'results'])
            ->with('success', 'Wysłano zaproszenie do organizacji');
    }

    public function attachGuestParticipantToOrganization(Request $request, Tournament $tournament): RedirectResponse
    {
        $validated = $request->validate([
            'player_id' => 'required|integer|exists:players,id',
        ]);

        $tournament->loadMissing(['organization', 'season.organization']);
        $host = $tournament->hostOrganization();
        abort_unless(
            $host !== null
            && $tournament->status === TournamentStatus::FINISHED
            && Gate::allows('update', $host),
            403,
        );

        $playerId = (int) $validated['player_id'];
        $participantGuestIds = $tournament->results()
            ->with('player')
            ->get()
            ->filter(fn ($result) => $result->player !== null && $result->player->user_id === null)
            ->map(fn ($result) => (int) $result->player->id)
            ->all();
        abort_unless(in_array($playerId, $participantGuestIds, true), 422);

        try {
            $this->playerService->attachGuestToOrganization($playerId, (int) $host->id);
        } catch (ValidationException $e) {
            return redirect()
                ->route('tournaments.show', ['tournament' => $tournament->id, 'tab' => 'results'])
                ->with('error', collect($e->errors())->flatten()->first() ?? 'Nie udało się dodać gościa.');
        }

        return redirect()
            ->route('tournaments.show', ['tournament' => $tournament->id, 'tab' => 'results'])
            ->with('success', 'Dodano gościa do organizacji');
    }

    /**
     * @return array{states: array<int, string>, guestStates: array<int, string>}|null
     */
    private function organizationInviteForFinishedTournament(Tournament $tournament, TournamentDataViewModel $viewModel): ?array
    {
        if ($tournament->status !== TournamentStatus::FINISHED) {
            return null;
        }

        $host = $viewModel->hostOrganization();
        if ($host === null) {
            return null;
        }

        $organization = Organization::query()->find($host['id']);
        if ($organization === null || ! Gate::allows('update', $organization)) {
            return null;
        }

        $userIds = $viewModel->results()
            ->map(fn (array $row) => $row['player']->userId ?? null)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->all();

        $guestPlayerIds = $viewModel->results()
            ->map(fn (array $row) => $row['player'] ?? null)
            ->filter(fn ($player) => $player !== null && $player->userId === null)
            ->map(fn ($player) => (int) $player->id)
            ->values()
            ->all();

        $guestOrgById = \App\Models\Player\Player::query()
            ->whereIn('id', $guestPlayerIds)
            ->get(['id', 'organization_id'])
            ->keyBy('id');

        $guestStates = [];
        foreach ($guestPlayerIds as $playerId) {
            $organizationId = $guestOrgById->get($playerId)?->organization_id;
            if ($organizationId !== null && (int) $organizationId === (int) $organization->id) {
                $guestStates[$playerId] = 'member';
            } elseif ($organizationId !== null) {
                $guestStates[$playerId] = 'other';
            } else {
                $guestStates[$playerId] = 'attachable';
            }
        }

        return [
            'states' => $this->organizationInvitationService->statesForUsers($organization->id, $userIds),
            'guestStates' => $guestStates,
        ];
    }

    private function resolveShowTab(TournamentDomain $tournament): string
    {
        $requested = request()->query('tab');
        $allowed = $tournament->allowedShowTabs();

        if (is_string($requested) && in_array($requested, $allowed, true)) {
            return $requested;
        }

        return $tournament->defaultShowTab();
    }

    /**
     * @return array{message: string, requests: list<array<string, mixed>>, participants: list<array<string, mixed>>, participantCount: int, minPlayers: int}
     */
    private function joinActionPayload(int $tournamentId, string $message): array
    {
        $participants = $this->startPageService->buildParticipantsLive($tournamentId);

        return [
            'message' => $message,
            'requests' => $this->joinRequestService->pendingSnapshot($tournamentId)['requests'],
            'participants' => $participants,
            'participantCount' => count($participants),
            'minPlayers' => TournamentStartRules::MIN_PLAYERS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function invitationActionPayload(int $tournamentId, string $message): array
    {
        return array_merge(
            $this->startPageService->rosterLiveSnapshot($tournamentId),
            ['message' => $message],
        );
    }

    private function normalizedDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }
        $trimmed = trim($description);

        return $trimmed === '' ? null : $trimmed;
    }
}
