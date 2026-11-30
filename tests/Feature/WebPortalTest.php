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

    public function test_authenticated_admin_and_all_web_roles_can_access_web_portal_and_logout(): void
    {
        $accounts = [
            ['admin@ztrackenergy.com', 'Admin@12345'],
            ['telesales@ztrackenergy.com', 'Ztrack@123'],
            ['sales@ztrackenergy.com', 'Ztrack@123'],
            ['docs@ztrackenergy.com', 'Ztrack@123'],
            ['subsidy@ztrackenergy.com', 'Ztrack@123'],
        ];

        foreach ($accounts as [$email, $password]) {
            $this->post('/login', [
                'email' => $email,
                'password' => $password,
            ])->assertRedirect('/portal');

            $this->get('/portal')
                ->assertOk()
                ->assertSee('Ztrack Solar Operations Portal');

            $this->post('/logout')->assertRedirect('/login');
        }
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
