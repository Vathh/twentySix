<?php

namespace App\Http\Controllers;

use App\Services\Organization\OrganizationService;
use App\Services\Tournament\TournamentSeasonMembershipService;
use DomainException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class OrganizationTournamentSeasonController extends Controller
{
    public function __construct(
        private OrganizationService $organizationService,
        private TournamentSeasonMembershipService $membershipService,
    ) {}

    public function edit(int $organization): Factory|View
    {
        $organizationDomain = $this->organizationService->loadAndAuthorize($organization);

        return view('organizations.tournament-seasons', [
            'organization' => $organizationDomain,
            ...$this->membershipService->overview($organization),
        ]);
    }

    public function attach(Request $request, int $organization): RedirectResponse
    {
        $this->organizationService->loadAndAuthorize($organization);

        $validated = $request->validate([
            'tournament_id' => 'required|integer|exists:tournaments,id',
            'season_id' => 'required|integer|exists:seasons,id',
        ]);

        try {
            $this->membershipService->attachToSeason(
                $organization,
                (int) $validated['tournament_id'],
                (int) $validated['season_id'],
            );
        } catch (RuntimeException|DomainException $e) {
            return $this->back($organization)->with('error', $e->getMessage());
        }

        return $this->back($organization)->with('success', 'Turniej przypisano do sezonu, punkty zostały przeliczone.');
    }

    public function detach(Request $request, int $organization): RedirectResponse
    {
        $this->organizationService->loadAndAuthorize($organization);

        $validated = $request->validate([
            'tournament_id' => 'required|integer|exists:tournaments,id',
        ]);

        try {
            $this->membershipService->detachToOneOff($organization, (int) $validated['tournament_id']);
        } catch (RuntimeException|DomainException $e) {
            return $this->back($organization)->with('error', $e->getMessage());
        }

        return $this->back($organization)->with('success', 'Turniej odpięto od sezonu. Jest teraz turniejem jednorazowym, bez punktów sezonu.');
    }

    private function back(int $organization): RedirectResponse
    {
        return redirect()->route('organizations.tournament-seasons.edit', $organization);
    }
}
