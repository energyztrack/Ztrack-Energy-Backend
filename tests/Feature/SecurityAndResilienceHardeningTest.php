<?php

namespace Tests\Feature;

use App\Http\Middleware\UploadSecurityMiddleware;
use App\Jobs\QueueHeartbeatJob;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Services\FcmNotificationService;
use App\Services\R2MediaService;
use App\Support\CircuitBreaker;
use App\Support\Totp;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Kreait\Firebase\Exception\Messaging\ServerUnavailable;
use Laravel\Sanctum\Sanctum;
use Monolog\Formatter\JsonFormatter;
use Tests\TestCase;

class SecurityAndResilienceHardeningTest extends TestCase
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

    public function test_idor_guards_block_cross_employee_access_across_all_roles(): void
    {
        $tele1 = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $tele2 = User::create([
            'name' => 'Tele Two', 'email' => 'tele2@ztrackenergy.com', 'phone' => '9888000001',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'tele_sales', 'is_active' => true,
        ]);
        $exec1 = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $exec2 = User::create([
            'name' => 'Exec Two', 'email' => 'exec2@ztrackenergy.com', 'phone' => '9888000002',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'sales_executive', 'is_active' => true,
        ]);
        $mgr1 = User::where('email', 'manager@ztrack.com')->firstOrFail();
        $mgr2 = User::create([
            'name' => 'Manager Two', 'email' => 'mgr2@ztrackenergy.com', 'phone' => '9888000003',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'manager', 'is_active' => true,
        ]);
        $inst1 = User::where('email', 'installer@ztrackenergy.com')->firstOrFail();
        $inst2 = User::create([
            'name' => 'Installer Two', 'email' => 'inst2@ztrackenergy.com', 'phone' => '9888000004',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'installer', 'is_active' => true,
        ]);
        $doc1 = User::where('email', 'docs@ztrackenergy.com')->firstOrFail();
        $doc2 = User::create([
            'name' => 'Doc Two', 'email' => 'doc2@ztrackenergy.com', 'phone' => '9888000005',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'documentator', 'is_active' => true,
        ]);
        $sub1 = User::where('email', 'subsidy@ztrackenergy.com')->firstOrFail();
        $sub2 = User::create([
            'name' => 'Subsidy Two', 'email' => 'sub2@ztrackenergy.com', 'phone' => '9888000006',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'subsidy_team', 'is_active' => true,
        ]);
        $col1 = User::where('email', 'collection@ztrackenergy.com')->firstOrFail();
        $col2 = User::create([
            'name' => 'Collection Two', 'email' => 'col2@ztrackenergy.com', 'phone' => '9888000007',
            'password' => Hash::make('Ztrack@123'), 'role' => 'employee', 'sub_role' => 'collection_team', 'is_active' => true,
        ]);

        $lead = Lead::create([
            'reference_no' => 'ZTR-IDOR-001',
            'consumer_name' => 'IDOR Consumer',
            'phone' => '9777000001',
            'address' => '12 Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
            'payment_mode' => 'pre_payment',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'tele_sales_id' => $tele1->id,
            'sales_executive_id' => $exec1->id,
        ]);

        $followUp = LeadFollowUp::create([
            'lead_id' => $lead->id,
            'reverted_by' => $exec1->id,
            'assigned_to' => $tele1->id,
            'remarks' => 'Customer requested evening callback',
            'reason' => 'need_time',
            'callback_date' => now()->addDay()->toDateString(),
            'status' => 'pending',
        ]);

        $quotation = Quotation::create([
            'quote_number' => 'QT-IDOR-001',
            'lead_id' => $lead->id,
            'created_by_user_id' => $tele1->id,
            'capacity_kw' => 5.0,
            'panel_capacity_wp' => 540,
            'system_type' => 'on_grid',
            'property_type' => 'residential',
            'total_price' => 300000,
            'central_subsidy_amount' => 78000,
            'state_subsidy_amount' => 0,
            'final_payable_amount' => 222000,
        ]);

        $project = Project::create([
            'project_code' => 'ZTR-PRJ-IDOR',
            'lead_id' => $lead->id,
            'tele_sales_id' => $tele1->id,
            'sales_executive_id' => $exec1->id,
            'manager_id' => $mgr1->id,
            'installer_id' => $inst1->id,
            'documentator_id' => $doc1->id,
            'subsidy_team_id' => $sub1->id,
            'collection_team_id' => $col1->id,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
            'status' => 'upcoming',
        ]);

        // Tele-Sales 2 blocked from Tele-Sales 1's lead, follow-up, and quotation
        Sanctum::actingAs($tele2);
        $this->getJson("/api/telesales/leads/{$lead->id}")->assertStatus(403);
        $this->putJson("/api/telesales/leads/{$lead->id}", ['consumer_name' => 'Hijacked'])->assertStatus(403);
        $this->putJson("/api/leads/{$lead->id}", ['consumer_name' => 'Hijacked'])->assertStatus(403);
        $this->putJson("/api/telesales/follow-ups/{$followUp->id}", ['status' => 'resolved'])->assertStatus(403);
        $this->getJson("/api/quotations/{$quotation->id}")->assertStatus(403);
        $this->postJson("/api/quotations/{$quotation->id}/share-whatsapp")->assertStatus(403);

        // Sales Exec 2 blocked from Exec 1's visit
        Sanctum::actingAs($exec2);
        $this->getJson("/api/executive/visits/{$lead->id}")->assertStatus(403);
        $this->postJson("/api/executive/visits/{$lead->id}/follow-up", ['reason' => 'need_time', 'remarks' => 'Hijack'])->assertStatus(403);

        // Manager 2 blocked from project already claimed by Manager 1 (API + Web media download)
        $project->update(['wiring_video_r2_url' => 'projects/wiring/test.mp4']);
        Sanctum::actingAs($mgr2);
        $this->getJson("/api/manager/projects/{$project->id}")->assertStatus(403);
        $this->getJson("/api/projects/{$project->id}")->assertStatus(403);
        $this->postJson("/api/manager/projects/{$project->id}/assign-installer", ['installer_id' => $inst1->id])->assertStatus(403);
        $this->actingAs($mgr2)->get("/downloads/media/wiring_video/{$project->id}")->assertStatus(403);

        // Installer 2 blocked from Installer 1's project
        $project->update(['current_stage' => 'installers_onsite', 'active_team' => 'installer']);
        Sanctum::actingAs($inst2);
        $this->getJson("/api/installer/projects/{$project->id}")->assertStatus(403);
        $this->postJson("/api/installer/projects/{$project->id}/unavailable", ['reason' => 'Spoof'])->assertStatus(403);

        // Documentator 2 blocked from Documentator 1's project
        $project->update(['current_stage' => 'documentation', 'active_team' => 'documentator']);
        Sanctum::actingAs($doc2);
        $this->getJson("/api/documentator/projects/{$project->id}")->assertStatus(403);

        // Subsidy 2 blocked from Subsidy 1's project
        $project->update(['current_stage' => 'subsidy_processing', 'active_team' => 'subsidy_team']);
        Sanctum::actingAs($sub2);
        $this->getJson("/api/subsidy/projects/{$project->id}")->assertStatus(403);

        // Collection 2 blocked from Collection 1's project
        $project->update(['current_stage' => 'subsidy_collection', 'active_team' => 'collection_team']);
        Sanctum::actingAs($col2);
        $this->getJson("/api/collection/projects/{$project->id}")->assertStatus(403);
    }

    public function test_upload_security_rejects_double_extensions_and_polyglots_and_sanitizes_paths(): void
    {
        $installer = User::where('email', 'installer@ztrackenergy.com')->firstOrFail();
        $lead = Lead::create([
            'reference_no' => 'ZTR-UPL-001', 'consumer_name' => 'Upload Consumer', 'phone' => '9777000002',
            'address' => '14 Park Road', 'pincode' => '201301', 'capacity_kw' => 3.0,
            'current_stage' => 'installers_onsite', 'active_team' => 'installer',
        ]);
        $project = Project::create([
            'project_code' => 'ZTR-PRJ-UPL', 'lead_id' => $lead->id, 'installer_id' => $installer->id,
            'current_stage' => 'installers_onsite', 'active_team' => 'installer', 'status' => 'undergoing',
        ]);

        Sanctum::actingAs($installer);

        // 1. Double-extension spoof (valid PNG header, ".php.png" filename)
        $fakeImageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $doubleExt = UploadedFile::fake()->createWithContent('shell.php.png', $fakeImageBytes);
        $this->postJson("/api/installer/projects/{$project->id}/proofs/inverter_installation", [
            'photo' => $doubleExt, 'latitude' => 28.61, 'longitude' => 77.23,
        ])->assertStatus(422);

        // 2. Polyglot JPEG containing <?php open tag
        $polyglot = UploadedFile::fake()->createWithContent('avatar.jpg', "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>");
        $this->postJson("/api/installer/projects/{$project->id}/proofs/inverter_installation", [
            'photo' => $polyglot, 'latitude' => 28.61, 'longitude' => 77.23,
        ])->assertStatus(422);

        // 3. Traversal filename sent to R2MediaService::uploadRawFile -> stored under UUID with canonical ext
        $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $traversalPdf = UploadedFile::fake()->createWithContent('../../etc/passwd.pdf', $pdfBytes);
        $stored = app(R2MediaService::class)->uploadRawFile($traversalPdf, 'projects/test');
        $this->assertStringNotContainsString('..', $stored['path']);
        $this->assertStringEndsWith('.' . UploadSecurityMiddleware::canonicalExtension($traversalPdf, 'pdf'), $stored['path']);

        // 4. Local fallback media path traversal blocked when local fallback disk is active
        Storage::forgetDisk('r2');
        config()->set('filesystems.disks.r2.key', null);
        $this->actingAs($installer)->get('/media-fallback/..%2F.env')->assertStatus(403);
        Storage::fake('r2');
    }

    public function test_ssrf_protection_blocks_private_loopback_and_metadata_urls(): void
    {
        $badUrls = [
            'http://127.0.0.1/admin',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.5:8080/',
            'http://192.168.1.1/',
            'http://localhost:8000/',
            'http://2130706433/',
            'file:///etc/passwd',
            'javascript:alert(1)',
        ];

        foreach ($badUrls as $idx => $bad) {
            $this->postJson('/api/public/inquiry', [
                'consumer_name' => 'SSRF Probe',
                'phone' => sprintf('977600%04d', $idx),
                'address' => '100 Main Road',
                'pincode' => '201301',
                'capacity_kw' => 3.0,
                'connection_type' => 'residential',
                'whatsapp_location_link' => $bad,
            ])->assertStatus(422)->assertJsonValidationErrors('whatsapp_location_link');
        }

        // Valid Google Maps link succeeds
        $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Valid Consumer',
            'phone' => '9776009999',
            'address' => '100 Main Road',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.6139,77.2090',
        ])->assertStatus(201);
    }

    public function test_security_headers_csp_hsts_and_session_cookie_defaults(): void
    {
        // Works both over direct HTTPS and behind Nginx TLS termination (X-Forwarded-Proto: https)
        $web = $this->withHeader('X-Forwarded-Proto', 'https')->get('/login');
        $web->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        $this->assertStringContainsString('microphone=()', (string) $web->headers->get('Permissions-Policy'));
        $csp = (string) $web->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);

        $api = $this->getJson('/api/v1/health');
        $api->assertOk();
        $this->assertSame(
            "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
            $api->headers->get('Content-Security-Policy')
        );

        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $this->assertSame(10080, config('sanctum.expiration'));
    }

    public function test_all_eloquent_models_use_strict_fillable_never_unguarded(): void
    {
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\' . basename($file, '.php');
            if (!is_subclass_of($class, Model::class)) {
                continue;
            }
            $model = new $class();
            $this->assertNotEmpty($model->getFillable(), "{$class} must define strict \$fillable.");
            $this->assertNotSame([], $model->getGuarded(), "{$class} must never set \$guarded = [].");
        }
    }

    public function test_token_refresh_rotates_token_and_revokes_previous_one(): void
    {
        $login = $this->postJson('/api/v1/login', [
            'email' => 'telesales@ztrackenergy.com',
            'password' => 'Ztrack@123',
        ])->assertOk();

        $oldToken = $login->json('data.token');
        $this->assertNotEmpty($login->json('data.expires_at'));

        $refresh = $this->withToken($oldToken)->postJson('/api/v1/auth/refresh')->assertOk();
        $newToken = $refresh->json('data.token');
        $this->assertNotSame($oldToken, $newToken);

        // Old token is revoked immediately
        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/me')->assertStatus(401);

        // New token works
        $this->app['auth']->forgetGuards();
        $this->withToken($newToken)->getJson('/api/v1/me')->assertOk();
    }

    public function test_password_reset_flow_and_super_admin_totp_2fa_lifecycle(): void
    {
        Notification::fake();

        // Password reset via /api/forgot-password -> /api/password/verify-otp -> /api/reset-password
        $user = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $tokenBefore = $user->createToken('existing_session')->plainTextToken;

        $this->postJson('/api/forgot-password', ['email' => 'TeleSales@ZtrackEnergy.com'])->assertOk();
        $sentOtp = null;
        Notification::assertSentTo($user, \App\Notifications\PasswordResetOtpNotification::class, function ($n) use (&$sentOtp) {
            $sentOtp = $n->otp;

            return true;
        });
        $this->assertNotNull($sentOtp);

        $verified = $this->postJson('/api/password/verify-otp', [
            'email' => 'telesales@ztrackenergy.com',
            'otp' => $sentOtp,
        ])->assertOk();
        $resetToken = $verified->json('data.reset_token');

        $this->postJson('/api/reset-password', [
            'email' => 'telesales@ztrackenergy.com',
            'reset_token' => $resetToken,
            'password' => 'NewStrong@999',
            'password_confirmation' => 'NewStrong@999',
        ])->assertOk();

        // All old tokens revoked after password reset & new password works
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenBefore)->getJson('/api/me')->assertStatus(401);
        $this->postJson('/api/login', ['email' => 'telesales@ztrackenergy.com', 'password' => 'NewStrong@999'])->assertOk();

        // Legacy 4-char PIN upgrades transparently to bcrypt hash on verification
        $installer = User::where('email', 'installer@ztrackenergy.com')->firstOrFail();
        $installer->forceFill(['pin_hash' => '4321'])->save();
        $this->assertTrue($installer->verifyPin('4321'));
        $this->assertNotSame('4321', $installer->fresh()->pin_hash);
        $this->assertTrue(Hash::check('4321', $installer->fresh()->pin_hash));

        // Optional TOTP 2FA for super_admin
        $superAdmin = User::where('email', 'superadmin@ztrackenergy.com')->firstOrFail();
        Sanctum::actingAs($superAdmin);

        $setup = $this->postJson('/api/v1/auth/2fa/setup', ['password' => 'SuperAdmin@12345'])->assertOk();
        $secret = $setup->json('data.secret');
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('data.otpauth_uri'));

        // Raw DB column is encrypted (never plaintext base32 secret)
        $rawCipher = DB::table('users')->where('id', $superAdmin->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $rawCipher);
        $this->assertSame($secret, $superAdmin->fresh()->two_factor_secret);

        $code = Totp::code($secret);
        $this->postJson('/api/v1/auth/2fa/confirm', ['code' => $code])->assertOk();

        // Login without OTP rejected; replay of same OTP rejected; next window / unused code allowed
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/login', [
            'email' => 'superadmin@ztrackenergy.com',
            'password' => 'SuperAdmin@12345',
        ])->assertStatus(401)->assertJsonPath('two_factor_required', true);

        // Same step code cannot be replayed
        $this->postJson('/api/v1/login', [
            'email' => 'superadmin@ztrackenergy.com',
            'password' => 'SuperAdmin@12345',
            'otp' => $code,
        ])->assertStatus(401);

        // Fresh code from previous valid step (-30s, unused) succeeds
        $freshStepCode = Totp::code($secret, time() - 30);
        $this->postJson('/api/v1/login', [
            'email' => 'superadmin@ztrackenergy.com',
            'password' => 'SuperAdmin@12345',
            'otp' => $freshStepCode,
        ])->assertOk();

        // Web portal login also enforces 5-failure -> 15-minute lockout
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'docs@ztrackenergy.com',
                'password' => 'WrongPass!' . $i,
            ])->assertSessionHasErrors('email');
        }
        $this->post('/login', [
            'email' => 'docs@ztrackenergy.com',
            'password' => 'Ztrack@123',
        ])->assertSessionHasErrors('email');
    }

    public function test_idempotency_key_prevents_duplicate_leads_and_double_stock_deduction(): void
    {
        // 1. Public inquiry retry with same X-Idempotency-Key creates only 1 lead
        $key = 'ztrack-idem-inquiry-123456';
        $payload = [
            'consumer_name' => 'Idempotent Consumer',
            'phone' => '9775000001',
            'address' => '22 Solar Enclave',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
            'connection_type' => 'residential',
        ];

        $first = $this->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/public/inquiry', $payload)
            ->assertStatus(201);

        $second = $this->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/public/inquiry', $payload)
            ->assertStatus(201)
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.lead.id'), $second->json('data.lead.id'));
        $this->assertSame(1, Lead::where('phone', '9775000001')->count());

        // Same key with mutated payload is rejected with 422
        $this->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/v1/public/inquiry', array_merge($payload, ['capacity_kw' => 6.0]))
            ->assertStatus(422);

        // 2. Manager inventory deduction retry with X-Idempotency-Key deducts stock only once
        $manager = User::where('email', 'manager@ztrack.com')->firstOrFail();
        $item = InventoryItem::firstOrFail();
        $startQty = (int) $item->available_quantity;

        $lead = Lead::where('phone', '9775000001')->firstOrFail();
        $project = Project::create([
            'project_code' => 'ZTR-PRJ-IDEM', 'lead_id' => $lead->id, 'manager_id' => $manager->id,
            'current_stage' => 'manager_review', 'active_team' => 'manager', 'status' => 'upcoming',
        ]);

        Sanctum::actingAs($manager);
        $stockKey = 'ztrack-idem-stock-123456';
        $stockBody = ['items' => [['inventory_item_id' => $item->id, 'quantity_used' => 3]]];

        $this->withHeader('X-Idempotency-Key', $stockKey)
            ->postJson("/api/v1/manager/projects/{$project->id}/inventory-quantities", $stockBody)
            ->assertStatus(201);

        $this->withHeader('X-Idempotency-Key', $stockKey)
            ->postJson("/api/v1/manager/projects/{$project->id}/inventory-quantities", $stockBody)
            ->assertStatus(201)
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($startQty - 3, (int) $item->fresh()->available_quantity);
    }

    public function test_circuit_breaker_opens_on_repeated_external_failures_for_nominatim_and_fcm(): void
    {
        Cache::flush();

        // Nominatim outage => retries with backoff, opens circuit after 5 failures, then skips HTTP completely
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('Upstream Down', 503)]);

        $r2 = app(R2MediaService::class);
        for ($i = 0; $i < 5; $i++) {
            $res = $r2->reverseGeocode(28.61 + ($i * 0.01), 77.20 + ($i * 0.01));
            $this->assertSame('Site Location, India', $res['heading']);
        }
        $this->assertTrue(CircuitBreaker::isOpen('nominatim'));

        $sentBeforeOpenCall = count(Http::recorded());
        $fallback = $r2->reverseGeocode(28.75, 77.35);
        $this->assertSame('Site Location, India', $fallback['heading']);
        // Zero new HTTP calls made while circuit is open (< 50ms fail-fast)
        $this->assertCount($sentBeforeOpenCall, Http::recorded());

        // FCM outage circuit breaker
        $tmpCreds = storage_path('app/test-firebase-creds.json');
        @mkdir(dirname($tmpCreds), 0777, true);
        file_put_contents($tmpCreds, '{}');
        config()->set('services.firebase.credentials', $tmpCreds);

        $calls = 0;
        $fakeMessaging = new class($calls)
        {
            public function __construct(private int &$calls)
            {
            }

            public function send($message): void
            {
                $this->calls++;
                throw new ServerUnavailable('FCM unavailable');
            }
        };
        app()->instance('firebase.messaging', $fakeMessaging);

        $user = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $user->update(['fcm_token' => 'device-token-123']);

        $fcm = app(FcmNotificationService::class);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($fcm->deliverFcmPush($user, 'Test', 'Body'));
        }
        $this->assertTrue(CircuitBreaker::isOpen('fcm'));
        $callsWhenOpened = $calls;
        $this->assertFalse($fcm->deliverFcmPush($user, 'FastFail', 'Body'));
        $this->assertSame($callsWhenOpened, $calls);

        @unlink($tmpCreds);
    }

    public function test_api_v1_openapi_feature_flags_health_request_id_and_alert_logging(): void
    {
        $superAdmin = User::where('email', 'superadmin@ztrackenergy.com')->firstOrFail();
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();

        // 1. OpenAPI docs protected behind admin/super_admin
        Sanctum::actingAs($teleSales);
        $this->getJson('/api/v1/admin/docs/openapi.json')->assertStatus(403);

        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/v1/admin/docs/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.0.3')
            ->assertJsonStructure(['paths' => ['/api/v1/health', '/api/v1/auth/refresh']]);

        // 2. Feature flag toggle by super_admin (403 for non-super-admin)
        Sanctum::actingAs($teleSales);
        $this->putJson('/api/v1/super-admin/feature-flags/wiring_video_upload', ['enabled' => false])->assertStatus(403);

        Sanctum::actingAs($superAdmin);
        $this->assertTrue(feature('wiring_video_upload'));
        $this->putJson('/api/v1/super-admin/feature-flags/wiring_video_upload', ['enabled' => false])->assertOk();
        $this->assertFalse(feature('wiring_video_upload'));
        $this->assertDatabaseHas('feature_flags', ['key' => 'wiring_video_upload', 'enabled' => false]);

        // Re-enable cleanly
        $this->putJson('/api/v1/super-admin/feature-flags/wiring_video_upload', ['enabled' => true])->assertOk();
        $this->assertTrue(feature('wiring_video_upload'));

        // 3. Deep health probe + queue heartbeat check
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('X-Request-Id')
            ->assertJsonPath('data.checks.database', 'ok');

        // Stale/missing queue heartbeat when queue != sync -> 503 degraded
        config()->set('queue.default', 'database');
        Cache::forget(QueueHeartbeatJob::CACHE_KEY);
        $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath('data.checks.queue', 'fail');

        (new QueueHeartbeatJob())->handle();
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('data.checks.queue', 'ok');

        // 4. Inbound X-Request-Id correlation echoed on response
        $this->withHeader('X-Request-Id', 'req-ztrack-trace-001')
            ->getJson('/api/v1/health')
            ->assertHeader('X-Request-Id', 'req-ztrack-trace-001');

        // 5. Production JSON formatter + Slack/Telegram alert webhook deduplication
        $this->assertSame(JsonFormatter::class, config('logging.channels.json.formatter'));
        $this->assertContains('json', config('logging.channels.production.channels'));
        $this->assertContains('alerts', config('logging.channels.production.channels'));

        Http::fake(['*' => Http::response(['ok' => true], 200)]);
        Mail::fake();
        config()->set('security.alerts.slack_webhook_url', 'https://hooks.slack.com/services/TEST/TEST/TEST');
        config()->set('security.alerts.email_to', 'ops@ztrackenergy.com');
        Log::channel('alerts')->critical('Simulated 500 error in queue worker');
        Log::channel('alerts')->critical('Simulated 500 error in queue worker'); // deduplicated
        Http::assertSentCount(1);
    }
}
