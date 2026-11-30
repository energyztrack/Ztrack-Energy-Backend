<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('custom_id', 20)->nullable()->unique();
            $table->foreignId('lead_id')->nullable()->unique()->constrained('leads')->nullOnDelete();
            $table->unsignedBigInteger('quotation_id')->nullable()->index();

            $table->string('name');
            $table->text('description')->nullable();

            // Consumer snapshot (consumers are NOT users)
            $table->string('consumer_name');
            $table->string('consumer_phone', 15)->index();
            $table->string('consumer_email')->nullable();
            $table->text('consumer_address');
            $table->string('pincode', 10)->index();
            $table->string('state', 60)->default('UP');
            $table->string('whatsapp_location_url', 512)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Solar Capacity & Payment Gate
            $table->decimal('capacity_kw', 8, 2);
            $table->enum('system_type', ['On-Grid', 'Off-Grid', 'Hybrid'])->default('On-Grid');
            $table->enum('property_type', ['RESIDENTIAL', 'COMMERCIAL', 'RWA'])->default('RESIDENTIAL');
            $table->enum('payment_mode', ['post_connection', 'pre_payment'])
                ->comment('<= 3.00 kW: post_connection, > 3.00 kW: pre_payment');
            $table->string('utility_provider', 60)->nullable();

            // Financials
            $table->decimal('total_value', 12, 2)->default(0);
            $table->decimal('advance_payment', 12, 2)->default(0);
            $table->decimal('main_payment', 12, 2)->default(0);
            $table->decimal('final_payment', 12, 2)->default(0);

            // Team Assignments across lifecycle
            $table->foreignId('assigned_sales_exec_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_installer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_documentator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_subsidy_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            // Pipeline Status
            $table->enum('status', [
                'upcoming',
                'site_survey_done',
                'awaiting_payment',
                'installation_assigned',
                'installation_in_progress',
                'installation_completed',
                'documentation_pending',
                'documentation_completed',
                'subsidy_in_progress',
                'completed',
                'on_hold',
                'cancelled',
            ])->default('upcoming')->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->date('estimated_completion')->nullable();

            // Aggregated Snapshots & Key Media Paths
            $table->json('site_assessment_snapshot')->nullable();
            $table->json('kyc_paths')->nullable();
            $table->json('barcode_data')->nullable();
            $table->string('building_photo_path')->nullable();
            $table->string('roof_photo_path')->nullable();
            $table->string('consumer_signature_path')->nullable();
            $table->string('installer_voice_note_path')->nullable();
            $table->string('security_cheque_number', 50)->nullable();
            $table->string('security_cheque_photo_path')->nullable();
            $table->string('central_subsidy_status', 60)->default('not_started');
            $table->string('state_subsidy_status', 60)->default('not_started');

            // Milestone Timestamps
            $table->timestamp('installation_started_at')->nullable();
            $table->timestamp('installation_completed_at')->nullable();
            $table->timestamp('documentation_completed_at')->nullable();
            $table->timestamp('subsidy_closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'pincode'], 'projects_status_pincode_idx');
            $table->index(['assigned_installer_id', 'status'], 'projects_installer_status_idx');
            $table->index(['assigned_documentator_id', 'status'], 'projects_doc_status_idx');
            $table->index(['assigned_subsidy_user_id', 'status'], 'projects_subsidy_status_idx');
            $table->index(['payment_mode', 'status'], 'projects_payment_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
