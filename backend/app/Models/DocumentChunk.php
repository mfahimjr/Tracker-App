<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A passage of a Version's extracted text (tracker-2-phase4-ai, requirement 2.2). */
class DocumentChunk extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['document_id', 'version_id', 'position', 'text', 'embedding'];

    protected $hidden = ['embedding'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'version_id');
    }
}
