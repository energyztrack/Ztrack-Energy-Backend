<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_complaints', function (Blueprint $table) {
            $table->id();
            $table->string('complaint_code', 40)->unique();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('consumer_name');
            $table->string('phone', 20)->index();
            $table->string('ca_number', 60)->nullable()->index();
            $table->text('address');
            $table->string('pincode', 12);
            $table->string('category', 50)->default('other');
            $table->text('description');
            $table->string('attachment_r2_path')->nullable();
            $table->string('status', 32)->default('open')->index();
            $table->foreignId('assigned_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_installer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('repair_proof_r2_path')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['assigned_installer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_complaints');
    }
};
