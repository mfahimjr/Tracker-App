<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// tracker-2-phase2-extras, requirement 2.4 to 2.7: filter values only, never project data.
class ProjectView extends Model
{
    public const MAX_PER_USER = 20;

    /** Keys a saved view may hold (the Projects page query string). */
    public const FILTER_KEYS = [
        'view', 'search', 'status', 'stage', 'owner_id', 'client',
        'deadline_from', 'deadline_to', 'sort', 'direction',
    ];

    protected $fillable = ['user_id', 'name', 'name_key', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    public static function keyFor(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
