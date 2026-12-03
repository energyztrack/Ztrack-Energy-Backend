<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    /**
     * Composite & sort indexes to sustain sub-150ms API latency at 10,000+ projects.
     */
    private array $indexes = [
        // Leads
        ['leads', ['current_stage', 'active_team', 'created_at'], 'leads_stage_team_created_idx', false],
        ['leads', ['tele_sales_id', 'next_follow_up_at'], 'leads_ts_next_followup_idx', false],
        ['leads', ['current_stage', 'next_follow_up_at'], 'leads_stage_next_followup_idx', false],
        ['leads', ['sales_executive_id', 'current_stage', 'scheduled_visit_date'], 'leads_exec_stage_visit_idx', false],
        ['leads', ['pincode', 'current_stage'], 'leads_pincode_stage_idx', false],

        // Projects
        ['projects', ['current_stage', 'active_team', 'updated_at'], 'projects_stage_team_updated_idx', false],
        ['projects', ['status', 'created_at'], 'projects_status_created_idx', false],
        ['projects', ['current_stage', 'created_at'], 'projects_stage_created_idx', false],
        ['projects', ['installer_id', 'current_stage'], 'projects_installer_stage_idx', false],
        ['projects', ['documentator_id', 'current_stage'], 'projects_doc_stage_idx', false],
        ['projects', ['subsidy_team_id', 'current_stage'], 'projects_subsidy_stage_idx', false],
        ['projects', ['collection_team_id', 'current_stage'], 'projects_collection_stage_idx', false],

        // Guarded integrity/lookup indexes
        ['project_equipment_serials', ['serial_number'], 'project_equipment_serials_serial_number_unique', true],
        ['project_equipment_serials', ['project_id', 'equipment_type'], 'proj_eq_serials_proj_type_idx', false],
        ['project_installer_proofs', ['project_id', 'proof_code'], 'proj_installer_proofs_uq', true],
        ['inventory_transactions', ['inventory_item_id', 'created_at'], 'inv_tx_item_created_idx', false],

        // Sort & filter indexes
        ['quotations', ['created_at'], 'quotations_created_at_idx', false],
        ['project_kyc_documents', ['created_at'], 'kyc_docs_created_at_idx', false],
        ['project_kyc_documents', ['verification_status', 'created_at'], 'kyc_docs_verify_created_idx', false],
        ['audit_logs', ['created_at'], 'audit_logs_created_at_idx', false],
    ];

    private array $newlyAdded = [
        ['leads', 'leads_stage_team_created_idx'],
        ['leads', 'leads_ts_next_followup_idx'],
        ['leads', 'leads_stage_next_followup_idx'],
        ['leads', 'leads_exec_stage_visit_idx'],
        ['projects', 'projects_stage_team_updated_idx'],
        ['projects', 'projects_status_created_idx'],
        ['projects', 'projects_stage_created_idx'],
        ['projects', 'projects_installer_stage_idx'],
        ['projects', 'projects_doc_stage_idx'],
        ['projects', 'projects_subsidy_stage_idx'],
        ['projects', 'projects_collection_stage_idx'],
        ['quotations', 'quotations_created_at_idx'],
        ['project_kyc_documents', 'kyc_docs_created_at_idx'],
        ['project_kyc_documents', 'kyc_docs_verify_created_idx'],
        ['audit_logs', 'audit_logs_created_at_idx'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as [$table, $columns, $indexName, $unique]) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            if ($this->indexOrColumnsExist($table, $columns, $indexName, $unique)) {
                continue;
            }

            Schema::table($table, function (Blueprint $tableBlueprint) use ($columns, $indexName, $unique) {
                if ($unique) {
                    $tableBlueprint->unique($columns, $indexName);
                } else {
                    $tableBlueprint->index($columns, $indexName);
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->newlyAdded as [$table, $indexName]) {
            if (!Schema::hasTable($table) || !$this->indexNameExists($table, $indexName)) {
                continue;
            }

            Schema::table($table, function (Blueprint $tableBlueprint) use ($indexName) {
                $tableBlueprint->dropIndex($indexName);
            });
        }
    }

    private function indexOrColumnsExist(string $table, array $columns, string $indexName, bool $unique): bool
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $list = DB::select("PRAGMA index_list('{$table}')");
            foreach ($list as $idx) {
                $name = $idx->name ?? '';
                if ($name === $indexName) {
                    return true;
                }
                if ($unique && !(bool) ($idx->unique ?? 0)) {
                    continue;
                }
                $info = DB::select("PRAGMA index_info('{$name}')");
                usort($info, fn ($a, $b) => ($a->seqno ?? 0) <=> ($b->seqno ?? 0));
                $idxCols = array_map(fn ($col) => $col->name ?? '', $info);
                if ($idxCols === $columns) {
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
                $grouped[$name]['unique'] = !((bool) ($row->Non_unique ?? 1));
                $grouped[$name]['cols'][(int) ($row->Seq_in_index ?? 0)] = $row->Column_name ?? '';
            }

            foreach ($grouped as $meta) {
                if ($unique && !$meta['unique']) {
                    continue;
                }
                ksort($meta['cols']);
                if (array_values($meta['cols']) === $columns) {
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
            $list = DB::select("PRAGMA index_list('{$table}')");
            foreach ($list as $idx) {
                if (($idx->name ?? '') === $indexName) {
                    return true;
                }
            }

            return false;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);

            return !empty($rows);
        }

        return false;
    }
};
