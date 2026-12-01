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
            $table->string('sku', 80)->unique();
            $table->string('item_name');
            $table->string('category', 80)->index();
            $table->unsignedInteger('panel_capacity_wp')->nullable();
            $table->string('make_model', 150)->nullable();
            $table->string('unit', 30)->default('nos');
            $table->integer('available_quantity')->default(0);
            $table->integer('low_stock_threshold')->default(10);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['category', 'available_quantity'], 'inv_cat_qty_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
