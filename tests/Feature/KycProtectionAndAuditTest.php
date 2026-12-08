<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\SiteAssessmentForm;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\R2MediaService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KycProtectionAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_private_r2_presigned_urls_and_local_storage_fallback_with_exif_strip(): void
    {
        $this->assertSame('private', config('filesystems.disks.r2.visibility'));

        // 1. Offline local fallback: getSignedUrl resolves cleanly to /storage/... or /media-fallback/...
        Storage::fake('public');
        Storage::fake('r2_local_fallback');
        app('filesystem')->forgetDisk('r2');
        config([
            'filesystems.disks.r2.key' => '',
            'filesystems.disks.r2.secret' => '',
            'filesystems.disks.r2.endpoint' => '',
        ]);

        $r2 = app(R2MediaService::class);
        Storage::disk('public')->put('kyc/projects/12/aadhaar_front_test.webp', 'webp-bytes');
        $localUrl = $r2->getSignedUrl('kyc/projects/12/aadhaar_front_test.webp', 20);
        $this->assertNotNull($localUrl);
        $this->assertStringContainsString('/storage/kyc/projects/12/aadhaar_front_test.webp', $localUrl);

        // 2. Private R2 configured with temporaryUrl support: generates 20-minute presigned URL
        $fakeR2 = Storage::fake('r2');
        if ($fakeR2 instanceof FilesystemAdapter) {
            $fakeR2->buildTemporaryUrlsUsing(function (string $path, \DateTimeInterface $expiration) {
                $minutes = now()->diffInMinutes($expiration, false);
                return "https://r2-signed.example.test/{$path}?X-Amz-Expires=" . max(1, $minutes * 60) . '&X-Amz-Signature=sig123';
            });
        }

        // Upload clean KYC image -> WebP strips EXIF metadata & stores clean relative path
        $upload = UploadedFile::fake()->image('aadhaar_front.jpg', 900, 600);
        $stored = $r2->uploadCleanDocument($upload, 'kyc/projects/12', 'kyc/projects/12/aadhaar_front_uuid.webp');

        $this->assertSame('kyc/projects/12/aadhaar_front_uuid.webp', $stored['path']);
        Storage::disk('r2')->assertExists('kyc/projects/12/aadhaar_front_uuid.webp');
        $rawBytes = Storage::disk('r2')->get('kyc/projects/12/aadhaar_front_uuid.webp');
        $this->assertTrue(str_starts_with($rawBytes, 'RIFF') && substr($rawBytes, 8, 4) === 'WEBP');
        $this->assertStringNotContainsString('Exif', $rawBytes);

        $signedUrl = $r2->getSignedUrl($stored['path'], 20);
        $this->assertStringContainsString('X-Amz-Signature=sig123', (string) $signedUrl);
        $this->assertStringContainsString('kyc/projects/12/aadhaar_front_uuid.webp', (string) $signedUrl);
    }

    public function test_kyc_view_and_excel_export_write_immutable_audit_logs_and_encrypted_pii(): void
    {
        $fakeR2 = Storage::fake('r2');
        if ($fakeR2 instanceof FilesystemAdapter) {
            $fakeR2->buildTemporaryUrlsUsing(fn (string $path, \DateTimeInterface $exp) => "https://r2-signed.example.test/{$path}?X-Amz-Signature=ok");
        }

        $admin = User::where('role', 'admin')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();

        // Password and PIN remain salted Hash::make hashes
        $this->assertTrue(Hash::check('Admin@12345', $admin->password));

        $lead = Lead::create([
            'reference_no' => 'ZT-SEC-101',
            'source' => 'website_form',
            'consumer_name' => 'Karan Verma',
            'phone' => '9811223344',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'sales_executive_id' => $salesExec->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
        ]);

        SiteVisit::create([
            'lead_id' => $lead->id,
            'sales_executive_id' => $salesExec->id,
            'executive_selfie_r2_url' => "visits/{$lead->id}/selfie.webp",
            'visit_lat' => 28.57,
            'visit_lng' => 77.32,
            'visited_at' => now(),
        ]);

        $project = Project::create([
            'project_code' => 'ZTR-2026-8801',
            'lead_id' => $lead->id,
            'sales_executive_id' => $salesExec->id,
            'documentator_id' => $documentator->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
        ]);

        SiteAssessmentForm::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'filled_by_user_id' => $salesExec->id,
            'date_of_dev_done' => now()->toDateString(),
            'client_name' => 'Karan Verma',
            'project_capacity' => 3.0,
            'roof_type' => 'rcc_flat',
            'assessment_pdf_r2_url' => "leads/{$lead->id}/assessments/assess.pdf",
        ]);

        Storage::disk('r2')->put("kyc/projects/{$project->id}/aadhaar_front.webp", 'img-bytes');
        Storage::disk('r2')->put("kyc/projects/{$project->id}/state_cheque.webp", 'cheque-bytes');

        $kyc = ProjectKycDocument::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $salesExec->id,
            'aadhaar_front_r2_url' => "kyc/projects/{$project->id}/aadhaar_front.webp",
            'state_subsidy_security_cheque_r2_url' => "kyc/projects/{$project->id}/state_cheque.webp",
            'aadhaar_number' => '123456789012',
            'pan_number' => 'ABCDE1234F',
            'security_cheque_number' => 'CHQ-998877',
        ]);

        // Raw DB columns must store encrypted ciphertext, not plaintext PII
        $rawRow = DB::table('project_kyc_documents')->where('id', $kyc->id)->first();
        $this->assertNotSame('123456789012', $rawRow->aadhaar_number);
        $this->assertNotSame('ABCDE1234F', $rawRow->pan_number);
        $this->assertNotSame('CHQ-998877', $rawRow->security_cheque_number);
        $this->assertSame('123456789012', $kyc->fresh()->aadhaar_number);
        $this->assertSame('ABCDE1234F', $kyc->fresh()->pan_number);
        $this->assertSame('CHQ-998877', $kyc->fresh()->security_cheque_number);

        // Documentator fetches KYC/cheque URLs -> signed URLs returned + VIEWED_SENSITIVE_KYC logged
        Sanctum::actingAs($documentator);
        $docRes = $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40', 'HTTP_USER_AGENT' => 'ZtrackMobile/1.0'])
            ->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk();

        $this->assertStringContainsString(
            'X-Amz-Signature=ok',
            (string) $docRes->json('data.project.kyc_and_assessment_files.aadhaar_front_r2_url')
        );
        $this->assertStringContainsString(
            'X-Amz-Signature=ok',
            (string) $docRes->json('data.project.security_cheques.state_subsidy_security_cheque.photo_r2_url')
        );

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $documentator->id,
            'sub_role' => 'documentator',
            'project_id' => $project->id,
            'action' => 'VIEWED_SENSITIVE_KYC',
            'ip_address' => '10.20.30.40',
            'user_agent' => 'ZtrackMobile/1.0',
        ]);

        // Sales Executive fetches visit -> VIEWED_SENSITIVE_KYC logged
        Sanctum::actingAs($salesExec);
        $execRes = $this->getJson("/api/executive/visits/{$lead->id}")->assertOk();
        $this->assertStringContainsString(
            'X-Amz-Signature=ok',
            (string) $execRes->json('data.visit.kyc_documents.aadhaar_front_r2_url')
        );
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $salesExec->id,
            'sub_role' => 'sales_executive',
            'project_id' => $project->id,
            'action' => 'VIEWED_SENSITIVE_KYC',
        ]);

        // Admin views project + downloads KYC + exports Website Excel -> both logged
        Sanctum::actingAs($admin);
        $this->getJson("/api/admin/projects/{$project->id}")->assertOk();
        $this->get("/portal/media/kyc_aadhaar_front/{$kyc->id}")->assertOk();
        $this->get('/api/admin/website-data/export?format=xlsx')->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'role' => 'admin',
            'project_id' => $project->id,
            'action' => 'VIEWED_SENSITIVE_KYC',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'role' => 'admin',
            'action' => 'EXPORTED_WEBSITE_EXCEL',
        ]);

        // AuditLog records are strictly immutable
        $log = AuditLog::latest('id')->firstOrFail();
        $this->expectException(\LogicException::class);
        $log->delete();
    }

    public function test_public_inquiry_form_renders_and_enforces_dpdp_consent_checkbox(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('dpdp_consent', $html);
        $this->assertStringContainsString(
            'I consent to Ztrack Energy processing my details &amp; KYC documents for PM Surya Ghar solar &amp; DISCOM net-metering.',
            $html
        );

        // Reject unchecked DPDP consent when submitted from the web form
        $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Neha Gupta',
            'phone' => '9876543210',
            'address' => 'Mayur Vihar, Delhi',
            'pincode' => '110091',
            'capacity_kw' => 3,
            'connection_type' => 'residential',
            'dpdp_consent_required' => 1,
            'dpdp_consent' => false,
        ])->assertStatus(422)->assertJsonValidationErrors('dpdp_consent');

        // Accept when DPDP consent is checked
        $res = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Neha Gupta',
            'phone' => '9876543210',
            'address' => 'Mayur Vihar, Delhi',
            'pincode' => '110091',
            'capacity_kw' => 3,
            'connection_type' => 'residential',
            'dpdp_consent_required' => 1,
            'dpdp_consent' => true,
        ])->assertCreated();

        $lead = Lead::findOrFail((int) $res->json('data.lead.id'));
        $this->assertTrue((bool) ($lead->custom_fields_json['dpdp_consent'] ?? false));
    }
}
