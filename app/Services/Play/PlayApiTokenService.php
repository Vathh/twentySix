<?php

namespace App\Services\Play;

use App\Models\Users\User;
use Illuminate\Support\Facades\Session;

/**
 * Sanctum Bearer dla Alpine w Centrum gry (te same /api/* co mobile).
 * Token trzymany w sesji web — odtwarzany przy każdym wejściu w /graj.
 */
class PlayApiTokenService
{
    public const SESSION_KEY = 'play_api_token';

    public const TOKEN_NAME = 'web-play';

    public function tokenFor(User $user): string
    {
        $existing = Session::get(self::SESSION_KEY);
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $plain = $user->createToken(self::TOKEN_NAME)->plainTextToken;
        Session::put(self::SESSION_KEY, $plain);

        return $plain;
    }

    public function forget(): void
    {
        Session::forget(self::SESSION_KEY);
    }
}
