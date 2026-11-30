<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('custom_id', 20)->nullable()->unique();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('phone', 15)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->enum('role', ['admin', 'employee'])->default('employee');
            $table->enum('sub_role', [
                'tele_sales',
                'sales_executive',
                'installer',
                'documentator',
                'subsidy_team',
            ])->nullable();
            $table->json('assigned_pincodes')->nullable();
            $table->unsignedInteger('max_daily_visits')->default(5);
            $table->string('pin_code', 255)->nullable(); // Hashed 4-digit PIN for installer login
            $table->string('fcm_token', 512)->nullable();
            $table->enum('preferred_language', ['en', 'hi'])->default('en');
            $table->string('profile_photo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['role', 'sub_role', 'is_active'], 'users_role_subrole_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
