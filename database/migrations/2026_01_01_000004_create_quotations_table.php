<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('quote_number', 30)->unique();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->cascadeOnDelete();
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('generated_stage', ['tele_sales', 'on_site_executive'])->default('tele_sales')->index();

            $table->decimal('capacity_kw', 8, 2);
            $table->unsignedInteger('panel_capacity_wp')->nullable();
            $table->unsignedInteger('no_of_modules')->nullable();
            $table->string('inverter_capacity', 60)->nullable();
            $table->string('system_type', 30)->default('On-Grid');
            $table->string('quote_for', 30)->default('RESIDENTIAL');
            $table->string('state', 60)->default('UP');
            $table->decimal('rate', 10, 2)->default(0);

            $table->decimal('base_amount', 12, 2)->default(0);
            $table->decimal('gst_amount', 12, 2)->default(0);
            $table->decimal('central_subsidy_est', 12, 2)->default(0);
            $table->decimal('state_subsidy_est', 12, 2)->default(0);
            $table->decimal('net_payable', 12, 2)->default(0);

            $table->string('pdf_r2_url', 512)->nullable();
            $table->boolean('shared_via_whatsapp')->default(false);
            $table->timestamp('whatsapp_shared_at')->nullable();
            $table->json('calculations_json')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'generated_stage'], 'quotations_lead_stage_idx');
            $table->index(['created_by_user_id', 'created_at'], 'quotations_creator_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
