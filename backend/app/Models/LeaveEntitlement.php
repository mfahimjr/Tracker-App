<?php

namespace App\Models;

use App\Enums\LeaveType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Days per leave type per year. Configurable per user; defaults come from DEFAULTS. */
class LeaveEntitlement extends Model
{
    /** Synthetic defaults used when a user has no row for the year. Unpaid has no cap. */
    public const DEFAULTS = [
        'Annual' => 14.0,
        'Medical' => 14.0,
        'Replacement' => 5.0,
    ];

    protected $fillable = ['user_id', 'year', 'type', 'days'];

    protected function casts(): array
    {
        return [
            'type' => LeaveType::class,
            'year' => 'integer',
            'days' => 'decimal:1',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
