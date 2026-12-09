<?php

namespace App\Http\Resources;

use App\Models\Invitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Spec 23.10: never includes the token or its hash.
 *
 * @mixin Invitation
 */
class InvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'role' => $this->role,
            'invited_by' => new UserOptionResource($this->whenLoaded('inviter')),
            'sent_at' => $this->sent_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'expires_at' => $this->expires_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'status' => $this->status()->value,
        ];
    }
}
