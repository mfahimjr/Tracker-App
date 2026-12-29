<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Master prompt section 13. Amounts are whole sen. Overdue is derived: an issued invoice
 * with a balance whose due date has passed in the display timezone.
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'number', 'contact_id', 'client_name', 'client_email', 'project_id', 'issue_date', 'due_date', 'status',
        'subtotal_sen', 'discount_sen', 'tax_sen', 'total_sen', 'paid_sen', 'terms', 'notes', 'created_by',
        'sent_at', 'cancelled_at',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['number', 'status', 'total_sen', 'paid_sen', 'due_date'])->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'status' => InvoiceStatus::class,
            'subtotal_sen' => 'integer',
            'discount_sen' => 'integer',
            'tax_sen' => 'integer',
            'total_sen' => 'integer',
            'paid_sen' => 'integer',
            'sent_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // INV-00001 style, derived from the id like project codes.
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->number)) {
                $invoice->number = 'TMP-'.Str::upper(Str::random(12));
            }
        });
        static::created(function (Invoice $invoice) {
            if (str_starts_with($invoice->number, 'TMP-')) {
                $number = sprintf('INV-%05d', $invoice->id);
                static::whereKey($invoice->id)->toBase()->update(['number' => $number]);
                $invoice->setRawAttributes(['number' => $number] + $invoice->getAttributes(), true);
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('position');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class)->orderByDesc('id');
    }

    /** Attached files (tracker-2-phase4-directories, requirement 11). Trashed documents are excluded. */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function balanceSen(): int
    {
        return max(0, $this->total_sen - $this->paid_sen);
    }

    public static function todayLocal(): string
    {
        return Carbon::now(config('app.display_timezone'))->toDateString();
    }

    /** Issued (not Draft, Paid or Cancelled), with a balance, past its due date. */
    public function isOverdue(?string $today = null): bool
    {
        return in_array($this->status, [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid], true)
            && $this->balanceSen() > 0
            && $this->due_date->toDateString() < ($today ?? self::todayLocal());
    }

    /** The status shown to users: the stored one, or Overdue. */
    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'Overdue' : $this->status->value;
    }

    /** Sent or partially paid: money is expected. */
    public function scopeIssued(Builder $query): Builder
    {
        return $query->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value, InvoiceStatus::Paid->value]);
    }

    public function scopeOverdue(Builder $query, ?string $today = null): Builder
    {
        return $query->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::PartiallyPaid->value])
            ->whereColumn('paid_sen', '<', 'total_sen')
            ->whereDate('due_date', '<', $today ?? self::todayLocal());
    }
}
