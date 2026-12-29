<?php

namespace App\Http\Resources;

use App\Models\AssistantProposal;
use App\Support\Ai\ProposalTypes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A Proposal card: what would happen, with its parameters, until the user confirms or dismisses it.
 *
 * @mixin AssistantProposal
 */
class AssistantProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => ProposalTypes::LABELS[$this->type] ?? $this->type,
            'params' => $this->params,
            'status' => $this->resource->displayStatus(),
            'expires_at' => $this->expires_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'result' => $this->result,
            'conversation_id' => $this->conversation_id,
            'meeting_id' => $this->meeting_id,
        ];
    }
}
