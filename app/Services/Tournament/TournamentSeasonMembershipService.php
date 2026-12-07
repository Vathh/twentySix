<?php

namespace App\Services\Tournament;

use App\Domain\Tournament\TournamentDomain;
use App\Enums\TournamentStatus;
use App\Models\Tournament\Tournament;
use App\Repositories\Season\SeasonRepository;
use App\Repositories\Tournament\TournamentRepository;
use App\Repositories\Tournament\TournamentResultRepository;
use App\Enums\TournamentVisibility;
use App\Services\PointScheme\PointSchemeService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Przenoszenie turnieju między „jednorazowy” a „turniej sezonu” w obrębie jednej organizacji.
 * Autoryzację (Gate `update` organizacji) robi kontroler.
 */
class TournamentSeasonMembershipService
{
    public function __construct(
        private TournamentRepository $tournamentRepository,
        private TournamentResultRepository $resultRepository,
        private SeasonRepository $seasonRepository,
        private PointSchemeService $pointSchemeService,
        private TournamentOverallPlaceService $overallPlaceService,
    ) {}

    /**
     * @return array{
     *     seasons: list<array{id: int, name: string}>,
     *     oneOff: list<array<string, mixed>>,
     *     inSeason: list<array<string, mixed>>
     * }
     */
    public function overview(int $organizationId): array
    {
        return [
            'seasons' => $this->seasonRepository->listForOrganization($organizationId)
                ->map(fn ($season) => ['id' => (int) $season->id, 'name' => $season->name])
                ->all(),
            'oneOff' => $this->tournamentRepository->oneOffForOrganization($organizationId, Auth::id())
                ->map(fn (Tournament $tournament) => $this->row($tournament))
                ->all(),
            'inSeason' => $this->tournamentRepository->seasonTournamentsForOrganization($organizationId, Auth::id())
                ->map(fn (Tournament $tournament) => $this->row($tournament))
                ->all(),
        ];
    }

    /**
     * Turniej jednorazowy organizacji → turniej sezonu tej samej organizacji.
     * Uzupełnia schemat punktowy (jeśli turniej wystartował bez), wyniki dostają season_id, punkty i miejsca są przeliczane.
     *
     * @throws RuntimeException
     */
    public function attachToSeason(int $organizationId, int $tournamentId, int $seasonId): void
    {
        DB::transaction(function () use ($organizationId, $tournamentId, $seasonId) {
            $tournament = $this->tournamentRepository->lockForUpdate($tournamentId);

            if ($tournament->season_id !== null || (int) $tournament->organization_id !== $organizationId) {
                throw new RuntimeException('Do sezonu można przypisać tylko turniej jednorazowy tej organizacji.');
            }

            $season = $this->seasonRepository->findModel($seasonId);
            if ((int) $season->organization_id !== $organizationId) {
                throw new RuntimeException('Sezon musi należeć do tej samej organizacji.');
            }

            $this->assertStatusAllowsChange($tournament);

            $this->tournamentRepository->attachToSeason($tournamentId, $seasonId);
            $this->ensurePointScheme($tournament, $organizationId);
            $this->resultRepository->setSeasonId($tournamentId, $seasonId);
            $this->overallPlaceService->recalculateOverallPlaces($tournamentId);
        });
    }

    /**
     * Turniej sezonu → turniej jednorazowy organizacji sezonu. Wyniki tracą season_id i punkty sezonowe (miejsca zostają).
     *
     * @throws RuntimeException
     */
    public function detachToOneOff(int $organizationId, int $tournamentId): void
    {
        DB::transaction(function () use ($organizationId, $tournamentId) {
            $tournament = $this->tournamentRepository->lockForUpdate($tournamentId);

            if ($tournament->season_id === null) {
                throw new RuntimeException('Ten turniej nie należy do sezonu.');
            }

            $season = $this->seasonRepository->findModel((int) $tournament->season_id);
            if ((int) $season->organization_id !== $organizationId) {
                throw new RuntimeException('Turniej należy do sezonu innej organizacji.');
            }

            $this->assertStatusAllowsChange($tournament);

            $this->tournamentRepository->detachToOneOff($tournamentId, $organizationId);
            $this->resultRepository->clearSeasonPoints($tournamentId);
        });
    }

    private function assertStatusAllowsChange(Tournament $tournament): void
    {
        if (! TournamentDomain::fromEloquent($tournament)->canChangeSeasonMembership()) {
            throw new RuntimeException('Turniej w trakcie rozgrywek — poczekaj na jego zakończenie.');
        }
    }

    /** Turniej po starcie ma schemat z chwili startu; brak (np. stare dane) uzupełniamy po liczbie graczy z wyników. */
    private function ensurePointScheme(Tournament $tournament, int $organizationId): void
    {
        if ($tournament->status === TournamentStatus::CREATED || $tournament->point_scheme_id !== null) {
            return;
        }

        $playersAmount = $this->resultRepository->countForTournament((int) $tournament->id);
        if ($playersAmount === 0) {
            return;
        }

        $pointScheme = $this->pointSchemeService->findByPlayersAmount($playersAmount, $organizationId);
        $this->tournamentRepository->updatePointSchemeId((int) $tournament->id, $pointScheme->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Tournament $tournament): array
    {
        $date = $tournament->date?->locale(app()->getLocale())->translatedFormat('j F Y');

        $visibility = $tournament->visibility ?? TournamentVisibility::Public;

        return [
            'id' => (int) $tournament->id,
            'name' => $tournament->name,
            'meta' => $date ?? 'Data nieustalona',
            'seasonName' => $tournament->season?->name,
            'statusLabel' => $tournament->status->label(),
            'statusVariant' => $tournament->status->badgeVariant(),
            'visibilityLabel' => $visibility->badgeLabel(),
            'canChange' => TournamentDomain::fromEloquent($tournament)->canChangeSeasonMembership(),
        ];
    }
}
