<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->assertStringContainsString('<main class="flex-1 p-4 sm:p-6 overflow-y-auto">', $html);
        $this->assertStringContainsString('async api(url, options = {})', $html);
        $this->assertStringContainsString("'X-CSRF-TOKEN': csrfToken", $html);
        $this->assertStringContainsString('directLeadModal.error', $html);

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
}
