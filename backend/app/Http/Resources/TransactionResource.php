<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'type' => $this->type->value,
            'category' => $this->category,
            'description' => $this->description,
            'counterparty' => $this->counterparty,
            'reference' => $this->reference,
            'project' => $this->whenLoaded('project', fn () => $this->project ? ['id' => $this->project->id, 'name' => $this->project->name] : null),
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? ['id' => $this->invoice->id, 'number' => $this->invoice->number] : null),
            'amount_sen' => $this->amount_sen,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method?->value,
            'status' => $this->status->value,
            'reconciled' => $this->reconciled,
            'notes' => $this->notes,
            // Payment records are changed from their invoice, so the ledger row is read-only.
            'from_invoice_payment' => $this->invoice_id !== null && $this->relationLoaded('invoicePayment') && $this->invoicePayment !== null,
            'created_by' => new UserOptionResource($this->whenLoaded('creator')),
        ];
    }
}
