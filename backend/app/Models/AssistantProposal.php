<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change the Assistant suggests. Nothing happens until its owner confirms it before it expires, and it can
 * be used once (tracker-2-phase4-ai, requirement 7).
 */
class AssistantProposal extends Model
{
    protected $fillable = ['user_id', 'conversation_id', 'message_id', 'meeting_id', 'type', 'params', 'status', 'expires_at', 'result'];

    protected function casts(): array
    {
        return ['params' => 'array', 'result' => 'array', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** open | confirmed | dismissed | expired, with expiry read from the clock. */
    public function displayStatus(): string
    {
        return $this->status === 'open' && $this->isExpired() ? 'expired' : $this->status;
    }
}
