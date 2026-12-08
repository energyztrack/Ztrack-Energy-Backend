<?php

namespace Tests\Feature;

use App\Jobs\SendFcmPushJob;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssignmentPushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            RolePermissionSeeder::class,
            UserSeeder::class,
        ]);
    }

    public function test_fcm_token_registration_and_unread_notifications_endpoints(): void
    {
        Queue::fake([SendFcmPushJob::class]);

        $installer = User::where('sub_role', 'installer')->firstOrFail();
        Sanctum::actingAs($installer);

        $this->postJson('/api/fcm-token', ['fcm_token' => 'device-token-abc-123'])
            ->assertOk();

        $this->assertSame('device-token-abc-123', $installer->fresh()->fcm_token);

        $lead = Lead::create([
            'consumer_name' => 'Asha Verma',
            'phone' => '9876500111',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
            'connection_type' => 'residential',
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
        ]);

        $project = Project::create([
            'project_code' => 'ZTR-2026-8801',
            'lead_id' => $lead->id,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
            'status' => 'upcoming',
        ]);

        $manager = User::where('sub_role', 'manager')->firstOrFail();
        Sanctum::actingAs($manager);

        $this->postJson("/api/manager/projects/{$project->id}/assign-installer", [
            'installer_id' => $installer->id,
        ])->assertOk();

        Queue::assertPushed(SendFcmPushJob::class, function (SendFcmPushJob $job) use ($installer, $project) {
            return $job->userId === $installer->id
                && $job->title === 'New Installation Project Assigned'
                && str_contains($job->body, 'Project ZTR-2026-8801 • Asha Verma')
                && str_contains($job->body, 'Pincode 201301')
                && ($job->data['type'] ?? null) === 'assignment'
                && ($job->data['role'] ?? null) === 'installer'
                && ($job->data['record_id'] ?? null) === (string) $project->id;
        });

        Sanctum::actingAs($installer);
        $unreadRes = $this->getJson('/api/notifications/unread')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.notifications.0.title', 'New Installation Project Assigned')
            ->assertJsonPath('data.notifications.0.data.role', 'installer')
            ->assertJsonPath('data.notifications.0.data.record_id', (string) $project->id);

        $notifId = (string) $unreadRes->json('data.notifications.0.id');
        $this->postJson("/api/notifications/{$notifId}/read")->assertOk();

        $this->getJson('/api/notifications/unread')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_sales_executive_and_documentator_assignment_notifications_fire_for_supervisor_and_admin(): void
    {
        Queue::fake([SendFcmPushJob::class]);

        $admin = User::where('role', 'admin')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $salesExec->update(['fcm_token' => 'sales-fcm-token']);

        $salesSupervisor = User::create([
            'name' => 'Sales Sup',
            'email' => 'sales.sup.push@ztrack.test',
            'phone' => '9876500221',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $salesSupervisor->syncRoles(['sales_executive']);

        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $documentator->update(['fcm_token' => 'doc-fcm-token']);

        $docSupervisor = User::create([
            'name' => 'Doc Sup',
            'email' => 'doc.sup.push@ztrack.test',
            'phone' => '9876500222',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'documentator',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $docSupervisor->syncRoles(['documentator']);

        $lead = Lead::create([
            'consumer_name' => 'Rohan Sharma',
            'phone' => '9876500112',
            'address' => 'Connaught Place, Delhi',
            'pincode' => '110001',
            'capacity_kw' => 3.5,
            'connection_type' => 'residential',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
        ]);

        // 1. Sales Executive Supervisor assigns site visit
        Sanctum::actingAs($salesSupervisor);
        $this->postJson("/api/supervisor/leads/{$lead->id}/assign-member", [
            'member_id' => $salesExec->id,
            'scheduled_visit_date' => '2026-12-15',
            'scheduled_visit_time' => '11:30 AM',
        ])->assertOk();

        Queue::assertPushed(SendFcmPushJob::class, function (SendFcmPushJob $job) use ($salesExec, $lead) {
            return $job->userId === $salesExec->id
                && $job->title === 'New Site Visit Assigned'
                && str_contains($job->body, 'Client: Rohan Sharma')
                && str_contains($job->body, 'Pincode 110001')
                && str_contains($job->body, 'Visit: 2026-12-15 11:30 AM')
                && ($job->data['type'] ?? null) === 'assignment'
                && ($job->data['role'] ?? null) === 'sales_executive'
                && ($job->data['record_id'] ?? null) === (string) $lead->id;
        });

        // 2. Documentator Supervisor assigns compliance packet
        $project = Project::create([
            'project_code' => 'ZTR-2026-8802',
            'lead_id' => $lead->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
        ]);

        Sanctum::actingAs($docSupervisor);
        $this->postJson("/api/supervisor/projects/{$project->id}/assign-member", [
            'member_id' => $documentator->id,
        ])->assertOk();

        Queue::assertPushed(SendFcmPushJob::class, function (SendFcmPushJob $job) use ($documentator, $project) {
            return $job->userId === $documentator->id
                && $job->title === 'New Documentation Packet Assigned'
                && $job->body === 'Project ZTR-2026-8802 • Rohan Sharma is ready for compliance PDF verification.'
                && ($job->data['type'] ?? null) === 'assignment'
                && ($job->data['role'] ?? null) === 'documentator'
                && ($job->data['record_id'] ?? null) === (string) $project->id;
        });

        // 3. Admin reassigns all three via PATCH /api/admin/projects/{id}/assignments
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $installer->update(['fcm_token' => 'inst-fcm-token']);

        $salesExec2 = User::create([
            'name' => 'Sales Two',
            'email' => 'sales2.push@ztrack.test',
            'phone' => '9876500223',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_active' => true,
            'fcm_token' => 'sales2-fcm-token',
        ]);

        $doc2 = User::create([
            'name' => 'Doc Two',
            'email' => 'doc2.push@ztrack.test',
            'phone' => '9876500224',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'documentator',
            'is_active' => true,
            'fcm_token' => 'doc2-fcm-token',
        ]);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/admin/projects/{$project->id}/assignments", [
            'sales_executive_id' => $salesExec2->id,
            'installer_id' => $installer->id,
            'documentator_id' => $doc2->id,
        ])->assertOk();

        Queue::assertPushed(SendFcmPushJob::class, fn (SendFcmPushJob $job) => $job->userId === $salesExec2->id && $job->title === 'New Site Visit Assigned');
        Queue::assertPushed(SendFcmPushJob::class, fn (SendFcmPushJob $job) => $job->userId === $installer->id && $job->title === 'New Installation Project Assigned');
        Queue::assertPushed(SendFcmPushJob::class, fn (SendFcmPushJob $job) => $job->userId === $doc2->id && $job->title === 'New Documentation Packet Assigned');
    }
}
