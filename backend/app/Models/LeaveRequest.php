<?php

namespace App\Models;

use App\Enums\LeavePeriod;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use Database\Factories\LeaveRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class LeaveRequest extends Model
{
    /** @use HasFactory<LeaveRequestFactory> */
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        // Reasons and attachments can be medical, so they stay out of the audit log.
        return LogOptions::defaults()->logOnly(['type', 'period', 'start_date', 'end_date', 'status'])->logOnlyDirty();
    }

    protected $fillable = [
        'user_id', 'type', 'period', 'start_date', 'end_date', 'days', 'reason', 'attachment_name', 'attachment_path',
        'relief_user_id', 'notes', 'status', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => LeaveType::class,
            'period' => LeavePeriod::class,
            'status' => LeaveStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'days' => 'decimal:1',
            'decided_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function relief(): BelongsTo
    {
        return $this->belongsTo(User::class, 'relief_user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(LeaveApproval::class)->orderBy('id');
    }

    /** Spec 11.8: Medical reads "Away" to anyone LeaveRequestPolicy::canSeeDetails rejects. */
    public function typeLabelFor(User $viewer): string
    {
        return $this->type === LeaveType::Medical && ! $viewer->can('canSeeDetails', $this)
            ? 'Away'
            : $this->type->value;
    }

    /** CEO and Admin see all leave. Staff see their own. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasAnyRole(['CEO', 'Admin']) ? $query : $query->where('user_id', $user->id);
    }

    /** Requests that cover any day in the inclusive range. */
    public function scopeOverlapping(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from);
    }

    /** Pending and Approved requests hold days against the balance. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value]);
    }
}
