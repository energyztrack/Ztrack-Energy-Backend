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
            ['collection@ztrackenergy.com', 'Ztrack@123', '/portal'],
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

    public function test_role_web_routes_enforce_permissions(): void
    {
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $this->actingAs($teleSales);

        $this->get('/telesales/leads')->assertOk();
        $this->get('/telesales/leads/1')->assertOk();
        $this->get('/admin/dashboard')->assertStatus(403);
        $this->get('/executive/visits')->assertStatus(403);

        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $this->actingAs($salesExec);
        $this->get('/executive/visits/1')->assertOk();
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
}
