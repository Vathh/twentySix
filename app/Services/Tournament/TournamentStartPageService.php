<?php

namespace App\Services\Tournament;

use App\Domain\GameScoring\MatchFormat;
use App\Domain\Tournament\TournamentDomain;
use App\Domain\Tournament\TournamentStartRules;
use App\Enums\GameStage;
use App\Enums\TournamentInvitationStatus;
use App\Enums\TournamentStatus;
use App\Repositories\Tournament\TournamentRepository;
use App\Services\Player\PlayerService;
use App\Support\Organization\OrganizationMatchFormatPresets;
use Illuminate\Http\Request;

/**
 * Buduje dane widoku strony startu turnieju (`tournaments.start`): pulę zawodników,
 * pipeline zaproszeń, konfigurację grup/playoff oraz snapshoty „live” uczestników.
 */
class TournamentStartPageService
{
    public function __construct(
        private TournamentRepository $tournamentRepository,
        private TournamentInvitationService $invitationService,
        private TournamentJoinRequestService $joinRequestService,
        private PlayerService $playerService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(TournamentDomain $tournament, int $tournamentId, Request $request): array
    {
        $tournamentModel = $this->tournamentRepository->findModel($tournamentId, ['organization', 'season.organization']);
        if ($tournamentModel->status === TournamentStatus::CREATED) {
            $tournamentModel = $this->joinRequestService->ensureJoinCode($tournamentModel);
        }
        $hostOrganization = $tournamentModel->hostOrganization();
        $organizationId = $hostOrganization?->id;

        $invitations = $this->invitationService->getForTournament($tournamentId);
        $invitationByUserId = $invitations->keyBy(fn ($inv) => $inv->userId);

        $regulars = $organizationId !== null
            ? $this->playerService
                ->getOrganizationRelatedRegisteredUsers($organizationId)
                ->map(function ($player) use ($invitationByUserId) {
                    $invitation = $invitationByUserId->get($player->userId);

                    return [
                        'userId' => $player->userId,
                        'playerId' => $player->id,
                        'name' => $player->name,
                        'invitationId' => $invitation?->id,
                        'invitationStatus' => $invitation?->status,
                        'canInvite' => $invitation === null || $invitation->status->canReinvite(),
                    ];
                })
                ->sortBy('name')
                ->values()
            : collect();

        $tournamentGuests = $this->playerService->getTournamentGuestParticipants($tournamentId);
        $tournamentGuestIds = $tournamentGuests->pluck('id');

        $relatedGuests = $organizationId !== null
            ? $this->playerService
                ->getOrganizationGuests($organizationId)
                ->map(fn ($guest) => [
                    'playerId' => $guest->id,
                    'name' => $guest->name,
                    'inTournament' => $tournamentGuestIds->contains($guest->id),
                ])
                ->sortBy('name')
                ->values()
            : collect();

        $participants = $this->participantsList($invitations, $tournamentGuests);
        $invitationPipeline = $this->pendingInvitations($invitations);

        $addTab = in_array($request->input('tab'), ['registered', 'guests'], true)
            ? $request->input('tab')
            : 'registered';

        $participantCount = $participants->count();
        $groupCountOptions = TournamentStartRules::allowedGroupCountsForPlayers($participantCount);
        $bracketOptionsByGroupCount = TournamentStartRules::bracketOptionsByGroupCountForPlayers($participantCount);
        $defaultGroupsCount = (int) old('groupsCount', $groupCountOptions[0] ?? 2);
        $defaultBracketOptions = $bracketOptionsByGroupCount[$defaultGroupsCount] ?? [];
        $defaultPlayoffBracketSize = (int) old(
            'playoffBracketSize',
            $defaultBracketOptions[0]['value'] ?? 4,
        );

        $matchFormatStagesByBracket = [];
        $matchFormatStagesByBracketSe = [];
        $matchFormatStagesByBracketDe = [];
        foreach ([2, 4, 8, 16, 32, 64, 128] as $bracketSize) {
            $matchFormatStagesByBracket[$bracketSize] = array_map(
                static fn (GameStage $stage): array => [
                    'value' => $stage->value,
                    'label' => $stage->label(),
                ],
                GameStage::forPlayoffBracketSize($bracketSize),
            );
            $matchFormatStagesByBracketSe[$bracketSize] = array_map(
                static fn (GameStage $stage): array => [
                    'value' => $stage->value,
                    'label' => $stage->label(),
                ],
                GameStage::forEliminationBracketSize($bracketSize),
            );
            $matchFormatStagesByBracketDe[$bracketSize] = array_map(
                static fn (GameStage $stage): array => [
                    'value' => $stage->value,
                    'label' => $stage->label(),
                ],
                GameStage::forEliminationBracketSize($bracketSize, includeThird: false),
            );
        }

        $defaultTournamentFormat = (string) old(
            'tournamentFormat',
            \App\Enums\TournamentFormat::GroupsPlayoff->value,
        );

        $seBracketSize = $participantCount >= TournamentStartRules::MIN_PLAYERS
            ? \App\Support\Tournament\PlayoffByePairing::nextPowerOfTwo($participantCount)
            : 4;
        $seByeCount = max(0, $seBracketSize - $participantCount);

        $tournamentModel->loadMissing(['organization', 'season.organization']);
        $hostOrganization = $tournamentModel->organization ?? $tournamentModel->season?->organization;
        $organizationPresets = $hostOrganization?->match_format_presets;
        if (! is_array($organizationPresets)) {
            $organizationPresets = [];
        }
        $presetSource = $organizationPresets !== [] ? $organizationPresets : null;
        $defaultMatchFormatsByStage = OrganizationMatchFormatPresets::defaultsByStage($presetSource);
        $defaultConsolationMatchFormatsByStage = OrganizationMatchFormatPresets::defaultsForConsolation($presetSource);
        $hasOrganizationFormatPresets = is_array($organizationPresets) && $organizationPresets !== [];

        $pendingJoinRequests = $tournament->status === TournamentStatus::CREATED
            ? $this->joinRequestService->getPendingForTournament($tournamentId)
            : collect();
        $pendingJoinRequestsLive = $tournament->status === TournamentStatus::CREATED
            ? $this->joinRequestService->pendingSnapshot($tournamentId)['requests']
            : [];

        return [
            'tournament' => $tournament,
            'invitationPipeline' => $invitationPipeline,
            'invitationPipelineLive' => $this->mapInvitationPipelineLive($invitationPipeline, $tournamentId),
            'regulars' => $regulars,
            'participants' => $participants,
            'participantsLive' => $this->mapParticipantsLive($participants, $tournamentId),
            'participantCount' => $participantCount,
            'relatedGuests' => $relatedGuests,
            'pendingJoinRequests' => $pendingJoinRequests,
            'pendingJoinRequestsLive' => $pendingJoinRequestsLive,
            'joinCode' => $tournamentModel->join_code,
            'joinCodeEnabled' => (bool) $tournamentModel->join_code_enabled,
            'joinUrl' => $tournamentModel->join_code
                ? $this->joinRequestService->joinUrl($tournamentModel)
                : null,
            'addTab' => $addTab,
            'hostOrganizationId' => $organizationId,
            'hasOrganizationRoster' => $organizationId !== null,
            'canManageParticipants' => $tournament->status === TournamentStatus::CREATED,
            'groupCountOptions' => $groupCountOptions,
            'bracketOptionsByGroupCount' => $bracketOptionsByGroupCount,
            'defaultBracketOptions' => $defaultBracketOptions,
            'startConfigPreview' => TournamentStartRules::startConfigPreview($participantCount),
            'minPlayers' => TournamentStartRules::MIN_PLAYERS,
            'minPlayersPerGroup' => TournamentStartRules::MIN_PLAYERS_PER_GROUP,
            'defaultGroupsCount' => $defaultGroupsCount,
            'defaultPlayoffBracketSize' => $defaultPlayoffBracketSize,
            'defaultTournamentFormat' => $defaultTournamentFormat,
            'seBracketSize' => $seBracketSize,
            'seByeCount' => $seByeCount,
            'startingScoreOptions' => MatchFormat::ALLOWED_STARTING_SCORES,
            'defaultMatchFormat' => MatchFormat::default()->toArray(),
            'defaultMatchFormatsByStage' => $defaultMatchFormatsByStage,
            'defaultConsolationMatchFormatsByStage' => $defaultConsolationMatchFormatsByStage,
            'hasOrganizationFormatPresets' => $hasOrganizationFormatPresets,
            'matchFormatStagesByBracket' => $matchFormatStagesByBracket,
            'matchFormatStagesByBracketSe' => $matchFormatStagesByBracketSe,
            'matchFormatStagesByBracketDe' => $matchFormatStagesByBracketDe,
            'oldMatchFormats' => old('matchFormats', []),
            'oldConsolationMatchFormats' => old('consolationMatchFormats', []),
        ];
    }

    /**
     * @return list<array{id: int, userId: int, name: string, status: string, statusLabel: string, isPending: bool, canReinvite: bool, cancelUrl: string}>
     */
    public function buildInvitationPipelineLive(int $tournamentId): array
    {
        $invitations = $this->pendingInvitations($this->invitationService->getForTournament($tournamentId));

        return $this->mapInvitationPipelineLive($invitations, $tournamentId);
    }

    /**
     * @return list<array{kind: string, playerId: int|null, name: string, invitationId: int|null, removeUrl: string|null}>
     */
    public function buildParticipantsLive(int $tournamentId): array
    {
        $invitations = $this->invitationService->getForTournament($tournamentId);
        $tournamentGuests = $this->playerService->getTournamentGuestParticipants($tournamentId);
        $participants = $this->participantsList($invitations, $tournamentGuests);

        return $this->mapParticipantsLive($participants, $tournamentId);
    }

    /**
     * Snapshot uczestników + pipeline zaproszeń (API / WS na stronie startu).
     *
     * @return array{
     *     tournamentId: int,
     *     participants: list<array<string, mixed>>,
     *     participantCount: int,
     *     invitationPipeline: list<array<string, mixed>>,
     *     minPlayers: int
     * }
     */
    public function rosterLiveSnapshot(int $tournamentId): array
    {
        $participants = $this->buildParticipantsLive($tournamentId);

        return [
            'tournamentId' => $tournamentId,
            'participants' => $participants,
            'participantCount' => count($participants),
            'invitationPipeline' => $this->buildInvitationPipelineLive($tournamentId),
            'minPlayers' => TournamentStartRules::MIN_PLAYERS,
        ];
    }

    /**
     * Skład i opcje kreatora startu dla aplikacji (bez adresów akcji web).
     *
     * @return array<string, mixed>
     */
    public function apiSetup(int $tournamentId): array
    {
        $tournamentModel = $this->tournamentRepository->findModel($tournamentId, ['organization', 'season.organization']);
        if ($tournamentModel->status === TournamentStatus::CREATED) {
            $tournamentModel = $this->joinRequestService->ensureJoinCode($tournamentModel);
        }

        $host = $tournamentModel->hostOrganization();
        $organizationId = $host?->id !== null ? (int) $host->id : null;
        $invitations = $this->invitationService->getForTournament($tournamentId);
        $invitationByUserId = $invitations->keyBy(fn ($inv) => $inv->userId);
        $participantCount = count($this->buildParticipantsLive($tournamentId));
        $groupCountOptions = TournamentStartRules::allowedGroupCountsForPlayers($participantCount);
        $bracketOptions = TournamentStartRules::bracketOptionsByGroupCountForPlayers($participantCount);
        $presets = is_array($host?->match_format_presets) ? $host->match_format_presets : [];
        $presetSource = $presets !== [] ? $presets : null;
        $defaultFormats = OrganizationMatchFormatPresets::defaultsByStage($presetSource);
        $defaultConsolationFormats = OrganizationMatchFormatPresets::defaultsForConsolation($presetSource);
        $seBracketSize = $participantCount >= TournamentStartRules::MIN_PLAYERS
            ? \App\Support\Tournament\PlayoffByePairing::nextPowerOfTwo($participantCount)
            : 4;

        $stageMap = function (array $stages): array {
            return array_map(
                static fn (GameStage $stage): array => [
                    'value' => $stage->value,
                    'label' => $stage->label(),
                ],
                $stages,
            );
        };

        $byBracket = [];
        $byBracketSe = [];
        $byBracketDe = [];
        foreach ([2, 4, 8, 16, 32, 64, 128] as $bracketSize) {
            $byBracket[(string) $bracketSize] = $stageMap(GameStage::forPlayoffBracketSize($bracketSize));
            $byBracketSe[(string) $bracketSize] = $stageMap(GameStage::forEliminationBracketSize($bracketSize));
            $byBracketDe[(string) $bracketSize] = $stageMap(GameStage::forEliminationBracketSize($bracketSize, includeThird: false));
        }

        $regulars = $organizationId === null
            ? []
            : $this->playerService
                ->getOrganizationRelatedRegisteredUsers($organizationId)
                ->map(function ($player) use ($invitationByUserId) {
                    $invitation = $invitationByUserId->get($player->userId);

                    return [
                        'userId' => $player->userId,
                        'playerId' => $player->id,
                        'name' => $player->name,
                        'invitationStatus' => $invitation?->status?->value,
                        'invitationStatusLabel' => $invitation?->status?->label(),
                        'canInvite' => $invitation === null || $invitation->status->canReinvite(),
                    ];
                })
                ->sortBy('name')
                ->values()
                ->all();

        $tournamentGuestIds = $this->playerService->getTournamentGuestParticipants($tournamentId)->pluck('id');
        $relatedGuests = $organizationId === null
            ? []
            : $this->playerService
                ->getOrganizationGuests($organizationId)
                ->map(fn ($guest) => [
                    'playerId' => $guest->id,
                    'name' => $guest->name,
                    'inTournament' => $tournamentGuestIds->contains($guest->id),
                ])
                ->sortBy('name')
                ->values()
                ->all();

        $preview = [];
        foreach (TournamentStartRules::startConfigPreview($participantCount) as $groupsCount => $brackets) {
            $preview[(string) $groupsCount] = [];
            foreach ($brackets as $bracketSize => $row) {
                $preview[(string) $groupsCount][(string) $bracketSize] = [
                    'groupSizes' => array_values($row['groupSizes']),
                    'advances' => array_values($row['advances']),
                ];
            }
        }

        $bracketOptionsJson = [];
        foreach ($bracketOptions as $groupsCount => $options) {
            $bracketOptionsJson[(string) $groupsCount] = $options;
        }

        $requests = $tournamentModel->status === TournamentStatus::CREATED
            ? $this->joinRequestService->pendingSnapshot($tournamentId)['requests']
            : [];

        return [
            'tournament' => [
                'id' => (int) $tournamentModel->id,
                'name' => $tournamentModel->name,
                'status' => $tournamentModel->status->value,
                'statusLabel' => $tournamentModel->status->label(),
                'canManageParticipants' => $tournamentModel->status === TournamentStatus::CREATED,
            ],
            'participants' => array_map(
                static fn (array $row): array => [
                    'kind' => $row['kind'],
                    'userId' => $row['userId'],
                    'playerId' => $row['playerId'],
                    'name' => $row['name'],
                    'invitationId' => $row['invitationId'],
                ],
                $this->buildParticipantsLive($tournamentId),
            ),
            'participantCount' => $participantCount,
            'minPlayers' => TournamentStartRules::MIN_PLAYERS,
            'invitationPipeline' => array_map(
                static fn (array $row): array => [
                    'id' => $row['id'],
                    'userId' => $row['userId'],
                    'name' => $row['name'],
                    'status' => $row['status'],
                    'statusLabel' => $row['statusLabel'],
                    'isPending' => $row['isPending'],
                    'canReinvite' => $row['canReinvite'],
                ],
                $this->buildInvitationPipelineLive($tournamentId),
            ),
            'regulars' => $regulars,
            'relatedGuests' => $relatedGuests,
            'joinRequests' => array_map(
                static fn (array $row): array => [
                    'id' => $row['id'],
                    'playerName' => $row['playerName'],
                    'createdAt' => $row['createdAt'],
                ],
                $requests,
            ),
            'joinCode' => $tournamentModel->join_code,
            'joinCodeEnabled' => (bool) $tournamentModel->join_code_enabled,
            'joinUrl' => $tournamentModel->join_code
                ? $this->joinRequestService->joinUrl($tournamentModel)
                : null,
            'hasSeason' => $tournamentModel->season_id !== null,
            'hasOrganizationRoster' => $organizationId !== null,
            'hostOrganizationId' => $organizationId,
            'groupCountOptions' => array_values($groupCountOptions),
            'bracketOptionsByGroupCount' => $bracketOptionsJson,
            'startConfigPreview' => $preview,
            'seBracketSize' => $seBracketSize,
            'seByeCount' => max(0, $seBracketSize - $participantCount),
            'defaultMatchFormatsByStage' => $defaultFormats,
            'defaultConsolationMatchFormatsByStage' => $defaultConsolationFormats,
            'matchFormatStagesByBracket' => $byBracket,
            'matchFormatStagesByBracketSe' => $byBracketSe,
            'matchFormatStagesByBracketDe' => $byBracketDe,
            'startingScoreOptions' => MatchFormat::ALLOWED_STARTING_SCORES,
        ];
    }

    /**
     * Nazwy osób już w puli startowej. Bez adresów akcji admina.
     *
     * @return array{participantCount: int, minPlayers: int, participants: list<array{name: string, kind: string}>}
     */
    public function publicRoster(int $tournamentId): array
    {
        $participants = $this->participantsList(
            $this->invitationService->getForTournament($tournamentId),
            $this->playerService->getTournamentGuestParticipants($tournamentId),
        )->map(fn (array $row) => [
            'name' => $row['name'],
            'kind' => $row['kind'],
        ])->values()->all();

        return [
            'participantCount' => count($participants),
            'minPlayers' => TournamentStartRules::MIN_PLAYERS,
            'participants' => $participants,
        ];
    }

    /**
     * Zaakceptowani uczestnicy (użytkownicy + goście), posortowani po nazwie.
     *
     * @param  \Illuminate\Support\Collection  $invitations
     * @param  \Illuminate\Support\Collection  $tournamentGuests
     * @return \Illuminate\Support\Collection<int, array{kind: string, playerId: int|null, name: string, invitationId: int|null}>
     */
    private function participantsList($invitations, $tournamentGuests)
    {
        return $invitations
            ->toBase()
            ->filter(fn ($inv) => $inv->status === TournamentInvitationStatus::ACCEPTED)
            ->map(fn ($inv) => [
                'kind' => 'user',
                'userId' => $inv->userId,
                'playerId' => $inv->userPlayer?->id,
                'name' => $inv->userPlayer?->name ?? '—',
                'invitationId' => $inv->id,
            ])
            ->merge(
                $tournamentGuests->toBase()->map(fn ($guest) => [
                    'kind' => 'guest',
                    'userId' => null,
                    'playerId' => $guest->id,
                    'name' => $guest->name,
                    'invitationId' => null,
                ])
            )
            ->sortBy('name')
            ->values();
    }

    /**
     * Zaproszenia w pipeline (nie zaakceptowane jeszcze), posortowane po nazwie zapraszanego.
     *
     * @param  \Illuminate\Support\Collection  $invitations
     * @return \Illuminate\Support\Collection
     */
    private function pendingInvitations($invitations)
    {
        return $invitations
            ->filter(fn ($inv) => $inv->status !== TournamentInvitationStatus::ACCEPTED)
            ->sortBy(fn ($inv) => $inv->userPlayer?->name ?? '')
            ->values();
    }

    /**
     * @param  \Illuminate\Support\Collection  $participants
     * @return list<array{kind: string, userId: int|null, playerId: int|null, name: string, invitationId: int|null, removeUrl: string|null}>
     */
    private function mapParticipantsLive($participants, int $tournamentId): array
    {
        return $participants
            ->map(fn ($p) => [
                'kind' => $p['kind'],
                'userId' => $p['userId'] ?? null,
                'playerId' => $p['playerId'],
                'name' => $p['name'],
                'invitationId' => $p['invitationId'],
                'profileUrl' => $p['kind'] === 'user' && $p['playerId']
                    ? route('players.show', $p['playerId'], false)
                    : null,
                'removeUrl' => $p['kind'] === 'user' && $p['invitationId']
                    ? route('tournaments.invitations.remove', [$tournamentId, $p['invitationId']], false)
                    : ($p['kind'] === 'guest'
                        ? route('tournaments.participants.guests.remove', $tournamentId, false)
                        : null),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection  $invitations
     * @return list<array{id: int, userId: int, name: string, status: string, statusLabel: string, isPending: bool, canReinvite: bool, cancelUrl: string}>
     */
    private function mapInvitationPipelineLive($invitations, int $tournamentId): array
    {
        return $invitations
            ->map(fn ($inv) => [
                'id' => $inv->id,
                'userId' => $inv->userId,
                'name' => $inv->userPlayer?->name ?? '—',
                'status' => $inv->status->value,
                'statusLabel' => $inv->status->label(),
                'isPending' => $inv->status === TournamentInvitationStatus::PENDING,
                'canReinvite' => $inv->status->canReinvite(),
                'cancelUrl' => route('tournaments.invitations.cancel', [$tournamentId, $inv->id], false),
            ])
            ->all();
    }
}
