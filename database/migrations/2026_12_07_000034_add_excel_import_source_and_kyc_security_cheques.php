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
        $driver = DB::getDriverName();

        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'source')) {
            if ($driver === 'sqlite') {
                $this->rebuildSqliteLeadsSource(['website_form', 'tele_sales_call', 'excel_import']);
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE leads MODIFY COLUMN source ENUM('website_form', 'tele_sales_call', 'excel_import') NOT NULL DEFAULT 'tele_sales_call'");
            }
        }

        if (Schema::hasTable('project_kyc_documents')) {
            Schema::table('project_kyc_documents', function (Blueprint $table) {
                if (!Schema::hasColumn('project_kyc_documents', 'state_subsidy_security_cheque_r2_url')) {
                    $table->string('state_subsidy_security_cheque_r2_url', 500)
                        ->nullable()
                        ->after('consumer_signature_image_r2_url');
                }
                if (!Schema::hasColumn('project_kyc_documents', 'central_subsidy_security_cheque_r2_url')) {
                    $table->string('central_subsidy_security_cheque_r2_url', 500)
                        ->nullable()
                        ->after('state_subsidy_security_cheque_r2_url');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('project_kyc_documents')) {
            Schema::table('project_kyc_documents', function (Blueprint $table) {
                if (Schema::hasColumn('project_kyc_documents', 'central_subsidy_security_cheque_r2_url')) {
                    $table->dropColumn('central_subsidy_security_cheque_r2_url');
                }
                if (Schema::hasColumn('project_kyc_documents', 'state_subsidy_security_cheque_r2_url')) {
                    $table->dropColumn('state_subsidy_security_cheque_r2_url');
                }
            });
        }

        $driver = DB::getDriverName();
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'source')) {
            if ($driver === 'sqlite') {
                DB::table('leads')->where('source', 'excel_import')->update(['source' => 'tele_sales_call']);
                $this->rebuildSqliteLeadsSource(['website_form', 'tele_sales_call']);
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::table('leads')->where('source', 'excel_import')->update(['source' => 'tele_sales_call']);
                DB::statement("ALTER TABLE leads MODIFY COLUMN source ENUM('website_form', 'tele_sales_call') NOT NULL DEFAULT 'tele_sales_call'");
            }
        }
    }

    private function rebuildSqliteLeadsSource(array $enumValues): void
    {
        $table = 'leads';
        $tableRow = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        );
        if (!$tableRow || empty($tableRow->sql)) {
            return;
        }

        $tmpTable = 'leads__source_mig';
        $createSql = preg_replace(
            '/^(CREATE\s+TABLE\s+)(["`\[]?)leads(["`\]]?)/i',
            '$1"' . $tmpTable . '"',
            $tableRow->sql,
            1
        );

        $quotedList = implode(', ', array_map(
            static fn (string $val): string => "'" . str_replace("'", "''", $val) . "'",
            $enumValues
        ));

        $createSql = preg_replace(
            '/check\s*\(\s*["`\[]?source["`\]]?\s+in\s*\((?:[^()]|\([^)]*\))*\)\s*\)/i',
            "check (\"source\" in ({$quotedList}))",
            $createSql
        ) ?? $createSql;

        $indexes = DB::select(
            "SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL",
            [$table]
        );

        $columns = DB::select("PRAGMA table_info(\"{$table}\")");
        $colNames = [];
        foreach ($columns as $col) {
            $colNames[] = '"' . str_replace('"', '""', $col->name) . '"';
        }
        $colList = implode(', ', $colNames);

        DB::statement('PRAGMA foreign_keys = OFF');
        try {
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
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }
};
