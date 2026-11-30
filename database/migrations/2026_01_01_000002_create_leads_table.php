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
            $table->string('custom_id', 20)->nullable()->unique();

            // Consumer Info (consumers do NOT have login accounts)
            $table->string('consumer_name');
            $table->string('consumer_phone', 15)->index();
            $table->string('consumer_email')->nullable();
            $table->text('consumer_address');
            $table->string('city', 100)->nullable();
            $table->string('state', 60)->default('UP');
            $table->string('pincode', 10)->index();
            $table->string('whatsapp_location_url', 512)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Capacity & Payment Mode Gate
            $table->decimal('capacity_kw', 8, 2);
            $table->enum('system_type', ['On-Grid', 'Off-Grid', 'Hybrid'])->default('On-Grid');
            $table->enum('property_type', ['RESIDENTIAL', 'COMMERCIAL', 'RWA'])->default('RESIDENTIAL');
            $table->enum('payment_mode', ['post_connection', 'pre_payment'])
                ->comment('<= 3.00 kW: post_connection, > 3.00 kW: pre_payment');

            // Source & Assignment
            $table->enum('source', ['website', 'direct_call', 'referral', 'walk_in'])->default('website');
            $table->foreignId('assigned_tele_sales_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_sales_exec_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('visit_scheduled_date')->nullable()->index();
            $table->string('visit_slot', 50)->nullable();

            // Status Workflow
            $table->enum('status', [
                'new',
                'contacted',
                'visit_assigned',
                'visit_completed',
                'quotation_sent',
                'follow_up',
                'reverted',
                'converted',
                'lost',
            ])->default('new')->index();

            // On-Site Sales Executive GPS Selfie Gate
            $table->string('site_selfie_path')->nullable();
            $table->decimal('site_selfie_latitude', 10, 7)->nullable();
            $table->decimal('site_selfie_longitude', 10, 7)->nullable();
            $table->timestamp('site_selfie_captured_at')->nullable();

            $table->text('remarks')->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('visit_assigned_at')->nullable();
            $table->timestamp('visit_completed_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['assigned_tele_sales_id', 'status'], 'leads_telesales_status_idx');
            $table->index(['assigned_sales_exec_id', 'visit_scheduled_date', 'status'], 'leads_sales_exec_visit_idx');
            $table->index(['pincode', 'status'], 'leads_pincode_status_idx');
            $table->index(['payment_mode', 'status'], 'leads_payment_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
