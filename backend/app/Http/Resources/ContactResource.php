<?php

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Matches ContactDto in frontend/src/api/contacts.ts.
 *
 * @mixin Contact
 */
class ContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group' => $this->group->value,
            'name' => $this->name,
            'designation' => $this->designation,
            'department' => $this->department,
            'phone' => $this->phone,
            'email' => $this->email,
            'organisation' => $this->organisation,
            'website' => $this->website,
            'address' => $this->address,
            'photo_url' => $this->photo_path
                ? '/api/v1/contacts/'.$this->id.'/photo?v='.substr(md5($this->photo_path), 0, 8)
                : null,
            'tags' => $this->tags ?? [],
            'notes' => $this->notes,
            'manager' => $this->manager ? ['id' => $this->manager->id, 'name' => $this->manager->name] : null,
            'projects' => $this->whenLoaded('projects', fn () => $this->projects->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values()),
            'last_interaction_at' => $this->last_interaction_at?->toIso8601ZuluString(),
            'archived' => $this->archived_at !== null,
            'can_delete' => $request->user()->can('delete', $this->resource),
        ];
    }
}
