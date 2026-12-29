<?php

namespace App\Http\Resources;

use App\Enums\AccessLevel;
use App\Models\Document;
use App\Support\DirectoryAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Never carries the storage path. Size, type and time come from the current Version (requirement 4.5).
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $access = app(DirectoryAccess::class);
        $level = $request->user() ? $access->level($request->user(), $this->folder_id) : null;
        $version = $this->currentVersion;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'tags' => $this->tags->pluck('tag')->sort()->values()->all(),
            'folder_id' => $this->folder_id,
            'folder_path' => $access->path($this->folder_id),
            'project_id' => $this->project_id,
            'invoice_id' => $this->invoice_id,
            'size' => $version?->size,
            'mime' => $version?->mime,
            'version' => $version?->number,
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'uploaded_by' => $version?->uploader ? ['id' => $version->uploader->id, 'name' => $version->uploader->name] : null,
            'can' => [
                'edit' => $level?->atLeast(AccessLevel::Edit) ?? false,
                'delete' => $level?->atLeast(AccessLevel::Edit) ?? false,
                'manage' => $level?->atLeast(AccessLevel::Manage) ?? false,
            ],
        ];
    }
}
