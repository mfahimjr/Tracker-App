<?php

namespace App\Models;

use App\Enums\AnnouncementStatus;
use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Announcement extends Model
{
    /** @use HasFactory<AnnouncementFactory> */
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['title', 'status', 'pinned', 'publish_at'])->logOnlyDirty();
    }

    protected $fillable = ['title', 'body', 'author_id', 'status', 'pinned', 'publish_at', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return [
            'status' => AnnouncementStatus::class,
            'pinned' => 'boolean',
            'publish_at' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * CEO and Admin see everything. Others see published announcements
     * (approved, publish date reached) and their own submissions.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['CEO', 'Admin'])) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('author_id', $user->id)->orWhere(fn (Builder $p) => $p->published());
        });
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', AnnouncementStatus::Approved->value)
            ->where(fn (Builder $d) => $d->whereNull('publish_at')->orWhereDate('publish_at', '<=', now()->toDateString()));
    }
}
