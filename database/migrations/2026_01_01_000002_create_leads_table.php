<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 30)->unique();
            $table->enum('source', ['website_form', 'tele_sales_call'])->default('website_form');

            // Tele-Sales Baseline Consumer Details (consumers do NOT have login accounts)
            $table->string('consumer_name');
            $table->string('phone', 15)->index();
            $table->string('email')->nullable();
            $table->text('address');
            $table->string('city', 100)->nullable();
            $table->string('state', 60)->default('UP');
            $table->string('pincode', 10)->index();
            $table->text('whatsapp_location_link')->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();

            $table->decimal('capacity_kw', 8, 2);
            $table->unsignedInteger('panel_capacity_wp')->nullable();
            $table->enum('connection_type', ['single_phase', 'three_phase', 'domestic', 'commercial'])
                ->default('domestic');
            $table->enum('system_type', ['On-Grid', 'Off-Grid', 'Hybrid'])->default('On-Grid');
            $table->enum('property_type', ['RESIDENTIAL', 'COMMERCIAL', 'RWA'])->default('RESIDENTIAL');

            // Payment Rule: <= 3.00 kW => post_connection, > 3.00 kW => pre_payment
            $table->enum('payment_mode', ['post_connection', 'pre_payment'])
                ->comment('post_connection if <= 3.00 kW, pre_payment if > 3.00 kW');

            // Workflow & Active Stage Tracking
            $table->enum('current_stage', [
                'lead',
                'follow_up',
                'visit_assigned',
                'installers_onsite',
                'documentation',
                'subsidy_processing',
                'subsidy_collection',
                'closed',
                'lost',
            ])->default('lead')->index();

            $table->enum('active_team', [
                'tele_sales',
                'sales_executive',
                'installer',
                'documentator',
                'subsidy_team',
                'collection_team',
                'none',
            ])->default('tele_sales')->index();

            $table->foreignId('tele_sales_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sales_executive_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('scheduled_visit_date')->nullable()->index();
            $table->string('visit_slot', 50)->nullable();
            $table->dateTime('next_follow_up_at')->nullable();
            $table->text('follow_up_remarks')->nullable();
            $table->json('custom_fields_json')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['tele_sales_id', 'current_stage'], 'leads_telesales_stage_idx');
            $table->index(['sales_executive_id', 'scheduled_visit_date', 'current_stage'], 'leads_exec_visit_stage_idx');
            $table->index(['pincode', 'current_stage'], 'leads_pincode_stage_idx');
            $table->index(['payment_mode', 'current_stage'], 'leads_payment_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
