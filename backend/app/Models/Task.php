<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Support\DashboardCache;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory, LogsActivity;

    // Created, updated and deleted are logged with the authenticated user as causer (spec 9.8).
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    protected static function booted(): void
    {
        // Spec 12.9: any task write clears the dashboard cache.
        static::saved(fn () => DashboardCache::flush());
        static::deleted(fn () => DashboardCache::flush());
    }

    protected $fillable = ['project_id', 'text', 'owner_id', 'due_date', 'priority', 'completed_at'];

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

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
