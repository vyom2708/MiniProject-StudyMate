<?php

namespace App\Http\Requests\Ai;

use App\Enums\AiReportArtifact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST ai/report: { artifact_type, artifact_id, reason }. Ownership of the
 * artifact is checked by AiReportService (404 if not the user's).
 */
class StoreAiReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'artifact_type' => ['required', 'string', Rule::enum(AiReportArtifact::class)],
            'artifact_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Tell us briefly what is wrong.',
            'reason.min' => 'Tell us a little more (at least :min characters).',
        ];
    }

    public function artifactType(): AiReportArtifact
    {
        return AiReportArtifact::from($this->validated('artifact_type'));
    }
}
