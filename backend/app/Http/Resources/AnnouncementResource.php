<?php

namespace App\Http\Resources;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Matches AnnouncementDto in frontend/src/api/announcements.ts.
 *
 * @mixin Announcement
 */
class AnnouncementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'author' => $this->author ? ['id' => $this->author->id, 'name' => $this->author->name] : null,
            'status' => $this->status->value,
            'pinned' => $this->pinned,
            'publish_at' => $this->publish_at?->toDateString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'can' => [
                'update' => $user->can('update', $this->resource),
                'moderate' => $user->can('moderate', Announcement::class),
            ],
        ];
    }
}
