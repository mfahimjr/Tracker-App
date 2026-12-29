<?php

namespace App\Models;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Concerns\LogsProjectActivity;
use App\Support\DashboardCache;
use Database\Factories\ProjectStageStatusFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ProjectStageStatus extends Model
{
    /** @use HasFactory<ProjectStageStatusFactory> */
    use HasFactory, LogsActivity, LogsProjectActivity;

    /** Attribute allow-list for the activity log (requirement 4.2). */
    public const LOGGED_ATTRIBUTES = ['stage', 'status'];

    // The ten rows made with a project are not news; only status changes are logged.
    protected static $recordEvents = ['updated'];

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

    protected $fillable = ['project_id', 'stage', 'status'];

    protected static function booted(): void
    {
        // Stage changes alter the summary and the matrix (spec 12.9).
        static::saved(fn () => DashboardCache::flush());
        static::deleted(fn () => DashboardCache::flush());
    }

    protected function casts(): array
    {
        return [
            'stage' => LifecycleStage::class,
            'status' => StageStatus::class,
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
