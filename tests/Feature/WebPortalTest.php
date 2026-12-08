<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\Quotation;
use App\Models\User;
use App\Services\R2MediaService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class WebPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_public_inquiry_and_login_pages_render_cleanly(): void
    {
        $this->get('/')->assertOk()->assertSee('Ztrack Energy');
        $this->get('/inquiry')->assertOk()->assertSee('Book Free Solar Site Survey');
        $this->get('/login')->assertOk()->assertSee('Ztrack Operations');
        $this->get('/portal')->assertRedirect('/login');
    }

    public function test_authenticated_super_admin_admin_and_all_web_roles_can_access_web_portal_routes(): void
    {
        $accounts = [
            ['superadmin@ztrackenergy.com', 'SuperAdmin@12345', '/admin/dashboard'],
            ['admin@ztrackenergy.com', 'Admin@12345', '/admin/dashboard'],
            ['telesales@ztrackenergy.com', 'Ztrack@123', '/telesales/dashboard'],
            ['sales@ztrackenergy.com', 'Ztrack@123', '/executive/dashboard'],
            ['docs@ztrackenergy.com', 'Ztrack@123', '/portal'],
            ['subsidy@ztrackenergy.com', 'Ztrack@123', '/portal'],
        ];

        foreach ($accounts as [$email, $password, $expectedRedirect]) {
            $this->post('/login', [
                'email' => $email,
                'password' => $password,
            ])->assertRedirect($expectedRedirect);

            $this->get('/portal')
                ->assertOk()
                ->assertSee('Ztrack Solar Operations Portal');

            $this->get($expectedRedirect)->assertOk();

            $this->post('/logout')->assertRedirect('/login');
        }
    }

    public function test_collection_team_is_strictly_mobile_app_only_while_admins_keep_web_oversight(): void
    {
        $loginRes = $this->from('/login')->post('/login', [
            'email' => 'collection@ztrackenergy.com',
            'password' => 'Ztrack@123',
        ]);
        $loginRes->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'Collection Team access is available exclusively on the Ztrack Mobile App.',
            ]);
        $this->assertGuest();

        $collectionUser = User::where('email', 'collection@ztrackenergy.com')->firstOrFail();
        $this->actingAs($collectionUser);

        $this->get('/portal')
            ->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'Collection Team access is available exclusively on the Ztrack Mobile App.',
            ]);
        $this->assertGuest();

        $this->get('/collection/dashboard')->assertNotFound();
        $this->get('/collection/projects')->assertNotFound();

        // Admin and Super Admin retain full web oversight of collection statuses
        foreach (['admin@ztrackenergy.com', 'superadmin@ztrackenergy.com'] as $adminEmail) {
            $admin = User::where('email', $adminEmail)->firstOrFail();
            $this->actingAs($admin);
            $this->get('/admin/dashboard')
                ->assertOk()
                ->assertSee('Subsidy Reconciliation')
                ->assertSee('Collection Team — Subsidy Disbursed Alerts');
        }
    }

    public function test_sales_executive_web_portal_renders_quotation_modal_outside_main(): void
    {
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $this->actingAs($salesExec);

        $html = $this->get('/executive/visits/1')->assertOk()->getContent();
        $mainEnd = strpos($html, '</main>');
        $this->assertNotFalse($mainEnd);
        $afterMain = substr($html, $mainEnd);
        $this->assertStringContainsString('quoteModal.open', $afterMain);
        $this->assertStringContainsString('Generate Quote', $html);
    }

    public function test_role_web_routes_enforce_permissions(): void
    {
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $this->actingAs($teleSales);

        $this->get('/telesales/leads')->assertOk();
        $this->get('/telesales/leads/1')->assertOk();
        $this->get('/telesales/follow-ups')->assertOk();
        $this->get('/admin/dashboard')->assertStatus(403);
        $this->get('/executive/visits')->assertStatus(403);
        $this->get('/executive/follow-ups')->assertStatus(403);

        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $this->actingAs($salesExec);
        $this->get('/executive/visits/1')->assertOk();
        $this->get('/executive/follow-ups')->assertOk();
        $this->get('/telesales/leads/1')->assertStatus(403);
        $this->get('/documentator/projects/1')->assertStatus(403);

        $docUser = User::where('email', 'docs@ztrackenergy.com')->firstOrFail();
        $this->actingAs($docUser);
        $this->get('/documentator/projects')->assertOk();
        $this->get('/documentator/projects/1')->assertOk();
        $this->get('/telesales/leads/1')->assertStatus(403);
    }

    public function test_deactivated_user_cannot_login_on_web_portal(): void
    {
        $user = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $user->update(['is_active' => false]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Ztrack@123',
        ])->assertSessionHasErrors('email');
    }

    public function test_portal_modals_render_outside_main_with_fullscreen_backdrop_and_api_helper(): void
    {
        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $this->actingAs($admin);

        $response = $this->get('/admin/dashboard');
        $response->assertOk();
        $response->assertSee('Edit Details');

        $html = $response->getContent();
        $this->assertStringContainsString('<main class="flex-1 min-w-0 p-4 sm:p-6">', $html);
        $this->assertStringContainsString('data-portal-config=', $html);
        $this->assertStringContainsString('x-data="ztrackPortal()"', $html);
        $this->assertStringContainsString('/build/assets/portal-', $html);
        $this->assertStringContainsString('directLeadModal.error', $html);

        $portalJs = file_get_contents(resource_path('js/portal.js'));
        $this->assertIsString($portalJs);
        $this->assertStringContainsString('async api(url, options = {})', $portalJs);
        $this->assertStringContainsString("'X-CSRF-TOKEN': csrfToken", $portalJs);

        $mainStart = strpos($html, '<main ');
        $mainEnd = strpos($html, '</main>');
        $this->assertNotFalse($mainStart);
        $this->assertNotFalse($mainEnd);

        $mainHtml = substr($html, $mainStart, $mainEnd - $mainStart);
        $afterMainHtml = substr($html, $mainEnd);

        $modalIds = [
            'directLeadModal.open',
            'quoteModal.open',
            'tsDetailModal.open',
            'tsFollowUpModal.open',
            'tsExcelModal.open',
            'resupplyModal.open',
            'assignProjectModal.open',
            'editEmpModal.open',
            'projectDetailModal.open',
            'selfieModal.open',
            'revertModal.open',
        ];

        foreach ($modalIds as $modalId) {
            $this->assertStringNotContainsString($modalId, $mainHtml, "Modal {$modalId} should not be rendered inside <main>");
            $this->assertStringContainsString($modalId, $afterMainHtml, "Modal {$modalId} should be rendered after </main>");
        }

        $this->assertSame(
            count($modalIds),
            substr_count($afterMainHtml, 'class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto"')
        );
    }

    public function test_telesales_direct_lead_creation_and_422_validation_feedback(): void
    {
        $this->post('/login', [
            'email' => 'telesales@ztrackenergy.com',
            'password' => 'Ztrack@123',
        ])->assertRedirect('/telesales/dashboard');

        $token = session('ztrack_api_token');
        $this->assertNotEmpty($token);

        $headers = [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $token,
        ];

        // 422 validation feedback structure
        $invalid = $this->postJson('/api/telesales/leads', [
            'consumer_name' => 'Bad Lead',
            'phone' => '123',
            'pincode' => '12',
            'address' => 'Test',
            'capacity_kw' => 3,
            'panel_capacity_wp' => 50,
            'connection_type' => 'invalid_type',
        ], $headers);

        $invalid->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonValidationErrors(['phone', 'pincode', 'panel_capacity_wp', 'connection_type']);

        // Valid direct lead creation (with scheme-less location string and valid fields)
        $valid = $this->postJson('/api/telesales/leads', [
            'consumer_name' => 'Direct Lead Test',
            'phone' => '9876543210',
            'pincode' => '201301',
            'address' => 'Sector 62, Noida',
            'state' => 'UP',
            'capacity_kw' => 3,
            'panel_capacity_wp' => 550,
            'connection_type' => 'residential',
            'system_type' => 'On-Grid',
            'property_type' => 'RESIDENTIAL',
            'whatsapp_location_link' => 'maps.google.com/?q=28.5355,77.3910',
        ], $headers);

        $valid->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.lead.consumer_name', 'Direct Lead Test')
            ->assertJsonPath('data.lead.payment_mode', 'post_connection');

        $this->assertDatabaseHas('leads', [
            'consumer_name' => 'Direct Lead Test',
            'phone' => '9876543210',
            'pincode' => '201301',
            'whatsapp_location_link' => 'maps.google.com/?q=28.5355,77.3910',
        ]);
    }

    public function test_media_endpoints_require_authentication_authorization_and_revoke_access_immediately_on_logout(): void
    {
        Storage::fake('r2');
        config(['filesystems.disks.r2.url' => 'https://media.ztrackenergy.test']);

        $r2 = app(R2MediaService::class);
        Storage::disk('r2')->put('quotations/ZT-TEST-001.pdf', '%PDF-1.4 fake');
        Storage::disk('r2')->put('projects/1/kyc/aadhaar_front.jpg', 'fake-jpg-bytes');
        Storage::disk('r2')->put('projects/1/wiring/video.mp4', 'fake-mp4-bytes');

        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();

        $lead = Lead::create([
            'reference_no' => 'ZT-LEAD-MEDIA1',
            'consumer_name' => 'Media Guard Consumer',
            'phone' => '9876543299',
            'address' => 'Civil Lines, Sambhal',
            'pincode' => '244302',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        $quotation = Quotation::create([
            'quote_number' => 'ZT-TEST-001',
            'lead_id' => $lead->id,
            'created_by_user_id' => $teleSales->id,
            'generated_stage' => 'tele_sales',
            'capacity_kw' => 3.0,
            'system_type' => 'On-Grid',
            'quote_for' => 'RESIDENTIAL',
            'state' => 'UP',
            'rate' => 58000,
            'base_amount' => 174000,
            'gst_amount' => 15486,
            'net_payable' => 189486,
            'pdf_r2_url' => $r2->url('quotations/ZT-TEST-001.pdf'),
        ]);

        $project = Project::create([
            'project_code' => 'ZT-PRJ-MED01',
            'lead_id' => $lead->id,
            'tele_sales_id' => $teleSales->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
            'wiring_video_r2_url' => $r2->url('projects/1/wiring/video.mp4'),
        ]);

        $kyc = ProjectKycDocument::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $admin->id,
            'aadhaar_front_r2_url' => $r2->url('projects/1/kyc/aadhaar_front.jpg'),
        ]);

        $signedQuoteUrl = URL::temporarySignedRoute('media.download', now()->addMinutes(30), [
            'type' => 'quotation',
            'id' => $quotation->id,
        ]);

        // 1. Unauthenticated guests are blocked everywhere (auth runs before signature check)
        $this->get("/portal/media/quotation/{$quotation->id}")->assertRedirect('/login');
        $this->getJson("/portal/media/quotation/{$quotation->id}")->assertStatus(401);
        $this->get($signedQuoteUrl)->assertRedirect('/login');
        $this->getJson($signedQuoteUrl)->assertStatus(401);
        $this->get("/downloads/media/quotation/{$quotation->id}")->assertRedirect('/login');
        $this->getJson("/downloads/media/quotation/{$quotation->id}")->assertStatus(401);
        $this->get('/media-fallback/quotations/ZT-TEST-001.pdf')->assertRedirect('/login');
        $this->getJson('/media-fallback/quotations/ZT-TEST-001.pdf')->assertStatus(401);
        $this->flushSession();

        // 2. Tele-Sales session can view their quotation, gets 403 on unsigned URL / KYC Aadhaar / Wiring Video
        $this->post('/login', [
            'email' => $teleSales->email,
            'password' => 'Ztrack@123',
        ])->assertRedirect(route('telesales.dashboard'));

        $this->get("/portal/media/quotation/{$quotation->id}?inline=1")->assertOk();
        $this->get("/downloads/media/quotation/{$quotation->id}")->assertStatus(403); // unsigned even when logged in
        $this->get("/portal/media/kyc_aadhaar_front/{$kyc->id}?inline=1")->assertStatus(403);
        $this->get("/portal/media/wiring_video/{$project->id}?inline=1")->assertStatus(403);

        // Logout tele-sales -> media immediately blocked again
        $this->post('/logout')->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();
        $this->get("/portal/media/quotation/{$quotation->id}?inline=1")->assertRedirect('/login');
        $this->flushSession();

        // 3. Admin session succeeds with strict no-store cache headers, revoked on POST /logout
        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'Admin@12345',
        ])->assertRedirect(route('admin.dashboard'));

        $webToken = (string) session('ztrack_api_token');
        $this->assertNotNull(PersonalAccessToken::findToken($webToken));

        $portalRes = $this->get("/portal/media/kyc_aadhaar_front/{$kyc->id}?inline=1")->assertOk();
        $cacheControl = strtolower((string) $portalRes->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertSame('no-cache', strtolower((string) $portalRes->headers->get('Pragma')));

        $this->get($signedQuoteUrl)->assertOk();

        $this->post('/logout')->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();

        $this->assertNull(PersonalAccessToken::findToken($webToken));
        $this->get("/portal/media/kyc_aadhaar_front/{$kyc->id}?inline=1")->assertRedirect('/login');
        $this->get($signedQuoteUrl)->assertRedirect('/login');
        $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $webToken,
        ])->get($signedQuoteUrl)->assertStatus(401);

        // 4. Mobile API Sanctum Bearer token works while logged in and revokes on POST /api/logout
        $apiLogin = $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => 'Admin@12345',
            'device_name' => 'pixel_test',
        ])->assertOk();
        $mobileToken = (string) $apiLogin->json('data.token');
        $this->assertNotEmpty($mobileToken);

        $this->withHeaders(['Authorization' => 'Bearer ' . $mobileToken])
            ->get($signedQuoteUrl)
            ->assertOk();

        $this->withHeaders(['Authorization' => 'Bearer ' . $mobileToken])
            ->postJson('/api/logout')
            ->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $mobileToken,
        ])->get($signedQuoteUrl)->assertStatus(401);
    }

    public function test_sidebar_renders_live_queue_counts_and_independent_scroll_layout(): void
    {
        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $teleSalesA = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $teleSalesB = User::create([
            'custom_id' => 'ZTE-TS-B',
            'name' => 'Tele Sales B',
            'email' => 'telesales.b@ztrackenergy.com',
            'phone' => '9800000101',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => false,
            'is_active' => true,
        ]);
        $teleSupervisor = User::create([
            'custom_id' => 'ZTE-TS-SUP',
            'name' => 'Tele Sales Supervisor',
            'email' => 'telesales.sup@ztrackenergy.com',
            'phone' => '9800000102',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();

        $leadWeb = Lead::create([
            'reference_no' => 'ZT-SB-WEB1',
            'consumer_name' => 'Web Pool Consumer',
            'phone' => '9811110001',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
        ]);
        $leadTsA = Lead::create([
            'reference_no' => 'ZT-SB-TSA1',
            'consumer_name' => 'TS A Consumer',
            'phone' => '9811110002',
            'address' => 'Sector 19, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSalesA->id,
        ]);
        $leadTsB = Lead::create([
            'reference_no' => 'ZT-SB-TSB1',
            'consumer_name' => 'TS B FollowUp Consumer',
            'phone' => '9811110003',
            'address' => 'Sector 20, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'follow_up',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSalesB->id,
        ]);
        $leadSe = Lead::create([
            'reference_no' => 'ZT-SB-SE1',
            'consumer_name' => 'SE Visit Consumer',
            'phone' => '9811110004',
            'address' => 'Sector 21, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'tele_sales_id' => $teleSalesA->id,
            'sales_executive_id' => $salesExec->id,
        ]);

        Project::create([
            'project_code' => 'ZT-PRJ-SB1',
            'lead_id' => $leadWeb->id,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
            'status' => 'upcoming',
        ]);
        Project::create([
            'project_code' => 'ZT-PRJ-SB2',
            'lead_id' => $leadTsA->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
        ]);
        Project::create([
            'project_code' => 'ZT-PRJ-SB3',
            'lead_id' => $leadTsB->id,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
        ]);
        Project::create([
            'project_code' => 'ZT-PRJ-SB4',
            'lead_id' => $leadSe->id,
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'status' => 'undergoing',
        ]);

        $this->actingAs($admin);
        $adminHtml = $this->get('/admin/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('md:sticky md:top-0 md:h-screen overflow-y-auto overscroll-contain', $adminHtml);
        $this->assertStringContainsString('h-full w-72', $adminHtml);
        $this->assertStringContainsString('overflow-x-clip', $adminHtml);
        $this->assertStringContainsString('x-text="docCounts.active">1</span>', $adminHtml);
        $this->assertStringContainsString('x-text="subsidyCounts.active">2</span>', $adminHtml);
        $this->assertStringContainsString('x-text="collectionCounts.active">1</span>', $adminHtml);
        $this->assertStringContainsString('x-text="managerCounts.pending">1</span>', $adminHtml);
        $this->assertStringContainsString('x-text="adminWebsiteCounts.unclaimed">1</span>', $adminHtml);
        $this->assertStringContainsString('x-text="tsCounts.current">2</span>', $adminHtml);
        $this->assertStringContainsString('x-text="tsCounts.follow_up">1</span>', $adminHtml);
        $this->assertStringContainsString('x-text="seCounts.assigned">1</span>', $adminHtml);

        $overview = $this->getJson('/api/admin/overview')->assertOk();
        $this->assertSame(1, $overview->json('data.sidebar_counts.docCounts.active'));
        $this->assertSame(2, $overview->json('data.sidebar_counts.subsidyCounts.active'));
        $this->assertSame(1, $overview->json('data.sidebar_counts.collectionCounts.active'));
        $this->assertSame(1, $overview->json('data.sidebar_counts.managerCounts.pending'));

        // Individual Tele-Sales member only sees their own scoped lead counts (1 current, 0 follow_up)
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($teleSalesA);
        $tsMemberHtml = $this->get('/telesales/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('x-text="tsCounts.current">1</span>', $tsMemberHtml);
        $this->assertStringContainsString('x-text="tsCounts.follow_up">0</span>', $tsMemberHtml);

        // Tele-Sales Supervisor sees full department counts + unclaimed website leads
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($teleSupervisor);
        $tsSupHtml = $this->get('/telesales/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('x-text="tsWebsiteCounts.unclaimed">1</span>', $tsSupHtml);
        $this->assertStringContainsString('x-text="tsCounts.current">2</span>', $tsSupHtml);
        $this->assertStringContainsString('x-text="tsCounts.follow_up">1</span>', $tsSupHtml);
    }
}
