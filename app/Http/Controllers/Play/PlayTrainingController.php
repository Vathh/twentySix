<?php

namespace App\Http\Controllers\Play;

use App\Services\Play\PlayApiTokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * Wolna gra — lokalny scoring FFA w przeglądarce (bez API wizyt).
 */
class PlayTrainingController
{
    public function __construct(private PlayApiTokenService $playApiTokenService) {}

    public function setup(): View
    {
        $user = Auth::user();

        return view('play.training.setup', [
            'apiToken' => $user ? $this->playApiTokenService->tokenFor($user) : null,
            'player' => $user?->player,
            'isGuest' => $user === null,
        ]);
    }

    public function score(): View
    {
        $user = Auth::user();

        return view('play.training.score', [
            'apiToken' => $user ? $this->playApiTokenService->tokenFor($user) : null,
            'player' => $user?->player,
            'isGuest' => $user === null,
        ]);
    }
}
