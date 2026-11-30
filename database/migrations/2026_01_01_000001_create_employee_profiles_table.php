<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->enum('sub_role', [
                'tele_sales',
                'sales_executive',
                'installer',
                'documentator',
                'subsidy_team',
            ]);
            $table->string('designation', 100)->nullable();
            $table->string('department', 100)->nullable();
            $table->json('assigned_pincodes')->nullable();
            $table->unsignedInteger('max_daily_visits')->default(5);
            $table->decimal('daily_capacity_kw_limit', 8, 2)->default(50.00);
            $table->enum('preferred_language', ['en', 'hi'])->default('en');
            $table->string('emergency_contact', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('vehicle_number', 30)->nullable();
            $table->date('joining_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['sub_role', 'user_id'], 'emp_profiles_subrole_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_profiles');
    }
};
