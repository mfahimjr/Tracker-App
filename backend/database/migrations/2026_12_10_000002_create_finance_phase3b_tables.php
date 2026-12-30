<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase 3, second slice: subscriptions and renewals, exchange rates, costing scenarios,
// payment links and webhook events. Money is whole minor units (sen for MYR).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('currency', 3);
            // MYR for one unit of the currency (BNM middle rate divided by its unit).
            $table->decimal('rate', 14, 6);
            $table->date('effective_date');
            $table->string('source', 10); // BNM or Demo
            $table->timestamp('fetched_at')->useCurrent(); // explicit default, see the invitations migration
            $table->timestamps();

            $table->unique(['currency', 'effective_date', 'source']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('vendor', 150)->nullable();
            $table->string('currency', 3)->default('MYR');
            // Amount per cycle in the original currency, in minor units.
            $table->unsignedBigInteger('amount_minor');
            $table->decimal('exchange_rate', 14, 6)->default(1);
            $table->date('rate_date')->nullable();
            $table->string('rate_source', 10)->nullable();
            $table->unsignedBigInteger('myr_amount_sen');
            $table->string('cycle', 10);
            $table->date('next_billing_date')->index();
            $table->string('status', 10)->index();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('department', 100)->nullable();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('payment_method', 30)->nullable();
            $table->unsignedSmallInteger('reminder_days')->default(7);
            $table->date('cancelled_on')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('subscription_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->date('billed_on');
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->decimal('exchange_rate', 14, 6);
            $table->unsignedBigInteger('myr_amount_sen');
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['subscription_id', 'billed_on']);
        });

        Schema::create('costing_scenarios', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            // Cost lines by section; see App\Support\Costing for the shape.
            $table->json('lines');
            $table->decimal('contingency_pct', 5, 2)->default(10);
            $table->decimal('target_margin_pct', 5, 2)->default(30);
            $table->unsignedBigInteger('quoted_price_sen')->nullable();
            $table->unsignedBigInteger('total_cost_sen');
            $table->unsignedBigInteger('recommended_price_sen');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // billplz
            $table->string('mode', 10);     // simulator, sandbox or live
            $table->string('bill_id', 64)->unique();
            $table->string('url', 500);
            $table->unsignedBigInteger('amount_sen');
            $table->string('status', 10)->index(); // pending, paid, expired
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('invoice_payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Each provider event is processed once, however often it is delivered.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id', 128);
            $table->json('payload');
            $table->boolean('signature_valid');
            $table->string('outcome', 30)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payment_links');
        Schema::dropIfExists('costing_scenarios');
        Schema::dropIfExists('subscription_renewals');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('exchange_rates');
    }
};
