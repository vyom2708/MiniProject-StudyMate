<?php

namespace App\Http\Resources;

use App\Models\Summary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Summary
 */
class SummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'material_id' => $this->material_id,
            'paragraphs' => $this->paragraphs(),
            'key_points' => array_values($this->key_points ?? []),
            'key_terms' => array_values($this->key_terms ?? []),
            'provider' => $this->provider,
            'model' => $this->model,
            'generated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
