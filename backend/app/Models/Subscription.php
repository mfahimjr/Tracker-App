<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionCycle;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A software subscription (master prompt section 14). The amount is per cycle in the original
 * currency; myr_amount_sen is that amount at the stored exchange rate.
 */
class Subscription extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name', 'vendor', 'currency', 'amount_minor', 'exchange_rate', 'rate_date', 'rate_source', 'myr_amount_sen',
        'cycle', 'next_billing_date', 'status', 'owner_id', 'department', 'project_id', 'payment_method',
        'reminder_days', 'cancelled_on', 'notes', 'created_by',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'amount_minor', 'currency', 'cycle', 'status', 'next_billing_date'])->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'exchange_rate' => 'decimal:6',
            'rate_date' => 'date',
            'myr_amount_sen' => 'integer',
            'cycle' => SubscriptionCycle::class,
            'status' => SubscriptionStatus::class,
            'payment_method' => PaymentMethod::class,
            'next_billing_date' => 'date',
            'cancelled_on' => 'date',
            'reminder_days' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(SubscriptionRenewal::class)->orderByDesc('billed_on');
    }

    /** MYR per month, in sen, rounded half up. */
    public function monthlyMyrSen(): int
    {
        return intdiv($this->myr_amount_sen * 2 + $this->cycle->months(), 2 * $this->cycle->months());
    }
}
