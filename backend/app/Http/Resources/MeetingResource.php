<?php

namespace App\Http\Resources;

use App\Models\Meeting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * tracker-2-phase4-ai, requirement 8. Times are UTC ending in Z. The transcript is sent on the detail view only.
 *
 * @mixin Meeting
 */
class MeetingResource extends JsonResource
{
    public bool $detail = false;

    public function withDetail(): static
    {
        $this->detail = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $utc = fn ($t) => $t?->utc()->format('Y-m-d\TH:i:s\Z');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'starts_at' => $utc($this->starts_at),
            'ends_at' => $utc($this->ends_at),
            'location' => $this->location,
            'project' => $this->project ? ['id' => $this->project->id, 'name' => $this->project->name] : null,
            'creator' => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null,
            'agenda' => $this->agenda,
            'status' => $this->status,
            'attendees' => $this->whenLoaded('attendees', fn () => $this->attendees->map(fn ($a) => $a->user_id
                ? ['type' => 'user', 'id' => $a->user_id, 'name' => $a->user?->name]
                : ['type' => 'contact', 'id' => $a->contact_id, 'name' => $a->contact?->name])->values()),
            'has_transcript' => filled($this->transcript),
            'transcript' => $this->when($this->detail, $this->transcript),
            'summary' => $this->summary,
            'decisions' => $this->decisions ?? [],
            'summary_status' => $this->summary_status,
            'summary_error' => $this->summary_error,
            'summary_demo' => $this->summary_demo,
            'proposals' => $this->when($this->detail, fn () => AssistantProposalResource::collection(
                $this->proposals()->where('user_id', $viewer->id)->orderBy('id')->get()
            )->resolve($request)),
            'can' => [
                'update' => $viewer->can('update', $this->resource),
                'delete' => $viewer->can('delete', $this->resource),
            ],
            'updated_at' => $utc($this->updated_at),
        ];
    }
}
