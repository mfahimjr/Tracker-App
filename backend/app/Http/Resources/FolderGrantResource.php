<?php

namespace App\Http\Resources;

use App\Models\FolderGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An inherited Grant carries the folder it comes from and is read-only (requirement 5.3).
 *
 * @mixin FolderGrant
 */
class FolderGrantResource extends JsonResource
{
    public function __construct($resource, private readonly ?array $source = null)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'level' => $this->level->value,
            'inherited' => $this->source !== null,
            'source_folder' => $this->source,
        ];
    }
}
