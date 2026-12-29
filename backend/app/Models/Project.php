<?php

namespace App\Models;

use App\Enums\LifecycleStage;
use App\Enums\StageStatus;
use App\Models\Concerns\LogsProjectActivity;
use App\Support\DashboardCache;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, LogsActivity, LogsProjectActivity;

    /** Attribute allow-list for the activity log (requirement 4.2). */
    public const LOGGED_ATTRIBUTES = ['name', 'client_name', 'owner_id', 'start_date', 'deadline'];

    // Created, updated and deleted are logged with the authenticated user as causer (spec 9.8).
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
        return (int) $this->getKey();
    }

    protected $fillable = [
        'code', 'name', 'client_name', 'description', 'owner_id', 'start_date', 'deadline',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'deadline' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Spec 12.9: any project write clears the dashboard cache.
        static::saved(fn () => DashboardCache::flush());
        static::deleted(fn () => DashboardCache::flush());

        // Code is PRJ-0001 style, derived from the id (spec 6.1). A temporary
        // unique value satisfies the unique column until the id is known.
        static::creating(function (Project $project) {
            if (empty($project->code)) {
                $project->code = 'TMP-'.Str::upper(Str::random(12));
            }
        });

        static::created(function (Project $project) {
            if (str_starts_with($project->code, 'TMP-')) {
                $code = sprintf('PRJ-%04d', $project->id);
                static::whereKey($project->id)->toBase()->update(['code' => $code]);
                $project->setRawAttributes(['code' => $code] + $project->getAttributes(), true);
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members');
    }

    public function stageStatuses(): HasMany
    {
        return $this->hasMany(ProjectStageStatus::class)->orderBy('stage');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** CEO and Admin see all projects. Staff see those they own or belong to. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['CEO', 'Admin'])) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('projects.owner_id', $user->id)
                ->orWhereHas('members', fn (Builder $m) => $m->where('users.id', $user->id));
        });
    }

    /** Every stage is Complete. */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->has('stageStatuses')
            ->whereDoesntHave('stageStatuses', fn (Builder $s) => $s->where('status', '!=', StageStatus::Complete->value));
    }

    /** Any stage is On hold. */
    public function scopeOnHold(Builder $query): Builder
    {
        return $query->whereHas('stageStatuses', fn (Builder $s) => $s->where('status', StageStatus::OnHold->value));
    }

    /** Not completed and the deadline is before today. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->whereNotNull('projects.deadline')
            ->whereDate('projects.deadline', '<', now()->toDateString())
            ->whereHas('stageStatuses', fn (Builder $s) => $s->where('status', '!=', StageStatus::Complete->value));
    }

    /** Every stage is Not started or Not set. */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->has('stageStatuses')
            ->whereDoesntHave('stageStatuses', fn (Builder $s) => $s->whereIn('status', [
                StageStatus::Complete->value,
                StageStatus::InProgress->value,
                StageStatus::OnHold->value,
            ]));
    }

    /** Active: not completed, not on hold and not upcoming. */
    public function scopeOngoing(Builder $query): Builder
    {
        return $query
            ->whereHas('stageStatuses', fn (Builder $s) => $s->whereIn('status', [
                StageStatus::Complete->value,
                StageStatus::InProgress->value,
            ]))
            ->whereHas('stageStatuses', fn (Builder $s) => $s->where('status', '!=', StageStatus::Complete->value))
            ->whereDoesntHave('stageStatuses', fn (Builder $s) => $s->where('status', StageStatus::OnHold->value));
    }

    /** Case-insensitive match on name or client name. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        // Explicit escape character: SQLite has no default one, MySQL does, so '!' works on both.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->whereRaw("LOWER(projects.name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(projects.client_name) LIKE ? ESCAPE '!'", [$like]);
        });
    }

    /** Case-insensitive contains match on the client name; % and _ are literal. */
    public function scopeClientLike(Builder $query, string $client): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($client))).'%';

        return $query->whereRaw("LOWER(projects.client_name) LIKE ? ESCAPE '!'", [$like]);
    }

    /**
     * Current stage rule: first In progress or On hold stage, otherwise the
     * first Not started stage (matches currentStageIndex() in the frontend).
     */
    public function scopeAtStage(Builder $query, LifecycleStage $stage): Builder
    {
        $active = [StageStatus::InProgress->value, StageStatus::OnHold->value];

        return $query->where(function (Builder $q) use ($stage, $active) {
            $q->where(function (Builder $a) use ($stage, $active) {
                $a->whereHas('stageStatuses', fn (Builder $s) => $s->where('stage', $stage->value)->whereIn('status', $active))
                    ->whereDoesntHave('stageStatuses', fn (Builder $s) => $s->where('stage', '<', $stage->value)->whereIn('status', $active));
            })->orWhere(function (Builder $n) use ($stage, $active) {
                $n->whereDoesntHave('stageStatuses', fn (Builder $s) => $s->whereIn('status', $active))
                    ->whereHas('stageStatuses', fn (Builder $s) => $s->where('stage', $stage->value)->where('status', StageStatus::NotStarted->value))
                    ->whereDoesntHave('stageStatuses', fn (Builder $s) => $s->where('stage', '<', $stage->value)->where('status', StageStatus::NotStarted->value));
            });
        });
    }
}
