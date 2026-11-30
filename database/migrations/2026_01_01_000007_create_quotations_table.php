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
            $table->string('quotation_number', 30)->nullable()->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->enum('quotation_type', ['tele_sales', 'on_site'])->default('tele_sales')->index();

            $table->string('customer_name');
            $table->string('customer_mobile', 15);
            $table->string('state', 60);
            $table->string('quote_for', 30); // RESIDENTIAL, COMMERCIAL, RWA
            $table->string('system_type', 30); // On-Grid, Off-Grid, Hybrid
            $table->decimal('capacity', 10, 2);
            $table->decimal('rate', 10, 2);
            $table->string('maintenance_period')->nullable();
            $table->string('tata_kit', 10)->nullable();
            $table->string('battery_type', 30)->nullable();
            $table->unsignedInteger('battery_backup_hours')->nullable();
            $table->string('state_subsidy', 10)->nullable();
            $table->string('central_subsidy', 10)->nullable();
            $table->decimal('central_subsidy_amount', 12, 2)->default(0);
            $table->decimal('state_subsidy_amount', 12, 2)->default(0);
            $table->decimal('total_subsidy', 12, 2)->default(0);
            $table->decimal('effective_cost', 12, 2)->default(0);
            $table->decimal('monthly_energy_generation', 12, 2)->default(0);
            $table->decimal('yearly_energy_generation', 12, 2)->default(0);
            $table->decimal('gbi_amount', 12, 2)->default(0);
            $table->decimal('five_years_gbi', 12, 2)->default(0);
            $table->decimal('yearly_energy_savings', 12, 2)->default(0);
            $table->decimal('yearly_gbi_income', 12, 2)->default(0);
            $table->decimal('total_yearly_savings', 12, 2)->default(0);
            $table->decimal('roi_years', 6, 2)->default(0);
            $table->string('file_path')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->boolean('shared_via_whatsapp')->default(false);
            $table->timestamp('whatsapp_shared_at')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'quotation_type'], 'quotations_lead_type_idx');
            $table->index(['user_id', 'created_at'], 'quotations_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
