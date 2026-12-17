<?php

namespace App\Http\Controllers\Play;

use App\Services\Play\PlayApiTokenService;
use App\Support\Broadcasting\ReverbClientConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlayHubController
{
    public function __construct(private PlayApiTokenService $playApiTokenService) {}

    public function hub(Request $request): View
    {
        $user = Auth::user();
        $apiToken = null;
        $player = null;

        if ($user) {
            $apiToken = $this->playApiTokenService->tokenFor($user);
            $player = $user->player;
        }

        return view('play.hub', [
            'apiToken' => $apiToken,
            'player' => $player,
            'reverb' => ReverbClientConfig::forWeb(),
            'isGuest' => $user === null,
        ]);
    }
}
