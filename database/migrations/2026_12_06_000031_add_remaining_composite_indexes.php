<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    private array $indexes = [
        ['projects', ['tele_sales_id', 'current_stage'], 'projects_telesales_stage_idx'],
        ['projects', ['sales_executive_id', 'current_stage'], 'projects_sales_exec_stage_idx'],
        ['projects', ['manager_id', 'current_stage'], 'projects_manager_stage_idx'],
        ['leads', ['tele_sales_id', 'current_stage'], 'leads_telesales_stage_idx'],
        ['leads', ['source', 'tele_sales_id', 'created_at'], 'leads_source_telesales_created_idx'],
        ['inventory_items', ['category', 'available_quantity'], 'inv_items_cat_qty_idx'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$table, $columns, $indexName]) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            if ($this->indexOrColumnsExist($table, $columns, $indexName)) {
                continue;
            }

            Schema::table($table, function (Blueprint $tableBlueprint) use ($columns, $indexName) {
                $tableBlueprint->index($columns, $indexName);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as [$table, , $indexName]) {
            if (!Schema::hasTable($table) || !$this->indexNameExists($table, $indexName)) {
                continue;
            }

            Schema::table($table, function (Blueprint $tableBlueprint) use ($indexName) {
                $tableBlueprint->dropIndex($indexName);
            });
        }
    }

    private function indexOrColumnsExist(string $table, array $columns, string $indexName): bool
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $list = DB::select("PRAGMA index_list('{$table}')");
            foreach ($list as $idx) {
                $name = $idx->name ?? '';
                if ($name === $indexName) {
                    return true;
                }
                $info = DB::select("PRAGMA index_info('{$name}')");
                usort($info, fn ($a, $b) => ($a->seqno ?? 0) <=> ($b->seqno ?? 0));
                if (array_map(fn ($col) => $col->name ?? '', $info) === $columns) {
                    return true;
                }
            }

            return false;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select("SHOW INDEX FROM `{$table}`");
            $grouped = [];
            foreach ($rows as $row) {
                $name = $row->Key_name ?? '';
                if ($name === $indexName) {
                    return true;
                }
                $grouped[$name][(int) ($row->Seq_in_index ?? 0)] = $row->Column_name ?? '';
            }
            foreach ($grouped as $cols) {
                ksort($cols);
                if (array_values($cols) === $columns) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    private function indexNameExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            foreach (DB::select("PRAGMA index_list('{$table}')") as $idx) {
                if (($idx->name ?? '') === $indexName) {
                    return true;
                }
            }

            return false;
        }
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return !empty(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]));
        }

        return false;
    }
};
