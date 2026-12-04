<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $driver = DB::getDriverName();

        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'connection_type')) {
            if ($driver === 'sqlite') {
                $this->rebuildSqliteLeadsConnectionType(
                    ['residential', 'commercial', 'rwa_society'],
                    'residential',
                    "CASE WHEN \"connection_type\" = 'commercial' THEN 'commercial' WHEN \"connection_type\" IN ('rwa_society', 'rwa') THEN 'rwa_society' ELSE 'residential' END"
                );
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE leads MODIFY COLUMN connection_type VARCHAR(40) NOT NULL DEFAULT 'residential'");
                DB::table('leads')
                    ->whereIn('connection_type', ['domestic', 'single_phase', 'three_phase', 'five_phase'])
                    ->update(['connection_type' => 'residential']);
                DB::table('leads')
                    ->where('connection_type', 'rwa')
                    ->update(['connection_type' => 'rwa_society']);
                DB::table('leads')
                    ->whereNotIn('connection_type', ['residential', 'commercial', 'rwa_society'])
                    ->update(['connection_type' => 'residential']);
                DB::statement("ALTER TABLE leads MODIFY COLUMN connection_type ENUM('residential', 'commercial', 'rwa_society') NOT NULL DEFAULT 'residential'");
            }
        }

        if (Schema::hasTable('site_assessment_forms') && Schema::hasColumn('site_assessment_forms', 'onsite_consumer_json')) {
            $rows = DB::table('site_assessment_forms')
                ->select('id', 'onsite_consumer_json')
                ->whereNotNull('onsite_consumer_json')
                ->get();

            foreach ($rows as $row) {
                $decoded = is_string($row->onsite_consumer_json)
                    ? json_decode($row->onsite_consumer_json, true)
                    : (array) $row->onsite_consumer_json;

                if (!is_array($decoded) || !array_key_exists('site_connection_type', $decoded)) {
                    continue;
                }

                $normalized = match (strtolower(trim((string) $decoded['site_connection_type']))) {
                    'commercial' => 'commercial',
                    'rwa_society', 'rwa' => 'rwa_society',
                    default => 'residential',
                };

                if ($decoded['site_connection_type'] !== $normalized) {
                    $decoded['site_connection_type'] = $normalized;
                    DB::table('site_assessment_forms')
                        ->where('id', $row->id)
                        ->update(['onsite_consumer_json' => json_encode($decoded)]);
                }
            }
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'connection_type')) {
            if ($driver === 'sqlite') {
                $this->rebuildSqliteLeadsConnectionType(
                    ['single_phase', 'three_phase', 'domestic', 'commercial'],
                    'domestic',
                    "CASE WHEN \"connection_type\" = 'commercial' THEN 'commercial' WHEN \"connection_type\" = 'rwa_society' THEN 'three_phase' ELSE 'domestic' END"
                );
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE leads MODIFY COLUMN connection_type VARCHAR(40) NOT NULL DEFAULT 'domestic'");
                DB::table('leads')
                    ->where('connection_type', 'residential')
                    ->update(['connection_type' => 'domestic']);
                DB::table('leads')
                    ->where('connection_type', 'rwa_society')
                    ->update(['connection_type' => 'three_phase']);
                DB::table('leads')
                    ->whereNotIn('connection_type', ['single_phase', 'three_phase', 'domestic', 'commercial'])
                    ->update(['connection_type' => 'domestic']);
                DB::statement("ALTER TABLE leads MODIFY COLUMN connection_type ENUM('single_phase', 'three_phase', 'domestic', 'commercial') NOT NULL DEFAULT 'domestic'");
            }
        }
    }

    private function rebuildSqliteLeadsConnectionType(array $enumValues, string $defaultVal, string $selectExpr): void
    {
        $table = 'leads';
        $tableRow = DB::selectOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
            [$table]
        );
        if (!$tableRow || empty($tableRow->sql)) {
            return;
        }

        $tmpTable = 'leads__conn_mig';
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
            '/check\s*\(\s*["`\[]?connection_type["`\]]?\s+in\s*\((?:[^()]|\([^)]*\))*\)\s*\)/i',
            "check (\"connection_type\" in ({$quotedList}))",
            $createSql
        ) ?? $createSql;

        $createSql = preg_replace(
            '/("connection_type"(?:\([^()]*(?:\([^()]*\)[^()]*)*\)|[^,()])*\bdefault\s+)\'[^\']*\'/i',
            '$1\'' . $defaultVal . '\'',
            $createSql
        ) ?? $createSql;

        $indexes = DB::select(
            "SELECT name, sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL",
            [$table]
        );

        $columns = DB::select("PRAGMA table_info(\"{$table}\")");
        $colNames = [];
        $selectCols = [];
        foreach ($columns as $col) {
            $quoted = '"' . str_replace('"', '""', $col->name) . '"';
            $colNames[] = $quoted;
            $selectCols[] = $col->name === 'connection_type' ? "{$selectExpr} AS {$quoted}" : $quoted;
        }

        $colList = implode(', ', $colNames);
        $selectList = implode(', ', $selectCols);

        DB::statement('PRAGMA foreign_keys = OFF');
        try {
            DB::statement("DROP TABLE IF EXISTS \"{$tmpTable}\"");
            DB::statement($createSql);
            DB::statement("INSERT INTO \"{$tmpTable}\" ({$colList}) SELECT {$selectList} FROM \"{$table}\"");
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
