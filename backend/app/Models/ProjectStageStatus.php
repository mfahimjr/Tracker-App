<?php

namespace App\Models;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Support\DashboardCache;
use Database\Factories\ProjectStageStatusFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectStageStatus extends Model
{
    /** @use HasFactory<ProjectStageStatusFactory> */
    use HasFactory;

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
