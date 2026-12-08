<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (!Schema::hasColumn('leads', 'scheduled_visit_time')) {
                $table->string('scheduled_visit_time', 30)->nullable()->after('scheduled_visit_date');
            }
        });

        Schema::table('projects', function (Blueprint $table) {
            if (!Schema::hasColumn('projects', 'wiring_video_watermark_text')) {
                $table->string('wiring_video_watermark_text', 500)->nullable()->after('wiring_video_captured_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'scheduled_visit_time')) {
                $table->dropColumn('scheduled_visit_time');
            }
        });

        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'wiring_video_watermark_text')) {
                $table->dropColumn('wiring_video_watermark_text');
            }
        });
    }
};
