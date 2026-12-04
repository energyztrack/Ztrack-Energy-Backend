<?php

namespace Tests\Feature;

use App\Models\EmployeeProfile;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\User;
use App\Support\InventoryStockGuard;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryDeductionIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->seed([
            RolePermissionSeeder::class,
            UserSeeder::class,
            InventorySeeder::class,
        ]);
    }

    private function makeProject(
        int $installerId,
        string $stage = 'installers_onsite',
        string $status = 'undergoing',
        string $phoneSuffix = '0001'
    ): Project {
        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => "Inventory Consumer {$phoneSuffix}",
            'phone' => '987654' . str_pad($phoneSuffix, 4, '0', STR_PAD_LEFT),
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => $stage,
            'active_team' => $stage === 'documentation' ? 'documentator' : 'installer',
        ]);

        return Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installerId,
            'current_stage' => $stage,
            'active_team' => $stage === 'documentation' ? 'documentator' : 'installer',
            'status' => $status,
            'total_value' => 180000,
        ]);
    }

    private function makeInstaller(string $name, string $email, string $phone, string $code, bool $isActive = true): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'installer',
            'is_active' => $isActive,
            'preferred_language' => 'en',
        ]);
        $user->assignRole('installer');

        EmployeeProfile::create([
            'user_id' => $user->id,
            'employee_code' => $code,
            'designation' => 'Solar Installer',
            'department' => 'EPC Installation',
            'assigned_pincodes' => ['201301'],
            'max_daily_visits' => 5,
        ]);

        return $user;
    }

    public function test_installer_entry_deducts_exact_stock_and_writes_ledger(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $project = $this->makeProject($installer->id, 'installers_onsite', 'upcoming', '1001');
        $item = InventoryItem::firstOrFail();
        $item->update(['available_quantity' => 50]);

        Cache::put('ztrack:admin:overview:v1', ['stale' => true], 60);
        Cache::put('admin_overview_kpis', ['stale' => true], 60);

        Sanctum::actingAs($installer);
        $res = $this->post("/api/installer/projects/{$project->id}/equipment-serials", [
            'inventory_item_id' => $item->id,
            'equipment_type' => $item->category,
            'serial_number' => 'SN-EXACT-001',
            'quantity_used' => 12,
            'equipment_photo' => UploadedFile::fake()->image('eq.jpg', 800, 600),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.inventory_balance_after', 38);

        $this->assertSame(38, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $item->id,
            'project_id' => $project->id,
            'user_id' => $installer->id,
            'transaction_type' => 'installer_out',
            'quantity_change' => -12,
            'balance_after' => 38,
        ]);

        $this->assertFalse(Cache::has('ztrack:admin:overview:v1'));
        $this->assertFalse(Cache::has('admin_overview_kpis'));
    }

    public function test_rejects_quantity_exceeding_stock_with_422_and_no_side_effects(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $project = $this->makeProject($installer->id, 'installers_onsite', 'undergoing', '1002');
        $item = InventoryItem::firstOrFail();
        $item->update(['available_quantity' => 3]);

        $expectedMsg = InventoryStockGuard::insufficientMessage($item->fresh(), 5);

        Sanctum::actingAs($installer);
        $this->post("/api/installer/projects/{$project->id}/equipment-serials", [
            'inventory_item_id' => $item->id,
            'equipment_type' => $item->category,
            'serial_number' => 'SN-OVER-001',
            'quantity_used' => 5,
            'equipment_photo' => UploadedFile::fake()->image('over.jpg', 800, 600),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', $expectedMsg);

        $this->assertSame(3, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseMissing('project_equipment_serials', ['project_id' => $project->id]);
        $this->assertDatabaseMissing('inventory_transactions', ['project_id' => $project->id]);

        // Duplicate serial in mixed/upper case must return 422 (never 500) and deduct only once
        $this->post("/api/installer/projects/{$project->id}/equipment-serials", [
            'inventory_item_id' => $item->id,
            'equipment_type' => $item->category,
            'serial_number' => 'abc-1',
            'quantity_used' => 1,
            'equipment_photo' => UploadedFile::fake()->image('dup1.jpg', 800, 600),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(2, (int) $item->fresh()->available_quantity);

        foreach (['ABC-1', 'abc-1'] as $duplicateSerial) {
            $this->post("/api/installer/projects/{$project->id}/equipment-serials", [
                'inventory_item_id' => $item->id,
                'equipment_type' => $item->category,
                'serial_number' => $duplicateSerial,
                'quantity_used' => 1,
                'equipment_photo' => UploadedFile::fake()->image('dup2.jpg', 800, 600),
                'latitude' => 28.6279,
                'longitude' => 77.3649,
            ], ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonValidationErrors('serial_number');
        }

        $this->assertSame(2, (int) $item->fresh()->available_quantity);
    }

    public function test_edit_and_delete_restore_exact_stock(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $project = $this->makeProject($installer->id, 'installers_onsite', 'undergoing', '1003');
        $item = InventoryItem::firstOrFail();
        $item->update(['available_quantity' => 50]);

        Sanctum::actingAs($installer);
        $createRes = $this->post("/api/installer/projects/{$project->id}/equipment-serials", [
            'inventory_item_id' => $item->id,
            'equipment_type' => $item->category,
            'serial_number' => 'SN-CYCLE-001',
            'quantity_used' => 4,
            'equipment_photo' => UploadedFile::fake()->image('cycle.jpg', 800, 600),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json'])->assertCreated();

        $serialId = (int) $createRes->json('data.equipment_serial.id');
        $this->assertSame(46, (int) $item->fresh()->available_quantity);

        // Increase 4 -> 10: deducts 6 more (balance 40)
        $this->putJson("/api/projects/{$project->id}/equipment-serials/{$serialId}", [
            'quantity_used' => 10,
        ])->assertOk()->assertJsonPath('data.inventory_balance_after', 40);

        $this->assertSame(40, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $item->id,
            'project_id' => $project->id,
            'transaction_type' => 'installer_out',
            'quantity_change' => -6,
            'balance_after' => 40,
        ]);

        // Reduce 10 -> 2: returns 8 (balance 48)
        $this->putJson("/api/projects/{$project->id}/equipment-serials/{$serialId}", [
            'quantity_used' => 2,
        ])->assertOk()->assertJsonPath('data.inventory_balance_after', 48);

        $this->assertSame(48, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $item->id,
            'project_id' => $project->id,
            'transaction_type' => 'installer_return',
            'quantity_change' => 8,
            'balance_after' => 48,
        ]);

        // Request exceeding remaining stock (2 -> 100 needs +98 > 48): 422, stock stays 48
        $this->putJson("/api/projects/{$project->id}/equipment-serials/{$serialId}", [
            'quantity_used' => 100,
        ])->assertStatus(422);
        $this->assertSame(48, (int) $item->fresh()->available_quantity);

        // Delete restores remaining 2 (balance back to 50)
        $this->deleteJson("/api/projects/{$project->id}/equipment-serials/{$serialId}")
            ->assertOk()
            ->assertJsonPath('data.inventory_balance_after', 50);

        $this->assertSame(50, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $item->id,
            'project_id' => $project->id,
            'transaction_type' => 'installer_return',
            'quantity_change' => 2,
            'balance_after' => 50,
        ]);

        $netChange = (int) InventoryTransaction::where('inventory_item_id', $item->id)
            ->where('project_id', $project->id)
            ->sum('quantity_change');
        $this->assertSame(0, $netChange);
    }

    public function test_manager_installer_selector_sorted_by_workload_and_sales_exec_forwards_to_manager(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);

        $installerA = $this->makeInstaller('Team Alpha', 'alpha@ztrack.test', '9111000001', 'INST-A', true);
        $installerB = $this->makeInstaller('Team Beta', 'beta@ztrack.test', '9111000002', 'INST-B', true);
        $installerC = $this->makeInstaller('Team Gamma', 'gamma@ztrack.test', '9111000003', 'INST-C', true);
        $installerD = $this->makeInstaller('Team Inactive', 'inactive@ztrack.test', '9111000004', 'INST-D', false);

        // A: 2 undergoing + 1 upcoming in installers_onsite => active = 3
        $this->makeProject($installerA->id, 'installers_onsite', 'undergoing', '2001');
        $this->makeProject($installerA->id, 'installers_onsite', 'undergoing', '2002');
        $this->makeProject($installerA->id, 'installers_onsite', 'upcoming', '2003');

        // B: 0 active
        // C: 1 upcoming in installers_onsite + 1 in documentation (ignored) + 1 completed (ignored) => active = 1
        $this->makeProject($installerC->id, 'installers_onsite', 'upcoming', '2004');
        $this->makeProject($installerC->id, 'documentation', 'undergoing', '2005');
        $this->makeProject($installerC->id, 'installers_onsite', 'completed', '2006');

        // Sales Exec no longer has installer selector endpoint
        Sanctum::actingAs($salesExec);
        $this->getJson('/api/executive/installers/available')->assertStatus(404);

        Sanctum::actingAs($manager);
        $listRes = $this->getJson('/api/manager/installers/available')->assertOk();
        $list = $listRes->json('data.installers');

        $ids = array_column($list, 'id');
        $this->assertNotContains($installerD->id, $ids);

        // Non-decreasing active_projects_count
        $prevCount = -1;
        foreach ($list as $row) {
            $this->assertGreaterThanOrEqual($prevCount, $row['active_projects_count']);
            $prevCount = $row['active_projects_count'];
        }

        $posB = array_search($installerB->id, $ids, true);
        $posC = array_search($installerC->id, $ids, true);
        $posA = array_search($installerA->id, $ids, true);
        $this->assertNotFalse($posB);
        $this->assertNotFalse($posC);
        $this->assertNotFalse($posA);
        $this->assertLessThan($posC, $posB);
        $this->assertLessThan($posA, $posC);

        $byId = collect($list)->keyBy('id');
        $this->assertSame(3, $byId[$installerA->id]['active_installations_count']);
        $this->assertSame(1, $byId[$installerA->id]['upcoming_count']);
        $this->assertSame(2, $byId[$installerA->id]['undergoing_count']);
        $this->assertSame(0, $byId[$installerB->id]['active_installations_count']);
        $this->assertSame(1, $byId[$installerC->id]['active_installations_count']);

        // Forward flow: Inquiry -> Assign Visit -> Selfie -> Step 1 -> Step 2 (creates project in manager_review without installer_id)
        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Selector Flow Consumer',
            'phone' => '9876501122',
            'address' => 'Sector 50, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        $teleSupervisor = User::create([
            'name' => 'Inv Tele Supervisor',
            'email' => 'tele.sup.inv@ztrack.test',
            'phone' => '9876501191',
            'password' => Hash::make('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'Inv Exec Supervisor',
            'email' => 'exec.sup.inv@ztrack.test',
            'phone' => '9876501192',
            'password' => Hash::make('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $execSupervisor->syncRoles(['sales_executive']);

        Sanctum::actingAs($teleSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $teleSales->id,
        ])->assertOk();

        Sanctum::actingAs($teleSales);
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', null);

        Sanctum::actingAs($execSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        Sanctum::actingAs($salesExec);
        $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 900, 700),
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->post("/api/executive/visits/{$leadId}/submit-assessment", [
            'roof_type' => 'rcc_flat',
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ], ['Accept' => 'application/json'])->assertCreated();

        $agreementBase = [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 800, 600),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 800, 600),
            'pan_front' => UploadedFile::fake()->image('pf.jpg', 800, 600),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 800, 600),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 120, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 150, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 900, 700),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ];

        $agreeRes = $this->post("/api/executive/visits/{$leadId}/submit-agreement", $agreementBase, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.project.installer_id', null)
            ->assertJsonPath('data.project.current_stage', 'manager_review')
            ->assertJsonPath('data.project.active_team', 'manager');

        $projectId = (int) $agreeRes->json('data.project.id');

        // Manager validates & dispatches installer
        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('installer_id');

        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $salesExec->id,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('installer_id');

        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $installerB->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.project.installer_id', $installerB->id)
            ->assertJsonPath('data.project.manager_id', $manager->id)
            ->assertJsonPath('data.project.current_stage', 'installers_onsite')
            ->assertJsonPath('data.project.active_team', 'installer');

        $this->assertDatabaseHas('projects', [
            'id' => $projectId,
            'manager_id' => $manager->id,
            'installer_id' => $installerB->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);
    }

    public function test_manager_batch_inventory_quantities_deducts_atomically_and_rolls_back_on_insufficient_stock(): void
    {
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $project = $this->makeProject($installer->id, 'manager_review', 'upcoming', '3001');

        $panelItem = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $wireItem = InventoryItem::where('category', 'dc_wire')->firstOrFail();
        $acdbItem = InventoryItem::where('category', 'acdb_box')->firstOrFail();

        $panelStart = (int) $panelItem->available_quantity;
        $wireStart = (int) $wireItem->available_quantity;
        $acdbStart = (int) $acdbItem->available_quantity;

        Cache::put('ztrack:admin:overview:v1', ['stale' => true], 60);
        Cache::put('admin_overview_kpis', ['stale' => true], 60);

        // Installer route is removed (404)
        Sanctum::actingAs($installer);
        $this->postJson("/api/installer/projects/{$project->id}/inventory-quantities", [
            'items' => [['inventory_item_id' => $panelItem->id, 'quantity_used' => 6]],
        ])->assertStatus(404);

        Sanctum::actingAs($manager);

        // Over-stock on second item must reject entire batch with 422 naming the out-of-stock item and deduct nothing
        $this->postJson("/api/manager/projects/{$project->id}/inventory-quantities", [
            'items' => [
                ['inventory_item_id' => $panelItem->id, 'quantity_used' => 6],
                ['inventory_item_id' => $acdbItem->id, 'quantity_used' => $acdbStart + 5],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => InventoryStockGuard::insufficientMessage($acdbItem, $acdbStart + 5)]);

        $this->assertSame($panelStart, (int) $panelItem->fresh()->available_quantity);
        $this->assertSame($acdbStart, (int) $acdbItem->fresh()->available_quantity);
        $this->assertDatabaseMissing('inventory_transactions', ['project_id' => $project->id]);

        // Valid multi-item batch depletes all items atomically and clears admin KPI caches
        $this->postJson("/api/manager/projects/{$project->id}/inventory-quantities", [
            'items' => [
                ['inventory_item_id' => $panelItem->id, 'quantity_used' => 6],
                ['inventory_item_id' => $wireItem->id, 'quantity_used' => 50],
                ['inventory_item_id' => $acdbItem->id, 'quantity_used' => 1],
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.solar_panel_quantity_taken', 6);

        $this->assertSame($panelStart - 6, (int) $panelItem->fresh()->available_quantity);
        $this->assertSame($wireStart - 50, (int) $wireItem->fresh()->available_quantity);
        $this->assertSame($acdbStart - 1, (int) $acdbItem->fresh()->available_quantity);
        $this->assertFalse(Cache::has('ztrack:admin:overview:v1'));
        $this->assertFalse(Cache::has('admin_overview_kpis'));

        $this->assertDatabaseHas('inventory_transactions', [
            'project_id' => $project->id,
            'user_id' => $manager->id,
            'inventory_item_id' => $panelItem->id,
            'transaction_type' => 'manager_material_issue',
            'quantity_change' => -6,
        ]);
        $this->assertDatabaseHas('inventory_transactions', [
            'project_id' => $project->id,
            'user_id' => $manager->id,
            'inventory_item_id' => $wireItem->id,
            'transaction_type' => 'manager_material_issue',
            'quantity_change' => -50,
        ]);

        // Manager assigns installer and Installer showProject reads the exact Solar Panel count issued by Manager
        $this->postJson("/api/manager/projects/{$project->id}/assign-installer", [
            'installer_id' => $installer->id,
        ])->assertOk();

        Sanctum::actingAs($installer);
        $this->getJson("/api/installer/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.solar_panel_quantity_taken', 6);
    }

    public function test_split_three_item_barcode_scanner_saves_serials_without_double_deduction(): void
    {
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $project = $this->makeProject($installer->id, 'installers_onsite', 'undergoing', '3002');
        $otherProject = $this->makeProject($installer->id, 'installers_onsite', 'undergoing', '3003');

        $panelItem = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $inverterItem = InventoryItem::where('category', 'solar_inverter')->firstOrFail();
        $loggerItem = InventoryItem::where('category', 'data_logger')->firstOrFail();

        // Part 1: Manager issues warehouse material quantities
        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$project->id}/inventory-quantities", [
            'items' => [
                ['inventory_item_id' => $panelItem->id, 'quantity_used' => 6],
                ['inventory_item_id' => $inverterItem->id, 'quantity_used' => 1],
                ['inventory_item_id' => $loggerItem->id, 'quantity_used' => 1],
            ],
        ])->assertCreated();

        Sanctum::actingAs($installer);

        $panelBalAfterPart1 = (int) $panelItem->fresh()->available_quantity;
        $invBalAfterPart1 = (int) $inverterItem->fresh()->available_quantity;
        $loggerBalAfterPart1 = (int) $loggerItem->fresh()->available_quantity;

        // Non-serialized types must be rejected on the 3-item barcode batch endpoint
        $this->postJson("/api/installer/projects/{$project->id}/equipment-serials", [
            'serials' => [
                ['equipment_type' => 'dc_wire', 'serial_number' => 'WIRE-001'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('serials.0.equipment_type');

        // Part 2: Submit 6 Solar Panel serials + 1 Inverter + 1 Data Logger without double-deducting
        $serialsPayload = [];
        for ($i = 1; $i <= 6; $i++) {
            $serialsPayload[] = [
                'equipment_type' => 'solar_panel',
                'inventory_item_id' => $panelItem->id,
                'serial_number' => "PNL-SPLIT-00{$i}",
            ];
        }
        $serialsPayload[] = [
            'equipment_type' => 'solar_inverter',
            'inventory_item_id' => $inverterItem->id,
            'serial_number' => 'INV-SPLIT-001',
        ];
        $serialsPayload[] = [
            'equipment_type' => 'data_logger',
            'inventory_item_id' => $loggerItem->id,
            'serial_number' => 'DLG-SPLIT-001',
        ];

        $this->postJson("/api/installer/projects/{$project->id}/equipment-serials", [
            'serials' => $serialsPayload,
        ])
            ->assertCreated()
            ->assertJsonPath('data.count', 8);

        // Zero double deduction
        $this->assertSame($panelBalAfterPart1, (int) $panelItem->fresh()->available_quantity);
        $this->assertSame($invBalAfterPart1, (int) $inverterItem->fresh()->available_quantity);
        $this->assertSame($loggerBalAfterPart1, (int) $loggerItem->fresh()->available_quantity);
        $this->assertSame(8, ProjectEquipmentSerial::where('project_id', $project->id)->count());
        $this->assertSame(3, InventoryTransaction::where('project_id', $project->id)->count());

        // Global serial uniqueness enforced across projects (case-insensitive)
        $this->postJson("/api/installer/projects/{$otherProject->id}/equipment-serials", [
            'serials' => [
                ['equipment_type' => 'solar_panel', 'serial_number' => 'pnl-split-001'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('serials.0.serial_number');
    }

    public function test_dedicated_installer_serials_endpoint_and_documentator_admin_lookup_visibility(): void
    {
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $project = $this->makeProject($installer->id, 'installers_onsite', 'undergoing', '4001');
        $otherProject = $this->makeProject($installer->id, 'installers_onsite', 'undergoing', '4002');

        $panelItem = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $inverterItem = InventoryItem::where('category', 'solar_inverter')->firstOrFail();
        $loggerItem = InventoryItem::where('category', 'data_logger')->firstOrFail();

        // Manager issues materials once via /api/manager/projects/{id}/inventory-quantities
        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$project->id}/inventory-quantities", [
            'items' => [
                ['inventory_item_id' => $panelItem->id, 'quantity_used' => 3],
                ['inventory_item_id' => $inverterItem->id, 'quantity_used' => 1],
                ['inventory_item_id' => $loggerItem->id, 'quantity_used' => 1],
            ],
        ])->assertCreated();

        Sanctum::actingAs($installer);

        $panelStockAfterInv = (int) $panelItem->fresh()->available_quantity;
        $invStockAfterInv = (int) $inverterItem->fresh()->available_quantity;
        $loggerStockAfterInv = (int) $loggerItem->fresh()->available_quantity;

        // Non-3-option type must be rejected
        $this->postJson("/api/installer/projects/{$project->id}/serials", [
            'equipment_type' => 'dc_wire',
            'serial_number' => 'WIRE-999',
        ])->assertStatus(422)->assertJsonValidationErrors('equipment_type');

        // Button 2 flow: 3-option serial scanner saves individually via POST /api/installer/projects/{id}/serials
        foreach (['PNL-3OPT-01', 'PNL-3OPT-02', 'PNL-3OPT-03'] as $panelSerial) {
            $this->postJson("/api/installer/projects/{$project->id}/serials", [
                'equipment_type' => 'solar_panel',
                'serial_number' => $panelSerial,
                'panel_capacity_wp' => 550,
            ])
                ->assertCreated()
                ->assertJsonPath('data.equipment_serial.serial_number', $panelSerial)
                ->assertJsonPath('data.equipment_serial.panel_capacity_wp', 550);
        }

        $this->postJson("/api/installer/projects/{$project->id}/serials", [
            'equipment_type' => 'solar_inverter',
            'serial_number' => 'inv-3opt-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.equipment_serial.serial_number', 'INV-3OPT-01');

        $this->postJson("/api/installer/projects/{$project->id}/serials", [
            'equipment_type' => 'data_logger',
            'serial_number' => 'dlg-3opt-01',
        ])
            ->assertCreated()
            ->assertJsonPath('data.equipment_serial.serial_number', 'DLG-3OPT-01');

        // Zero double deduction on warehouse inventory
        $this->assertSame($panelStockAfterInv, (int) $panelItem->fresh()->available_quantity);
        $this->assertSame($invStockAfterInv, (int) $inverterItem->fresh()->available_quantity);
        $this->assertSame($loggerStockAfterInv, (int) $loggerItem->fresh()->available_quantity);
        $this->assertSame(5, ProjectEquipmentSerial::where('project_id', $project->id)->count());

        // Global uniqueness enforced across projects
        $this->postJson("/api/installer/projects/{$otherProject->id}/serials", [
            'equipment_type' => 'data_logger',
            'serial_number' => 'DLG-3OPT-01',
        ])->assertStatus(422)->assertJsonValidationErrors('serial_number');

        // Non-admin cannot access global admin serial lookup
        $this->getJson('/api/admin/serials/DLG-3OPT-01')->assertStatus(403);

        // Documentator sees all 3 groups cleanly in DocumentatorProjectResource
        $project->update([
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'documentator_id' => $documentator->id,
        ]);
        Sanctum::actingAs($documentator);
        $this->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk()
            ->assertJsonCount(3, 'data.project.panel_serials')
            ->assertJsonCount(1, 'data.project.inverter_serials')
            ->assertJsonCount(1, 'data.project.data_logger_serials')
            ->assertJsonPath('data.project.data_logger_serials.0.serial_number', 'DLG-3OPT-01');

        // Admin & Super Admin visibility on ProjectResource + global lookup /api/admin/serials/{barcode} + web /admin/projects/{id}
        foreach ([$admin, $superAdmin] as $adminUser) {
            Sanctum::actingAs($adminUser);
            $this->getJson("/api/admin/projects/{$project->id}")
                ->assertOk()
                ->assertJsonCount(5, 'data.media_summary.equipment_serials')
                ->assertJsonCount(3, 'data.project.panel_serials')
                ->assertJsonCount(1, 'data.project.inverter_serials')
                ->assertJsonCount(1, 'data.project.data_logger_serials');

            $this->getJson('/api/admin/serials/dlg-3opt-01')
                ->assertOk()
                ->assertJsonPath('data.equipment_serial.serial_number', 'DLG-3OPT-01')
                ->assertJsonPath('data.equipment_serial.equipment_type', 'data_logger')
                ->assertJsonPath('data.project.id', $project->id);

            $this->getJson('/api/admin/serials/UNKNOWN-BARCODE-999')
                ->assertStatus(404);

            $this->actingAs($adminUser)
                ->get("/admin/projects/{$project->id}")
                ->assertOk()
                ->assertSee('Equipment Serials &amp; Installation', false);
        }
    }
}
