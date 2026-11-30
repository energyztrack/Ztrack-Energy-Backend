<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_order_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedTinyInteger('item_number'); // 1..20 (4 barcode items + 16 supply verification items)
            $table->string('item_code', 50);
            $table->string('item_name');
            $table->string('item_name_hi')->nullable();
            $table->enum('category', ['barcode_scan', 'supply_verification'])->default('supply_verification');
            $table->boolean('requires_barcode')->default(false);
            $table->string('barcode_serial', 100)->nullable()->unique();
            $table->json('scanned_serials')->nullable();
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->boolean('is_verified')->default(false);
            $table->decimal('quantity_expected', 8, 2)->default(1);
            $table->decimal('quantity_actual', 8, 2)->nullable();
            $table->string('unit', 20)->default('nos');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'item_number'], 'work_order_proj_item_uq');
            $table->index(['project_id', 'requires_barcode', 'is_verified'], 'work_order_barcode_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_checklists');
    }
};
