<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leads')) {
            Schema::table('leads', function (Blueprint $table) {
                if (!Schema::hasColumn('leads', 'remark')) {
                    $table->text('remark')->nullable()->after('follow_up_remarks');
                }
                if (!Schema::hasColumn('leads', 'claimed_at')) {
                    $table->timestamp('claimed_at')->nullable()->after('tele_sales_id');
                }
                $table->index(['source', 'tele_sales_id', 'created_at'], 'leads_source_tele_created_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leads')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropIndex('leads_source_tele_created_idx');
                $cols = array_values(array_filter(
                    ['remark', 'claimed_at'],
                    fn (string $col) => Schema::hasColumn('leads', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
