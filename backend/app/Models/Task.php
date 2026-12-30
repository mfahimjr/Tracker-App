<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Models\Concerns\LogsProjectActivity;
use App\Support\DashboardCache;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, LogsActivity, LogsProjectActivity;

    // Created, updated and deleted are logged with the authenticated user as causer (spec 9.8).
    /** Attribute allow-list for the activity log (requirement 4.2). Free-text description stays out. */
    public const LOGGED_ATTRIBUTES = ['text', 'owner_id', 'due_date', 'priority', 'completed_at'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(self::LOGGED_ATTRIBUTES)->logOnlyDirty();
    }

    public function getLogNameToUse(): ?string
    {
        return $this->projectLogName();
    }

    protected function projectIdForLog(): int
    {
        return (int) $this->project_id;
    }

    protected static function booted(): void
    {
        // Spec 12.9: any task write clears the dashboard cache.
        static::saved(fn () => DashboardCache::flush());
        static::deleted(fn () => DashboardCache::flush());
    }

    protected $fillable = ['project_id', 'text', 'owner_id', 'due_date', 'priority', 'completed_at', 'description'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'priority' => TaskPriority::class,
            'completed_at' => 'datetime',
        ];
    }

    protected function isDone(): Attribute
    {
        return Attribute::get(fn () => $this->completed_at !== null);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(TaskSubtask::class)->orderBy('position')->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at')->orderBy('id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
