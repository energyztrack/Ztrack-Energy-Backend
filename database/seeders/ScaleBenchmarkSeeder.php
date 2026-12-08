<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class ScaleBenchmarkSeeder extends Seeder
{
    private const BATCH_SIZE = 500;

    private const PINCODES = [
        '201001' => ['city' => 'Ghaziabad', 'lat' => 28.6692, 'lng' => 77.4538],
        '244302' => ['city' => 'Sambhal',   'lat' => 28.5844, 'lng' => 78.5718],
        '244001' => ['city' => 'Moradabad', 'lat' => 28.8386, 'lng' => 78.7733],
        '226001' => ['city' => 'Lucknow',   'lat' => 26.8467, 'lng' => 80.9462],
    ];

    public function run(): void
    {
        $startedAt = microtime(true);

        if (DB::table('roles')->count() === 0) {
            $this->call(RolePermissionSeeder::class);
        }
        if (DB::table('inventory_items')->count() === 0) {
            $this->call(InventorySeeder::class);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->purgePreviousScaleRows();

        $now = now()->format('Y-m-d H:i:s');
        $rolesByName = DB::table('roles')->pluck('id', 'name')->all();

        $staff = $this->seedStaffUsers($rolesByName, $now);
        $this->seedConsumersAndProjects($staff, $now);

        $elapsed = round(microtime(true) - $startedAt, 3);
        if ($this->command) {
            $this->command->info(sprintf(
                'ScaleBenchmarkSeeder seeded 200 staff users & 2,000 consumers in %.3fs.',
                $elapsed
            ));
        }
    }

    private function purgePreviousScaleRows(): void
    {
        $scaleLeadIds = DB::table('leads')
            ->where('reference_no', 'like', 'ZTL-SCL-%')
            ->pluck('id')
            ->all();

        if (!empty($scaleLeadIds)) {
            $scaleProjectIds = DB::table('projects')
                ->whereIn('lead_id', $scaleLeadIds)
                ->pluck('id')
                ->all();

            foreach (array_chunk($scaleProjectIds, 500) as $chunk) {
                DB::table('project_subsidy_and_collections')->whereIn('project_id', $chunk)->delete();
                DB::table('project_installer_proofs')->whereIn('project_id', $chunk)->delete();
                DB::table('project_equipment_serials')->whereIn('project_id', $chunk)->delete();
                DB::table('inventory_transactions')->whereIn('project_id', $chunk)->delete();
                DB::table('consumer_detail_discrepancies')->whereIn('project_id', $chunk)->delete();
                DB::table('project_kyc_documents')->whereIn('project_id', $chunk)->delete();
                DB::table('site_assessment_forms')->whereIn('project_id', $chunk)->delete();
                DB::table('projects')->whereIn('id', $chunk)->delete();
            }

            foreach (array_chunk($scaleLeadIds, 500) as $chunk) {
                DB::table('quotations')->whereIn('lead_id', $chunk)->delete();
                DB::table('site_visits')->whereIn('lead_id', $chunk)->delete();
                DB::table('lead_follow_ups')->whereIn('lead_id', $chunk)->delete();
                DB::table('leads')->whereIn('id', $chunk)->delete();
            }
        }

        $scaleUserIds = DB::table('users')
            ->where('email', 'like', '%@scale.ztrack.test')
            ->pluck('id')
            ->all();

        if (!empty($scaleUserIds)) {
            foreach (array_chunk($scaleUserIds, 500) as $chunk) {
                DB::table('model_has_roles')
                    ->where('model_type', 'App\\Models\\User')
                    ->whereIn('model_id', $chunk)
                    ->delete();
                DB::table('employee_profiles')->whereIn('user_id', $chunk)->delete();
                DB::table('users')->whereIn('id', $chunk)->delete();
            }
        }
    }

    /**
     * @param array<string, int|string> $rolesByName
     * @return array<string, int[]>
     */
    private function seedStaffUsers(array $rolesByName, string $now): array
    {
        $passwordHash = Hash::make('Ztrack@123');
        $pincodeKeys = array_keys(self::PINCODES);

        $specs = [
            ['role' => 'super_admin', 'sub_role' => null, 'sup' => 0, 'reg' => 2, 'dept' => 'Executive Governance', 'desig' => 'Super Administrator', 'max_visits' => 0],
            ['role' => 'admin', 'sub_role' => null, 'sup' => 0, 'reg' => 5, 'dept' => 'Operations Administration', 'desig' => 'Operations Admin', 'max_visits' => 0],
            ['role' => 'employee', 'sub_role' => 'manager', 'sup' => 0, 'reg' => 8, 'dept' => 'Operations & Dispatch', 'desig' => 'Operations Manager', 'max_visits' => 20],
            ['role' => 'employee', 'sub_role' => 'tele_sales', 'sup' => 5, 'reg' => 30, 'dept' => 'Sales & Lead Desk', 'desig' => 'Tele-Sales Executive', 'max_visits' => 15],
            ['role' => 'employee', 'sub_role' => 'sales_executive', 'sup' => 5, 'reg' => 35, 'dept' => 'Field Sales', 'desig' => 'Field Sales Executive', 'max_visits' => 8],
            ['role' => 'employee', 'sub_role' => 'installer', 'sup' => 0, 'reg' => 60, 'dept' => 'EPC Installation', 'desig' => 'Solar Field Installer', 'max_visits' => 4],
            ['role' => 'employee', 'sub_role' => 'documentator', 'sup' => 3, 'reg' => 17, 'dept' => 'Documentation', 'desig' => 'Compliance Officer', 'max_visits' => 12],
            ['role' => 'employee', 'sub_role' => 'subsidy_team', 'sup' => 2, 'reg' => 13, 'dept' => 'PM Surya Ghar & State Subsidy', 'desig' => 'Subsidy Specialist', 'max_visits' => 12],
            ['role' => 'employee', 'sub_role' => 'collection_team', 'sup' => 2, 'reg' => 13, 'dept' => 'Finance & Collections', 'desig' => 'Collection Officer', 'max_visits' => 12],
        ];

        $userRows = [];
        $metaList = [];
        $seq = 1;
        $installerPinCounter = 1001;

        foreach ($specs as $spec) {
            $totalForSpec = $spec['sup'] + $spec['reg'];
            for ($i = 1; $i <= $totalForSpec; $i++) {
                $isSup = $i <= $spec['sup'];
                $roleKey = $spec['sub_role'] ?? $spec['role'];
                $email = sprintf('scl.%s.%03d@scale.ztrack.test', str_replace('_', '', $roleKey), $i);
                $phone = sprintf('88000%05d', $seq);
                $customId = sprintf('SCL-%04d', $seq);
                $label = ucwords(str_replace('_', ' ', $roleKey)) . ($isSup ? ' Sup' : '') . " #{$i}";

                $pinHash = null;
                if ($spec['sub_role'] === 'installer') {
                    $pin = str_pad((string) $installerPinCounter++, 4, '0', STR_PAD_LEFT);
                    $pinHash = password_hash($pin, PASSWORD_BCRYPT, ['cost' => 4]);
                }

                $userRows[] = [
                    'custom_id' => $customId,
                    'name' => $label,
                    'email' => $email,
                    'phone' => $phone,
                    'password' => $passwordHash,
                    'pin_hash' => $pinHash,
                    'role' => $spec['role'],
                    'sub_role' => $spec['sub_role'],
                    'is_supervisor' => $isSup ? 1 : 0,
                    'preferred_language' => ($spec['sub_role'] === 'installer' && $i % 2 === 0) ? 'hi' : 'en',
                    'is_active' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $assignedPincodes = [
                    $pincodeKeys[($seq - 1) % 4],
                    $pincodeKeys[$seq % 4],
                ];

                $metaList[] = [
                    'email' => $email,
                    'role_name' => $roleKey,
                    'role_group' => $isSup ? "{$roleKey}_sup" : $roleKey,
                    'is_employee' => $spec['role'] === 'employee',
                    'employee_code' => sprintf('ZEMP-SCL-%04d', $seq),
                    'assigned_pincodes' => json_encode(array_values(array_unique($assignedPincodes))),
                    'max_daily_visits' => $spec['max_visits'],
                    'designation' => ($isSup ? 'Supervisor - ' : '') . $spec['desig'],
                    'department' => $spec['dept'],
                ];

                $seq++;
            }
        }

        $this->insertInBatches('users', $userRows);

        $idByEmail = DB::table('users')
            ->where('email', 'like', '%@scale.ztrack.test')
            ->pluck('id', 'email')
            ->all();

        $profileRows = [];
        $modelRoleRows = [];
        $staffBuckets = [];
        $joiningDate = now()->subMonths(6)->toDateString();

        foreach ($metaList as $meta) {
            $userId = (int) $idByEmail[$meta['email']];
            $staffBuckets[$meta['role_name']][] = $userId;
            $staffBuckets[$meta['role_group']][] = $userId;

            if (isset($rolesByName[$meta['role_name']])) {
                $modelRoleRows[] = [
                    'role_id' => (int) $rolesByName[$meta['role_name']],
                    'model_type' => 'App\\Models\\User',
                    'model_id' => $userId,
                ];
            }

            if ($meta['is_employee']) {
                $profileRows[] = [
                    'user_id' => $userId,
                    'employee_code' => $meta['employee_code'],
                    'assigned_pincodes' => $meta['assigned_pincodes'],
                    'max_daily_visits' => $meta['max_daily_visits'],
                    'designation' => $meta['designation'],
                    'department' => $meta['department'],
                    'joining_date' => $joiningDate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $this->insertInBatches('model_has_roles', $modelRoleRows);
        $this->insertInBatches('employee_profiles', $profileRows);

        return $staffBuckets;
    }

    /**
     * @param array<string, int[]> $staff
     */
    private function seedConsumersAndProjects(array $staff, string $now): void
    {
        $pincodeKeys = array_keys(self::PINCODES);
        $connTypes = ['residential', 'commercial', 'rwa_society'];
        $propTypes = ['residential' => 'RESIDENTIAL', 'commercial' => 'COMMERCIAL', 'rwa_society' => 'RWA'];
        $roofTypes = ['rcc_flat', 'metallic_shed', 'elevated_rcc'];
        $proofCodes = ['clamp_tightness', 'mc4_connector_panel', 'inverter_make_type', 'earthing_pit_connection'];

        $teleAgents = $staff['tele_sales'] ?? [];
        $execAgents = $staff['sales_executive'] ?? [];
        $managers = $staff['manager'] ?? [];
        $installers = $staff['installer'] ?? [];
        $docs = $staff['documentator'] ?? [];
        $subsidyUsers = $staff['subsidy_team'] ?? [];
        $collectors = $staff['collection_team'] ?? [];
        $actorId = $staff['admin'][0] ?? $managers[0] ?? 1;

        // Ensure abundant warehouse stock for 800 projects receiving materials/serials
        $inventoryItems = DB::table('inventory_items')->get()->keyBy('category');
        $panelItem = $inventoryItems->get('solar_panel') ?? DB::table('inventory_items')->first();
        $inverterItem = $inventoryItems->get('solar_inverter') ?? $panelItem;
        $loggerItem = $inventoryItems->get('data_logger') ?? $panelItem;

        if ($panelItem && (int) $panelItem->available_quantity < 10000) {
            DB::table('inventory_items')->where('id', $panelItem->id)->update(['available_quantity' => 50000]);
        }
        if ($inverterItem && (int) $inverterItem->available_quantity < 5000) {
            DB::table('inventory_items')->where('id', $inverterItem->id)->update(['available_quantity' => 10000]);
        }
        if ($loggerItem && (int) $loggerItem->available_quantity < 5000) {
            DB::table('inventory_items')->where('id', $loggerItem->id)->update(['available_quantity' => 10000]);
        }

        // Exact 2,000 consumer breakdown:
        // 600 tele_sales leads (lead / follow_up / reverted_follow_up)
        // 350 visit_assigned
        // 250 manager_review
        // 300 installers_onsite
        // 200 documentation
        // 150 subsidy_processing
        // 150 subsidy_collection (75) + closed (75)
        $stagePlan = [];
        for ($i = 0; $i < 600; $i++) {
            $subStage = $i < 350 ? 'lead' : ($i < 480 ? 'follow_up' : 'reverted_follow_up');
            $stagePlan[] = ['stage' => $subStage, 'team' => 'tele_sales', 'has_project' => false];
        }
        for ($i = 0; $i < 350; $i++) {
            $stagePlan[] = ['stage' => 'visit_assigned', 'team' => 'sales_executive', 'has_project' => false];
        }
        for ($i = 0; $i < 250; $i++) {
            $stagePlan[] = ['stage' => 'manager_review', 'team' => 'manager', 'has_project' => true];
        }
        for ($i = 0; $i < 300; $i++) {
            $stagePlan[] = ['stage' => 'installers_onsite', 'team' => 'installer', 'has_project' => true];
        }
        for ($i = 0; $i < 200; $i++) {
            $stagePlan[] = ['stage' => 'documentation', 'team' => 'documentator', 'has_project' => true];
        }
        for ($i = 0; $i < 150; $i++) {
            $stagePlan[] = ['stage' => 'subsidy_processing', 'team' => 'subsidy_team', 'has_project' => true];
        }
        for ($i = 0; $i < 75; $i++) {
            $stagePlan[] = ['stage' => 'subsidy_collection', 'team' => 'collection_team', 'has_project' => true];
        }
        for ($i = 0; $i < 75; $i++) {
            $stagePlan[] = ['stage' => 'closed', 'team' => 'none', 'has_project' => true];
        }

        $leadRows = [];
        $leadMeta = [];
        $todayDate = now()->toDateString();
        $nextWeekDate = now()->addDays(7)->toDateString();

        foreach ($stagePlan as $idx => $plan) {
            $n = $idx + 1;
            $pin = $pincodeKeys[$idx % 4];
            $geo = self::PINCODES[$pin];
            $connType = $connTypes[$idx % 3];
            $propType = $propTypes[$connType];

            // Mix of <= 3.00 kW (post_connection) and > 3.00 kW (pre_payment)
            $kwOptions = [2.00, 3.00, 5.00, 8.00, 10.00];
            $kw = $kwOptions[$idx % 5];
            if ($connType === 'commercial') {
                $kw = 10.00;
            } elseif ($connType === 'rwa_society') {
                $kw = 25.00;
            }
            $paymentMode = $kw <= 3.00 ? 'post_connection' : 'pre_payment';

            $stage = $plan['stage'];
            $source = ($idx % 3 === 0) ? 'excel_import' : 'website_form';

            $teleId = $teleAgents[$idx % count($teleAgents)];
            $claimedAt = $now;
            // Leave ~180 website_form leads unclaimed in Website Data pool
            if ($stage === 'lead' && $source === 'website_form' && ($idx % 2 === 0)) {
                $teleId = null;
                $claimedAt = null;
            }

            $execId = ($stage === 'lead' || $stage === 'follow_up' || $stage === 'reverted_follow_up')
                ? null
                : $execAgents[$idx % count($execAgents)];

            $refNo = sprintf('ZTL-SCL-%05d', $n);
            $lat = round($geo['lat'] + (($idx % 20) * 0.0005), 6);
            $lng = round($geo['lng'] + (($idx % 20) * 0.0005), 6);
            $phone = sprintf('91%08d', $n);

            $leadRows[] = [
                'reference_no' => $refNo,
                'source' => $source,
                'consumer_name' => sprintf('UP Solar Consumer %04d', $n),
                'phone' => $phone,
                'ca_number' => $plan['has_project'] ? sprintf('UPPCL-%08d', 40000000 + $n) : null,
                'email' => sprintf('consumer%04d@example.test', $n),
                'address' => sprintf('Plot %d, Sector %d, %s', ($n % 120) + 1, ($n % 30) + 1, $geo['city']),
                'city' => $geo['city'],
                'state' => 'UP',
                'pincode' => $pin,
                'whatsapp_location_link' => sprintf('https://maps.google.com/?q=%.6f,%.6f', $lat, $lng),
                'latitude' => $lat,
                'longitude' => $lng,
                'capacity_kw' => $kw,
                'panel_capacity_wp' => 550,
                'connection_type' => $connType,
                'system_type' => 'On-Grid',
                'property_type' => $propType,
                'payment_mode' => $paymentMode,
                'current_stage' => $stage,
                'active_team' => $plan['team'],
                'tele_sales_id' => $teleId,
                'claimed_at' => $claimedAt,
                'sales_executive_id' => $execId,
                'scheduled_visit_date' => $execId ? $todayDate : null,
                'visit_slot' => $execId ? '11:00 AM - 01:00 PM' : null,
                'next_follow_up_at' => in_array($stage, ['follow_up', 'reverted_follow_up'], true) ? $now : null,
                'follow_up_remarks' => in_array($stage, ['follow_up', 'reverted_follow_up'], true) ? 'Requested subsidy breakdown call' : null,
                'remark' => "Scale seed {$kw}kW {$connType} ({$geo['city']})",
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $leadMeta[$refNo] = [
                'index' => $idx,
                'n' => $n,
                'stage' => $stage,
                'team' => $plan['team'],
                'has_project' => $plan['has_project'],
                'kw' => $kw,
                'prop_type' => $propType,
                'conn_type' => $connType,
                'city' => $geo['city'],
                'pin' => $pin,
                'lat' => $lat,
                'lng' => $lng,
                'phone' => $phone,
                'tele_id' => $teleId ?? $teleAgents[0],
                'exec_id' => $execId ?? $execAgents[0],
                'ca_number' => sprintf('UPPCL-%08d', 40000000 + $n),
                'consumer_name' => sprintf('UP Solar Consumer %04d', $n),
                'address' => sprintf('Plot %d, Sector %d, %s', ($n % 120) + 1, ($n % 30) + 1, $geo['city']),
            ];
        }

        $this->insertInBatches('leads', $leadRows);

        $leadIdsByRef = DB::table('leads')
            ->where('reference_no', 'like', 'ZTL-SCL-%')
            ->pluck('id', 'reference_no')
            ->all();

        $followUpRows = [];
        $siteVisitRows = [];
        $quotationRows = [];
        $projectRows = [];
        $projectMetaByCode = [];
        $projSeq = 1;

        foreach ($leadMeta as $refNo => $m) {
            $leadId = (int) $leadIdsByRef[$refNo];
            $m['lead_id'] = $leadId;

            if (in_array($m['stage'], ['follow_up', 'reverted_follow_up'], true)) {
                $followUpRows[] = [
                    'lead_id' => $leadId,
                    'reverted_by' => $m['exec_id'],
                    'assigned_to' => $m['tele_id'],
                    'callback_date' => $nextWeekDate,
                    'remarks' => 'Customer requested callback after family review',
                    'reason' => ($m['n'] % 2 === 0) ? 'price_concern' : 'need_time',
                    'status' => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($m['stage'] === 'visit_assigned' || $m['has_project']) {
                $siteVisitRows[] = [
                    'lead_id' => $leadId,
                    'sales_executive_id' => $m['exec_id'],
                    'executive_selfie_r2_url' => "https://media.scale.ztrack.test/visits/{$leadId}/selfie.webp",
                    'visit_lat' => $m['lat'],
                    'visit_lng' => $m['lng'],
                    'latitude' => $m['lat'],
                    'longitude' => $m['lng'],
                    'location_map_url' => sprintf('https://maps.google.com/?q=%.6f,%.6f', $m['lat'], $m['lng']),
                    'stamped_at' => $now,
                    'visited_at' => $now,
                    'visit_outcome' => $m['has_project'] ? 'agreed_proceed' : 'pending',
                    'remarks' => 'On-site rooftop verification completed',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $rate = 54000;
                $base = $m['kw'] * $rate;
                $gst = round($base * 0.089, 2);
                $centralSub = $m['conn_type'] === 'residential' ? ($m['kw'] <= 2 ? 60000 : 78000) : 0;
                $stateSub = $m['conn_type'] === 'residential' ? 30000 : 0;
                $net = max(0, $base + $gst - $centralSub - $stateSub);

                $quotationRows[] = [
                    'quote_number' => sprintf('ZTQ-SCL-%05d', $m['n']),
                    'lead_id' => $leadId,
                    'project_id' => null,
                    'created_by_user_id' => $m['exec_id'],
                    'generated_stage' => 'on_site_executive',
                    'capacity_kw' => $m['kw'],
                    'panel_capacity_wp' => 550,
                    'no_of_modules' => (int) ceil(($m['kw'] * 1000) / 550),
                    'inverter_capacity' => sprintf('%.0f kW', $m['kw']),
                    'system_type' => 'On-Grid',
                    'quote_for' => $m['prop_type'],
                    'state' => 'UP',
                    'rate' => $rate,
                    'base_amount' => $base,
                    'gst_amount' => $gst,
                    'central_subsidy_est' => $centralSub,
                    'state_subsidy_est' => $stateSub,
                    'net_payable' => $net,
                    'pdf_r2_url' => "https://media.scale.ztrack.test/quotations/ZTQ-SCL-{$m['n']}.pdf",
                    'shared_via_whatsapp' => 1,
                    'whatsapp_shared_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($m['has_project']) {
                $projectCode = sprintf('ZTR-SCL-%05d', $projSeq++);
                $stage = $m['stage'];
                $mgrId = $managers[$m['index'] % count($managers)];
                $instId = $stage === 'manager_review' ? null : $installers[$m['index'] % count($installers)];
                $docId = in_array($stage, ['documentation', 'subsidy_processing', 'subsidy_collection', 'closed'], true)
                    ? $docs[$m['index'] % count($docs)]
                    : null;
                $subId = in_array($stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true)
                    ? $subsidyUsers[$m['index'] % count($subsidyUsers)]
                    : null;
                $colId = in_array($stage, ['subsidy_collection', 'closed'], true)
                    ? $collectors[$m['index'] % count($collectors)]
                    : null;

                $status = match ($stage) {
                    'manager_review' => 'upcoming',
                    'closed' => 'completed',
                    default => 'undergoing',
                };

                $hasWiringVideo = in_array($stage, ['documentation', 'subsidy_processing', 'subsidy_collection', 'closed'], true);

                $projectRows[] = [
                    'project_code' => $projectCode,
                    'lead_id' => $leadId,
                    'approved_quote_id' => null,
                    'tele_sales_id' => $m['tele_id'],
                    'sales_executive_id' => $m['exec_id'],
                    'manager_id' => $stage === 'manager_review' ? null : $mgrId,
                    'installer_id' => $instId,
                    'documentator_id' => $docId,
                    'subsidy_team_id' => $subId,
                    'collection_team_id' => $colId,
                    'current_stage' => $stage,
                    'active_team' => $m['team'],
                    'status' => $status,
                    'total_value' => $m['kw'] * 54000,
                    'estimated_completion' => $nextWeekDate,
                    'installation_started_at' => $instId ? $now : null,
                    'installation_completed_at' => $hasWiringVideo ? $now : null,
                    'installer_checklist_verified_at' => $hasWiringVideo ? $now : null,
                    'installer_checklist_verified_by' => $hasWiringVideo ? $instId : null,
                    'wiring_video_r2_url' => $hasWiringVideo ? "https://media.scale.ztrack.test/projects/{$projectCode}/wiring.mp4" : null,
                    'wiring_video_lat' => $hasWiringVideo ? $m['lat'] : null,
                    'wiring_video_lng' => $hasWiringVideo ? $m['lng'] : null,
                    'wiring_video_captured_at' => $hasWiringVideo ? $now : null,
                    'documentation_completed_at' => in_array($stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true) ? $now : null,
                    'subsidy_collected_at' => $stage === 'closed' ? $now : null,
                    'closed_at' => $stage === 'closed' ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $m['project_code'] = $projectCode;
                $m['mgr_id'] = $mgrId;
                $m['inst_id'] = $instId ?? $installers[0];
                $m['roof_type'] = $roofTypes[$m['index'] % 3];
                $projectMetaByCode[$projectCode] = $m;
            }
        }

        $this->insertInBatches('lead_follow_ups', $followUpRows);
        $this->insertInBatches('site_visits', $siteVisitRows);
        $this->insertInBatches('quotations', $quotationRows);
        $this->insertInBatches('projects', $projectRows);

        $projectIdsByCode = DB::table('projects')
            ->where('project_code', 'like', 'ZTR-SCL-%')
            ->pluck('id', 'project_code')
            ->all();

        $safRows = [];
        $kycRows = [];
        $discrepancyRows = [];
        $serialRows = [];
        $proofRows = [];
        $invTxRows = [];
        $subsidyRows = [];

        $panelBalance = (int) ($panelItem->available_quantity ?? 50000);
        $panelId = (int) ($panelItem->id ?? 1);
        $inverterId = (int) ($inverterItem->id ?? $panelId);
        $loggerId = (int) ($loggerItem->id ?? $panelId);
        $managerReviewCounter = 0;

        foreach ($projectMetaByCode as $code => $m) {
            $projectId = (int) $projectIdsByCode[$code];
            $stage = $m['stage'];

            $hasMismatch = false;
            if ($stage === 'manager_review') {
                $managerReviewCounter++;
                // ~15% intentional Consumer Detail Discrepancy PDFs in manager_review (38 / 250 = 15.2%)
                $hasMismatch = ($managerReviewCounter % 20) < 3;
            }

            $onsiteName = $hasMismatch ? ($m['consumer_name'] . ' Verma') : $m['consumer_name'];
            $onsiteAddr = $hasMismatch ? ($m['address'] . ' (Phase 2)') : $m['address'];

            $safRows[] = [
                'lead_id' => $m['lead_id'],
                'project_id' => $projectId,
                'filled_by_user_id' => $m['exec_id'],
                'date_of_dev_done' => $todayDate,
                'client_name' => $onsiteName,
                'ca_number' => $m['ca_number'],
                'state_name' => 'UP',
                'location' => $onsiteAddr,
                'no_of_floors' => ($m['n'] % 3) + 1,
                'project_capacity' => $m['kw'],
                'no_of_modules' => (int) ceil(($m['kw'] * 1000) / 550),
                'module_wp' => 550,
                'inverter_capacity' => sprintf('%.0f kW', $m['kw']),
                'inverter_make' => 'Sungrow',
                'module_make' => 'Tata Power Solar',
                'roof_type' => $m['roof_type'],
                'onsite_consumer_json' => json_encode([
                    'site_consumer_name' => $onsiteName,
                    'site_phone' => $m['phone'],
                    'site_address' => $onsiteAddr,
                    'site_connection_type' => $m['conn_type'],
                ]),
                'assessment_pdf_r2_url' => "https://media.scale.ztrack.test/assessments/{$code}.pdf",
                'location_map_url' => sprintf('https://maps.google.com/?q=%.6f,%.6f', $m['lat'], $m['lng']),
                'stamped_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $hasCompiled = in_array($stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true);
            $kycRows[] = [
                'lead_id' => $m['lead_id'],
                'project_id' => $projectId,
                'uploaded_by_user_id' => $m['exec_id'],
                'aadhaar_front_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/aadhaar_f.webp",
                'aadhaar_back_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/aadhaar_b.webp",
                'pan_front_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/pan.webp",
                'cancelled_cheque_image_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/cheque.webp",
                'electricity_bill_pdf_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/bill.pdf",
                'vendor_customer_agreement_pdf_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/agreement.pdf",
                'installation_site_image_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/site.webp",
                'consumer_signature_image_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/sig.png",
                'state_subsidy_security_cheque_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/state_chq.webp",
                'central_subsidy_security_cheque_r2_url' => "https://media.scale.ztrack.test/kyc/{$code}/central_chq.webp",
                'documentator_compiled_pdf_r2_url' => $hasCompiled ? "https://media.scale.ztrack.test/docs/{$code}/compiled.pdf" : null,
                'notary_document_pdf_r2_url' => $hasCompiled ? "https://media.scale.ztrack.test/docs/{$code}/notary.pdf" : null,
                'latitude' => $m['lat'],
                'longitude' => $m['lng'],
                'location_map_url' => sprintf('https://maps.google.com/?q=%.6f,%.6f', $m['lat'], $m['lng']),
                'stamped_at' => $now,
                'verification_status' => $hasCompiled ? 'verified' : 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($hasMismatch) {
                $discrepancyRows[] = [
                    'lead_id' => $m['lead_id'],
                    'project_id' => $projectId,
                    'reported_by_user_id' => $m['exec_id'],
                    'telesales_data_json' => json_encode([
                        'consumer_name' => $m['consumer_name'],
                        'address' => $m['address'],
                        'phone' => $m['phone'],
                    ]),
                    'onsite_data_json' => json_encode([
                        'consumer_name' => $onsiteName,
                        'address' => $onsiteAddr,
                        'phone' => $m['phone'],
                    ]),
                    'mismatched_fields' => json_encode(['consumer_name', 'address']),
                    'discrepancy_pdf_r2_url' => "https://media.scale.ztrack.test/discrepancies/{$code}.pdf",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($stage !== 'manager_review') {
                $panelQty = (int) ceil(($m['kw'] * 1000) / 550);
                $invTxRows[] = [
                    'inventory_item_id' => $panelId,
                    'user_id' => $m['mgr_id'],
                    'project_id' => $projectId,
                    'transaction_type' => 'manager_material_issue',
                    'quantity_change' => -$panelQty,
                    'balance_after' => max(0, $panelBalance - $panelQty),
                    'remarks' => "[INVENTORY_BATCH] Scale issued {$panelQty} panels",
                    'created_at' => $now,
                ];

                $serialRows[] = [
                    'project_id' => $projectId,
                    'inventory_item_id' => $panelId,
                    'installer_id' => $m['inst_id'],
                    'equipment_type' => 'solar_panel',
                    'panel_capacity_wp' => 550,
                    'make_and_type' => 'Tata Power Solar TP550M',
                    'serial_number' => "SCL-PNL-{$code}",
                    'quantity_used' => $panelQty,
                    'equipment_photo_r2_url' => "https://media.scale.ztrack.test/serials/{$code}/panel.webp",
                    'latitude' => $m['lat'],
                    'longitude' => $m['lng'],
                    'stamped_at' => $now,
                    'scanned_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $serialRows[] = [
                    'project_id' => $projectId,
                    'inventory_item_id' => $inverterId,
                    'installer_id' => $m['inst_id'],
                    'equipment_type' => 'solar_inverter',
                    'panel_capacity_wp' => null,
                    'make_and_type' => 'Sungrow On-Grid',
                    'serial_number' => "SCL-INV-{$code}",
                    'quantity_used' => 1,
                    'equipment_photo_r2_url' => "https://media.scale.ztrack.test/serials/{$code}/inverter.webp",
                    'latitude' => $m['lat'],
                    'longitude' => $m['lng'],
                    'stamped_at' => $now,
                    'scanned_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $serialRows[] = [
                    'project_id' => $projectId,
                    'inventory_item_id' => $loggerId,
                    'installer_id' => $m['inst_id'],
                    'equipment_type' => 'data_logger',
                    'panel_capacity_wp' => null,
                    'make_and_type' => 'Ztrack SmartLogger WiFi',
                    'serial_number' => "SCL-DLG-{$code}",
                    'quantity_used' => 1,
                    'equipment_photo_r2_url' => "https://media.scale.ztrack.test/serials/{$code}/logger.webp",
                    'latitude' => $m['lat'],
                    'longitude' => $m['lng'],
                    'stamped_at' => $now,
                    'scanned_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                foreach ($proofCodes as $pCode) {
                    $proofRows[] = [
                        'project_id' => $projectId,
                        'installer_id' => $m['inst_id'],
                        'proof_code' => $pCode,
                        'photo_r2_url' => "https://media.scale.ztrack.test/proofs/{$code}/{$pCode}.webp",
                        'latitude' => $m['lat'],
                        'longitude' => $m['lng'],
                        'location_map_url' => sprintf('https://maps.google.com/?q=%.6f,%.6f', $m['lat'], $m['lng']),
                        'stamped_at' => $now,
                        'captured_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            // Subsidy & collection ledger across all projects (rich breakdown across received / pending / not_processed)
            $cExpected = $m['conn_type'] === 'residential' ? 78000.00 : 0.00;
            $sExpected = $m['conn_type'] === 'residential' ? 30000.00 : 0.00;

            if ($stage === 'closed') {
                $cStatus = 'received';
                $sStatus = 'received';
                $cDisb = $cExpected;
                $sDisb = $sExpected;
                $cRec = $cExpected;
                $sRec = $sExpected;
                $cPend = 0.00;
                $sPend = 0.00;
            } elseif ($stage === 'subsidy_collection') {
                $cStatus = 'disbursed';
                $sStatus = 'pending';
                $cDisb = $cExpected;
                $sDisb = 0.00;
                $cRec = 0.00;
                $sRec = 0.00;
                $cPend = $cExpected;
                $sPend = $sExpected;
            } elseif ($stage === 'subsidy_processing') {
                $cStatus = ($m['n'] % 3 === 0) ? 'not_processed' : 'pending';
                $sStatus = ($m['n'] % 2 === 0) ? 'pending' : 'not_processed';
                $cDisb = 0.00;
                $sDisb = 0.00;
                $cRec = 0.00;
                $sRec = 0.00;
                $cPend = $cExpected;
                $sPend = $sExpected;
            } else {
                $cStatus = 'not_processed';
                $sStatus = 'not_processed';
                $cDisb = 0.00;
                $sDisb = 0.00;
                $cRec = 0.00;
                $sRec = 0.00;
                $cPend = $cExpected;
                $sPend = $sExpected;
            }

            $subsidyRows[] = [
                'project_id' => $projectId,
                'central_app_no' => in_array($stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true) ? "PMSG-{$code}" : null,
                'central_subsidy_status' => $cStatus,
                'central_portal_stage' => $stage === 'closed' ? 'disbursed_and_reconciled' : 'submitted',
                'central_expected_amount' => $cExpected,
                'central_disbursed_amount' => $cDisb,
                'central_received_amount' => $cRec,
                'central_pending_amount' => $cPend,
                'state_app_no' => in_array($stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true) ? "UPNEDA-{$code}" : null,
                'state_subsidy_status' => $sStatus,
                'state_portal_stage' => $stage === 'closed' ? 'disbursed_and_reconciled' : 'submitted',
                'state_expected_amount' => $sExpected,
                'state_disbursed_amount' => $sDisb,
                'state_received_amount' => $sRec,
                'state_pending_amount' => $sPend,
                'reconciled_by_user_id' => $stage === 'closed' ? ($collectors[0] ?? $actorId) : null,
                'reconciled_at' => $stage === 'closed' ? $now : null,
                'updated_by_user_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->insertInBatches('site_assessment_forms', $safRows);
        $this->insertInBatches('project_kyc_documents', $kycRows);
        $this->insertInBatches('consumer_detail_discrepancies', $discrepancyRows);
        $this->insertInBatches('inventory_transactions', $invTxRows);
        $this->insertInBatches('project_equipment_serials', $serialRows);
        $this->insertInBatches('project_installer_proofs', $proofRows);
        $this->insertInBatches('project_subsidy_and_collections', $subsidyRows);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function insertInBatches(string $table, array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $chunkSize = self::BATCH_SIZE;
        if (DB::getDriverName() === 'sqlite') {
            $cols = max(1, count($rows[0]));
            $chunkSize = min(self::BATCH_SIZE, max(1, intdiv(900, $cols)));
        }

        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
