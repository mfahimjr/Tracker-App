<?php

namespace App\Models;

use App\Enums\LeaveAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a leave request's approval history. Append-only. */
class LeaveApproval extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['leave_request_id', 'actor_id', 'action', 'note'];

    protected function casts(): array
    {
        return [
            'action' => LeaveAction::class,
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
