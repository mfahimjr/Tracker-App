<?php

namespace Database\Seeders;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Contact;
use App\Models\CostingScenario;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\SubscriptionRenewal;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Costing;
use App\Support\ExchangeRates;
use App\Support\InvoiceTotals;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Deterministic synthetic finance data (master prompt section 21), at the smaller scale
 * chosen on 8 December 2026: 30 invoices and about 100 transactions over six months.
 * Clients are the seeded fictional organisations; every vendor here is fictional.
 */
class FinanceSeeder extends Seeder
{
    public const SEED = 20260404;

    public const INVOICES = 30;

    private const SERVICES = [
        ['Fact Finding workshop', 1, 6, 450000],
        ['Solution design', 2, 10, 180000],
        ['Development sprint', 1, 4, 1200000],
        ['UAT support (days)', 3, 10, 150000],
        ['Training session', 1, 3, 350000],
        ['Cloud hosting setup', 1, 1, 280000],
        ['Lunch&Learn session', 1, 2, 220000],
    ];

    private const EXPENSES = [
        ['Software', ['Kopi Cloud Hosting', 'Design tool licence', 'Project tracker seats'], 20000, 150000],
        ['Hosting', ['Xenon Cloud Brokers'], 60000, 250000],
        ['Equipment', ['Ubin Hardware Supply'], 80000, 600000],
        ['Travel', ['Grab rides', 'Flight to Penang', 'Mileage claim'], 5000, 120000],
        ['Training', ['Nimbus Training Academy'], 50000, 300000],
        ['Office', ['Cempaka Print House', 'Office pantry'], 3000, 60000],
        ['Marketing', ['Wau Media Production'], 50000, 400000],
        ['Professional fees', ['Angsana Audit Associates', 'Selasih Legal Advisory'], 100000, 500000],
        ['Contractors', ['Durian Devworks', 'Monsoon UX Studio'], 200000, 1200000],
    ];

    public const SUBSCRIPTIONS = 12;

    /** [name, vendor, currency, amount per cycle, cycle, department, payment method] — fictional plans. */
    private const PLANS = [
        ['Cloud hosting (demo)', 'Kopi Cloud Hosting', 'MYR', 120000, 'Monthly', 'Engineering', 'Card'],
        ['AI model usage (demo)', 'Lantern Data Labs', 'USD', 15000, 'Monthly', 'Engineering', 'Card'],
        ['Design tool seats (demo)', 'Monsoon UX Studio', 'USD', 18000, 'Yearly', 'Design', 'Card'],
        ['Project tracker seats (demo)', 'Orbit Workware', 'USD', 4800, 'Monthly', 'Operations', 'Card'],
        ['Video meetings (demo)', 'Padi Meet', 'SGD', 2990, 'Monthly', 'Operations', 'Card'],
        ['Office suite (demo)', 'Quill Office', 'MYR', 54000, 'Yearly', 'Operations', 'Bank transfer'],
        ['Code hosting (demo)', 'Durian Devworks', 'USD', 8400, 'Monthly', 'Engineering', 'Card'],
        ['Password manager (demo)', 'Orbit Security Advisory', 'EUR', 3600, 'Monthly', 'IT', 'Card'],
        ['Accounting software (demo)', 'Angsana Ledger', 'MYR', 8900, 'Monthly', 'Finance', 'FPX'],
        ['Stock images (demo)', 'Wau Media Production', 'GBP', 29900, 'Yearly', 'Marketing', 'Card'],
        ['Domain and DNS (demo)', 'Xenon Cloud Brokers', 'AUD', 6000, 'Quarterly', 'IT', 'Card'],
        ['Training platform (demo)', 'Nimbus Training Academy', 'MYR', 150000, 'Quarterly', 'People', 'Bank transfer'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }
        $projects = Project::query()->orderBy('id')->get(['id', 'client_name']);
        $creator = User::query()->where('email', 'like', '%@example.com')->role(['CEO', 'Admin'])->orderBy('id')->first();
        if ($projects->isEmpty() || $creator === null) {
            return;
        }

        $rng = new Randomizer(new Mt19937(self::SEED));
        $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $contacts = Contact::query()->whereIn('organisation', $projects->pluck('client_name'))->orderBy('id')->get()->keyBy('organisation');

        // Each part has its own guard, so a database seeded before a part existed still gains it once.
        DB::transaction(function () use ($rng, $today, $projects, $contacts, $creator) {
            if (! Invoice::query()->exists() && ! Transaction::query()->exists()) {
                for ($i = 0; $i < self::INVOICES; $i++) {
                    $this->seedInvoice($rng, $today, $i, $projects[$rng->getInt(0, $projects->count() - 1)], $contacts, $creator);
                }
                $this->seedExpenses($rng, $today, $creator);
            }
            if (! ExchangeRate::query()->exists()) {
                $this->seedRates($today);
            }
            if (! Subscription::query()->exists()) {
                $this->seedSubscriptions($rng, $today, $creator);
            }
            if (! CostingScenario::query()->exists()) {
                $this->seedScenarios($projects, $creator);
            }
        });
    }

    /** Eight weekly demo rates ending today, labelled Demo; never presented as BNM data. */
    private function seedRates(CarbonImmutable $today): void
    {
        for ($week = 7; $week >= 0; $week--) {
            $date = $today->subWeeks($week)->toDateString();
            foreach (ExchangeRates::DEMO_RATES as $currency => $rate) {
                ExchangeRate::query()->create([
                    'currency' => $currency,
                    // A small deterministic drift, so the history is not flat.
                    'rate' => round($rate * (1 + ($week - 4) * 0.002), 6),
                    'effective_date' => $date,
                    'source' => 'Demo',
                    'fetched_at' => $today->subWeeks($week)->setTime(12, 30)->utc(),
                ]);
            }
        }
    }

    private function seedSubscriptions(Randomizer $rng, CarbonImmutable $today, User $creator): void
    {
        $owners = User::query()->where('email', 'like', '%@example.com')->where('is_active', true)->orderBy('id')->limit(8)->pluck('id')->all();
        foreach (array_slice(self::PLANS, 0, self::SUBSCRIPTIONS) as $k => [$name, $vendor, $currency, $amount, $cycle, $department, $method]) {
            $rate = $currency === 'MYR' ? 1.0 : ExchangeRates::DEMO_RATES[$currency];
            $status = $k === 10 ? SubscriptionStatus::Paused : ($k === 11 ? SubscriptionStatus::Cancelled : SubscriptionStatus::Active);
            $subscription = Subscription::query()->create([
                'name' => $name,
                'vendor' => $vendor.' (demo)',
                'currency' => $currency,
                'amount_minor' => $amount,
                'exchange_rate' => $rate,
                'rate_date' => $today->toDateString(),
                'rate_source' => $currency === 'MYR' ? 'MYR' : 'Demo',
                'myr_amount_sen' => ExchangeRates::toSen($amount, $rate),
                'cycle' => $cycle,
                // Spread over the next 40 days, so some renewals fall inside the reminder window.
                'next_billing_date' => $today->addDays($rng->getInt(1, 40))->toDateString(),
                'status' => $status,
                'owner_id' => $owners[$k % max(1, count($owners))] ?? null,
                'department' => $department,
                'payment_method' => $method,
                'reminder_days' => 7,
                'cancelled_on' => $status === SubscriptionStatus::Cancelled ? $today->subDays(20)->toDateString() : null,
                'created_by' => $creator->id,
            ]);

            // One past renewal for each monthly plan, posted to the ledger like a real renewal.
            if ($cycle === 'Monthly' && $status === SubscriptionStatus::Active) {
                $billed = $subscription->next_billing_date->subMonthNoOverflow();
                $myr = ExchangeRates::toSen($amount, $rate);
                $transaction = Transaction::query()->create([
                    'date' => min($billed->toDateString(), $today->toDateString()),
                    'type' => TransactionType::Expense,
                    'category' => 'Software',
                    'description' => "{$name} renewal",
                    'counterparty' => $vendor.' (demo)',
                    'amount_sen' => $myr,
                    'currency' => 'MYR',
                    'payment_method' => $method,
                    'status' => TransactionStatus::Completed,
                    'created_by' => $creator->id,
                ]);
                SubscriptionRenewal::query()->create([
                    'subscription_id' => $subscription->id,
                    'billed_on' => $billed->toDateString(),
                    'currency' => $currency,
                    'amount_minor' => $amount,
                    'exchange_rate' => $rate,
                    'myr_amount_sen' => $myr,
                    'transaction_id' => $transaction->id,
                    'recorded_by' => $creator->id,
                ]);
            }
        }
    }

    private function seedScenarios($projects, User $creator): void
    {
        $scenarios = [
            ['Chatbot pilot estimate', 0, [['labour', 'Solution design', 10, 120000], ['labour', 'Development', 40, 100000], ['software', 'AI model usage (3 months)', 3, 66750], ['travel', 'Client site visits', 4, 15000]], 10, 30, 7200000],
            ['Document intake rollout', 1, [['labour', 'Development', 60, 100000], ['services', 'UX partner', 1, 1200000], ['training', 'User training days', 3, 350000], ['misc', 'Printing and logistics', 1, 80000]], 15, 35, null],
            ['Lunch&Learn series', 2, [['labour', 'Facilitator days', 4, 150000], ['equipment', 'Venue AV rental', 4, 60000], ['misc', 'Refreshments', 4, 50000]], 5, 25, 1500000],
        ];
        foreach ($scenarios as [$name, $projectIndex, $lines, $contingency, $margin, $quoted]) {
            $lines = array_map(fn ($l) => ['section' => $l[0], 'description' => $l[1], 'quantity' => $l[2], 'unit_cost_sen' => $l[3]], $lines);
            $result = Costing::compute($lines, $contingency, $margin, $quoted);
            CostingScenario::query()->create([
                'name' => $name,
                'project_id' => $projects[$projectIndex]->id ?? null,
                'lines' => $lines,
                'contingency_pct' => $contingency,
                'target_margin_pct' => $margin,
                'quoted_price_sen' => $quoted,
                'total_cost_sen' => $result['total_cost_sen'],
                'recommended_price_sen' => $result['recommended_price_sen'],
                'created_by' => $creator->id,
            ]);
        }
    }

    private function seedInvoice(Randomizer $rng, CarbonImmutable $today, int $i, Project $project, $contacts, User $creator): void
    {
        $issue = $today->subDays($rng->getInt(0, 175));
        $due = $issue->addDays((int) config('finance.default_terms_days'));
        // Older invoices are mostly settled; the newest are drafts.
        $status = match (true) {
            $i < 3 => InvoiceStatus::Draft,
            $i < 5 => InvoiceStatus::Cancelled,
            default => InvoiceStatus::Sent,
        };
        if ($status === InvoiceStatus::Draft) {
            $issue = $today->subDays($rng->getInt(0, 5));
            $due = $issue->addDays(30);
        }

        $lines = [];
        $count = $rng->getInt(1, 3);
        for ($l = 0; $l < $count; $l++) {
            [$description, $min, $max, $price] = self::SERVICES[$rng->getInt(0, count(self::SERVICES) - 1)];
            $lines[] = ['description' => $description, 'quantity' => $rng->getInt($min, $max), 'unit_price_sen' => $price, 'tax_rate' => 8];
        }
        $discount = $rng->getInt(0, 4) === 0 ? 50000 : 0;
        $totals = InvoiceTotals::compute($lines, $discount);
        $contact = $contacts->get($project->client_name);

        $invoice = Invoice::query()->create([
            'contact_id' => $contact?->id,
            'client_name' => $project->client_name,
            'client_email' => $contact?->email,
            'project_id' => $project->id,
            'issue_date' => $issue->toDateString(),
            'due_date' => $due->toDateString(),
            'status' => $status,
            'subtotal_sen' => $totals['subtotal_sen'],
            'discount_sen' => $totals['discount_sen'],
            'tax_sen' => $totals['tax_sen'],
            'total_sen' => $totals['total_sen'],
            'terms' => 'Payment within 30 days by bank transfer to Pepper Labs Sdn Bhd (demo account).',
            'created_by' => $creator->id,
            'sent_at' => $status === InvoiceStatus::Draft ? null : $issue->setTime(10, 0)->utc(),
            'cancelled_at' => $status === InvoiceStatus::Cancelled ? $issue->addDays(3)->utc() : null,
        ]);
        foreach ($lines as $position => $line) {
            $invoice->items()->create($line + $totals['lines'][$position] + ['position' => $position]);
        }
        if ($status !== InvoiceStatus::Sent) {
            return;
        }

        // Payment plan by age: settled, partly paid or unpaid (some of those become overdue).
        $roll = $rng->getInt(0, 9);
        $daysAgo = (int) $issue->diffInDays($today);
        $paidShare = match (true) {
            $daysAgo > 60 && $roll < 7, $daysAgo > 20 && $roll < 4 => 100,
            $roll < 6 => 50,
            default => 0,
        };
        if ($paidShare === 0 || $daysAgo === 0) {
            return;
        }
        $amount = intdiv($totals['total_sen'] * $paidShare, 100);
        $paidOn = $issue->addDays($rng->getInt(1, min($daysAgo, 45)));
        $method = [PaymentMethod::BankTransfer, PaymentMethod::Fpx, PaymentMethod::Cheque][$rng->getInt(0, 2)];
        $transaction = Transaction::query()->create([
            'date' => $paidOn->toDateString(),
            'type' => TransactionType::Income,
            'category' => 'Client payment',
            'description' => "Payment for {$invoice->number}",
            'counterparty' => $invoice->client_name,
            'reference' => $invoice->number,
            'project_id' => $invoice->project_id,
            'invoice_id' => $invoice->id,
            'amount_sen' => $amount,
            'currency' => 'MYR',
            'payment_method' => $method,
            'status' => TransactionStatus::Completed,
            'reconciled' => $paidOn->lessThan($today->subDays(30)),
            'created_by' => $creator->id,
        ]);
        InvoicePayment::query()->create([
            'invoice_id' => $invoice->id,
            'amount_sen' => $amount,
            'paid_on' => $paidOn->toDateString(),
            'method' => $method,
            'reference' => $invoice->number,
            'transaction_id' => $transaction->id,
            'recorded_by' => $creator->id,
        ]);
        $invoice->forceFill([
            'paid_sen' => $amount,
            'status' => $amount >= $invoice->total_sen ? InvoiceStatus::Paid : InvoiceStatus::PartiallyPaid,
        ])->save();
    }

    /** About ten expenses a month for six months, plus a few other income lines. */
    private function seedExpenses(Randomizer $rng, CarbonImmutable $today, User $creator): void
    {
        for ($month = 5; $month >= 0; $month--) {
            $start = $today->startOfMonth()->subMonths($month);
            for ($k = 0; $k < 10; $k++) {
                [$category, $vendors, $min, $max] = self::EXPENSES[$rng->getInt(0, count(self::EXPENSES) - 1)];
                $date = $start->addDays($rng->getInt(0, 27));
                if ($date->greaterThan($today)) {
                    continue;
                }
                $vendor = $vendors[$rng->getInt(0, count($vendors) - 1)];
                Transaction::query()->create([
                    'date' => $date->toDateString(),
                    'type' => TransactionType::Expense,
                    'category' => $category,
                    'description' => "{$category}: {$vendor}",
                    'counterparty' => $vendor.' (demo)',
                    'reference' => sprintf('EXP-%s-%02d', $date->format('ym'), $k + 1),
                    'amount_sen' => intdiv($rng->getInt($min, $max), 100) * 100,
                    'currency' => 'MYR',
                    'payment_method' => [PaymentMethod::BankTransfer, PaymentMethod::Card, PaymentMethod::Cash][$rng->getInt(0, 2)],
                    'status' => $date->greaterThan($today->subDays(3)) && $k % 3 === 0 ? TransactionStatus::Pending : TransactionStatus::Completed,
                    'reconciled' => $date->lessThan($today->subDays(30)),
                    'created_by' => $creator->id,
                ]);
            }
            if ($month % 2 === 0) {
                $date = $start->addDays(14);
                if ($date->lessThanOrEqualTo($today)) {
                    Transaction::query()->create([
                        'date' => $date->toDateString(),
                        'type' => TransactionType::Income,
                        'category' => $month === 0 ? 'Refund received' : 'Grant',
                        'description' => $month === 0 ? 'Vendor refund (demo)' : 'Digitalisation grant instalment (demo)',
                        'counterparty' => $month === 0 ? 'Kopi Cloud Hosting (demo)' : 'Synthetic Grant Agency (demo)',
                        'amount_sen' => $month === 0 ? 45000 : 1500000,
                        'currency' => 'MYR',
                        'payment_method' => PaymentMethod::BankTransfer,
                        'status' => TransactionStatus::Completed,
                        'reconciled' => $date->lessThan($today->subDays(30)),
                        'created_by' => $creator->id,
                    ]);
                }
            }
        }
    }
}
