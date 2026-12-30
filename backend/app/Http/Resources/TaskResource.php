<?php

namespace App\Http\Resources;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Matches TaskDto in frontend/src/api/tasks.ts (spec 7.3).
 *
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'text' => $this->text,
            'description' => $this->description,
            'owner' => $this->owner ? ['id' => $this->owner->id, 'name' => $this->owner->name] : null,
            'due' => $this->due_date?->toDateString(),
            'priority' => $this->priority->value,
            'done' => $this->is_done,
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
