<?php

namespace Tests\Feature;

use App\Http\Resources\LeadResource;
use App\Http\Resources\ProjectResource;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\User;
use App\Services\R2MediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use Tests\TestCase;

class LocationLinkVisibilityAndConsumerGpsTest extends TestCase
{
    use RefreshDatabase;

    private function makeEmployee(string $subRole, string $email): User
    {
        $user = User::create([
            'name' => ucfirst($subRole) . ' Extra',
            'email' => $email,
            'phone' => '9' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
            'password' => Hash::make('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => $subRole,
            'is_active' => true,
        ]);
        $user->syncRoles([$subRole]);

        return $user;
    }

    public function test_gps_overlay_uses_device_reverse_geocode_ignores_consumer_db_address_and_never_stamps_location_url(): void
    {
        $this->seed();
        Storage::fake('r2');
        \Illuminate\Support\Facades\Cache::flush();

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::sequence()
                ->push([
                    'display_name' => 'Gomti Nagar, Lucknow, Uttar Pradesh, 226010, India',
                    'address' => [
                        'road' => 'Vibhuti Khand Road',
                        'suburb' => 'Gomti Nagar',
                        'city' => 'Lucknow',
                        'state' => 'Uttar Pradesh',
                        'postcode' => '226010',
                        'country' => 'India',
                    ],
                ], 200)
                ->push('', 404),
            '*' => Http::response('', 404),
        ]);

        $lead = Lead::create([
            'reference_no' => 'ZTL-GPS-ADDR-01',
            'consumer_name' => 'Surya Sharma',
            'phone' => '9810011223',
            'address' => 'Plot 42, Sector 62, Near Sai Mandir',
            'city' => 'Noida',
            'pincode' => '201301',
            'state' => 'Uttar Pradesh',
            'capacity_kw' => 5.0,
            'payment_mode' => 'post_connection',
            'source' => 'tele_sales_call',
            'current_stage' => 'visit_assigned',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.6279,77.3649',
        ]);

        $r2 = app(R2MediaService::class);
        $method = new ReflectionMethod(R2MediaService::class, 'resolveGeoOverlayData');
        $method->setAccessible(true);

        $geoDevice = $method->invoke($r2, 26.8467, 80.9462, $lead);
        $this->assertSame('Lucknow, Uttar Pradesh, India', $geoDevice['heading']);
        $this->assertStringContainsString('Vibhuti Khand Road', $geoDevice['full_address']);
        $this->assertStringContainsString('226010', $geoDevice['full_address']);
        $this->assertStringNotContainsString('Plot 42', $geoDevice['full_address']);
        $this->assertStringNotContainsString('201301', $geoDevice['full_address']);

        Http::assertSent(fn ($req) => str_contains($req->url(), 'nominatim.openstreetmap.org/reverse')
            && $req->header('User-Agent')[0] === 'ZtrackSolarApp/1.0');

        // Offline fallback must use Lat/Lng of device, never consumer DB address
        \Illuminate\Support\Facades\Cache::flush();
        $geoOffline = $method->invoke($r2, 28.6279, 77.3649, $lead);
        $this->assertSame('Site Location, India', $geoOffline['heading']);
        $this->assertSame('Lat 28.627900, Lng 77.364900', $geoOffline['full_address']);

        $result = $r2->stampAndUpload(
            UploadedFile::fake()->image('rooftop.jpg', 1200, 900),
            'test-consumer-overlay',
            28.6279,
            77.3649,
            '2026-12-03T13:35:00+05:30',
            null,
            $lead,
            'Thursday, 03/12/2026 01:35 PM GMT +05:30'
        );

        $this->assertSame('2026-12-03T13:35:00+05:30', $result['stamped_at']);
        $this->assertNotEmpty($result['url']);
        $this->assertNotEmpty($result['path']);
        $binary = Storage::disk($r2->disk())->get($result['path']);
        $this->assertNotEmpty($binary);
        $this->assertLessThanOrEqual(300 * 1024, strlen($binary));

        // Confirm overlay rendering method does not print Map URL onto the stamped bitmap.
        $overlayMethod = new ReflectionMethod(R2MediaService::class, 'applyGpsMapCameraOverlay');
        $this->assertLessThanOrEqual(5, $overlayMethod->getNumberOfParameters());
        $serviceSource = file_get_contents(app_path('Services/R2MediaService.php'));
        $this->assertStringContainsString('Note : Captured by Ztrack GPS Camera', $serviceSource);
        $this->assertStringNotContainsString("'Map : '", $serviceSource);
    }

    public function test_whatsapp_location_link_restricted_strictly_to_five_roles_and_initial_telesales(): void
    {
        $this->seed();

        $superAdmin = User::where('email', 'superadmin@ztrackenergy.com')->firstOrFail();
        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $assignedExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $unassignedExec = User::where('email', 'sales.lko@ztrackenergy.com')->firstOrFail();
        $assignedInstaller = User::where('email', 'installer@ztrackenergy.com')->firstOrFail();
        $unassignedInstaller = $this->makeEmployee('installer', 'installer.other@ztrackenergy.com');
        $documentator = User::where('email', 'docs@ztrackenergy.com')->firstOrFail();
        $subsidyUser = User::where('email', 'subsidy@ztrackenergy.com')->firstOrFail();
        $assignedCollector = User::where('email', 'collection@ztrackenergy.com')->firstOrFail();
        $unassignedCollector = $this->makeEmployee('collection_team', 'collection.other@ztrackenergy.com');

        $secretUrl = 'https://maps.app.goo.gl/ZtrackSecretConsumerPin9988';

        // 1. Tele-Sales can submit and view/edit during initial pre-conversion lead stage.
        Sanctum::actingAs($teleSales);
        $createRes = $this->postJson('/api/telesales/leads', [
            'consumer_name' => 'SecretPin Consumer',
            'phone' => '9876540011',
            'address' => '18 Civil Lines, Noida',
            'city' => 'Noida',
            'pincode' => '201301',
            'state' => 'UP',
            'capacity_kw' => 4,
            'payment_mode' => 'post_connection',
            'whatsapp_location_link' => $secretUrl,
        ])->assertCreated();

        $leadId = (int) $createRes->json('data.lead.id');
        $createRes->assertJsonPath('data.lead.whatsapp_location_link', $secretUrl);

        $this->putJson("/api/telesales/leads/{$leadId}", [
            'address' => '18B Civil Lines, Noida',
            'whatsapp_location_link' => $secretUrl,
        ])->assertOk()->assertJsonPath('data.lead.whatsapp_location_link', $secretUrl);

        // 2. Move lead downstream via forward-to-sales -> tele_sales must no longer receive or edit whatsapp_location_link.
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', null);

        $teleAfterAssign = $this->getJson("/api/telesales/leads/{$leadId}")->assertOk();
        $this->assertArrayNotHasKey('whatsapp_location_link', $teleAfterAssign->json('data.lead'));

        $teleAfterEditAttempt = $this->putJson("/api/telesales/leads/{$leadId}", [
            'whatsapp_location_link' => 'https://maps.google.com/?q=1,1',
        ])->assertOk();
        $this->assertArrayNotHasKey('whatsapp_location_link', $teleAfterEditAttempt->json('data.lead'));
        $this->assertSame($secretUrl, Lead::findOrFail($leadId)->whatsapp_location_link);

        $escapedSecret = trim((string) json_encode($secretUrl, JSON_THROW_ON_ERROR), '"');

        // Sales Exec Supervisor assigns visit to $assignedExec before $assignedExec views it.
        $execSupervisor = $this->makeEmployee('sales_executive', 'exec.sup.vis@ztrackenergy.com');
        $execSupervisor->update(['is_supervisor' => true]);
        Sanctum::actingAs($execSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $assignedExec->id,
            'scheduled_visit_date' => now()->addDay()->toDateString(),
        ])->assertOk();

        // 3. Assigned Sales Executive CAN view; Unassigned Sales Executive CANNOT.
        Sanctum::actingAs($assignedExec);
        $this->getJson('/api/executive/visits')
            ->assertOk()
            ->assertJsonPath('data.visits.0.whatsapp_location_link', $secretUrl)
            ->assertJsonPath('data.grouped_by_pincode.0.visits.0.whatsapp_location_link', $secretUrl);
        $this->getJson("/api/executive/visits/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.visit.whatsapp_location_link', $secretUrl);

        $lead = Lead::findOrFail($leadId);
        Sanctum::actingAs($unassignedExec);
        $otherExecRes = $this->getJson('/api/executive/visits')->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $otherExecRes->getContent());
        $this->assertStringNotContainsString($secretUrl, $otherExecRes->getContent());
        $reqOtherExec = Request::create('/api/executive/visits', 'GET');
        $reqOtherExec->setUserResolver(fn () => $unassignedExec);
        $serializedForOtherExec = (new LeadResource($lead))->toArray($reqOtherExec);
        $this->assertArrayNotHasKey('whatsapp_location_link', $serializedForOtherExec);

        // 4. Create Project at installers_onsite -> Assigned Installer sees it; Unassigned Installer does not.
        $project = Project::create([
            'project_code' => 'SRP-VIS-0001',
            'lead_id' => $lead->id,
            'sales_executive_id' => $assignedExec->id,
            'installer_id' => $assignedInstaller->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
        ]);
        ProjectKycDocument::create([
            'project_id' => $project->id,
            'lead_id' => $lead->id,
            'documentator_compiled_pdf_r2_url' => 'https://example.com/compiled.pdf',
        ]);
        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'disbursed',
            'central_disbursed_amount' => 78000,
        ]);

        Sanctum::actingAs($assignedInstaller);
        $this->getJson('/api/installer/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.lead.whatsapp_location_link', $secretUrl);
        $this->getJson("/api/installer/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.lead.whatsapp_location_link', $secretUrl);
        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.lead.whatsapp_location_link', $secretUrl);

        Sanctum::actingAs($unassignedInstaller);
        $unassignedInstIndex = $this->getJson('/api/installer/projects')->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $unassignedInstIndex->getContent());
        $this->getJson("/api/projects/{$project->id}")->assertForbidden();
        $reqUnassignedInst = Request::create('/api/projects/' . $project->id, 'GET');
        $reqUnassignedInst->setUserResolver(fn () => $unassignedInstaller);
        $projForOtherInst = (new ProjectResource($project->fresh(['lead'])))->toArray($reqUnassignedInst);
        $this->assertArrayNotHasKey('whatsapp_location_link', $projForOtherInst['lead']);

        // 5. Documentator is STRICTLY BLOCKED across Documentator endpoints and shared /projects/{id}.
        $project->update([
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'documentator_id' => $documentator->id,
        ]);
        Sanctum::actingAs($documentator);
        $docIndex = $this->getJson('/api/documentator/projects')->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $docIndex->getContent());
        $this->assertArrayNotHasKey('whatsapp_location_link', $docIndex->json('data.projects.data.0.consumer_details'));

        $docShow = $this->getJson("/api/documentator/projects/{$project->id}")->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $docShow->getContent());
        $this->assertArrayNotHasKey('whatsapp_location_link', $docShow->json('data.project.consumer_details'));

        $docGenericShow = $this->getJson("/api/projects/{$project->id}")->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $docGenericShow->getContent());
        $this->assertArrayNotHasKey('whatsapp_location_link', $docGenericShow->json('data.project.lead'));

        // 6. Subsidy Team is STRICTLY BLOCKED across Subsidy endpoints & /projects/{id} (including location_map_url).
        $project->update([
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'subsidy_team_id' => $subsidyUser->id,
        ]);
        Sanctum::actingAs($subsidyUser);
        $subIndex = $this->getJson('/api/subsidy/projects')->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $subIndex->getContent());
        $this->assertArrayNotHasKey('whatsapp_location_link', $subIndex->json('data.projects.data.0.lead'));

        $subPatch = $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'disbursed',
            'central_disbursed_amount' => 78000,
        ])->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $subPatch->getContent());
        $this->assertArrayNotHasKey('whatsapp_location_link', $subPatch->json('data.project.lead'));

        $subGenericShow = $this->getJson("/api/projects/{$project->id}")->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $subGenericShow->getContent());
        $this->assertArrayNotHasKey('whatsapp_location_link', $subGenericShow->json('data.project.lead'));

        // 7. Assigned Collection Team CAN view; Unassigned Collection Team CANNOT when assigned to another collector.
        $project->update([
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'collection_team_id' => $assignedCollector->id,
        ]);
        Sanctum::actingAs($assignedCollector);
        $this->getJson('/api/collection/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.lead.whatsapp_location_link', $secretUrl)
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.whatsapp_location_link', $secretUrl);
        $this->getJson("/api/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.lead.whatsapp_location_link', $secretUrl);

        Sanctum::actingAs($unassignedCollector);
        $otherColRes = $this->getJson('/api/collection/projects')->assertOk();
        $this->assertStringNotContainsString($escapedSecret, $otherColRes->getContent());
        $reqOtherCol = Request::create('/api/projects/' . $project->id, 'GET');
        $reqOtherCol->setUserResolver(fn () => $unassignedCollector);
        $projForOtherCol = (new ProjectResource($project->fresh(['lead'])))->toArray($reqOtherCol);
        $this->assertArrayNotHasKey('whatsapp_location_link', $projForOtherCol['lead']);

        // 8. Admin and Super Admin CAN always view across Admin & Project endpoints.
        foreach ([$admin, $superAdmin] as $privileged) {
            Sanctum::actingAs($privileged);
            $this->getJson('/api/admin/leads')
                ->assertOk()
                ->assertJsonPath('data.leads.data.0.whatsapp_location_link', $secretUrl);
            $this->getJson("/api/admin/projects/{$project->id}")
                ->assertOk()
                ->assertJsonPath('data.project.lead.whatsapp_location_link', $secretUrl);
            $this->getJson("/api/projects/{$project->id}")
                ->assertOk()
                ->assertJsonPath('data.project.lead.whatsapp_location_link', $secretUrl);
        }

        // 9. Web Blade views strictly enforce role visibility and remove Open Location from Documentator & Subsidy sections.
        $opsHtml = view('portal.partials.operations')->render();
        $docStart = strpos($opsHtml, '<section x-show="tab === \'doc_incoming\'');
        $subStart = strpos($opsHtml, '<section x-show="tab === \'subsidy_queue\'');
        $colStart = strpos($opsHtml, '<section x-show="tab === \'collection_queue\'');
        $this->assertNotFalse($docStart);
        $this->assertNotFalse($subStart);
        $this->assertNotFalse($colStart);
        $docSection = substr($opsHtml, $docStart, $subStart - $docStart);
        $subSection = substr($opsHtml, $subStart, $colStart - $subStart);
        $colSection = substr($opsHtml, $colStart);
        $this->assertStringNotContainsString('Open Location Link', $docSection);
        $this->assertStringNotContainsString('Open Location Link', $subSection);
        $this->assertStringContainsString('canViewConsumerLocationLink()', $colSection);
        $this->assertStringContainsString('Open Location Link', $colSection);
    }
}
