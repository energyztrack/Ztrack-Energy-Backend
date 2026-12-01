<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_subsidy_and_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained('projects')->cascadeOnDelete();

            // Central Subsidy (PM Surya Ghar)
            $table->string('central_app_no', 100)->nullable()->index();
            $table->enum('central_subsidy_status', ['not_processed', 'pending', 'received'])
                ->default('not_processed')
                ->index();
            $table->string('central_portal_stage', 60)->nullable();
            $table->decimal('central_expected_amount', 12, 2)->default(0);
            $table->decimal('central_received_amount', 12, 2)->default(0);
            $table->decimal('central_pending_amount', 12, 2)->default(0);

            // State Subsidy
            $table->string('state_app_no', 100)->nullable()->index();
            $table->enum('state_subsidy_status', ['not_processed', 'pending', 'received'])
                ->default('not_processed')
                ->index();
            $table->string('state_portal_stage', 60)->nullable();
            $table->decimal('state_expected_amount', 12, 2)->default(0);
            $table->decimal('state_received_amount', 12, 2)->default(0);
            $table->decimal('state_pending_amount', 12, 2)->default(0);

            $table->text('collection_remarks')->nullable();
            $table->foreignId('reconciled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_subsidy_and_collections');
    }
};
