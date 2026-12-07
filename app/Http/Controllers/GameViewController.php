<?php

namespace App\Http\Controllers;

use App\Enums\GameKind;
use App\Enums\GameStatus;
use App\Http\Requests\WebGameResultRequest;
use App\Services\Game\GameOverlayStatPanelService;
use App\Services\Game\GameOverlayTickerService;
use App\Services\GameScoring\GameAuthorizationService;
use App\Services\GameScoring\GameCancelService;
use App\Services\GameScoring\GameDetailService;
use App\Services\GameScoring\GameReopenService;
use App\Services\GameScoring\GameResultCorrectionService;
use App\Services\GameScoring\GameScoringService;
use App\Services\Tournament\TournamentAccessService;
use App\Models\Tournament\Tournament;
use App\Support\Broadcasting\ReverbClientConfig;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class GameViewController extends Controller
{
    public function __construct(
        private GameDetailService $gameDetailService,
        private GameScoringService $gameScoringService,
        private GameResultCorrectionService $gameResultCorrectionService,
        private GameCancelService $gameCancelService,
        private GameReopenService $gameReopenService,
        private GameAuthorizationService $gameAuthorizationService,
        private GameOverlayTickerService $gameOverlayTickerService,
        private GameOverlayStatPanelService $gameOverlayStatPanelService,
        private TournamentAccessService $tournamentAccessService,
    ) {}

    public function show(string $type, int $id): View
    {
        $detail = $this->gameDetailService->build(
            GameDetailService::kindFromRoute($type),
            $id,
        );

        return view('games.show', array_merge($detail, [
            'reverb' => ReverbClientConfig::forWeb(),
            'liveStateUrl' => route('games.live.state', ['type' => $type, 'id' => $id]),
        ]));
    }

    public function updateResult(WebGameResultRequest $request, string $type, int $id): RedirectResponse
    {
        $kind = GameDetailService::kindFromRoute($type);
        $detail = $this->gameDetailService->build($kind, $id);

        $this->gameAuthorizationService->authorizeTournamentGame(
            $detail['tournamentId'] ?? null,
            $kind,
        );

        if ($request->boolean('walkover')) {
            $winnerId = (int) $request->validated('winner_id');
            $this->assertWinnerIsParticipant($detail, $winnerId);
            $this->gameResultCorrectionService->applyWalkoverFromWeb($kind, $id, $winnerId);
        } else {
            $validated = $request->validated();
            $this->gameResultCorrectionService->applyFromWeb(
                $kind,
                $id,
                (int) $validated['player1_score'],
                (int) $validated['player2_score'],
            );
        }

        return redirect()
            ->route('games.show', ['type' => $type, 'id' => $id])
            ->with('success', 'Wynik meczu został zapisany.');
    }

    public function cancel(Request $request, string $type, int $id): RedirectResponse
    {
        $kind = GameDetailService::kindFromRoute($type);
        $detail = $this->gameDetailService->build($kind, $id);

        $this->gameAuthorizationService->authorizeTournamentGame(
            $detail['tournamentId'] ?? null,
            $kind,
        );

        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'Hasło jest nieprawidłowe.',
        ]);

        $this->gameCancelService->cancel($kind, $id);

        return redirect()
            ->route('games.show', ['type' => $type, 'id' => $id])
            ->with('success', 'Mecz anulowany. Można rozegrać go od nowa.');
    }

    public function reopen(Request $request, string $type, int $id): RedirectResponse
    {
        $kind = GameDetailService::kindFromRoute($type);
        $detail = $this->gameDetailService->build($kind, $id);

        $this->gameAuthorizationService->authorizeTournamentGame(
            $detail['tournamentId'] ?? null,
            $kind,
        );

        $validated = $request->validate([
            'player1_score' => ['required', 'integer', 'min:0', 'max:15'],
            'player2_score' => ['required', 'integer', 'min:0', 'max:15'],
            'current_password' => ['required', 'current_password'],
        ], [
            'player1_score.required' => 'Podaj wynik pierwszego gracza.',
            'player2_score.required' => 'Podaj wynik drugiego gracza.',
            'current_password.current_password' => 'Hasło jest nieprawidłowe.',
        ]);

        $this->gameReopenService->reopen(
            $kind,
            $id,
            (int) $validated['player1_score'],
            (int) $validated['player2_score'],
        );

        return redirect()
            ->route('games.show', ['type' => $type, 'id' => $id])
            ->with('success', 'Mecz otwarty ponownie. Sędziowanie wznowi się od ustawionego wyniku.');
    }

    public function live(string $type, int $id): View|RedirectResponse
    {
        $kind = GameDetailService::kindFromRoute($type);
        [$detail, $context, $game] = $this->gameDetailService->buildShell($kind, $id);

        if ($detail['status'] === GameStatus::FINISHED->value) {
            return redirect()->route('games.show', ['type' => $type, 'id' => $id]);
        }

        $initialState = $this->gameScoringService->getState($context, $game);

        return view('games.live', array_merge($detail, [
            'initialState' => $initialState,
            'liveStateUrl' => route('games.live.state', ['type' => $type, 'id' => $id]),
            'reverb' => ReverbClientConfig::forWeb(),
        ]));
    }

    public function liveState(string $type, int $id): JsonResponse
    {
        $kind = GameDetailService::kindFromRoute($type);
        [$context, $game] = $this->resolveScoringGame($kind, $id);
        $this->tournamentAccessService->assertCanViewTournamentId($context->tournamentId);

        $status = $game->status instanceof \BackedEnum ? $game->status->value : (string) $game->status;
        if ($status === GameStatus::FINISHED->value) {
            return response()->json(['message' => 'Mecz zakończony.'], 410);
        }
        if ($status !== GameStatus::IN_PROGRESS->value) {
            return response()->json(['message' => 'Mecz nie jest w trakcie.'], 409);
        }

        return response()->json($this->gameScoringService->getState($context, $game));
    }

    public function overlay(Request $request, string $type, int $id): View
    {
        $kind = GameDetailService::kindFromRoute($type);
        [$detail, $context, $game] = $this->gameDetailService->buildShell($kind, $id);
        $initialState = $this->gameScoringService->getState($context, $game);

        $overlayShowUrl = route('games.show', ['type' => $type, 'id' => $id]);

        return view('games.overlay', array_merge($detail, [
            'initialState' => $initialState,
            'liveStateUrl' => route('games.live.state', ['type' => $type, 'id' => $id]),
            'overlayShowUrl' => $overlayShowUrl,
            'overlayBg' => $request->query('bg') === 'solid' ? 'solid' : 'transparent',
            'overlayPreview' => $request->boolean('preview'),
            'reverb' => ReverbClientConfig::forWeb(),
        ]));
    }

    public function overlaySummary(Request $request, string $type, int $id): View
    {
        $kind = GameDetailService::kindFromRoute($type);
        [$detail, $context] = array_slice($this->gameDetailService->buildShell($kind, $id), 0, 2);
        $panel = $this->gameOverlayStatPanelService->matchSummary($kind, $id);

        return view('games.overlay-summary', array_merge($detail, [
            'summaryPanel' => $panel,
            'summaryStateUrl' => route('games.overlay-summary.state', ['type' => $type, 'id' => $id]),
            'broadcastChannel' => $context->broadcastChannelName(),
            'overlayBg' => $request->query('bg') === 'solid' ? 'solid' : 'transparent',
            'overlayPreview' => $request->boolean('preview'),
            'reverb' => ReverbClientConfig::forWeb(),
        ]));
    }

    public function overlaySummaryState(string $type, int $id): JsonResponse
    {
        $kind = GameDetailService::kindFromRoute($type);

        return response()
            ->json([
                'panel' => $this->gameOverlayStatPanelService->matchSummary($kind, $id),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function overlayTicker(Request $request, string $type, int $id): RedirectResponse
    {
        $tournamentId = $this->gameOverlayTickerService->tournamentIdOf(
            GameDetailService::kindFromRoute($type),
            $id,
        );

        return redirect()->route('tournaments.overlay-ticker', $this->tickerQuery($request, [
            'tournament' => $tournamentId,
        ]));
    }

    public function overlayTickerState(string $type, int $id): JsonResponse
    {
        $kind = GameDetailService::kindFromRoute($type);
        $this->tournamentAccessService->assertCanViewTournamentId(
            $this->gameOverlayTickerService->tournamentIdOf($kind, $id),
        );

        return response()
            ->json(['items' => $this->gameOverlayTickerService->items($kind, $id)])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function tournamentOverlayTicker(Request $request, Tournament $tournament): Response
    {
        $this->tournamentAccessService->assertCanViewCurrentUser($tournament);

        return response()->view('games.overlay-ticker', [
            'items' => $this->gameOverlayTickerService->itemsForTournament((int) $tournament->id),
            'stateUrl' => route('tournaments.overlay-ticker.state', $tournament),
            'overlayBg' => $request->query('bg') === 'solid' ? 'solid' : 'transparent',
            'overlayPreview' => $request->boolean('preview'),
        ], 200, ['Cache-Control' => 'no-store, no-cache, must-revalidate']);
    }

    public function tournamentOverlayTickerState(Tournament $tournament): JsonResponse
    {
        $this->tournamentAccessService->assertCanViewCurrentUser($tournament);

        return response()
            ->json(['items' => $this->gameOverlayTickerService->itemsForTournament((int) $tournament->id)])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function tickerQuery(Request $request, array $params): array
    {
        if ($request->query('bg') === 'solid') {
            $params['bg'] = 'solid';
        }
        if ($request->boolean('preview')) {
            $params['preview'] = 1;
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function assertWinnerIsParticipant(array $detail, int $winnerId): void
    {
        $playerIds = [(int) $detail['player1']->id, (int) $detail['player2']->id];

        if (! in_array($winnerId, $playerIds, true)) {
            throw new DomainException('Wybrany gracz nie uczestniczy w tym meczu.');
        }
    }

    /**
     * @return array{0: \App\Support\GameScoring\GameScoringContext, 1: \Illuminate\Database\Eloquent\Model}
     */
    private function resolveScoringGame(GameKind $kind, int $id): array
    {
        return match ($kind) {
            GameKind::GROUP => $this->gameScoringService->resolveGroupGame($id),
            GameKind::PLAYOFF => $this->gameScoringService->resolvePlayoffGame($id),
            GameKind::QUICK => $this->gameScoringService->resolveQuickGame($id),
            GameKind::LEAGUE => $this->gameScoringService->resolveLeagueGame($id),
        };
    }
}
