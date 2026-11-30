<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('project_stage_id')->nullable()->constrained('project_stages')->nullOnDelete();
            $table->enum('stage', [
                'before_site',
                'structure',
                'panels_clamps',
                'inverter_acdb_dcdb',
                'earthing_la',
                'completed_site',
                'site_visit_selfie',
                'building',
                'roof',
            ]);
            $table->string('photo_path');
            $table->unsignedInteger('file_size_kb')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamp('server_timestamp');
            $table->timestamp('device_timestamp')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'stage'], 'install_photos_proj_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_photos');
    }
};
