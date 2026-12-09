<?php

namespace App\Http\Resources;

use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Matches LeaveDto in frontend/src/api/leaves.ts. reason, notes and attachment_name are omitted
 * unless LeaveRequestPolicy::canSeeDetails allows the viewer to read them.
 *
 * @mixin LeaveRequest
 */
class LeaveRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canSeeDetails = $user->can('canSeeDetails', $this->resource);

        return [
            'id' => $this->id,
            'employee' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'type' => $this->type->value,
            'period' => $this->period->value,
            'from' => $this->start_date->toDateString(),
            'to' => $this->end_date->toDateString(),
            'days' => (float) $this->days,
            // Spec 11.4, 11.5: Restricted_Data only for the Applicant and Managers. attachment_path is never exposed.
            $this->mergeWhen($canSeeDetails, fn () => [
                'reason' => $this->reason,
                'attachment_name' => $this->attachment_name,
            ]),
            // Spec 2.9: Medical leave is accepted without an attachment but flagged until one is supplied.
            'awaiting_document' => $this->type === LeaveType::Medical && empty($this->attachment_name),
            'relief' => $this->relief ? ['id' => $this->relief->id, 'name' => $this->relief->name] : null,
            'notes' => $this->when($canSeeDetails, fn () => $this->notes),
            'status' => $this->status->value,
            'decided_by' => $this->decider?->name,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'history' => $this->whenLoaded('history', fn () => $this->history->map(fn ($h) => [
                'action' => $h->action->value,
                'by' => $h->actor?->name,
                'note' => $h->note,
                'at' => $h->created_at?->toIso8601String(),
            ])),
            'can' => [
                'update' => $user->can('update', $this->resource),
                'decide' => $user->can('decide', $this->resource),
                'cancel' => $user->can('cancel', $this->resource),
            ],
        ];
    }
}
