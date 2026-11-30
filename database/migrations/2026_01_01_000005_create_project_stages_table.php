<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedTinyInteger('order');
            $table->enum('stage_key', [
                'before_site',
                'structure',
                'panels_clamps',
                'inverter_acdb_dcdb',
                'earthing_la',
                'completed_site',
            ]);
            $table->string('name');
            $table->string('name_hi')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->text('notes')->nullable();
            $table->string('voice_note_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'stage_key'], 'project_stages_proj_key_uq');
            $table->index(['project_id', 'order'], 'project_stages_proj_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_stages');
    }
};
