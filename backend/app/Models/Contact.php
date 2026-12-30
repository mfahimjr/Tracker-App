<?php

namespace App\Models;

use App\Enums\ContactGroup;
use App\Support\ImageStore;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['group', 'name', 'organisation', 'archived_at'])->logOnlyDirty();
    }

    /** The storage path is never returned to the client (requirement 7.1). */
    protected $hidden = ['photo_path'];

    protected static function booted(): void
    {
        // Requirement 7.6: the photo file goes with the contact.
        static::deleted(fn (Contact $contact) => app(ImageStore::class)->delete($contact->photo_path));
    }

    protected $fillable = [
        'group', 'name', 'designation', 'department', 'phone', 'email', 'organisation', 'website',
        'address', 'tags', 'notes', 'manager_id', 'created_by', 'last_interaction_at', 'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'group' => ContactGroup::class,
            'tags' => 'array',
            'last_interaction_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }

    /** Case-insensitive match on name, organisation, email or designation. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        // Same escaping as Project::scopeSearch so it works on SQLite and MySQL.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        return $query->where(function (Builder $q) use ($like) {
            foreach (['name', 'organisation', 'email', 'designation'] as $column) {
                $q->orWhereRaw("LOWER(contacts.$column) LIKE ? ESCAPE '!'", [$like]);
            }
        });
    }
}
