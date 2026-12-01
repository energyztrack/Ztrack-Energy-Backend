<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 50)->nullable();
            $table->string('action', 100)->index();
            $table->string('target_table', 80)->index();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('changes_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['target_table', 'target_id'], 'audit_logs_target_idx');
            $table->index(['user_id', 'created_at'], 'audit_logs_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
