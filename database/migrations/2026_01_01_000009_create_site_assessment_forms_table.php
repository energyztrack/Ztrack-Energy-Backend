<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_assessment_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained('leads')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('filled_by_user_id')->constrained('users')->cascadeOnDelete();

            $table->date('date_of_dev_done');
            $table->string('client_name');
            $table->string('state_name', 80)->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('no_of_floors')->nullable();
            $table->decimal('project_capacity', 8, 2);
            $table->unsignedInteger('no_of_modules')->nullable();
            $table->unsignedInteger('module_wp')->nullable();
            $table->string('inverter_capacity', 60)->nullable();
            $table->string('inverter_make', 120)->nullable();
            $table->string('module_make', 120)->nullable();

            $table->string('rcc_slab_thickness', 60)->nullable();
            $table->string('ac_cable_length', 60)->nullable();
            $table->string('dc_cable_length', 60)->nullable();
            $table->string('conduit_length', 60)->nullable();
            $table->string('earthing_cable_length', 60)->nullable();
            $table->string('existing_battery_dg', 120)->nullable();
            $table->string('la_cable_length', 60)->nullable();

            $table->string('metallic_shed_tilt', 60)->nullable();
            $table->string('shed_structure_type', 100)->nullable();
            $table->string('roof_type', 100)->nullable();
            $table->string('shed_tilt_direction', 60)->nullable();
            $table->string('structure_type_rcc', 100)->nullable();
            $table->string('overhang_possibility', 100)->nullable();
            $table->string('structure_height', 60)->nullable();

            $table->text('remark_details')->nullable();
            $table->string('solar_consultant', 150)->nullable();
            $table->string('project_coordinator', 150)->nullable();
            $table->string('dev_done_by_sign_url', 512)->nullable();
            $table->string('client_signature_url', 512)->nullable();
            $table->json('custom_fields_json')->nullable();
            $table->string('assessment_pdf_r2_url', 512)->nullable();
            $table->timestamps();

            $table->index(['project_id', 'filled_by_user_id'], 'site_assess_proj_filler_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_assessment_forms');
    }
};
