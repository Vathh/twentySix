<?php

namespace App\Http\Controllers\Play;

use App\Services\Play\PlayApiTokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlayStructuredTrainingController
{
    public function __construct(private PlayApiTokenService $playApiTokenService) {}

    public function home(): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        return view('play.structured.home', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
        ]);
    }

    public function catalog(string $kind): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        if (! in_array($kind, ['exercises', 'plans', 'challenges', 'events'], true)) {
            abort(404);
        }

        return view('play.structured.catalog', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'kind' => $kind,
        ]);
    }

    public function exercise(Request $request, string $exercise): View|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user, 403);

        if (ctype_digit($exercise)) {
            return redirect()->route('play.training.challenge', ['challenge' => $exercise]);
        }

        return view('play.structured.exercise', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'exerciseId' => $exercise,
            'mode' => 'exercise',
            'backUrl' => route('play.training.home'),
            'backLabel' => '← Trening',
        ]);
    }

    public function challenge(int $challenge): View
    {
        $user = Auth::user();
        abort_unless($user, 403);

        return view('play.structured.exercise', [
            'apiToken' => $this->playApiTokenService->tokenFor($user),
            'player' => $user->player,
            'exerciseId' => (string) $challenge,
            'mode' => 'challenge',
            'backUrl' => route('play.training.catalog', 'challenges'),
            'backLabel' => '← Wyzwania',
        ]);
    }
}
