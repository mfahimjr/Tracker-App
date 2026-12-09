<?php

namespace Tests\Feature;

use App\Mail\InvoiceMail;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Support\InvoiceTotals;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Phase 3, first slice: invoices, payments, transactions and the Billing overview.
class FinanceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        // 10:00 on 10 December in Kuala Lumpur.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 02:00:00', 'UTC'));
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    /** @return array<string, mixed> */
    private function invoicePayload(array $overrides = []): array
    {
        return [
            'client_name' => 'Aurora Logistics (demo)',
            'client_email' => 'billing@example.com',
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'items' => [
                ['description' => 'Workshop', 'quantity' => 2, 'unit_price_sen' => 150000, 'tax_rate' => 8],
                ['description' => 'Hosting', 'quantity' => 1.5, 'unit_price_sen' => 33333, 'tax_rate' => 0],
            ],
            'discount_sen' => 10000,
            ...$overrides,
        ];
    }

    public function test_finance_is_for_managers_only(): void
    {
        $this->getJson('/api/v1/invoices')->assertUnauthorized();
        $staff = $this->userWithRole('Staff');
        $invoice = Invoice::factory()->create();

        $this->actingAs($staff)->getJson('/api/v1/invoices')->assertForbidden();
        $this->actingAs($staff)->getJson("/api/v1/invoices/{$invoice->id}")->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/invoices', $this->invoicePayload())->assertForbidden();
        $this->actingAs($staff)->getJson('/api/v1/transactions')->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/transactions', [])->assertForbidden();
        $this->actingAs($staff)->getJson('/api/v1/finance/overview')->assertForbidden();
    }

    public function test_totals_round_per_line_in_sen(): void
    {
        $totals = InvoiceTotals::compute([
            ['quantity' => 2, 'unit_price_sen' => 150000, 'tax_rate' => 8],
            ['quantity' => 1.5, 'unit_price_sen' => 33333, 'tax_rate' => 0],
        ], 10000);

        // 1.5 x 333.33 = 499.995, rounded to 500.00.
        $this->assertSame([300000, 50000], array_column($totals['lines'], 'line_total_sen'));
        $this->assertSame(350000, $totals['subtotal_sen']);
        $this->assertSame(24000, $totals['tax_sen']);
        $this->assertSame(364000, $totals['total_sen']);
        // A discount never exceeds the subtotal.
        $this->assertSame(0, InvoiceTotals::compute([['quantity' => 1, 'unit_price_sen' => 100, 'tax_rate' => 0]], 999)['total_sen']);
    }

    public function test_create_numbers_and_totals_an_invoice_as_draft(): void
    {
        $admin = $this->userWithRole('Admin');
        $project = Project::factory()->create();

        $res = $this->actingAs($admin)->postJson('/api/v1/invoices', $this->invoicePayload(['project_id' => $project->id]))
            ->assertCreated()
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonPath('data.total_sen', 364000)
            ->assertJsonPath('data.balance_sen', 364000)
            ->assertJsonPath('data.project.id', $project->id)
            ->assertJsonCount(2, 'data.items');
        $this->assertMatchesRegularExpression('/^INV-\d{5}$/', $res->json('data.number'));

        $this->actingAs($admin)->postJson('/api/v1/invoices', $this->invoicePayload(['items' => [], 'due_date' => '2026-11-01']))
            ->assertUnprocessable()->assertJsonValidationErrors(['items', 'due_date']);
        $this->actingAs($admin)->postJson('/api/v1/invoices', $this->invoicePayload(['items' => [['description' => 'X', 'quantity' => 1.234, 'unit_price_sen' => 1.5]]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['items.0.quantity', 'items.0.unit_price_sen']);
    }

    public function test_send_payments_and_statuses(): void
    {
        Mail::fake();
        $ceo = $this->userWithRole('CEO');
        $id = $this->actingAs($ceo)->postJson('/api/v1/invoices', $this->invoicePayload())->json('data.id');

        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 100, 'paid_on' => '2026-12-05', 'method' => 'FPX'])
            ->assertStatus(409);

        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/send")->assertOk()->assertJsonPath('data.status', 'Sent');
        Mail::assertQueued(InvoiceMail::class, fn (InvoiceMail $m) => $m->hasTo('billing@example.com'));
        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/send")->assertStatus(409);

        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 999999, 'paid_on' => '2026-12-05', 'method' => 'FPX'])
            ->assertUnprocessable()->assertJsonValidationErrors(['amount_sen']);
        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 100, 'paid_on' => '2026-12-11', 'method' => 'FPX'])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_on']);

        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 164000, 'paid_on' => '2026-12-05', 'method' => 'FPX', 'reference' => 'FPX123'])
            ->assertCreated()->assertJsonPath('data.status', 'Partially paid')->assertJsonPath('data.balance_sen', 200000);

        $tx = Transaction::query()->sole();
        $this->assertSame('Income', $tx->type->value);
        $this->assertSame(164000, $tx->amount_sen);
        $this->assertSame($id, $tx->invoice_id);

        // The ledger row of a payment is changed from its invoice only.
        $this->actingAs($ceo)->deleteJson("/api/v1/transactions/{$tx->id}")->assertStatus(409);
        $this->actingAs($ceo)->patchJson("/api/v1/transactions/{$tx->id}", ['amount_sen' => 1, 'reconciled' => true])
            ->assertOk()->assertJsonPath('data.amount_sen', 164000)->assertJsonPath('data.reconciled', true)->assertJsonPath('data.from_invoice_payment', true);

        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 200000, 'paid_on' => '2026-12-09', 'method' => 'Bank transfer'])
            ->assertCreated()->assertJsonPath('data.status', 'Paid')->assertJsonPath('data.balance_sen', 0);
        $this->actingAs($ceo)->patchJson("/api/v1/invoices/{$id}", ['notes' => 'x'])->assertStatus(409);
        $this->actingAs($ceo)->postJson("/api/v1/invoices/{$id}/cancel")->assertStatus(409);

        // Removing a payment removes its transaction and reopens the balance.
        $paymentId = Invoice::query()->find($id)->payments()->reorder('id', 'desc')->value('id');
        $this->actingAs($ceo)->deleteJson("/api/v1/invoices/{$id}/payments/{$paymentId}")
            ->assertOk()->assertJsonPath('data.status', 'Partially paid')->assertJsonPath('data.balance_sen', 200000);
        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_edit_cannot_drop_below_paid_and_drafts_alone_are_deleted(): void
    {
        $admin = $this->userWithRole('Admin');
        $id = $this->actingAs($admin)->postJson('/api/v1/invoices', $this->invoicePayload())->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/invoices/{$id}/send");
        $this->actingAs($admin)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 300000, 'paid_on' => '2026-12-05', 'method' => 'Cash']);

        $this->actingAs($admin)->patchJson("/api/v1/invoices/{$id}", ['items' => [['description' => 'Smaller', 'quantity' => 1, 'unit_price_sen' => 1000]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['items']);
        $this->actingAs($admin)->deleteJson("/api/v1/invoices/{$id}")->assertStatus(409);

        $draft = $this->actingAs($admin)->postJson('/api/v1/invoices', $this->invoicePayload())->json('data.id');
        $this->actingAs($admin)->patchJson("/api/v1/invoices/{$draft}", ['discount_sen' => 0])->assertOk()->assertJsonPath('data.total_sen', 374000);
        $this->actingAs($admin)->deleteJson("/api/v1/invoices/{$draft}")->assertNoContent();
    }

    public function test_overdue_is_derived_and_filterable(): void
    {
        $admin = $this->userWithRole('Admin');
        $late = Invoice::factory()->overdue()->create();
        Invoice::factory()->overdue()->create(['status' => 'Paid', 'paid_sen' => 100, 'total_sen' => 100]);
        Invoice::factory()->create();

        $rows = $this->actingAs($admin)->getJson('/api/v1/invoices?status=Overdue')->assertOk()->json('data');
        $this->assertSame([$late->id], array_column($rows, 'id'));
        $this->assertSame('Overdue', $rows[0]['display_status']);
        $this->assertSame('Sent', $rows[0]['status']);
    }

    public function test_transactions_validate_category_filter_and_export(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->postJson('/api/v1/transactions', [
            'date' => '2026-12-02', 'type' => 'Expense', 'category' => 'Grant', 'description' => 'X', 'amount_sen' => 100, 'status' => 'Completed',
        ])->assertUnprocessable()->assertJsonValidationErrors(['category']);

        $this->actingAs($admin)->postJson('/api/v1/transactions', [
            'date' => '2026-12-02', 'type' => 'Expense', 'category' => 'Software', 'description' => '=HYPERLINK("x")', 'amount_sen' => 12345,
            'status' => 'Completed', 'payment_method' => 'Card',
        ])->assertCreated()->assertJsonPath('data.currency', 'MYR');
        Transaction::factory()->income()->create(['date' => '2026-12-03']);

        $this->assertCount(1, $this->actingAs($admin)->getJson('/api/v1/transactions?type=Expense')->json('data'));
        $csv = $this->actingAs($admin)->get('/api/v1/transactions/export?type=Expense')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('123.45', $csv);
    }

    public function test_overview_keeps_invoiced_and_cash_apart(): void
    {
        $admin = $this->userWithRole('Admin');
        $id = $this->actingAs($admin)->postJson('/api/v1/invoices', $this->invoicePayload())->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/invoices/{$id}/send");
        $this->actingAs($admin)->postJson("/api/v1/invoices/{$id}/payments", ['amount_sen' => 100000, 'paid_on' => '2026-12-05', 'method' => 'FPX']);
        Invoice::factory()->overdue()->create(['total_sen' => 50000, 'issue_date' => '2026-10-01']);
        Invoice::factory()->draft()->create(['total_sen' => 777700]);
        Transaction::factory()->create(['date' => '2026-12-04', 'amount_sen' => 30000, 'category' => 'Hosting']);
        Transaction::factory()->create(['date' => '2026-12-04', 'amount_sen' => 99900, 'status' => 'Pending']);

        $data = $this->actingAs($admin)->getJson('/api/v1/finance/overview?from=2026-12-01&to=2026-12-31')->assertOk()->json('data');

        $this->assertSame(364000, $data['invoiced_sen']);      // drafts and the October invoice are out of range
        $this->assertSame(100000, $data['collected_sen']);
        $this->assertSame(264000 + 50000, $data['outstanding_sen']);
        $this->assertSame(50000, $data['overdue_sen']);
        $this->assertSame(1, $data['overdue_count']);
        $this->assertSame(100000, $data['income_sen']);
        $this->assertSame(30000, $data['expense_sen']);        // pending expenses are not cash yet
        $this->assertSame(70000, $data['net_cash_flow_sen']);
        $this->assertSame([['category' => 'Hosting', 'total_sen' => 30000]], $data['expense_by_category']);
        $this->assertCount(6, $data['monthly']);
    }

    public function test_overdue_invoices_notify_managers_once(): void
    {
        $admin = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        $invoice = Invoice::factory()->overdue()->create();

        $this->artisan('notifications:deadlines');
        $this->artisan('notifications:deadlines');

        $this->assertSame(1, $admin->notifications()->where('type', 'invoice_overdue')->count());
        $this->assertSame(0, $staff->notifications()->count());
        $this->actingAs($admin)->getJson('/api/v1/notifications?category=billing')->assertOk()
            ->assertJsonPath('data.0.title', 'Invoice overdue')
            ->assertJsonPath('data.0.related.id', $invoice->id);
    }

    public function test_calendar_shows_invoice_due_dates_to_managers_only(): void
    {
        $admin = $this->userWithRole('Admin');
        $staff = $this->userWithRole('Staff');
        Invoice::factory()->create(['due_date' => '2026-12-20']);

        $types = fn (User $u) => collect($this->actingAs($u)->getJson('/api/v1/calendar?from=2026-12-01&to=2026-12-31')->json('data'))->pluck('type')->all();
        $this->assertContains('invoice_due', $types($admin));
        $this->assertNotContains('invoice_due', $types($staff));
    }
}
