<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// MYR for one unit of a currency on a date, from BNM or labelled demo rates (master prompt section 14).
class ExchangeRate extends Model
{
    protected $fillable = ['currency', 'rate', 'effective_date', 'source', 'fetched_at'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:6',
            'effective_date' => 'date',
            'fetched_at' => 'datetime',
        ];
    }
}
