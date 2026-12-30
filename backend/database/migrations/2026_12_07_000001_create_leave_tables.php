<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Master prompt section 9. No payroll linkage.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('period', 4)->default('Full');
            $table->date('start_date');
            $table->date('end_date');
            // Working days, half a day for AM or PM. Stored so balances need no recalculation.
            $table->decimal('days', 5, 1);
            $table->text('reason')->nullable();
            $table->string('attachment_name', 255)->nullable();
            $table->foreignId('relief_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('Pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'start_date']);
            $table->index(['start_date', 'end_date']);
        });

        Schema::create('leave_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('leave_entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('type', 16);
            $table->decimal('days', 5, 1);
            $table->timestamps();

            $table->unique(['user_id', 'year', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_entitlements');
        Schema::dropIfExists('leave_approvals');
        Schema::dropIfExists('leave_requests');
    }
};
