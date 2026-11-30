<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('barcode_serial', 100)->unique();
            $table->enum('equipment_type', [
                'solar_panel',
                'solar_inverter',
                'acdb_box',
                'dcdb_box',
                'earthing_kit',
                'la_arrester',
                'cable',
                'structure',
                'other',
            ])->index();
            $table->string('brand', 100)->nullable();
            $table->string('model_number', 100)->nullable();
            $table->string('capacity_spec', 100)->nullable();
            $table->enum('status', ['in_stock', 'reserved', 'dispatched', 'installed', 'defective'])
                ->default('in_stock')
                ->index();
            $table->foreignId('assigned_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['equipment_type', 'status'], 'inventory_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
