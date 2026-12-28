<?php

namespace App\Http\Requests\Materials;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Rename a material: title and/or subject. Ownership is checked by
 * MaterialPolicy on the route (`can:update,material`).
 */
class UpdateMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['title', 'subject'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim((string) preg_replace('/\s+/u', ' ', $this->input($field)))]);
            }
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'subject' => ['sometimes', 'required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->has('title') && ! $this->has('subject')) {
                    $validator->errors()->add('title', 'Send a new title or subject.');
                }
            },
        ];
    }
}
