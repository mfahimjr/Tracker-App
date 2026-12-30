<?php

namespace App\Models;

use Database\Factories\ReminderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Master prompt section 18. Remind_At and sent_at are UTC instants (spec 8.2).
 */
class Reminder extends Model
{
    /** @use HasFactory<ReminderFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = ['creator_id', 'recipient_id', 'text', 'remind_at', 'send_email', 'sent_at'];

    // Create, update and delete are logged with the authenticated user as causer (spec 8.9).
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['recipient_id', 'remind_at', 'send_email', 'sent_at'])->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'remind_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'send_email' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }

    /** Reminders the user created or receives (Own_Reminder). */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('creator_id', $user->id)->orWhere('recipient_id', $user->id));
    }
}
