<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// tracker-2-phase2-extras: action item details, saved project views and contact photos.
// Required timestamps use useCurrent() (see the tech rules on explicit_defaults_for_timestamp).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->text('description')->nullable()->after('text');
            // Requirement 8.4: the Action items tab and analytics filter on project, state and due date.
            $table->index(['project_id', 'completed_at', 'due_date'], 'tasks_project_done_due_index');
        });

        Schema::create('task_subtasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('text', 200);
            $table->boolean('done')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['task_id', 'position']);
        });

        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('body', 2000);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->index(['task_id', 'created_at']);
        });

        Schema::create('project_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // Lowercase copy of the name: a portable way to make names unique ignoring case.
            $table->string('name_key', 60);
            $table->json('filters');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->unique(['user_id', 'name_key']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->string('photo_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('photo_path');
        });
        Schema::dropIfExists('project_views');
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('task_subtasks');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex('tasks_project_done_due_index');
            $table->dropColumn('description');
        });
    }
};
