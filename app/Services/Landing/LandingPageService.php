<?php

namespace App\Services\Landing;

use App\Services\Organization\OrganizationService;
use App\Services\Tournament\TournamentService;

class LandingPageService
{
    private const HIGHLIGHT_LIMIT = 4;

    public function __construct(
        private TournamentService $tournaments,
        private OrganizationService $organizations,
    ) {}

    /**
     * @return array{
     *     tournaments: list<array<string, mixed>>,
     *     organizations: list<array<string, mixed>>
     * }
     */
    public function highlights(): array
    {
        $tournamentPage = $this->tournaments->getIndexPage(1);
        $organizationPage = $this->organizations->getIndexPage(1);

        return [
            'tournaments' => array_slice($tournamentPage['items'], 0, self::HIGHLIGHT_LIMIT),
            'organizations' => array_slice($organizationPage['items'], 0, self::HIGHLIGHT_LIMIT),
        ];
    }
}
