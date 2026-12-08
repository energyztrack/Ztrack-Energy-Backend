<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('audit_logs', 'sub_role')) {
                    $table->string('sub_role', 50)->nullable()->after('role');
                }
                if (!Schema::hasColumn('audit_logs', 'project_id')) {
                    $table->unsignedBigInteger('project_id')->nullable()->after('target_id');
                    $table->index('project_id', 'audit_logs_project_id_idx');
                }
                if (!Schema::hasColumn('audit_logs', 'ip_address')) {
                    $table->string('ip_address', 45)->nullable()->after('changes_json');
                }
                if (!Schema::hasColumn('audit_logs', 'user_agent')) {
                    $table->string('user_agent', 512)->nullable()->after('ip_address');
                }
            });
        }

        if (Schema::hasTable('project_kyc_documents')) {
            Schema::table('project_kyc_documents', function (Blueprint $table) {
                if (!Schema::hasColumn('project_kyc_documents', 'aadhaar_number')) {
                    $table->text('aadhaar_number')->nullable()->after('pan_front_r2_url');
                }
                if (!Schema::hasColumn('project_kyc_documents', 'pan_number')) {
                    $table->text('pan_number')->nullable()->after('aadhaar_number');
                }
                if (!Schema::hasColumn('project_kyc_documents', 'security_cheque_number')) {
                    $table->text('security_cheque_number')->nullable()->after('central_subsidy_security_cheque_r2_url');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('project_kyc_documents')) {
            Schema::table('project_kyc_documents', function (Blueprint $table) {
                foreach (['security_cheque_number', 'pan_number', 'aadhaar_number'] as $col) {
                    if (Schema::hasColumn('project_kyc_documents', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table) {
                if (Schema::hasColumn('audit_logs', 'project_id')) {
                    $table->dropIndex('audit_logs_project_id_idx');
                    $table->dropColumn('project_id');
                }
                foreach (['user_agent', 'ip_address', 'sub_role'] as $col) {
                    if (Schema::hasColumn('audit_logs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
