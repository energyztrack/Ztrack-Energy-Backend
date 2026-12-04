<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (!Schema::hasColumn('projects', 'wiring_video_r2_url')) {
                $table->string('wiring_video_r2_url', 512)->nullable()->after('installer_checklist_items_json');
            }
            if (!Schema::hasColumn('projects', 'wiring_video_lat')) {
                $table->decimal('wiring_video_lat', 10, 8)->nullable()->after('wiring_video_r2_url');
            }
            if (!Schema::hasColumn('projects', 'wiring_video_lng')) {
                $table->decimal('wiring_video_lng', 11, 8)->nullable()->after('wiring_video_lat');
            }
            if (!Schema::hasColumn('projects', 'wiring_video_captured_at')) {
                $table->timestamp('wiring_video_captured_at')->nullable()->after('wiring_video_lng');
            }
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $cols = array_values(array_filter([
                'wiring_video_r2_url',
                'wiring_video_lat',
                'wiring_video_lng',
                'wiring_video_captured_at',
            ], fn (string $col) => Schema::hasColumn('projects', $col)));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
