<?php

namespace App\Http\Resources;

use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public shape of a material. Never includes the storage path, and the full
 * text only through GET /materials/{id}/text.
 *
 * @mixin Material
 */
class MaterialResource extends JsonResource
{
    private ?string $preview = null;

    private bool $withPreview = false;

    /**
     * Detail view: also send the first characters of the text.
     */
    public function withPreview(?string $preview): static
    {
        $this->withPreview = true;
        $this->preview = $preview;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'subject' => $this->subject,
            'source' => $this->source->value,
            'status' => $this->status->value,
            'error_message' => $this->error_message,
            'has_file' => $this->hasFile(),
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'page_count' => $this->page_count,
            'word_count' => $this->word_count,
            'char_count' => $this->char_count,
            'is_truncated' => $this->is_truncated,
            'preview' => $this->when($this->withPreview, fn () => $this->preview),
            'processed_at' => $this->processed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
