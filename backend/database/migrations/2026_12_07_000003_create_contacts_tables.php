<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Master prompt section 11.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('group', 8)->index();
            $table->string('name', 150);
            $table->string('designation', 150)->nullable();
            $table->string('department', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('organisation', 150)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('address', 500)->nullable();
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_interaction_at')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('contact_project', function (Blueprint $table) {
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['contact_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_project');
        Schema::dropIfExists('contacts');
    }
};
