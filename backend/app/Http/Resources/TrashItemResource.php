<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\Folder;
use App\Support\DirectoryAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A trashed Folder or Document with the days left before it is purged (requirement 10.2).
 *
 * @mixin Folder|Document
 */
class TrashItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isFolder = $this->resource instanceof Folder;
        $parent = $isFolder ? $this->parent_id : $this->folder_id;
        $access = app(DirectoryAccess::class);
        $daysLeft = max(0, (int) ceil((int) config('directories.trash_days') - $this->deleted_at->diffInSeconds(now(), true) / 86400));

        return [
            'type' => $isFolder ? 'folder' : 'document',
            'id' => $this->id,
            'name' => $this->name,
            'location' => $parent ? $access->path($parent) : [],
            'deleted_by' => $this->resource->relationLoaded('deleter') && $this->deleter ? ['id' => $this->deleter->id, 'name' => $this->deleter->name] : null,
            'deleted_at' => $this->deleted_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'days_left' => $daysLeft,
        ];
    }
}
