<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'position', 'description', 'quantity', 'unit_price_sen', 'tax_rate', 'line_total_sen', 'tax_sen'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'unit_price_sen' => 'integer',
            'line_total_sen' => 'integer',
            'tax_sen' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
