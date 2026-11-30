<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subsidy_tracking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->enum('portal_type', ['central', 'state']);
            $table->string('portal_name', 100)->default('PM Surya Ghar');
            $table->string('portal_reference_id', 100)->nullable()->index();
            $table->decimal('subsidy_amount', 12, 2)->default(0);
            $table->enum('current_status', [
                'not_started',
                'application_submitted',
                'feasibility_approved',
                'installation_uploaded',
                'inspection_scheduled',
                'inspection_approved',
                'redeemed_claimed',
                'disbursed',
                'rejected',
            ])->default('not_started')->index();
            $table->json('milestones')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('disbursed_at')->nullable();
            $table->string('disbursement_utr', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'portal_type'], 'subsidy_proj_portal_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subsidy_tracking');
    }
};
