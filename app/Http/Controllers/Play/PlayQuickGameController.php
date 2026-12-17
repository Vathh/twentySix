<?php

namespace App\Http\Controllers\Play;

use App\Services\Play\PlayApiTokenService;
use App\Support\Broadcasting\ReverbClientConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlayQuickGameController
{
    public function __construct(private PlayApiTokenService $playApiTokenService) {}

    public function lobby(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        return view('play.quick.lobby', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'lobbyId' => $request->query('lobbyId') ? (int) $request->query('lobbyId') : null,
            'reverb' => ReverbClientConfig::forWeb(),
        ]);
    }

    public function score(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $lobbyId = (int) $request->query('lobbyId');
        abort_if($lobbyId < 1, 404);

        return view('play.quick.score', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'lobbyId' => $lobbyId,
            'reverb' => ReverbClientConfig::forWeb(),
        ]);
    }
}
