<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionRenewal extends Model
{
    protected $fillable = ['subscription_id', 'billed_on', 'currency', 'amount_minor', 'exchange_rate', 'myr_amount_sen', 'transaction_id', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'billed_on' => 'date',
            'amount_minor' => 'integer',
            'exchange_rate' => 'decimal:6',
            'myr_amount_sen' => 'integer',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
