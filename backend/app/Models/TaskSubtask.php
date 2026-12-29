<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// tracker-2-phase2-extras, requirement 5.3: a checklist line inside one action item.
class TaskSubtask extends Model
{
    public const MAX_PER_TASK = 30;

    protected $fillable = ['task_id', 'text', 'done', 'position'];

    protected function casts(): array
    {
        return ['done' => 'boolean', 'position' => 'integer'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
