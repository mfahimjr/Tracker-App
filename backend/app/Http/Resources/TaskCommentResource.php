<?php

namespace App\Http\Resources;

use App\Models\TaskComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Load `user` beforehand.
 *
 * @mixin TaskComment
 */
class TaskCommentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'task_id' => $this->task_id,
            'body' => $this->body,
            'author' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'created_at' => $this->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'can_edit' => $viewer->can('update', $this->resource),
            'can_delete' => $viewer->can('delete', $this->resource),
        ];
    }
}
