<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->string('attachment_path', 512)->nullable()->after('attachment_name');
            // Serves the staffing-threshold overlap count over approved and pending leave.
            $table->index(['status', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropIndex(['status', 'start_date', 'end_date']);
            $table->dropColumn('attachment_path');
        });
    }
};
