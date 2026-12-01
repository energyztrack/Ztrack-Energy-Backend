<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumer_detail_discrepancies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('telesales_data_json');
            $table->json('onsite_data_json');
            $table->json('mismatched_fields');
            $table->string('discrepancy_pdf_r2_url', 512);
            $table->timestamps();

            $table->index(['lead_id', 'project_id'], 'discrepancies_lead_proj_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumer_detail_discrepancies');
    }
};
