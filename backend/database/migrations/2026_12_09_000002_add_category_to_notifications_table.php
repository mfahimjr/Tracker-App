<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spec 12.1 to 12.5: category and idempotency key, one notification per recipient and key.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('category', 32)->nullable()->after('type');
            $table->string('idempotency_key', 191)->nullable()->after('category');
            $table->unique(['notifiable_type', 'notifiable_id', 'idempotency_key'], 'notifications_recipient_key_unique');
            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'notifications_recipient_read_index');
        });

        // Existing leave notifications join the Leave category with the key the listeners use.
        DB::table('notifications')->where('type', 'leave')->orderBy('id')->each(function (object $row) {
            $data = json_decode($row->data, true) ?: [];
            DB::table('notifications')->where('id', $row->id)->update([
                'category' => 'leave',
                'idempotency_key' => 'leave:'.($data['history_id'] ?? '?').':'.($data['action'] ?? '?'),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropUnique('notifications_recipient_key_unique');
            $table->dropIndex('notifications_recipient_read_index');
            $table->dropColumn(['category', 'idempotency_key']);
        });
    }
};
