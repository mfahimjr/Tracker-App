<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// tracker-2-phase4-integrations: geocoding columns, alerts, Gmail and integration run records.
// Required timestamps use useCurrent() (see the tech rules on explicit_defaults_for_timestamp).
return new class extends Migration
{
    public function up(): void
    {
        // One row per adapter call outcome, for the status service (requirement 8.2). No secrets.
        Schema::create('integration_runs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30);
            $table->string('outcome', 10); // success | failure
            $table->string('error', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['name', 'outcome', 'created_at']);
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->string('address', 300)->nullable();
            $table->string('state', 40)->nullable();
            $table->string('district', 80)->nullable();
            $table->timestamp('geocoded_at')->nullable();
            $table->string('geocode_source', 20)->nullable();
        });

        Schema::table('work_locations', function (Blueprint $table) {
            $table->string('state', 40)->nullable();
            $table->string('district', 80)->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            // Profile state, used to match weather and flood alerts (requirement 4.2).
            $table->string('state', 40)->nullable();
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('external_id', 191);
            $table->string('type', 10); // weather | flood
            $table->string('severity', 10); // info | watch | warning | danger
            $table->string('title', 300);
            $table->text('body')->nullable();
            $table->json('areas');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->boolean('demo')->default(false);
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->unique(['source', 'external_id']);
            $table->index(['expired_at', 'type']);
        });

        Schema::create('gmail_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('google_email', 191)->nullable();
            // Encrypted by the model casts; never returned to the client (requirement 6.5).
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('scopes', 500)->nullable();
            $table->string('status', 20)->default('active'); // active | needs_reconnect
            $table->boolean('simulated')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });

        // A record of each send without the body (requirement 7.3).
        Schema::create('gmail_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('recipients');
            $table->string('subject', 200);
            $table->string('status', 10)->default('queued'); // queued | sent | failed
            $table->string('google_message_id', 100)->nullable();
            $table->string('error_code', 50)->nullable();
            $table->string('related_type', 30)->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            $table->boolean('simulated')->default(false);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gmail_messages');
        Schema::dropIfExists('gmail_connections');
        Schema::dropIfExists('alerts');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('state'));
        Schema::table('work_locations', fn (Blueprint $table) => $table->dropColumn(['state', 'district']));
        Schema::table('attendance_records', fn (Blueprint $table) => $table->dropColumn(['address', 'state', 'district', 'geocoded_at', 'geocode_source']));
        Schema::dropIfExists('integration_runs');
    }
};
