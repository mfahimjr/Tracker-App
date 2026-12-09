<?php

namespace App\Http\Resources;

use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Spec 9.3. Times are UTC ISO 8601 ending in Z (spec 8.4).
 *
 * @mixin Reminder
 */
class ReminderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'text' => $this->text,
            'recipient' => new UserOptionResource($this->whenLoaded('recipient')),
            'creator' => new UserOptionResource($this->whenLoaded('creator')),
            'recipient_email' => $this->whenLoaded('recipient', fn () => $this->recipient->email),
            'remind_at' => $this->remind_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'send_email' => $this->send_email,
            'status' => $this->isSent() ? 'Sent' : 'Scheduled',
            'sent_at' => $this->sent_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'can_edit' => $viewer->can('update', $this->resource) && ! $this->isSent(),
            'can_delete' => $viewer->can('delete', $this->resource),
        ];
    }
}
