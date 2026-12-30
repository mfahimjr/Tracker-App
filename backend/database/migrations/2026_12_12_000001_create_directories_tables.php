<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// tracker-2-phase4-directories: folders, documents, versions, grants and tags.
// Required timestamps use useCurrent() (see the tech rules on explicit_defaults_for_timestamp).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('folders')->cascadeOnDelete();
            $table->string('name', 120);
            // Lowercase copy of the name, for uniqueness ignoring case.
            $table->string('name_key', 120);
            // Finance tree: Managers only, inherited by sub-folders (requirement 5.4).
            $table->boolean('managers_only')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['parent_id', 'name_key']);
            $table->index('deleted_at');
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained('folders')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('name_key', 120);
            $table->string('description', 500)->nullable();
            // Points at document_versions.id. No foreign key: the two tables reference each other.
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            // Filled by tracker-2-phase4-ai. Not searched here.
            $table->longText('text_content')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['folder_id', 'name_key']);
            $table->index('deleted_at');
        });

        // FULLTEXT is MySQL and MariaDB only. Search uses LIKE, so the index is for the later AI spec.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('documents', fn (Blueprint $table) => $table->fullText(['name', 'description']));
        }

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('disk_path');
            $table->unsignedBigInteger('size');
            $table->string('mime', 100);
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['document_id', 'number']);
        });

        Schema::create('folder_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->constrained()->cascadeOnDelete();
            // Exactly one of role and user_id is set (checked by the FormRequest).
            $table->string('role', 20)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('level', 10);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->unique(['folder_id', 'role']);
            $table->unique(['folder_id', 'user_id']);
        });

        Schema::create('document_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('tag', 30);
            $table->unique(['document_id', 'tag']);
            $table->index('tag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_tags');
        Schema::dropIfExists('folder_grants');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('folders');
    }
};
