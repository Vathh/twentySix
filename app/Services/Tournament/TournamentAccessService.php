<?php

namespace App\Services\Tournament;

use App\Enums\TournamentInvitationStatus;
use App\Enums\TournamentVisibility;
use App\Models\Tournament\Tournament;
use App\Models\Tournament\TournamentInvitation;
use App\Models\Users\User;
use App\Queries\TournamentVisibilityQuery;
use App\Repositories\Organization\OrganizationRepository;
use App\Services\GameScoring\GameAuthorizationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class TournamentAccessService
{
    public function __construct(
        private GameAuthorizationService $gameAuthorizationService,
        private OrganizationRepository $organizationRepository,
        private TournamentVisibilityQuery $visibilityQuery,
    ) {}

    public function visibilityOf(Tournament $tournament): TournamentVisibility
    {
        return $tournament->visibility ?? TournamentVisibility::Public;
    }

    public function countsTowardOfficialRecord(Tournament $tournament): bool
    {
        return $this->visibilityOf($tournament)->countsTowardOfficialRecord();
    }

    public function canViewTournament(?User $user, Tournament $tournament): bool
    {
        $visibility = $this->visibilityOf($tournament);

        if ($visibility === TournamentVisibility::Public) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        $userId = (int) $user->id;

        if ($this->gameAuthorizationService->canManageTournamentForUser($tournament, $userId)) {
            return true;
        }

        if ($visibility === TournamentVisibility::Organization) {
            return $this->isHostOrganizationMember($tournament, $userId)
                || $this->hasInvitationStatus($tournament->id, $userId, [TournamentInvitationStatus::ACCEPTED]);
        }

        if ($visibility === TournamentVisibility::InviteOnly) {
            return $this->hasInvitationStatus($tournament->id, $userId, [
                TournamentInvitationStatus::PENDING,
                TournamentInvitationStatus::ACCEPTED,
            ]);
        }

        return false;
    }

    public function assertCanViewTournament(?User $user, Tournament $tournament): void
    {
        if (! $this->canViewTournament($user, $tournament)) {
            abort(403, 'Brak uprawnień do podglądu tego turnieju.');
        }
    }

    public function assertCanViewCurrentUser(Tournament $tournament): void
    {
        $user = Auth::user();
        $this->assertCanViewTournament($user instanceof User ? $user : null, $tournament);
    }

    public function assertCanViewTournamentId(?int $tournamentId): void
    {
        if ($tournamentId === null || $tournamentId < 1) {
            return;
        }

        $tournament = Tournament::query()
            ->with(['admins', 'season.admins', 'organization', 'season.organization'])
            ->find($tournamentId);

        if ($tournament === null) {
            abort(404);
        }

        $this->assertCanViewCurrentUser($tournament);
    }

    /**
     * Filtr katalogu / list: publiczne + ograniczone widoczne dla bieżącego użytkownika.
     *
     * @param  Builder<Tournament>  $query
     */
    public function applyVisibleToQuery(Builder $query, ?int $userId): void
    {
        $this->visibilityQuery->applyVisibleTo($query, $userId);
    }

    /**
     * @param  list<TournamentInvitationStatus>  $statuses
     */
    private function hasInvitationStatus(int $tournamentId, int $userId, array $statuses): bool
    {
        $values = array_map(
            static fn (TournamentInvitationStatus $status) => $status->value,
            $statuses,
        );

        return TournamentInvitation::query()
            ->where('tournament_id', $tournamentId)
            ->where('user_id', $userId)
            ->whereIn('status', $values)
            ->exists();
    }

    private function isHostOrganizationMember(Tournament $tournament, int $userId): bool
    {
        $host = $tournament->hostOrganization();
        if ($host === null) {
            $tournament->loadMissing(['organization', 'season.organization']);
            $host = $tournament->hostOrganization();
        }

        if ($host === null) {
            return false;
        }

        return $this->organizationRepository->isRelated((int) $host->id, $userId);
    }
}
