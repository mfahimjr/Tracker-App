<?php

namespace App\Models;

use App\Enums\AccessLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A level given to a role or to one user on a Folder. Sub-folders inherit it. */
class FolderGrant extends Model
{
    protected $fillable = ['folder_id', 'role', 'user_id', 'level'];

    protected function casts(): array
    {
        return ['level' => AccessLevel::class];
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
