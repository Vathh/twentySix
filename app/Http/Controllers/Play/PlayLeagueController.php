<?php

namespace App\Http\Controllers\Play;

use App\Services\Play\PlayApiTokenService;
use App\Support\Broadcasting\ReverbClientConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlayLeagueController
{
    public function __construct(private PlayApiTokenService $playApiTokenService) {}

    public function index(): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        return view('play.league.index', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'reverb' => ReverbClientConfig::forWeb(),
        ]);
    }

    public function lobby(Request $request, int $leagueGame): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        return view('play.league.lobby', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'leagueGameId' => $leagueGame,
            'reverb' => ReverbClientConfig::forWeb(),
        ]);
    }

    public function score(Request $request, int $leagueGame): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        return view('play.league.score', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'leagueGameId' => $leagueGame,
            'reverb' => ReverbClientConfig::forWeb(),
        ]);
    }
}
