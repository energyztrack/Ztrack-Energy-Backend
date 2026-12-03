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
        if (!Schema::hasColumn('site_assessment_forms', 'onsite_consumer_json')) {
            Schema::table('site_assessment_forms', function (Blueprint $table) {
                $table->json('onsite_consumer_json')->nullable()->after('custom_fields_json');
            });
        }

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF');

            DB::statement(<<<'SQL'
                CREATE TABLE "leads_new" (
                    "id" integer not null primary key autoincrement,
                    "reference_no" varchar not null,
                    "source" varchar check ("source" in ('website_form', 'tele_sales_call')) not null default 'website_form',
                    "consumer_name" varchar not null,
                    "phone" varchar not null,
                    "email" varchar,
                    "address" text not null,
                    "city" varchar,
                    "state" varchar not null default 'UP',
                    "pincode" varchar not null,
                    "whatsapp_location_link" text,
                    "latitude" numeric,
                    "longitude" numeric,
                    "capacity_kw" numeric not null,
                    "panel_capacity_wp" integer,
                    "connection_type" varchar check ("connection_type" in ('single_phase', 'three_phase', 'domestic', 'commercial')) not null default 'domestic',
                    "system_type" varchar check ("system_type" in ('On-Grid', 'Off-Grid', 'Hybrid')) not null default 'On-Grid',
                    "property_type" varchar check ("property_type" in ('RESIDENTIAL', 'COMMERCIAL', 'RWA')) not null default 'RESIDENTIAL',
                    "payment_mode" varchar check ("payment_mode" in ('post_connection', 'pre_payment')) not null,
                    "current_stage" varchar check ("current_stage" in ('lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned', 'installers_onsite', 'documentation', 'subsidy_processing', 'subsidy_collection', 'closed', 'lost')) not null default 'lead',
                    "active_team" varchar check ("active_team" in ('tele_sales', 'sales_executive', 'installer', 'documentator', 'subsidy_team', 'collection_team', 'none')) not null default 'tele_sales',
                    "tele_sales_id" integer,
                    "sales_executive_id" integer,
                    "scheduled_visit_date" date,
                    "visit_slot" varchar,
                    "next_follow_up_at" datetime,
                    "follow_up_remarks" text,
                    "custom_fields_json" text,
                    "created_at" datetime,
                    "updated_at" datetime,
                    "deleted_at" datetime,
                    foreign key("tele_sales_id") references "users"("id") on delete set null,
                    foreign key("sales_executive_id") references "users"("id") on delete set null
                )
            SQL);

            DB::statement('INSERT INTO "leads_new" SELECT * FROM "leads"');
            DB::statement('DROP TABLE "leads"');
            DB::statement('ALTER TABLE "leads_new" RENAME TO "leads"');

            DB::statement('CREATE INDEX "leads_telesales_stage_idx" on "leads" ("tele_sales_id", "current_stage")');
            DB::statement('CREATE INDEX "leads_exec_visit_stage_idx" on "leads" ("sales_executive_id", "scheduled_visit_date", "current_stage")');
            DB::statement('CREATE INDEX "leads_pincode_stage_idx" on "leads" ("pincode", "current_stage")');
            DB::statement('CREATE INDEX "leads_payment_stage_idx" on "leads" ("payment_mode", "current_stage")');
            DB::statement('CREATE UNIQUE INDEX "leads_reference_no_unique" on "leads" ("reference_no")');
            DB::statement('CREATE INDEX "leads_phone_index" on "leads" ("phone")');
            DB::statement('CREATE INDEX "leads_pincode_index" on "leads" ("pincode")');
            DB::statement('CREATE INDEX "leads_current_stage_index" on "leads" ("current_stage")');
            DB::statement('CREATE INDEX "leads_active_team_index" on "leads" ("active_team")');
            DB::statement('CREATE INDEX "leads_scheduled_visit_date_index" on "leads" ("scheduled_visit_date")');

            DB::statement(<<<'SQL'
                CREATE TABLE "project_subsidy_and_collections_new" (
                    "id" integer not null primary key autoincrement,
                    "project_id" integer not null,
                    "central_app_no" varchar,
                    "central_subsidy_status" varchar check ("central_subsidy_status" in ('not_processed', 'pending', 'in_progress', 'disbursed', 'subsidy_disbursed', 'received')) not null default 'not_processed',
                    "central_portal_stage" varchar,
                    "central_expected_amount" numeric not null default '0',
                    "central_disbursed_amount" numeric not null default '0',
                    "central_received_amount" numeric not null default '0',
                    "central_pending_amount" numeric not null default '0',
                    "state_app_no" varchar,
                    "state_subsidy_status" varchar check ("state_subsidy_status" in ('not_processed', 'pending', 'in_progress', 'disbursed', 'subsidy_disbursed', 'received')) not null default 'not_processed',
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
                    "central_expected_amount", "central_received_amount", "central_pending_amount",
                    "state_app_no", "state_subsidy_status", "state_portal_stage",
                    "state_expected_amount", "state_received_amount", "state_pending_amount",
                    "collection_remarks", "reconciled_by_user_id", "reconciled_at", "updated_by_user_id",
                    "created_at", "updated_at"
                )
                SELECT
                    "id", "project_id",
                    "central_app_no", "central_subsidy_status", "central_portal_stage",
                    "central_expected_amount", "central_received_amount", "central_pending_amount",
                    "state_app_no", "state_subsidy_status", "state_portal_stage",
                    "state_expected_amount", "state_received_amount", "state_pending_amount",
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
            DB::statement("ALTER TABLE leads MODIFY COLUMN current_stage ENUM('lead','follow_up','tele_follow_up','reverted_follow_up','visit_assigned','installers_onsite','documentation','subsidy_processing','subsidy_collection','closed','lost') NOT NULL DEFAULT 'lead'");
            DB::statement("ALTER TABLE project_subsidy_and_collections MODIFY COLUMN central_subsidy_status ENUM('not_processed','pending','in_progress','disbursed','subsidy_disbursed','received') NOT NULL DEFAULT 'not_processed'");
            DB::statement("ALTER TABLE project_subsidy_and_collections MODIFY COLUMN state_subsidy_status ENUM('not_processed','pending','in_progress','disbursed','subsidy_disbursed','received') NOT NULL DEFAULT 'not_processed'");

            Schema::table('project_subsidy_and_collections', function (Blueprint $table) {
                if (!Schema::hasColumn('project_subsidy_and_collections', 'central_disbursed_amount')) {
                    $table->decimal('central_disbursed_amount', 12, 2)->default(0)->after('central_expected_amount');
                }
                if (!Schema::hasColumn('project_subsidy_and_collections', 'state_disbursed_amount')) {
                    $table->decimal('state_disbursed_amount', 12, 2)->default(0)->after('state_expected_amount');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('site_assessment_forms', 'onsite_consumer_json')) {
            Schema::table('site_assessment_forms', function (Blueprint $table) {
                $table->dropColumn('onsite_consumer_json');
            });
        }
    }
};
