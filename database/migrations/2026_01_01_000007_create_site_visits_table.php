<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('sales_executive_id')->constrained('users')->cascadeOnDelete();
            $table->string('executive_selfie_r2_url', 512);
            $table->decimal('visit_lat', 10, 8);
            $table->decimal('visit_lng', 11, 8);
            $table->timestamp('visited_at');
            $table->enum('visit_outcome', ['pending', 'postponed_follow_up', 'agreed_proceed'])->default('pending');
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'sales_executive_id'], 'site_visits_lead_exec_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
