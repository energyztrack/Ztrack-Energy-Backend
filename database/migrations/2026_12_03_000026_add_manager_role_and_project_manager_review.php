<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('projects') && !Schema::hasColumn('projects', 'manager_id')) {
            Schema::table('projects', function (Blueprint $table) {
                $afterCol = Schema::hasColumn('projects', 'sales_executive_id')
                    ? 'sales_executive_id'
                    : null;

                $col = $table->foreignId('manager_id')->nullable();
                if ($afterCol) {
                    $col->after($afterCol);
                }
                $col->constrained('users')->nullOnDelete();

                $table->index(['manager_id', 'status'], 'projects_manager_status_idx');
            });
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->updateSqliteEnums();
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->updateMysqlEnums();
        }
    }

    public function down(): void
    {
        // Non-destructive enum extension; keep manager_id drop guarded only if unused
        if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'manager_id')) {
            Schema::table('projects', function (Blueprint $table) {
                if ($this->indexExists('projects', 'projects_manager_status_idx')) {
                    $table->dropIndex('projects_manager_status_idx');
                }
                $table->dropConstrainedForeignId('manager_id');
            });
        }
    }

    private function updateMysqlEnums(): void
    {
        if (Schema::hasTable('users')) {
            DB::statement(
                "ALTER TABLE users MODIFY COLUMN sub_role ENUM('tele_sales','sales_executive','manager','installer','documentator','subsidy_team','collection_team') NULL DEFAULT NULL"
            );
        }

        if (Schema::hasTable('leads')) {
            DB::statement(
                "ALTER TABLE leads MODIFY COLUMN current_stage ENUM('lead','follow_up','tele_follow_up','reverted_follow_up','visit_assigned','manager_review','installers_onsite','documentation','subsidy_processing','subsidy_collection','closed','lost') NOT NULL DEFAULT 'lead'"
            );
            DB::statement(
                "ALTER TABLE leads MODIFY COLUMN active_team ENUM('tele_sales','sales_executive','manager','installer','documentator','subsidy_team','collection_team','none') NOT NULL DEFAULT 'tele_sales'"
            );
        }

        if (Schema::hasTable('projects')) {
            DB::statement(
                "ALTER TABLE projects MODIFY COLUMN current_stage ENUM('lead','follow_up','visit_assigned','manager_review','installers_onsite','documentation','subsidy_processing','subsidy_collection','closed') NOT NULL DEFAULT 'manager_review'"
            );
            DB::statement(
                "ALTER TABLE projects MODIFY COLUMN active_team ENUM('tele_sales','sales_executive','manager','installer','documentator','subsidy_team','collection_team','none') NOT NULL DEFAULT 'manager'"
            );
        }

        if (Schema::hasTable('inventory_transactions')) {
            DB::statement(
                "ALTER TABLE inventory_transactions MODIFY COLUMN transaction_type ENUM('resupply_in','manager_material_issue','manager_material_return','installer_out','admin_adjustment','damaged_return','installer_return') NOT NULL"
            );
        }
    }

    private function updateSqliteEnums(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');

        try {
            $this->rebuildSqliteTableWithChecks('users', [
                'sub_role' => ['tele_sales', 'sales_executive', 'manager', 'installer', 'documentator', 'subsidy_team', 'collection_team'],
            ]);

            $this->rebuildSqliteTableWithChecks('leads', [
                'current_stage' => ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned', 'manager_review', 'installers_onsite', 'documentation', 'subsidy_processing', 'subsidy_collection', 'closed', 'lost'],
                'active_team' => ['tele_sales', 'sales_executive', 'manager', 'installer', 'documentator', 'subsidy_team', 'collection_team', 'none'],
            ]);

            $this->rebuildSqliteTableWithChecks('projects', [
                'current_stage' => ['lead', 'follow_up', 'visit_assigned', 'manager_review', 'installers_onsite', 'documentation', 'subsidy_processing', 'subsidy_collection', 'closed'],
                'active_team' => ['tele_sales', 'sales_executive', 'manager', 'installer', 'documentator', 'subsidy_team', 'collection_team', 'none'],
            ]);

            $this->rebuildSqliteTableWithChecks('inventory_transactions', [
                'transaction_type' => ['resupply_in', 'manager_material_issue', 'manager_material_return', 'installer_out', 'admin_adjustment', 'damaged_return', 'installer_return'],
            ]);
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }

    /**
     * Rebuilds a SQLite table dynamically while preserving every column, foreign key, and index,
     * expanding only the specified CHECK (... in (...)) enum constraints.
     */
    private function rebuildSqliteTableWithChecks(string $table, array $columnEnumValues): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        $tableRow = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        );
        if (!$tableRow || empty($tableRow->sql)) {
            return;
        }

        $createSql = $tableRow->sql;
        $tmpTable = "{$table}__manager_mig";

        // Replace table name in CREATE TABLE header
        $createSql = preg_replace(
            '/^(CREATE\s+TABLE\s+)(["`\[]?)' . preg_quote($table, '/') . '(["`\]]?)/i',
            '$1"' . $tmpTable . '"',
            $createSql,
            1
        );

        foreach ($columnEnumValues as $column => $values) {
            $quotedList = implode(', ', array_map(
                static fn (string $val): string => "'" . str_replace("'", "''", $val) . "'",
                $values
            ));

            $pattern = '/check\s*\(\s*["`\[]?' . preg_quote($column, '/') . '["`\]]?\s+in\s*\((?:[^()]|\([^)]*\))*\)\s*\)/i';
            $replacement = "check (\"{$column}\" in ({$quotedList}))";
            $updated = preg_replace($pattern, $replacement, $createSql);
            if ($updated !== null) {
                $createSql = $updated;
            }
        }

        $indexes = DB::select(
            "SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL",
            [$table]
        );

        $columns = DB::select("PRAGMA table_info(\"{$table}\")");
        $colNames = array_map(
            static fn ($col): string => '"' . str_replace('"', '""', $col->name) . '"',
            $columns
        );
        $colList = implode(', ', $colNames);

        DB::statement("DROP TABLE IF EXISTS \"{$tmpTable}\"");
        DB::statement($createSql);
        DB::statement("INSERT INTO \"{$tmpTable}\" ({$colList}) SELECT {$colList} FROM \"{$table}\"");
        DB::statement("DROP TABLE \"{$table}\"");
        DB::statement("ALTER TABLE \"{$tmpTable}\" RENAME TO \"{$table}\"");

        foreach ($indexes as $index) {
            if (!empty($index->sql)) {
                DB::statement($index->sql);
            }
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);
            return count($rows) > 0;
        }
        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list(\"{$table}\")");
            foreach ($rows as $row) {
                if (($row->name ?? null) === $indexName) {
                    return true;
                }
            }
        }
        return false;
    }
};
