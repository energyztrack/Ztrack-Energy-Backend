<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->cascadeOnDelete();
            $table->foreignId('assessed_by')->constrained('users')->cascadeOnDelete();

            // Ztrack Site Assessment Form Fields
            $table->enum('roof_type', [
                'rcc_flat',
                'tin_shed',
                'asbestos',
                'ground_mount',
                'elevated_structure',
                'other',
            ])->default('rcc_flat');
            $table->decimal('roof_area_sqft', 10, 2);
            $table->decimal('usable_area_sqft', 10, 2)->nullable();
            $table->unsignedTinyInteger('floors_count')->default(1);
            $table->enum('structure_type', ['standard', 'elevated', 'super_elevated', 'rail_mount'])->default('standard');
            $table->decimal('structure_height_ft', 6, 2)->nullable();
            $table->enum('roof_orientation', ['south', 'south_east', 'south_west', 'east', 'west', 'north'])->default('south');
            $table->decimal('tilt_angle_deg', 5, 2)->nullable();

            // Shading & Electrical Details
            $table->json('shading_obstructions')->nullable();
            $table->unsignedTinyInteger('shading_percentage')->default(0);
            $table->string('discom_name', 100);
            $table->string('consumer_account_number', 60)->nullable();
            $table->decimal('sanctioned_load_kw', 8, 2);
            $table->enum('meter_phase', ['single_phase', 'three_phase'])->default('single_phase');
            $table->decimal('monthly_avg_bill', 10, 2)->nullable();
            $table->unsignedInteger('monthly_avg_units')->nullable();
            $table->string('inverter_location', 150)->nullable();
            $table->decimal('ac_cable_length_m', 6, 2)->nullable();
            $table->decimal('dc_cable_length_m', 6, 2)->nullable();
            $table->boolean('earthing_pit_feasible')->default(true);
            $table->boolean('wifi_available')->default(true);
            $table->boolean('net_metering_feasible')->default(true);

            // Photos & Geo-location
            $table->string('building_photo_path')->nullable();
            $table->string('roof_photo_path')->nullable();
            $table->string('meter_photo_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('assessed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->json('extra_data')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'project_id'], 'site_assessments_lead_proj_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_assessments');
    }
};
