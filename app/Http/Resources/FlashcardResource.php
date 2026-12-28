<?php

namespace App\Http\Resources;

use App\Models\Flashcard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Flashcard
 */
class FlashcardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'material_id' => $this->material_id,
            'front' => $this->front,
            'back' => $this->back,
            'topic' => $this->whenLoaded('topic', fn () => $this->topic === null ? null : [
                'id' => $this->topic->id,
                'name' => $this->topic->name,
            ]),
        ];
    }
}
