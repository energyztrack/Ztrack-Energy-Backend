<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public $withinTransaction = false;

    private const SUB_ROLES = [
        'tele_sales',
        'sales_executive',
        'manager',
        'installer',
        'documentator',
        'subsidy_team',
        'collection_team',
    ];

    public function up(): void
    {
        $this->ensureUsersSubRoleSupportsAllSubRoles();
        $this->ensureManagerSpatieRoleAndPermissions();
    }

    public function down(): void
    {
        // Additive safety migration; keep roles and expanded sub_role values intact.
    }

    private function ensureUsersSubRoleSupportsAllSubRoles(): void
    {
        if (!Schema::hasTable('users') || !Schema::hasColumn('users', 'sub_role')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $tableRow = DB::selectOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'users'"
            );
            $createSql = $tableRow->sql ?? '';
            if ($createSql === '' || !preg_match('/check\s*\(\s*["`\[]?sub_role["`\]]?\s+in\s*\(([^)]+)\)/i', $createSql, $m)) {
                return;
            }

            $existingValues = array_map(
                static fn (string $v): string => trim($v, " \t\n\r\0\x0B'\""),
                explode(',', $m[1])
            );
            if (count(array_diff(self::SUB_ROLES, $existingValues)) === 0) {
                return;
            }

            $quotedList = implode(', ', array_map(
                static fn (string $val): string => "'" . str_replace("'", "''", $val) . "'",
                self::SUB_ROLES
            ));
            $tmpTable = 'users__subrole_mig';
            $rebuiltSql = preg_replace(
                '/^(CREATE\s+TABLE\s+)(["`\[]?)users(["`\]]?)/i',
                '$1"' . $tmpTable . '"',
                $createSql,
                1
            );
            $rebuiltSql = preg_replace(
                '/check\s*\(\s*["`\[]?sub_role["`\]]?\s+in\s*\((?:[^()]|\([^)]*\))*\)\s*\)/i',
                "check (\"sub_role\" in ({$quotedList}))",
                $rebuiltSql
            );

            $indexes = DB::select(
                "SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'users' AND sql IS NOT NULL"
            );
            $columns = DB::select('PRAGMA table_info("users")');
            $colList = implode(', ', array_map(
                static fn ($col): string => '"' . str_replace('"', '""', $col->name) . '"',
                $columns
            ));

            DB::statement('PRAGMA foreign_keys = OFF');
            try {
                DB::statement("DROP TABLE IF EXISTS \"{$tmpTable}\"");
                DB::statement($rebuiltSql);
                DB::statement("INSERT INTO \"{$tmpTable}\" ({$colList}) SELECT {$colList} FROM \"users\"");
                DB::statement('DROP TABLE "users"');
                DB::statement("ALTER TABLE \"{$tmpTable}\" RENAME TO \"users\"");
                foreach ($indexes as $index) {
                    if (!empty($index->sql)) {
                        DB::statement($index->sql);
                    }
                }
            } finally {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $column = DB::selectOne("SHOW COLUMNS FROM `users` LIKE 'sub_role'");
            $type = strtolower((string) ($column->Type ?? ''));
            if (str_starts_with($type, 'enum(')) {
                $missing = array_filter(
                    self::SUB_ROLES,
                    static fn (string $role): bool => !str_contains($type, "'{$role}'")
                );
                if (!empty($missing)) {
                    $enumList = implode(',', array_map(
                        static fn (string $val): string => "'{$val}'",
                        self::SUB_ROLES
                    ));
                    DB::statement("ALTER TABLE `users` MODIFY COLUMN `sub_role` ENUM({$enumList}) NULL DEFAULT NULL");
                }
            }
        }
    }

    private function ensureManagerSpatieRoleAndPermissions(): void
    {
        if (!Schema::hasTable('roles') || !Schema::hasTable('permissions')) {
            return;
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $managerPermissions = [
            'manager.projects.view',
            'manager.inventory.issue',
            'manager.installer.assign',
        ];

        foreach ($managerPermissions as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        foreach (array_merge(['super_admin', 'admin'], self::SUB_ROLES) as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $managerRole = Role::where('name', 'manager')->where('guard_name', 'web')->first();
        if ($managerRole) {
            $managerRole->givePermissionTo($managerPermissions);
        }

        foreach (['admin', 'super_admin'] as $adminRoleName) {
            $adminRole = Role::where('name', $adminRoleName)->where('guard_name', 'web')->first();
            if ($adminRole) {
                $adminRole->givePermissionTo($managerPermissions);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
