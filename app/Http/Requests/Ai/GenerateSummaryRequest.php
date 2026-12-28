<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST materials/{id}/summary. `regenerate` (query or body) replaces a saved summary.
 */
class GenerateSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Ownership: MaterialPolicy on the route.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'regenerate' => ['sometimes', 'boolean'],
        ];
    }

    public function regenerate(): bool
    {
        return $this->boolean('regenerate');
    }
}
