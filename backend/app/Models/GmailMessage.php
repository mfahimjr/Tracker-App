<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A record of one Gmail send, without the body (tracker-2-phase4-integrations, requirement 7.3). */
class GmailMessage extends Model
{
    protected $fillable = ['user_id', 'recipients', 'subject', 'status', 'google_message_id', 'error_code', 'related_type', 'related_id', 'simulated', 'sent_at'];

    protected function casts(): array
    {
        return ['recipients' => 'array', 'simulated' => 'boolean', 'sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
