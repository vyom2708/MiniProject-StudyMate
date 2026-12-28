<?php

namespace App\Http\Requests\Materials;

use App\Rules\MaterialFile;
use App\Services\Materials\MaterialService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * New material: either a `file` (PDF/TXT) or pasted `text`, never both.
 * Used by the website form and POST /api/v1/materials (multipart).
 */
class StoreMaterialRequest extends FormRequest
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
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $limits = config('studymate.materials');

        return [
            'title' => ['nullable', 'required_without:file', 'string', 'max:150'],
            'subject' => ['required', 'string', 'max:100'],
            'file' => ['bail', 'required_without:text', 'file', 'max:'.($limits['max_upload_mb'] * 1024), new MaterialFile],
            'text' => ['bail', 'required_without:file', 'string', 'min:'.$limits['min_text_chars'], 'max:'.$limits['max_extracted_chars']],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required_without' => 'Choose a PDF or TXT file, or paste some text.',
            'text.required_without' => 'Paste some text, or choose a file.',
            'title.required_without' => 'Give the pasted text a title.',
            'file.max' => 'The file may not be larger than '.config('studymate.materials.max_upload_mb').' MB.',
            'file.uploaded' => 'The file failed to upload. It may be larger than the server allows.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->hasFile('file') && $this->filled('text')) {
                    $validator->errors()->add('text', 'Send either a file or pasted text, not both.');
                }

                if (app(MaterialService::class)->hasReachedLimit($this->user())) {
                    $validator->errors()->add('material', 'You have reached the limit of '
                        .config('studymate.materials.max_per_user').' materials. Delete one to add a new one.');
                }
            },
        ];
    }

    public function isUpload(): bool
    {
        return $this->hasFile('file');
    }
}
