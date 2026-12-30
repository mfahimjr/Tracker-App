<?php

namespace App\Models;

use App\Jobs\IndexDocumentVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['document_id', 'number', 'disk_path', 'size', 'mime', 'sha256', 'uploaded_by'];

    /** tracker-2-phase4-ai, requirement 2.1: every stored Version is indexed once its row commits. */
    protected static function booted(): void
    {
        static::created(fn (DocumentVersion $version) => IndexDocumentVersion::dispatch($version->id)->afterCommit());
    }

    protected $hidden = ['disk_path'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'size' => 'integer'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
