<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** tracker-2-phase4-ai, requirement 8. The transcript and the summary are separate fields. */
class Meeting extends Model
{
    protected $fillable = [
        'title', 'starts_at', 'ends_at', 'location', 'project_id', 'created_by', 'agenda', 'transcript',
        'summary', 'decisions', 'status', 'summary_status', 'summary_error', 'summary_demo', 'recording_consent_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'decisions' => 'array',
            'summary_demo' => 'boolean',
            'recording_consent_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(MeetingAttendee::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(AssistantProposal::class);
    }

    /** Managers read every meeting; others read those they created or attend (requirement 8.2). */
    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['CEO', 'Admin'])) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where('meetings.created_by', $user->id)
            ->orWhereHas('attendees', fn (Builder $a) => $a->where('user_id', $user->id)));
    }
}
