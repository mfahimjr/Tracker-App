<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A Billplz bill for an invoice balance. It is marked paid only by a verified webhook, never by the browser redirect.
class PaymentLink extends Model
{
    protected $fillable = ['invoice_id', 'provider', 'mode', 'bill_id', 'url', 'amount_sen', 'status', 'paid_at', 'invoice_payment_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount_sen' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
