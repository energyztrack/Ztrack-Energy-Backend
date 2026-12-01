<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_equipment_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->foreignId('installer_id')->constrained('users')->cascadeOnDelete();
            $table->enum('equipment_type', [
                'solar_panel',
                'solar_inverter',
                'data_logger',
                'acdb_box',
                'dcdb_box',
                'dc_wire',
                'earthing_wire',
                'ac_cable_1',
                'ac_cable_2',
                'structure',
                'base_plate',
                'fastener',
                'nut_bolt_washer',
                'end_middle_clamp',
                'mc4_connector',
                'earthing_rod',
                'earthing_la_bag',
                'cable_tray',
                'pvc_pipe',
                'pvc_band',
                'name_plate',
            ])->index();
            $table->unsignedInteger('panel_capacity_wp')->nullable();
            $table->string('make_and_type', 150)->nullable();
            $table->string('serial_number', 120)->unique();
            $table->unsignedInteger('quantity_used')->default(1);
            $table->string('equipment_photo_r2_url', 512);
            $table->timestamp('scanned_at');
            $table->timestamps();

            $table->index(['project_id', 'equipment_type'], 'proj_eq_serials_proj_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_equipment_serials');
    }
};
