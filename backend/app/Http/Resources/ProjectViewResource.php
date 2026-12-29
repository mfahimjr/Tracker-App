<?php

namespace App\Http\Resources;

use App\Models\ProjectView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProjectView
 */
class ProjectViewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'filters' => (object) ($this->filters ?? []),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
