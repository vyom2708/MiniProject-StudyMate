<?php

namespace App\Http\Resources;

use App\Models\AiReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiReport
 */
class AiReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'artifact_type' => $this->artifact_type->value,
            'artifact_id' => $this->artifact_id,
            'material_id' => $this->material_id,
            'reason' => $this->reason,
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
