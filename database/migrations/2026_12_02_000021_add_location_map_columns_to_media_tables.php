<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_visits', function (Blueprint $table) {
            if (!Schema::hasColumn('site_visits', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('visit_lng');
            }
            if (!Schema::hasColumn('site_visits', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('site_visits', 'location_map_url')) {
                $table->string('location_map_url', 512)->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('site_visits', 'stamped_at')) {
                $table->timestamp('stamped_at')->nullable()->after('location_map_url');
            }
        });

        Schema::table('project_kyc_documents', function (Blueprint $table) {
            if (!Schema::hasColumn('project_kyc_documents', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('notary_document_pdf_r2_url');
            }
            if (!Schema::hasColumn('project_kyc_documents', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('project_kyc_documents', 'location_map_url')) {
                $table->string('location_map_url', 512)->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('project_kyc_documents', 'stamped_at')) {
                $table->timestamp('stamped_at')->nullable()->after('location_map_url');
            }
            if (!Schema::hasColumn('project_kyc_documents', 'artifact_locations_json')) {
                $table->json('artifact_locations_json')->nullable()->after('stamped_at');
            }
        });

        Schema::table('project_equipment_serials', function (Blueprint $table) {
            if (!Schema::hasColumn('project_equipment_serials', 'latitude')) {
                $table->decimal('latitude', 10, 8)->nullable()->after('equipment_photo_r2_url');
            }
            if (!Schema::hasColumn('project_equipment_serials', 'longitude')) {
                $table->decimal('longitude', 11, 8)->nullable()->after('latitude');
            }
            if (!Schema::hasColumn('project_equipment_serials', 'location_map_url')) {
                $table->string('location_map_url', 512)->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('project_equipment_serials', 'stamped_at')) {
                $table->timestamp('stamped_at')->nullable()->after('location_map_url');
            }
        });

        Schema::table('project_installer_proofs', function (Blueprint $table) {
            if (!Schema::hasColumn('project_installer_proofs', 'location_map_url')) {
                $table->string('location_map_url', 512)->nullable()->after('longitude');
            }
            if (!Schema::hasColumn('project_installer_proofs', 'stamped_at')) {
                $table->timestamp('stamped_at')->nullable()->after('location_map_url');
            }
        });

        Schema::table('site_assessment_forms', function (Blueprint $table) {
            if (!Schema::hasColumn('site_assessment_forms', 'location_map_url')) {
                $table->string('location_map_url', 512)->nullable()->after('assessment_pdf_r2_url');
            }
            if (!Schema::hasColumn('site_assessment_forms', 'stamped_at')) {
                $table->timestamp('stamped_at')->nullable()->after('location_map_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('site_visits', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['latitude', 'longitude', 'location_map_url', 'stamped_at'],
                fn ($col) => Schema::hasColumn('site_visits', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('project_kyc_documents', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['latitude', 'longitude', 'location_map_url', 'stamped_at', 'artifact_locations_json'],
                fn ($col) => Schema::hasColumn('project_kyc_documents', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('project_equipment_serials', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['latitude', 'longitude', 'location_map_url', 'stamped_at'],
                fn ($col) => Schema::hasColumn('project_equipment_serials', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('project_installer_proofs', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['location_map_url', 'stamped_at'],
                fn ($col) => Schema::hasColumn('project_installer_proofs', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('site_assessment_forms', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['location_map_url', 'stamped_at'],
                fn ($col) => Schema::hasColumn('site_assessment_forms', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
