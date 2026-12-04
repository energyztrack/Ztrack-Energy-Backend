<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_supervisor')) {
                $table->boolean('is_supervisor')->default(false)->after('sub_role');
            }
            $table->index(['role', 'sub_role', 'is_supervisor', 'is_active'], 'users_role_sub_sup_active_idx');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_sub_sup_active_idx');
            if (Schema::hasColumn('users', 'is_supervisor')) {
                $table->dropColumn('is_supervisor');
            }
        });
    }
};
