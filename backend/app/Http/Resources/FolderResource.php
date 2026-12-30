<?php

namespace App\Http\Resources;

use App\Enums\AccessLevel;
use App\Models\Folder;
use App\Support\DirectoryAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The counts exist on tree items only and count what the user may see (requirement 1.3). `can` drives the UI
 * and the server re-checks every request.
 *
 * @mixin Folder
 */
class FolderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $level = $request->user() ? app(DirectoryAccess::class)->level($request->user(), $this->resource) : null;
        $attributes = $this->resource->getAttributes();

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'managers_only' => $this->managers_only,
            'folder_count' => $this->when(array_key_exists('folder_count', $attributes), fn () => (int) $attributes['folder_count']),
            'document_count' => $this->when(array_key_exists('document_count', $attributes), fn () => (int) $attributes['document_count']),
            'total_document_count' => $this->when(array_key_exists('total_document_count', $attributes), fn () => (int) $attributes['total_document_count']),
            'can' => [
                'create' => $level?->atLeast(AccessLevel::Edit) ?? false,
                'manage' => $level?->atLeast(AccessLevel::Manage) ?? false,
            ],
            'created_at' => $this->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
