<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShowOverlayStatPanelRequest;
use App\Services\Game\GameOverlayStatPanelService;
use App\Services\GameScoring\GameDetailService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use InvalidArgumentException;

class GameOverlayStatPanelController extends Controller
{
    public function __construct(
        private GameOverlayStatPanelService $gameOverlayStatPanelService,
    ) {}

    public function show(string $type, int $id): View
    {
        $kind = GameDetailService::kindFromRoute($type);
        $resolved = $this->gameOverlayStatPanelService->resolveTournamentGame($kind, $id);

        return view('games.overlay-controls', [
            'kind' => $kind->value,
            'gameId' => $id,
            'player1Name' => $resolved['player1Name'],
            'player2Name' => $resolved['player2Name'],
            'overlayUrl' => route('games.overlay', ['type' => $kind->value, 'id' => $id]),
            'showUrl' => route('games.overlay-controls.show', ['type' => $kind->value, 'id' => $id]),
            'hideUrl' => route('games.overlay-controls.hide', ['type' => $kind->value, 'id' => $id]),
            'panelTypes' => [
                GameOverlayStatPanelService::TYPE_SCORING_BUCKETS => '60+ / 80+ / 100+ / 140+ / 180',
                GameOverlayStatPanelService::TYPE_LEG_DARTS => 'Lotki na lega',
                GameOverlayStatPanelService::TYPE_CHECKOUTS => 'Checkouty',
                GameOverlayStatPanelService::TYPE_HIGHEST_CHECKOUT => 'Najwyższy checkout',
                GameOverlayStatPanelService::TYPE_FIRST_NINE => 'First 9',
                GameOverlayStatPanelService::TYPE_MAX_180 => 'Maxy (180)',
            ],
        ]);
    }

    public function triggerShow(ShowOverlayStatPanelRequest $request, string $type, int $id): JsonResponse|RedirectResponse
    {
        $kind = GameDetailService::kindFromRoute($type);

        try {
            $payload = $this->gameOverlayStatPanelService->show(
                $kind,
                $id,
                (string) $request->validated('type'),
            );
        } catch (DomainException|InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return back()->with('success', 'Stat panel wysłany na Overlay OBS.');
    }

    public function triggerHide(string $type, int $id): JsonResponse|RedirectResponse
    {
        $kind = GameDetailService::kindFromRoute($type);

        try {
            $payload = $this->gameOverlayStatPanelService->hide($kind, $id);
        } catch (DomainException $e) {
            if (request()->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if (request()->expectsJson()) {
            return response()->json($payload);
        }

        return back()->with('success', 'Stat panel ukryty.');
    }
}
