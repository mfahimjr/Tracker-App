<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_stage_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // 0 to 9, see App\Enums\LifecycleStage
            $table->unsignedTinyInteger('stage');
            $table->string('status', 16)->index();
            $table->timestamps();

            $table->unique(['project_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_stage_statuses');
    }
};
