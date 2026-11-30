<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('update_text');
            $table->string('update_type', 50)->default('status_change');
            $table->string('from_status', 60)->nullable();
            $table->string('to_status', 60)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at'], 'project_updates_proj_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_updates');
    }
};
