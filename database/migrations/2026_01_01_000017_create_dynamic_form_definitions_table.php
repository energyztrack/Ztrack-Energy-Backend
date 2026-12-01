<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dynamic_form_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('form_name', 80)->index();
            $table->string('field_key', 80);
            $table->string('field_label', 150);
            $table->string('field_type', 30)->default('text');
            $table->json('options_json')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['form_name', 'field_key'], 'dyn_forms_name_key_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dynamic_form_definitions');
    }
};
