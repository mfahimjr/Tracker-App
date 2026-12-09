<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase 3, first slice: invoices, their lines and payments, and transactions. Money is whole sen.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->string('client_name', 150);
            $table->string('client_email')->nullable();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->date('issue_date');
            $table->date('due_date');
            $table->string('status', 20)->index();
            $table->unsignedBigInteger('subtotal_sen')->default(0);
            $table->unsignedBigInteger('discount_sen')->default(0);
            $table->unsignedBigInteger('tax_sen')->default(0);
            $table->unsignedBigInteger('total_sen')->default(0);
            $table->unsignedBigInteger('paid_sen')->default(0);
            $table->string('terms', 500)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('due_date');
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 255);
            $table->decimal('quantity', 10, 2);
            $table->unsignedBigInteger('unit_price_sen');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('line_total_sen');
            $table->unsignedBigInteger('tax_sen');
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('type', 10)->index();
            $table->string('category', 50);
            $table->string('description', 255);
            $table->string('counterparty', 150)->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->unsignedBigInteger('amount_sen');
            $table->string('currency', 3)->default('MYR');
            $table->string('payment_method', 30)->nullable();
            $table->string('status', 20);
            $table->boolean('reconciled')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_sen');
            $table->date('paid_on');
            $table->string('method', 30);
            $table->string('reference', 100)->nullable();
            $table->string('notes', 500)->nullable();
            // The cash-received record in the ledger; the invoice total itself is never a transaction.
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
