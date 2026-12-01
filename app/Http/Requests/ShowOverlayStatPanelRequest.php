<?php

namespace App\Http\Requests;

use App\Services\Game\GameOverlayStatPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShowOverlayStatPanelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(GameOverlayStatPanelService::TYPES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Wybierz typ panelu.',
            'type.in' => 'Nieznany typ panelu.',
        ];
    }
}
