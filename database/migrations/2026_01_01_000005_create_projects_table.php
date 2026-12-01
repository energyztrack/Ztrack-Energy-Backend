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
            $table->string('project_code', 30)->unique();
            $table->foreignId('lead_id')->unique()->constrained('leads')->cascadeOnDelete();
            $table->foreignId('approved_quote_id')->nullable()->constrained('quotations')->nullOnDelete();

            // Nullable Employee Assignments (Super Admin & Admin can assign/unassign/reassign any role at any time)
            $table->foreignId('tele_sales_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sales_executive_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('installer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('documentator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subsidy_team_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('collection_team_id')->nullable()->constrained('users')->nullOnDelete();

            // Unified Stage & Active Team Tracking
            $table->enum('current_stage', [
                'lead',
                'follow_up',
                'visit_assigned',
                'installers_onsite',
                'documentation',
                'subsidy_processing',
                'subsidy_collection',
                'closed',
            ])->default('installers_onsite')->index();

            $table->enum('active_team', [
                'tele_sales',
                'sales_executive',
                'installer',
                'documentator',
                'subsidy_team',
                'collection_team',
                'none',
            ])->default('installer')->index();

            $table->enum('status', ['upcoming', 'undergoing', 'completed'])->default('upcoming')->index();

            $table->decimal('total_value', 12, 2)->default(0);
            $table->date('estimated_completion')->nullable();
            $table->timestamp('installation_started_at')->nullable();
            $table->timestamp('installation_completed_at')->nullable();
            $table->timestamp('documentation_completed_at')->nullable();
            $table->timestamp('subsidy_collected_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->json('custom_fields_json')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['current_stage', 'active_team', 'status'], 'projects_stage_team_status_idx');
            $table->index(['installer_id', 'status'], 'projects_installer_status_idx');
            $table->index(['documentator_id', 'status'], 'projects_doc_status_idx');
            $table->index(['subsidy_team_id', 'status'], 'projects_subsidy_status_idx');
            $table->index(['collection_team_id', 'status'], 'projects_collection_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
