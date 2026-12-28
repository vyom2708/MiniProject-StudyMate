<?php

namespace App\Http\Requests\Materials;

use App\Enums\MaterialStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters for the materials list. The API rejects invalid values with 422;
 * the website silently drops them (a bad link should not show an error).
 */
class ListMaterialsRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 50;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->is('api/*')) {
            return;
        }

        $status = $this->query('status');
        if ($status !== null && MaterialStatus::tryFrom((string) $status) === null) {
            $this->query->remove('status');
        }

        foreach (['search', 'subject'] as $field) {
            $value = $this->query($field);
            if ($value !== null && (! is_string($value) || mb_strlen($value) > 100)) {
                $this->query->remove($field);
            }
        }

        $perPage = filter_var($this->query('per_page'), FILTER_VALIDATE_INT);
        if ($this->query('per_page') !== null && ($perPage === false || $perPage < 1 || $perPage > self::MAX_PER_PAGE)) {
            $this->query->remove('per_page');
        }

        $page = filter_var($this->query('page'), FILTER_VALIDATE_INT);
        if ($this->query('page') !== null && ($page === false || $page < 1)) {
            $this->query->remove('page');
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(MaterialStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{search: ?string, subject: ?string, status: ?string}
     */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'subject' => $this->validated('subject'),
            'status' => $this->validated('status'),
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }
}
