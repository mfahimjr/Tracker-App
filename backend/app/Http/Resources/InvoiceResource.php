<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PaymentLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Money in sen. `status` is the stored one; `display_status` adds the derived Overdue.
 *
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'contact_id' => $this->contact_id,
            'client_name' => $this->client_name,
            'client_email' => $this->client_email,
            'project' => $this->whenLoaded('project', fn () => $this->project ? ['id' => $this->project->id, 'name' => $this->project->name] : null),
            'issue_date' => $this->issue_date->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'status' => $this->status->value,
            'display_status' => $this->displayStatus(),
            'overdue' => $this->isOverdue(),
            'subtotal_sen' => $this->subtotal_sen,
            'discount_sen' => $this->discount_sen,
            'tax_sen' => $this->tax_sen,
            'total_sen' => $this->total_sen,
            'paid_sen' => $this->paid_sen,
            'balance_sen' => $this->balanceSen(),
            // Requirement 11.4. Loaded with withCount or loadCount where lists are built; a plain count otherwise.
            'attachments_count' => (int) ($this->resource->documents_count ?? $this->resource->documents()->count()),
            'terms' => $this->terms,
            'notes' => $this->notes,
            'sent_at' => $this->sent_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (InvoiceItem $item) => [
                'id' => $item->id,
                'description' => $item->description,
                'quantity' => (float) $item->quantity,
                'unit_price_sen' => $item->unit_price_sen,
                'tax_rate' => (float) $item->tax_rate,
                'line_total_sen' => $item->line_total_sen,
                'tax_sen' => $item->tax_sen,
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn (InvoicePayment $p) => [
                'id' => $p->id,
                'amount_sen' => $p->amount_sen,
                'paid_on' => $p->paid_on->toDateString(),
                'method' => $p->method->value,
                'reference' => $p->reference,
                'notes' => $p->notes,
                'transaction_id' => $p->transaction_id,
            ])),
            'payment_links' => $this->whenLoaded('paymentLinks', fn () => $this->paymentLinks->map(fn (PaymentLink $l) => [
                'id' => $l->id,
                'provider' => $l->provider,
                'mode' => $l->mode,
                'bill_id' => $l->bill_id,
                'url' => $l->url,
                'amount_sen' => $l->amount_sen,
                'status' => $l->status,
                'paid_at' => $l->paid_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            ])),
            'created_by' => new UserOptionResource($this->whenLoaded('creator')),
        ];
    }
}
