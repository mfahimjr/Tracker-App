<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// tracker-2-phase4-ai: settings, usage, document chunks, Assistant conversations and proposals, meetings.
// Required timestamps use useCurrent() (see the tech rules on explicit_defaults_for_timestamp).
return new class extends Migration
{
    public function up(): void
    {
        // Key-value company settings (ai.enabled, ai.include_finance). Phase 5 may widen this table.
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->useCurrent();
        });

        // One row per AI request. Never holds prompt or document text (requirement 1.7, 9.3).
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 30);
            $table->string('mode', 10);
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('outcome', 20);
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('ai_notice_accepted_at')->nullable();
        });

        Schema::table('document_versions', function (Blueprint $table) {
            // pending | indexed | failed | skipped (requirement 2.3).
            $table->string('index_status', 10)->default('pending');
            $table->string('index_note', 200)->nullable();
        });

        // Chunks go with their Version, so pruning or purging a Version removes them (requirement 2.4).
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('document_versions')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('text');
            $table->binary('embedding')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['version_id', 'position']);
        });

        Schema::create('assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            $table->string('role', 10);
            $table->text('content');
            $table->json('citations')->nullable();
            $table->boolean('demo')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('assistant_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('assistant_conversations')->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('assistant_messages')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable();
            $table->string('type', 30);
            $table->json('params');
            // open | confirmed | dismissed (expiry is read from expires_at).
            $table->string('status', 10)->default('open');
            $table->timestamp('expires_at')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('location', 300)->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('agenda')->nullable();
            $table->mediumText('transcript')->nullable();
            $table->text('summary')->nullable();
            $table->json('decisions')->nullable();
            // scheduled | completed.
            $table->string('status', 10)->default('scheduled');
            // idle | queued | running | done | failed, for the summarise job (requirement 8.5).
            $table->string('summary_status', 10)->default('idle');
            $table->string('summary_error', 200)->nullable();
            $table->boolean('summary_demo')->default(false);
            $table->timestamp('recording_consent_at')->nullable();
            $table->foreignId('audio_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index('starts_at');
        });

        Schema::create('meeting_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['user_id', 'meeting_id']);
        });

        Schema::table('assistant_proposals', function (Blueprint $table) {
            $table->foreign('meeting_id')->references('id')->on('meetings')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_proposals', fn (Blueprint $table) => $table->dropForeign(['meeting_id']));
        Schema::dropIfExists('meeting_attendees');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('assistant_proposals');
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
        Schema::dropIfExists('document_chunks');
        Schema::table('document_versions', fn (Blueprint $table) => $table->dropColumn(['index_status', 'index_note']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ai_notice_accepted_at'));
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('settings');
    }
};
