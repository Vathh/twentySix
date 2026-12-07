<?php

namespace App\Repositories\Tournament;

use App\Domain\AdminRoster;
use App\Domain\Tournament\TournamentDomain;
use App\Enums\TournamentFormat;
use App\Enums\TournamentInvitationStatus;
use App\Enums\TournamentStatus;
use App\Enums\TournamentVisibility;
use App\Models\Organization\Organization;
use App\Models\Season\Season;
use App\Models\Tournament\Tournament;
use App\Queries\TournamentVisibilityQuery;
use App\Support\Catalog\CatalogSort;
use App\Support\Catalog\TournamentCatalogStatus;
use App\Support\Text\PolishFold;
use Illuminate\Support\Collection;
use Throwable;

class TournamentRepository
{
    public const INDEX_PER_PAGE = 9;

    public function __construct(
        private TournamentVisibilityQuery $visibilityQuery,
    ) {}

    /**
     * @return Collection<int, TournamentDomain>
     */
    public function getAll(?int $viewerUserId = null): Collection
    {
        $query = Tournament::query()
            ->with(['season.organization', 'organization']);
        $this->visibilityQuery->applyVisibleTo($query, $viewerUserId);

        return $query
            ->get()
            ->map(fn (Tournament $tournament) => TournamentDomain::fromEloquent($tournament, ['season']));
    }

    /**
     * Strona listy turniejów (najpierw najnowsze daty rozgrywek).
     *
     * @return array{items: Collection<int, TournamentDomain>, has_more: bool, total: int}
     */
    public function getPage(
        int $page,
        ?string $search = null,
        ?string $sort = null,
        ?string $status = null,
        ?int $viewerUserId = null,
    ): array {
        $page = max(1, $page);
        $query = Tournament::query()
            ->with(['season.organization', 'organization'])
            ->withCount(['invitations as members_count' => function ($invitations) {
                $invitations->where('status', TournamentInvitationStatus::ACCEPTED);
            }]);
        $this->visibilityQuery->applyVisibleTo($query, $viewerUserId);
        $pattern = PolishFold::likePattern($search);
        if ($pattern !== null) {
            $query->where(function ($inner) use ($pattern) {
                $inner->whereRaw(PolishFold::likeSql('tournaments.name'), PolishFold::likeBindings($pattern))
                    ->orWhereHas('season.organization', function ($organization) use ($pattern) {
                        $organization->whereRaw(PolishFold::likeSql('organizations.name'), PolishFold::likeBindings($pattern));
                    })
                    ->orWhereHas('organization', function ($organization) use ($pattern) {
                        $organization->whereRaw(PolishFold::likeSql('organizations.name'), PolishFold::likeBindings($pattern));
                    });
            });
        }
        TournamentCatalogStatus::apply($query, $status);
        if (! CatalogSort::apply($query, $sort, 'members_count')) {
            $query->orderByRaw('COALESCE(date, ?) DESC', ['1970-01-01'])
                ->orderByDesc('id');
        }
        $paginator = $query->paginate(self::INDEX_PER_PAGE, ['*'], 'page', $page);

        return [
            'items' => $paginator->getCollection()
                ->map(fn (Tournament $tournament) => TournamentDomain::fromEloquent($tournament, ['season']))
                ->values(),
            'has_more' => $paginator->hasMorePages(),
            'total' => $paginator->total(),
        ];
    }

    public function create(
        ?int $seasonId,
        string $name,
        ?string $date,
        ?int $createdByUserId = null,
        ?int $organizationId = null,
        ?string $description = null,
        TournamentVisibility $visibility = TournamentVisibility::Public,
    ): int {
        $tournament = Tournament::create([
            'season_id' => $seasonId,
            'organization_id' => $seasonId === null ? $organizationId : null,
            'name' => $name,
            'description' => $description,
            'date' => $date,
            'visibility' => $visibility,
        ]);

        if ($createdByUserId !== null) {
            $tournament->admins()->attach($createdByUserId);
        }

        if ($seasonId !== null) {
            $seasonAdminIds = Season::query()
                ->with('admins')
                ->findOrFail($seasonId)
                ->admins
                ->pluck('id');
            if ($seasonAdminIds->isNotEmpty()) {
                $tournament->admins()->syncWithoutDetaching($seasonAdminIds->all());
            }
        } elseif ($organizationId !== null) {
            $organizationAdminIds = Organization::query()
                ->with('admins')
                ->findOrFail($organizationId)
                ->admins
                ->pluck('id');
            if ($organizationAdminIds->isNotEmpty()) {
                $tournament->admins()->syncWithoutDetaching($organizationAdminIds->all());
            }
        }

        return (int) $tournament->id;
    }

    public function updateDetails(
        int $tournamentId,
        string $name,
        ?string $date,
        ?string $description = null,
        bool $updateDescription = true,
        ?TournamentVisibility $visibility = null,
    ): void {
        $tournament = $this->findModel($tournamentId);
        $tournament->name = $name;
        if ($updateDescription) {
            $tournament->description = $description;
        }
        if ($date !== null) {
            $tournament->date = $date;
        }
        if ($visibility !== null) {
            $tournament->visibility = $visibility;
        }
        $tournament->save();
    }

    /**
     * Turnieje jednorazowe organizacji (bez sezonu), od najnowszej daty.
     *
     * @return Collection<int, Tournament>
     */
    public function oneOffForOrganization(int $organizationId, ?int $viewerUserId = null): Collection
    {
        $query = Tournament::query()
            ->where('organization_id', $organizationId)
            ->whereNull('season_id');
        $this->visibilityQuery->applyVisibleTo($query, $viewerUserId);

        return $query
            ->orderByRaw('COALESCE(date, ?) DESC', ['1970-01-01'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Turnieje sezonów organizacji, od najnowszej daty.
     *
     * @return Collection<int, Tournament>
     */
    public function seasonTournamentsForOrganization(int $organizationId, ?int $viewerUserId = null): Collection
    {
        $query = Tournament::query()
            ->with('season')
            ->whereHas('season', fn ($season) => $season->where('organization_id', $organizationId));
        $this->visibilityQuery->applyVisibleTo($query, $viewerUserId);

        return $query
            ->orderByRaw('COALESCE(date, ?) DESC', ['1970-01-01'])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Turniej jednorazowy → turniej sezonu (jak w `create`: season_id ustawione, organization_id puste).
     */
    public function attachToSeason(int $tournamentId, int $seasonId): void
    {
        $tournament = $this->findModel($tournamentId);
        $tournament->season_id = $seasonId;
        $tournament->organization_id = null;
        $tournament->save();

        $seasonAdminIds = Season::query()->findOrFail($seasonId)->admins()->pluck('users.id');
        if ($seasonAdminIds->isNotEmpty()) {
            $tournament->admins()->syncWithoutDetaching($seasonAdminIds->all());
        }
    }

    /**
     * Turniej sezonu → turniej jednorazowy organizacji (season_id puste, organization_id gospodarza).
     */
    public function detachToOneOff(int $tournamentId, int $organizationId): void
    {
        $tournament = $this->findModel($tournamentId);
        $tournament->season_id = null;
        $tournament->organization_id = $organizationId;
        $tournament->save();
    }

    /**
     * Surowy model Eloquent (np. do autoryzacji lub przekazania do serwisów operujących na Tournament).
     */
    public function findModel(int $tournamentId, array $relations = []): Tournament
    {
        return Tournament::with($relations)->findOrFail($tournamentId);
    }

    /**
     * @return list<int>
     */
    public function finishedIds(): array
    {
        return Tournament::query()
            ->where('status', \App\Enums\TournamentStatus::FINISHED)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function lockForUpdate(int $tournamentId): Tournament
    {
        return Tournament::query()->where('id', $tournamentId)->lockForUpdate()->firstOrFail();
    }

    public function addAdmin(int $tournamentId, int $userId): void
    {
        Tournament::findOrFail($tournamentId)->admins()->syncWithoutDetaching([$userId]);
    }

    public function removeAdmin(int $tournamentId, int $userId): void
    {
        $tournament = Tournament::withCount('admins')->findOrFail($tournamentId);
        AdminRoster::assertCanRemove((int) $tournament->admins_count, 'Turniej');
        $tournament->admins()->detach($userId);
    }

    /**
     * @return Collection<int, array{id: int, name: string}>
     */
    public function getAdmins(int $tournamentId): Collection
    {
        return Tournament::findOrFail($tournamentId)
            ->admins()
            ->with('player')
            ->get()
            ->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->player?->name ?? $user->email,
            ])
            ->sortBy('name')
            ->values();
    }

    /**
     * @throws Throwable
     */
    public function changeStatus(int $tournamentId, TournamentStatus $status): void
    {
        Tournament::where('id', $tournamentId)->update(['status' => $status]);
    }

    public function checkIfTournamentCanBeStarted(int $tournamentId): bool
    {
        $tournament = Tournament::findOrFail($tournamentId);

        return TournamentDomain::fromEloquent($tournament)->canTransitionTo(TournamentStatus::GROUP);
    }

    public function findWithSeasonAndPointSchemeRules(int $tournamentId): ?TournamentDomain
    {
        $tournament = Tournament::with(['season.organization', 'pointScheme.rules'])->findOrFail($tournamentId);

        return TournamentDomain::fromEloquent($tournament, ['season', 'pointScheme', 'pointScheme.rules']);
    }

    public function findWithSeasonAndPointScheme(int $tournamentId): ?TournamentDomain
    {
        $tournament = Tournament::with(['season.organization', 'pointScheme'])->findOrFail($tournamentId);

        return TournamentDomain::fromEloquent($tournament, ['season', 'pointScheme']);
    }

    /**
     * @throws Throwable
     */
    public function finishTournament(int $tournamentId): void
    {
        $tournament = Tournament::with(['games', 'playoffGames'])->findOrFail($tournamentId);

        if ($tournament->games->count() === 0 && $tournament->playoffGames->count() === 0) {
            $this->changeStatus($tournamentId, TournamentStatus::FINISHED);
        }
    }

    public function updatePointSchemeId(int $tournamentId, int $pointSchemeId): void
    {
        Tournament::where('id', $tournamentId)->update(['point_scheme_id' => $pointSchemeId]);
    }

    /**
     * @param  list<int>  $pointSchemeIds
     */
    public function anyUsePointSchemes(array $pointSchemeIds): bool
    {
        if ($pointSchemeIds === []) {
            return false;
        }

        return Tournament::withTrashed()
            ->whereIn('point_scheme_id', $pointSchemeIds)
            ->exists();
    }

    public function saveStartConfiguration(
        int $tournamentId,
        int $playoffBracketSize,
        int $tabletsCount,
        \App\Enums\TournamentFormat $format = \App\Enums\TournamentFormat::GroupsPlayoff,
        ?int $groupsCount = null,
        ?array $groupAdvances = null,
        ?\App\Enums\GrandFinalMode $grandFinalMode = null,
        bool $hasConsolationBracket = false,
        ?int $consolationBracketSize = null,
        bool $hasConsolationThirdPlace = false,
    ): void {
        Tournament::where('id', $tournamentId)->update([
            'format' => $format,
            'grand_final_mode' => $grandFinalMode,
            'groups_count' => $groupsCount,
            'playoff_bracket_size' => $playoffBracketSize,
            'group_advances' => $groupAdvances,
            'has_consolation_bracket' => $hasConsolationBracket,
            'consolation_bracket_size' => $consolationBracketSize,
            'has_consolation_third_place' => $hasConsolationThirdPlace,
            'tablets_count' => $tabletsCount,
        ]);
    }

    public function getBracketSize(int $tournamentId): int
    {
        $bracketSize = Tournament::where('id', $tournamentId)->value('playoff_bracket_size');

        if ($bracketSize === null) {
            throw new \RuntimeException('Turniej nie ma zapisanej konfiguracji drabinki playoff.');
        }

        return (int) $bracketSize;
    }

    /**
     * @return list<int> liczba awansujących per grupa (indeks 0 = grupa 1)
     */
    public function getGroupAdvances(int $tournamentId): array
    {
        $groupAdvances = Tournament::query()
            ->findOrFail($tournamentId)
            ->group_advances;

        if (! is_array($groupAdvances) || $groupAdvances === []) {
            throw new \RuntimeException('Turniej nie ma zapisanego rozkładu awansu z grup.');
        }

        return array_values($groupAdvances);
    }

    /**
     * @return array<int, int> group_number => advances_count
     */
    public function getGroupAdvancesByGroupNumber(int $tournamentId): array
    {
        $map = [];

        foreach ($this->getGroupAdvances($tournamentId) as $index => $count) {
            $map[$index + 1] = $count;
        }

        return $map;
    }

    /**
     * Organizacja turnieju: własna dla jednorazowego, albo organizacja sezonu.
     */
    public function getOrganizationIdForTournament(int $tournamentId): ?int
    {
        $tournament = Tournament::with('season')->find($tournamentId);
        if ($tournament === null) {
            return null;
        }

        return $tournament->organization_id ?? $tournament->season?->organization_id;
    }

    /**
     * Surowy model Eloquent, null gdy nie istnieje (bez wyjątku).
     */
    public function findModelOrNull(int $tournamentId, array $relations = []): ?Tournament
    {
        return Tournament::with($relations)->find($tournamentId);
    }

    public function joinCodeExists(string $code): bool
    {
        return Tournament::where('join_code', $code)->exists();
    }

    public function findByJoinCode(string $code): ?Tournament
    {
        return Tournament::with(['season.organization', 'organization'])
            ->where('join_code', $code)
            ->first();
    }

    public function setJoinCode(Tournament $tournament, string $code): Tournament
    {
        $tournament->join_code = $code;
        $tournament->join_code_generated_at = now();
        $tournament->join_code_enabled = true;
        $tournament->save();

        return $tournament->fresh();
    }

    public function setJoinCodeEnabled(Tournament $tournament, bool $enabled): Tournament
    {
        $tournament->join_code_enabled = $enabled;
        $tournament->save();

        return $tournament->fresh();
    }

    /**
     * Przywraca turniej do stanu sprzed startu (uczestnicy i kod dołączania zostają).
     */
    public function resetToUnstarted(int $tournamentId): void
    {
        Tournament::where('id', $tournamentId)->update([
            'status' => TournamentStatus::CREATED,
            'format' => TournamentFormat::GroupsPlayoff,
            'grand_final_mode' => null,
            'point_scheme_id' => null,
            'groups_count' => null,
            'playoff_bracket_size' => null,
            'group_advances' => null,
            'has_consolation_bracket' => false,
            'consolation_bracket_size' => null,
            'tablets_count' => null,
        ]);
    }
}
