<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_assessment_forms') && !Schema::hasColumn('site_assessment_forms', 'ca_number')) {
            Schema::table('site_assessment_forms', function (Blueprint $table) {
                $table->string('ca_number', 60)->nullable()->index('site_assess_ca_number_idx')->after('client_name');
            });
        }

        if (Schema::hasTable('leads') && !Schema::hasColumn('leads', 'ca_number')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('ca_number', 60)->nullable()->index('leads_ca_number_idx')->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('site_assessment_forms') && Schema::hasColumn('site_assessment_forms', 'ca_number')) {
            Schema::table('site_assessment_forms', function (Blueprint $table) {
                $table->dropIndex('site_assess_ca_number_idx');
                $table->dropColumn('ca_number');
            });
        }

        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'ca_number')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropIndex('leads_ca_number_idx');
                $table->dropColumn('ca_number');
            });
        }
    }
};
