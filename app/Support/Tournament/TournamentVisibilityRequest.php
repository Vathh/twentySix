<?php

namespace App\Support\Tournament;

use App\Enums\TournamentVisibility;
use Illuminate\Validation\Rule;

final class TournamentVisibilityRequest
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $required = false): array
    {
        $rule = Rule::in(TournamentVisibility::values());

        return [
            'visibility' => $required ? ['required', $rule] : ['sometimes', 'nullable', $rule],
        ];
    }

    public static function fromValidated(array $validated, TournamentVisibility $default = TournamentVisibility::Public): TournamentVisibility
    {
        $raw = $validated['visibility'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return $default;
        }

        return TournamentVisibility::from($raw);
    }
}
