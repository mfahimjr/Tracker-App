<?php

namespace App\Http\Resources;

use App\Models\TaskSubtask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaskSubtask
 */
class TaskSubtaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'task_id' => $this->task_id,
            'text' => $this->text,
            'done' => $this->done,
            'position' => $this->position,
        ];
    }
}
