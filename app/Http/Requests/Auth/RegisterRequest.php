<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\PersonName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Used by both the website form and POST /api/v1/auth/register.
 * Any extra field (role, status, ...) is ignored: only validated keys are used.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // "VYOM PATEL" / "vyom patel" are stored as "Vyom Patel".
            'name' => is_string($this->input('name')) ? PersonName::normalize($this->input('name')) : $this->input('name'),
            'email' => is_string($this->input('email')) ? Str::lower(trim($this->input('email'))) : $this->input('email'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::defaults()],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ];
    }

    public function deviceName(): string
    {
        return $this->validated('device_name') ?? 'api';
    }
}
