<?php

namespace Tests\Feature;

use App\Jobs\SendFcmPushJob;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use App\Services\FcmNotificationService;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use ReflectionClass;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolePermissionSeeder::class,
            UserSeeder::class,
            InventorySeeder::class,
        ]);
    }

    public function test_pagination_enforces_default_25_and_max_100_and_preserves_filters(): void
    {
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();

        // 28 new/current leads for Tele-Sales default tab (page 1 = 25 of 28)
        for ($i = 1; $i <= 28; $i++) {
            Lead::create([
                'reference_no' => sprintf('ZTR-CUR-%04d', $i),
                'consumer_name' => "Current Lead {$i}",
                'phone' => sprintf('980000%04d', $i),
                'address' => "Test Address {$i}",
                'pincode' => '110001',
                'capacity_kw' => 5,
                'current_stage' => 'lead',
                'active_team' => 'tele_sales',
                'tele_sales_id' => $teleSales->id,
            ]);
        }

        // 3 follow-up leads matching search=FilterMatch on tab=follow_up
        for ($i = 1; $i <= 3; $i++) {
            Lead::create([
                'reference_no' => sprintf('ZTR-FUP-%04d', $i),
                'consumer_name' => "FilterMatch Customer {$i}",
                'phone' => sprintf('980100%04d', $i),
                'address' => "FollowUp Address {$i}",
                'pincode' => '110001',
                'capacity_kw' => 5,
                'current_stage' => 'follow_up',
                'active_team' => 'tele_sales',
                'tele_sales_id' => $teleSales->id,
            ]);
        }

        // 3 assigned visits for Sales Executive on pincode=110001
        for ($i = 1; $i <= 3; $i++) {
            Lead::create([
                'reference_no' => sprintf('ZTR-VIS-%04d', $i),
                'consumer_name' => "Assigned Visit {$i}",
                'phone' => sprintf('980200%04d', $i),
                'address' => "Visit Address {$i}",
                'pincode' => '110001',
                'capacity_kw' => 5,
                'current_stage' => 'visit_assigned',
                'active_team' => 'sales_executive',
                'tele_sales_id' => $teleSales->id,
                'sales_executive_id' => $salesExec->id,
                'scheduled_visit_date' => now()->addDay()->toDateString(),
            ]);
        }

        // Default per_page = 25 on /api/telesales/leads
        Sanctum::actingAs($teleSales);
        $defaultRes = $this->getJson('/api/telesales/leads');
        $defaultRes->assertOk()
            ->assertJsonPath('data.leads.per_page', 25)
            ->assertJsonCount(25, 'data.leads.data');

        // Hard cap per_page <= 100 even when requesting 500
        $cappedRes = $this->getJson('/api/telesales/leads?per_page=500');
        $cappedRes->assertOk()
            ->assertJsonPath('data.leads.per_page', 100);

        // Query filter preservation across pagination links
        $filteredRes = $this->getJson('/api/telesales/leads?tab=follow_up&search=FilterMatch&per_page=1');
        $filteredRes->assertOk()
            ->assertJsonPath('data.leads.per_page', 1);
        $nextUrl = (string) $filteredRes->json('data.leads.next_page_url');
        $this->assertStringContainsString('tab=follow_up', $nextUrl);
        $this->assertStringContainsString('search=FilterMatch', $nextUrl);
        $this->assertStringContainsString('per_page=1', $nextUrl);

        // Sales executive visits pagination + max cap + query string preservation
        Sanctum::actingAs($salesExec);
        $execCapped = $this->getJson('/api/executive/visits?per_page=500');
        $execCapped->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100);

        $execFiltered = $this->getJson('/api/executive/visits?pincode=110001&per_page=1');
        $execFiltered->assertOk()
            ->assertJsonPath('data.pagination.per_page', 1);
        $execNextUrl = (string) $execFiltered->json('data.pagination.next_page_url');
        $this->assertStringContainsString('pincode=110001', $execNextUrl);
        $this->assertStringContainsString('per_page=1', $execNextUrl);
    }

    public function test_lead_has_valid_site_selfie_uses_preloaded_exists_attribute_without_extra_queries(): void
    {
        $lead = Lead::create([
            'reference_no' => 'ZTR-SELFIE-001',
            'consumer_name' => 'Selfie Check Customer',
            'phone' => '9811112222',
            'address' => '12 Solar Lane',
            'pincode' => '110001',
            'capacity_kw' => 5,
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $lead->setAttribute('has_valid_site_selfie', true);
        $this->assertTrue($lead->hasValidSiteSelfie());

        $lead->setAttribute('has_valid_site_selfie', false);
        $this->assertFalse($lead->hasValidSiteSelfie());

        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_notifications_persist_immediately_and_fcm_push_and_otp_are_queued(): void
    {
        Queue::fake();

        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $salesExec->update(['fcm_token' => 'test-device-token-123']);

        app(FcmNotificationService::class)->notifyUser(
            $salesExec,
            'Site Visit Assigned',
            'Visit ZTR-HARD-0001 assigned to you.',
            ['lead_code' => 'ZTR-HARD-0001']
        );

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $salesExec->id,
            'notifiable_type' => User::class,
        ]);

        Queue::assertPushed(SendFcmPushJob::class, function (SendFcmPushJob $job) use ($salesExec) {
            return $job->userId === $salesExec->id
                && $job->title === 'Site Visit Assigned'
                && ($job->data['lead_code'] ?? null) === 'ZTR-HARD-0001';
        });

        $otpReflection = new ReflectionClass(PasswordResetOtpNotification::class);
        $this->assertTrue($otpReflection->implementsInterface(ShouldQueue::class));
    }

    public function test_admin_overview_and_form_definitions_cache_and_invalidate_on_mutations(): void
    {
        Cache::flush();

        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@ztrackenergy.com')->firstOrFail();

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/overview')->assertOk();
        $this->assertTrue(Cache::has('ztrack:admin:overview:v1'));

        $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Cache Invalidator',
            'phone' => '9876543219',
            'pincode' => '110001',
            'address' => '12 Solar Lane, Delhi',
            'capacity_kw' => 5,
            'connection_type' => 'residential',
            'monthly_bill' => 4500,
        ])->assertStatus(201);

        $this->assertFalse(Cache::has('ztrack:admin:overview:v1'));

        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/form-definitions')->assertOk();
        $this->assertTrue(Cache::has('ztrack:form_definitions:active:v1'));

        $this->postJson('/api/super-admin/form-definitions', [
            'form_name' => 'site_assessment',
            'field_key' => 'hardening_test_roof_material',
            'field_label' => 'Roof Material',
            'field_type' => 'text',
            'is_required' => false,
            'is_active' => true,
            'sort_order' => 99,
        ])->assertStatus(201);

        $this->assertFalse(Cache::has('ztrack:form_definitions:active:v1'));

        $refreshed = $this->getJson('/api/form-definitions');
        $refreshed->assertOk();
        $this->assertStringContainsString('hardening_test_roof_material', $refreshed->getContent());
    }

    public function test_performance_indexes_exist_in_schema(): void
    {
        $indexNames = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'index'"))
            ->pluck('name')
            ->all();

        foreach ([
            'leads_stage_team_created_idx',
            'leads_exec_stage_visit_idx',
            'projects_status_created_idx',
            'quotations_created_at_idx',
            'audit_logs_created_at_idx',
        ] as $expectedIndex) {
            $this->assertContains($expectedIndex, $indexNames);
        }
    }

    public function test_portal_pagination_partial_renders_query_preserving_links(): void
    {
        $html = view('portal.partials.pagination', [
            'key' => 'adminLeads',
            'loader' => 'loadAdminLeads',
        ])->render();

        $this->assertStringContainsString("buildPageHref('adminLeads'", $html);
        $this->assertStringContainsString('loadAdminLeads(pagination.adminLeads.current_page - 1)', $html);
        $this->assertStringContainsString('loadAdminLeads(pagination.adminLeads.current_page + 1)', $html);
        $this->assertStringContainsString('&larr; Previous', $html);
        $this->assertStringContainsString('Next &rarr;', $html);
    }
}
