<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('reverted_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('callback_date');
            $table->text('remarks');
            $table->enum('reason', [
                'not_reachable',
                'price_concern',
                'need_time',
                'site_issue',
                'other',
            ])->default('other');
            $table->enum('status', ['pending', 'contacted', 'resolved', 'lost'])->default('pending');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['assigned_to', 'status', 'callback_date'], 'follow_ups_assignee_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_follow_ups');
    }
};
