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
            DB::statement('PRAGMA foreign_keys = OFF');

            DB::statement(<<<'SQL'
                CREATE TABLE "project_subsidy_and_collections_new" (
                    "id" integer not null primary key autoincrement,
                    "project_id" integer not null,
                    "central_app_no" varchar,
                    "central_subsidy_status" varchar check ("central_subsidy_status" in ('not_processed', 'pending', 'in_progress', 'disbursed', 'subsidy_disbursed', 'subsidy_reimbursed', 'received')) not null default 'not_processed',
                    "central_portal_stage" varchar,
                    "central_expected_amount" numeric not null default '0',
                    "central_disbursed_amount" numeric not null default '0',
                    "central_received_amount" numeric not null default '0',
                    "central_pending_amount" numeric not null default '0',
                    "state_app_no" varchar,
                    "state_subsidy_status" varchar check ("state_subsidy_status" in ('not_processed', 'pending', 'in_progress', 'disbursed', 'subsidy_disbursed', 'subsidy_reimbursed', 'received')) not null default 'not_processed',
                    "state_portal_stage" varchar,
                    "state_expected_amount" numeric not null default '0',
                    "state_disbursed_amount" numeric not null default '0',
                    "state_received_amount" numeric not null default '0',
                    "state_pending_amount" numeric not null default '0',
                    "collection_remarks" text,
                    "reconciled_by_user_id" integer,
                    "reconciled_at" datetime,
                    "updated_by_user_id" integer,
                    "created_at" datetime,
                    "updated_at" datetime,
                    foreign key("project_id") references "projects"("id") on delete cascade,
                    foreign key("reconciled_by_user_id") references "users"("id") on delete set null,
                    foreign key("updated_by_user_id") references "users"("id") on delete set null
                )
            SQL);

            DB::statement(<<<'SQL'
                INSERT INTO "project_subsidy_and_collections_new" (
                    "id", "project_id",
                    "central_app_no", "central_subsidy_status", "central_portal_stage",
                    "central_expected_amount", "central_disbursed_amount", "central_received_amount", "central_pending_amount",
                    "state_app_no", "state_subsidy_status", "state_portal_stage",
                    "state_expected_amount", "state_disbursed_amount", "state_received_amount", "state_pending_amount",
                    "collection_remarks", "reconciled_by_user_id", "reconciled_at", "updated_by_user_id",
                    "created_at", "updated_at"
                )
                SELECT
                    "id", "project_id",
                    "central_app_no", "central_subsidy_status", "central_portal_stage",
                    "central_expected_amount", "central_disbursed_amount", "central_received_amount", "central_pending_amount",
                    "state_app_no", "state_subsidy_status", "state_portal_stage",
                    "state_expected_amount", "state_disbursed_amount", "state_received_amount", "state_pending_amount",
                    "collection_remarks", "reconciled_by_user_id", "reconciled_at", "updated_by_user_id",
                    "created_at", "updated_at"
                FROM "project_subsidy_and_collections"
            SQL);

            DB::statement('DROP TABLE "project_subsidy_and_collections"');
            DB::statement('ALTER TABLE "project_subsidy_and_collections_new" RENAME TO "project_subsidy_and_collections"');

            DB::statement('CREATE UNIQUE INDEX "project_subsidy_and_collections_project_id_unique" on "project_subsidy_and_collections" ("project_id")');
            DB::statement('CREATE INDEX "project_subsidy_and_collections_central_app_no_index" on "project_subsidy_and_collections" ("central_app_no")');
            DB::statement('CREATE INDEX "project_subsidy_and_collections_central_subsidy_status_index" on "project_subsidy_and_collections" ("central_subsidy_status")');
            DB::statement('CREATE INDEX "project_subsidy_and_collections_state_app_no_index" on "project_subsidy_and_collections" ("state_app_no")');
            DB::statement('CREATE INDEX "project_subsidy_and_collections_state_subsidy_status_index" on "project_subsidy_and_collections" ("state_subsidy_status")');

            DB::statement('PRAGMA foreign_keys = ON');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE project_subsidy_and_collections MODIFY COLUMN central_subsidy_status ENUM('not_processed','pending','in_progress','disbursed','subsidy_disbursed','subsidy_reimbursed','received') NOT NULL DEFAULT 'not_processed'");
            DB::statement("ALTER TABLE project_subsidy_and_collections MODIFY COLUMN state_subsidy_status ENUM('not_processed','pending','in_progress','disbursed','subsidy_disbursed','subsidy_reimbursed','received') NOT NULL DEFAULT 'not_processed'");
        }
    }

    public function down(): void
    {
        // Non-destructive enum extension
    }
};
