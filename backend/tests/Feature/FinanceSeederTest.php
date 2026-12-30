<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FinanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_consistent_invoices_payments_and_ledger_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 02:00:00', 'UTC'));
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(FinanceSeeder::INVOICES, Invoice::query()->count());
        $statuses = Invoice::query()->pluck('status')->map(fn (InvoiceStatus $s) => $s->value)->unique();
        foreach (['Draft', 'Cancelled', 'Paid'] as $status) {
            $this->assertContains($status, $statuses);
        }
        $this->assertGreaterThan(50, Transaction::query()->count());

        foreach (Invoice::query()->with(['items', 'payments'])->get() as $invoice) {
            $this->assertSame($invoice->subtotal_sen, $invoice->items->sum('line_total_sen'));
            $this->assertSame($invoice->subtotal_sen - $invoice->discount_sen + $invoice->tax_sen, $invoice->total_sen);
            $this->assertSame($invoice->paid_sen, (int) $invoice->payments->sum('amount_sen'));
            $this->assertLessThanOrEqual($invoice->total_sen, $invoice->paid_sen);
        }
        // Every payment has exactly one Income transaction of the same amount.
        $this->assertSame(
            (int) Invoice::query()->sum('paid_sen'),
            (int) Transaction::query()->whereNotNull('invoice_id')->sum('amount_sen'),
        );

        $counts = [Invoice::query()->count(), Transaction::query()->count()];
        $this->seed(FinanceSeeder::class);
        $this->assertSame($counts, [Invoice::query()->count(), Transaction::query()->count()]);
    }
}
