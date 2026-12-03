<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            if (!Schema::hasColumn('projects', 'installer_checklist_verified_at')) {
                $table->timestamp('installer_checklist_verified_at')->nullable()->after('installation_completed_at');
            }
            if (!Schema::hasColumn('projects', 'installer_checklist_verified_by')) {
                $table->foreignId('installer_checklist_verified_by')
                    ->nullable()
                    ->after('installer_checklist_verified_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('projects', 'installer_checklist_items_json')) {
                $table->json('installer_checklist_items_json')->nullable()->after('installer_checklist_verified_by');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'installer_checklist_items_json')) {
                $table->dropColumn('installer_checklist_items_json');
            }
            if (Schema::hasColumn('projects', 'installer_checklist_verified_by')) {
                $table->dropConstrainedForeignId('installer_checklist_verified_by');
            }
            if (Schema::hasColumn('projects', 'installer_checklist_verified_at')) {
                $table->dropColumn('installer_checklist_verified_at');
            }
        });
    }
};
