<?php

namespace App\Http\Requests\Account;

use App\Support\PersonName;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edit the signed-in user's own profile. Website form and PATCH /api/v1/me.
 * Only the name can change; email, role and status are never read.
 */
class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => PersonName::normalize($this->input('name'))]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }
}
