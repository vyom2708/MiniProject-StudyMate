<?php

namespace App\Http\Requests\Quizzes;

use App\Enums\AiGenerationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET quizzes: `material_id`, `status`, `per_page`, `page` (API).
 */
class ListQuizzesRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 50;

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
            'material_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(AiGenerationStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{material_id: ?int, status: ?string}
     */
    public function filters(): array
    {
        $materialId = $this->validated('material_id');

        return [
            'material_id' => $materialId !== null ? (int) $materialId : null,
            'status' => $this->validated('status'),
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }
}
