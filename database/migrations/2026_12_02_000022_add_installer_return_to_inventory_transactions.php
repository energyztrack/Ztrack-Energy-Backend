<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $tableRow = DB::selectOne("select sql from sqlite_master where type = 'table' and name = 'inventory_transactions'");
            if (!$tableRow || str_contains($tableRow->sql, 'installer_return')) {
                return;
            }

            $indexes = DB::select("select sql from sqlite_master where type = 'index' and tbl_name = 'inventory_transactions' and sql is not null");
            $newSql = str_replace("'damaged_return')", "'damaged_return', 'installer_return')", $tableRow->sql);
            if (!str_contains($newSql, 'installer_return')) {
                throw new RuntimeException('Unable to add installer_return to inventory_transactions CHECK constraint.');
            }
            $newSql = preg_replace(
                '/^CREATE TABLE\s+"?inventory_transactions"?/i',
                'CREATE TABLE "inventory_transactions__new"',
                $newSql,
                1
            );

            $this->rebuildSqliteInventoryTransactions($newSql, $indexes);
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                "ALTER TABLE inventory_transactions MODIFY transaction_type ENUM('resupply_in','installer_out','admin_adjustment','damaged_return','installer_return') NOT NULL"
            );
        }
    }

    public function down(): void
    {
        DB::table('inventory_transactions')
            ->where('transaction_type', 'installer_return')
            ->update(['transaction_type' => 'admin_adjustment']);

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $tableRow = DB::selectOne("select sql from sqlite_master where type = 'table' and name = 'inventory_transactions'");
            if (!$tableRow || !str_contains($tableRow->sql, 'installer_return')) {
                return;
            }

            $indexes = DB::select("select sql from sqlite_master where type = 'index' and tbl_name = 'inventory_transactions' and sql is not null");
            $newSql = str_replace(", 'installer_return')", ')', $tableRow->sql);
            $newSql = preg_replace(
                '/^CREATE TABLE\s+"?inventory_transactions"?/i',
                'CREATE TABLE "inventory_transactions__new"',
                $newSql,
                1
            );

            $this->rebuildSqliteInventoryTransactions($newSql, $indexes);
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                "ALTER TABLE inventory_transactions MODIFY transaction_type ENUM('resupply_in','installer_out','admin_adjustment','damaged_return') NOT NULL"
            );
        }
    }

    private function rebuildSqliteInventoryTransactions(string $newTableSql, array $indexes): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');
        try {
            DB::statement($newTableSql);
            DB::statement('INSERT INTO "inventory_transactions__new" SELECT * FROM "inventory_transactions"');
            DB::statement('DROP TABLE "inventory_transactions"');
            DB::statement('ALTER TABLE "inventory_transactions__new" RENAME TO "inventory_transactions"');

            foreach ($indexes as $index) {
                DB::statement($index->sql);
            }
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }
};
