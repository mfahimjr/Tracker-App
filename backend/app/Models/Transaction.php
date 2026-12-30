<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

// Master prompt section 15: the ledger of money received and spent. Amounts are whole sen.
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'date', 'type', 'category', 'description', 'counterparty', 'reference', 'project_id', 'invoice_id',
        'amount_sen', 'currency', 'payment_method', 'status', 'reconciled', 'notes', 'created_by',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['date', 'type', 'category', 'amount_sen', 'status', 'reconciled'])->logOnlyDirty();
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'payment_method' => PaymentMethod::class,
            'amount_sen' => 'integer',
            'reconciled' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The invoice payment this transaction records, if any. */
    public function invoicePayment(): HasOne
    {
        return $this->hasOne(InvoicePayment::class);
    }
}
