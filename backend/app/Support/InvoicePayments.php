<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Transaction;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records and removes invoice payments for both manual entry and Billplz webhooks, so every
 * payment adds exactly one Income transaction and the invoice balance stays in step.
 */
class InvoicePayments
{
    /** Call inside a transaction; locks the invoice row. */
    public static function record(Invoice $invoice, int $amountSen, string $paidOn, PaymentMethod $method, ?string $reference, ?string $notes, ?int $userId): InvoicePayment
    {
        $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
        abort_if(! in_array($invoice->status, [InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid], true), Response::HTTP_CONFLICT,
            $invoice->status === InvoiceStatus::Draft ? 'Send the invoice before recording a payment.' : "A {$invoice->status->value} invoice takes no payments.");
        if ($amountSen > $invoice->balanceSen()) {
            throw ValidationException::withMessages(['amount_sen' => 'The payment is larger than the balance of '.number_format($invoice->balanceSen() / 100, 2).'.']);
        }

        $transaction = Transaction::create([
            'date' => $paidOn,
            'type' => TransactionType::Income,
            'category' => 'Client payment',
            'description' => "Payment for {$invoice->number}",
            'counterparty' => $invoice->client_name,
            'reference' => $reference ?: $invoice->number,
            'project_id' => $invoice->project_id,
            'invoice_id' => $invoice->id,
            'amount_sen' => $amountSen,
            'payment_method' => $method,
            'status' => TransactionStatus::Completed,
            'created_by' => $userId,
        ]);
        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'amount_sen' => $amountSen,
            'paid_on' => $paidOn,
            'method' => $method,
            'reference' => $reference,
            'notes' => $notes,
            'transaction_id' => $transaction->id,
            'recorded_by' => $userId,
        ]);
        self::syncPaid($invoice);

        return $payment;
    }

    public static function remove(Invoice $invoice, InvoicePayment $payment): void
    {
        DB::transaction(function () use ($invoice, $payment) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $transactionId = $payment->transaction_id;
            $payment->delete();
            if ($transactionId) {
                Transaction::query()->whereKey($transactionId)->delete();
            }
            self::syncPaid($invoice);
        });
    }

    public static function syncPaid(Invoice $invoice): void
    {
        $paid = (int) $invoice->payments()->sum('amount_sen');
        $status = match (true) {
            $paid === 0 => InvoiceStatus::Sent,
            $paid >= $invoice->total_sen => InvoiceStatus::Paid,
            default => InvoiceStatus::PartiallyPaid,
        };
        $invoice->forceFill(['paid_sen' => $paid, 'status' => $status])->save();
    }
}
