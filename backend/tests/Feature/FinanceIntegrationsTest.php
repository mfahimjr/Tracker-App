<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\PaymentLink;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Support\Billplz;
use App\Support\Costing;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// Phase 3, second slice: subscriptions, exchange rates, costing, DOSM reference and Billplz.
class FinanceIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 02:00:00', 'UTC'));
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    public function test_finance_extras_are_for_managers_only(): void
    {
        $staff = $this->userWithRole('Staff');
        foreach (['/api/v1/subscriptions', '/api/v1/subscriptions/summary', '/api/v1/exchange-rates', '/api/v1/reference/inflation', '/api/v1/costing-scenarios'] as $url) {
            $this->actingAs($staff)->getJson($url)->assertForbidden();
        }
        $this->actingAs($staff)->postJson('/api/v1/exchange-rates/sync')->assertForbidden();
    }

    public function test_demo_rates_are_labelled_and_live_rates_come_from_bnm(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->postJson('/api/v1/exchange-rates/sync')->assertOk()->assertJsonPath('data.source', 'Demo');
        $this->actingAs($admin)->getJson('/api/v1/exchange-rates')->assertOk()
            ->assertJsonPath('data.mode', 'demo')->assertJsonPath('data.rates.0.currency', 'USD')->assertJsonPath('data.rates.0.source', 'Demo');

        config(['services.bnm.mode' => 'live']);
        Http::fake(['api.bnm.gov.my/*' => Http::response(['data' => [
            ['currency_code' => 'USD', 'unit' => 1, 'rate' => ['date' => '2026-12-10', 'middle_rate' => 4.4123]],
            ['currency_code' => 'JPY', 'unit' => 100, 'rate' => ['date' => '2026-12-10', 'middle_rate' => 2.95]],
        ]])]);
        $this->artisan('rates:sync')->assertSuccessful();

        Http::assertSent(fn ($r) => $r->hasHeader('Accept', 'application/vnd.BNM.API.v1+json'));
        $usd = $this->actingAs($admin)->getJson('/api/v1/exchange-rates')->json('data.rates.0');
        $this->assertSame(['USD', 4.4123, 'BNM'], [$usd['currency'], $usd['rate'], $usd['source']]);
        $this->assertSame(0, ExchangeRate::query()->where('currency', 'JPY')->count());
    }

    public function test_failed_bnm_sync_falls_back_to_labelled_demo_rates(): void
    {
        config(['services.bnm.mode' => 'live']);
        Http::fake(['api.bnm.gov.my/*' => Http::response('down', 503)]);

        $this->artisan('rates:sync')->expectsOutputToContain('Demo rates were stored instead')->assertSuccessful();
        $this->assertSame(['Demo'], ExchangeRate::query()->distinct()->pluck('source')->all());
    }

    public function test_subscription_converts_renews_into_the_ledger_and_summarises(): void
    {
        $admin = $this->userWithRole('Admin');
        $res = $this->actingAs($admin)->postJson('/api/v1/subscriptions', [
            'name' => 'AI usage', 'vendor' => 'Lantern', 'currency' => 'USD', 'amount_minor' => 10000,
            'cycle' => 'Monthly', 'next_billing_date' => '2026-12-12', 'department' => 'Engineering', 'payment_method' => 'Card',
        ])->assertCreated()->assertJsonPath('data.rate_source', 'Demo');
        // USD 100.00 at the demo rate 4.45 is RM 445.00.
        $this->assertSame(44500, $res->json('data.myr_amount_sen'));
        $id = $res->json('data.id');

        $this->actingAs($admin)->postJson('/api/v1/subscriptions', ['name' => 'Yearly tool', 'currency' => 'MYR', 'amount_minor' => 120000, 'cycle' => 'Yearly', 'next_billing_date' => '2027-06-01'])
            ->assertCreated()->assertJsonPath('data.monthly_myr_sen', 10000);

        $this->actingAs($admin)->postJson("/api/v1/subscriptions/{$id}/renew")->assertOk()
            ->assertJsonPath('data.next_billing_date', '2027-01-12')
            ->assertJsonPath('data.renewals.0.myr_amount_sen', 44500);
        $tx = Transaction::query()->sole();
        $this->assertSame(['Expense', 'Software', 44500], [$tx->type->value, $tx->category, $tx->amount_sen]);
        // The next renewal is a month away, outside the 7-day early window.
        $this->actingAs($admin)->postJson("/api/v1/subscriptions/{$id}/renew")->assertStatus(409);
        $this->actingAs($admin)->deleteJson("/api/v1/subscriptions/{$id}")->assertStatus(409);

        $summary = $this->actingAs($admin)->getJson('/api/v1/subscriptions/summary')->assertOk()->json('data');
        $this->assertSame(44500 + 10000, $summary['monthly_myr_sen']);
        $this->assertSame('Engineering', $summary['by_department'][0]['label']);

        $this->actingAs($admin)->postJson("/api/v1/subscriptions/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'Cancelled');
        $this->actingAs($admin)->postJson("/api/v1/subscriptions/{$id}/renew")->assertStatus(409);
    }

    public function test_renewal_reminders_notify_managers_and_owner_once(): void
    {
        $admin = $this->userWithRole('Admin');
        $owner = $this->userWithRole('Staff');
        Subscription::query()->create([
            'name' => 'Hosting', 'currency' => 'MYR', 'amount_minor' => 5000, 'exchange_rate' => 1, 'myr_amount_sen' => 5000,
            'cycle' => 'Monthly', 'next_billing_date' => '2026-12-14', 'status' => 'Active', 'owner_id' => $owner->id, 'reminder_days' => 7,
        ]);
        Subscription::query()->create([
            'name' => 'Far away', 'currency' => 'MYR', 'amount_minor' => 5000, 'exchange_rate' => 1, 'myr_amount_sen' => 5000,
            'cycle' => 'Monthly', 'next_billing_date' => '2027-01-30', 'status' => 'Active', 'reminder_days' => 7,
        ]);

        $this->artisan('notifications:deadlines');
        $this->artisan('notifications:deadlines');

        $this->assertSame(1, $admin->notifications()->where('type', 'subscription_renewal')->count());
        $item = $this->actingAs($owner)->getJson('/api/v1/notifications?category=billing')->assertOk()->json('data.0');
        $this->assertSame('Subscription renews soon', $item['title']);
        // The owner sees what renews, without a link into finance.
        $this->assertNull($item['related']);
    }

    public function test_costing_computes_margin_and_break_even(): void
    {
        $result = Costing::compute([
            ['section' => 'labour', 'quantity' => 10, 'unit_cost_sen' => 100000],
            ['section' => 'travel', 'quantity' => 1.5, 'unit_cost_sen' => 10000],
        ], 10, 30, 2000000);

        $this->assertSame(1015000, $result['direct_cost_sen']);
        $this->assertSame(101500, $result['contingency_sen']);
        $this->assertSame(1116500, $result['break_even_sen']);
        $this->assertSame(1595000, $result['recommended_price_sen']);  // 1,116,500 / 0.7, rounded up
        $this->assertSame(883500, $result['gross_profit_sen']);
        $this->assertSame(44.2, $result['margin_pct']);

        $admin = $this->userWithRole('Admin');
        $payload = ['name' => 'Pilot', 'lines' => [['section' => 'labour', 'description' => 'Dev', 'quantity' => 10, 'unit_cost_sen' => 100000]], 'contingency_pct' => 0, 'target_margin_pct' => 50];
        $this->actingAs($admin)->postJson('/api/v1/costing-scenarios/preview', $payload)->assertOk()->assertJsonPath('data.recommended_price_sen', 2000000);
        $id = $this->actingAs($admin)->postJson('/api/v1/costing-scenarios', $payload)->assertCreated()->json('data.id');
        $this->actingAs($admin)->putJson("/api/v1/costing-scenarios/{$id}", ['contingency_pct' => 10] + $payload)->assertOk()->assertJsonPath('data.result.total_cost_sen', 1100000);
        $this->actingAs($admin)->postJson('/api/v1/costing-scenarios', ['lines' => [['section' => 'payroll', 'quantity' => 1, 'unit_cost_sen' => 1]], 'contingency_pct' => 0, 'target_margin_pct' => 99])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'lines.0.section', 'target_margin_pct']);
    }

    public function test_dosm_reference_is_labelled_and_live_reads_opendosm(): void
    {
        $admin = $this->userWithRole('Admin');
        $this->actingAs($admin)->getJson('/api/v1/reference/inflation')->assertOk()->assertJsonPath('data.source', 'Demo');

        config(['services.dosm.mode' => 'live']);
        Http::fake(['api.data.gov.my/*' => Http::response([['date' => '2026-10-01', 'division' => 'overall', 'index' => 135.1, 'inflation_yoy' => 1.9]])]);
        $this->actingAs($admin)->getJson('/api/v1/reference/inflation')->assertOk()
            ->assertJsonPath('data.source', 'OpenDOSM')->assertJsonPath('data.inflation_pct', 1.9);
    }

    private function sentInvoice(User $admin): Invoice
    {
        $id = $this->actingAs($admin)->postJson('/api/v1/invoices', [
            'client_name' => 'Client', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31',
            'items' => [['description' => 'Work', 'quantity' => 1, 'unit_price_sen' => 50000, 'tax_rate' => 0]],
        ])->json('data.id');
        $this->actingAs($admin)->postJson("/api/v1/invoices/{$id}/send");

        return Invoice::query()->findOrFail($id);
    }

    public function test_simulated_payment_link_is_paid_once_through_a_signed_callback(): void
    {
        $admin = $this->userWithRole('Admin');
        $invoice = $this->sentInvoice($admin);

        $link = $this->actingAs($admin)->postJson("/api/v1/invoices/{$invoice->id}/payment-link")->assertCreated()->json('data.payment_links.0');
        $this->assertSame(['simulator', 'pending', 50000], [$link['mode'], $link['status'], $link['amount_sen']]);
        $this->assertStringContainsString('/pay/simulator/'.$link['bill_id'], $link['url']);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/payment-simulator/'.$link['bill_id'])->assertOk()->assertJsonPath('data.amount_sen', 50000);
        $this->postJson('/api/payment-simulator/'.$link['bill_id'].'/pay')->assertOk()->assertJsonPath('data.outcome', 'recorded');
        $this->postJson('/api/payment-simulator/'.$link['bill_id'].'/pay')->assertOk()->assertJsonPath('data.outcome', 'already_paid');

        $invoice->refresh();
        $this->assertSame('Paid', $invoice->status->value);
        $this->assertSame('Billplz', $invoice->payments()->sole()->method->value);
        $this->assertSame(1, Transaction::query()->count());
    }

    public function test_callbacks_need_a_valid_signature_and_replays_are_ignored(): void
    {
        $admin = $this->userWithRole('Admin');
        $invoice = $this->sentInvoice($admin);
        $this->actingAs($admin)->postJson("/api/v1/invoices/{$invoice->id}/payment-link");
        $link = PaymentLink::query()->sole();
        $this->app['auth']->forgetGuards();

        $payload = ['id' => $link->bill_id, 'paid' => 'true', 'state' => 'paid', 'amount' => '50000', 'paid_amount' => '50000', 'paid_at' => '2026-12-10T10:00:00+08:00'];
        $this->postJson('/api/webhooks/billplz', $payload + ['x_signature' => 'forged'])->assertForbidden();
        $this->assertSame('Sent', $invoice->refresh()->status->value);

        // A forged attempt claims nothing, so the genuine callback with the same event still records.
        $this->assertSame(0, WebhookEvent::query()->count());
        $signed = $payload + ['x_signature' => Billplz::sign($payload, app(Billplz::class)->signatureKey())];
        $this->postJson('/api/webhooks/billplz', $signed)->assertOk()->assertJsonPath('outcome', 'recorded');
        $this->postJson('/api/webhooks/billplz', $signed)->assertOk()->assertJsonPath('outcome', 'duplicate');

        // A second, different paid event for the same bill finds the link already paid.
        $later = ['paid_at' => '2026-12-10T10:05:00+08:00'] + $payload;
        $later['x_signature'] = Billplz::sign($later, app(Billplz::class)->signatureKey());
        $this->postJson('/api/webhooks/billplz', $later)->assertOk()->assertJsonPath('outcome', 'already_paid');

        $this->assertSame('Paid', $invoice->refresh()->status->value);
        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(2, WebhookEvent::query()->count());
    }

    public function test_sandbox_mode_without_keys_never_goes_live(): void
    {
        $admin = $this->userWithRole('Admin');
        $invoice = $this->sentInvoice($admin);
        config(['services.billplz.mode' => 'sandbox']);

        $this->actingAs($admin)->postJson("/api/v1/invoices/{$invoice->id}/payment-link")->assertUnprocessable()->assertJsonValidationErrors(['billplz']);
        $this->getJson('/api/payment-simulator/anything')->assertNotFound();
    }

    public function test_sandbox_creates_a_bill_with_basic_auth(): void
    {
        $admin = $this->userWithRole('Admin');
        $invoice = $this->sentInvoice($admin);
        config(['services.billplz.mode' => 'sandbox', 'services.billplz.api_key' => 'key', 'services.billplz.collection_id' => 'col', 'services.billplz.x_signature_key' => 'sig']);
        Http::fake(['www.billplz-sandbox.com/*' => Http::response(['id' => 'abc123', 'url' => 'https://www.billplz-sandbox.com/bills/abc123'])]);

        $this->actingAs($admin)->postJson("/api/v1/invoices/{$invoice->id}/payment-link")->assertCreated()
            ->assertJsonPath('data.payment_links.0.bill_id', 'abc123')->assertJsonPath('data.payment_links.0.mode', 'sandbox');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/bills') && $r['amount'] === 50000 && $r['reference_1'] === $invoice->number && $r->hasHeader('Authorization'));
    }
}
