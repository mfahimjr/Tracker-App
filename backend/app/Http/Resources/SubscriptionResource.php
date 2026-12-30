<?php

namespace App\Http\Resources;

use App\Models\Subscription;
use App\Models\SubscriptionRenewal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Subscription
 */
class SubscriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'vendor' => $this->vendor,
            'currency' => $this->currency,
            'amount_minor' => $this->amount_minor,
            'exchange_rate' => (float) $this->exchange_rate,
            'rate_date' => $this->rate_date?->toDateString(),
            'rate_source' => $this->rate_source,
            'myr_amount_sen' => $this->myr_amount_sen,
            'monthly_myr_sen' => $this->monthlyMyrSen(),
            'cycle' => $this->cycle->value,
            'next_billing_date' => $this->next_billing_date->toDateString(),
            'status' => $this->status->value,
            'owner' => new UserOptionResource($this->whenLoaded('owner')),
            'department' => $this->department,
            'project' => $this->whenLoaded('project', fn () => $this->project ? ['id' => $this->project->id, 'name' => $this->project->name] : null),
            'payment_method' => $this->payment_method?->value,
            'reminder_days' => $this->reminder_days,
            'cancelled_on' => $this->cancelled_on?->toDateString(),
            'notes' => $this->notes,
            'renewals' => $this->whenLoaded('renewals', fn () => $this->renewals->map(fn (SubscriptionRenewal $r) => [
                'id' => $r->id,
                'billed_on' => $r->billed_on->toDateString(),
                'currency' => $r->currency,
                'amount_minor' => $r->amount_minor,
                'exchange_rate' => (float) $r->exchange_rate,
                'myr_amount_sen' => $r->myr_amount_sen,
                'transaction_id' => $r->transaction_id,
            ])),
        ];
    }
}
