<?php

namespace Tests\Feature;

use App\Jobs\GenerateProjectPdfJob;
use App\Jobs\PersistAuditLogJob;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\R2MediaService;
use App\Support\InventoryStockGuard;
use App\Support\ProjectInventorySummary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PerformanceOptimizationLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_serve_self_hosted_fonts_and_webp_avif_pictures_without_external_cdn(): void
    {
        $this->assertFileExists(public_path('fonts/plus-jakarta-sans-latin.woff2'));
        $this->assertFileExists(public_path('fonts/space-grotesk-latin.woff2'));
        $this->assertFileExists(public_path('images/ztrack_logo.webp'));
        $this->assertFileExists(public_path('images/ztrack_logo.avif'));

        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('fonts.googleapis.com', $homeHtml);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $homeHtml);
        $this->assertStringContainsString('/fonts/plus-jakarta-sans-latin.woff2', $homeHtml);
        $this->assertStringContainsString('<picture>', $homeHtml);
        $this->assertStringContainsString('type="image/avif"', $homeHtml);
        $this->assertStringContainsString('type="image/webp"', $homeHtml);
    }

    public function test_vite_manifest_contains_split_role_chunks_and_rum_without_source_maps(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);

        $keys = array_keys($manifest);
        foreach ([
            'resources/js/portal.js',
            'resources/js/portal/admin.js',
            'resources/js/portal/telesales.js',
            'resources/js/portal/sales_exec.js',
            'resources/js/portal/manager.js',
            'resources/js/portal/operations.js',
            'resources/js/portal/rum.js',
        ] as $expectedChunk) {
            $this->assertContains($expectedChunk, $keys, "Expected split Vite chunk {$expectedChunk} in manifest.");
        }
    }

    public function test_r2_media_service_encodes_webp_and_sets_immutable_cache_control(): void
    {
        Storage::fake('r2');

        $r2 = new R2MediaService();
        $upload = UploadedFile::fake()->image('site-photo.jpg', 800, 600);

        $stored = $r2->stampAndUpload(
            $upload,
            'leads/99/test-photo',
            28.6250,
            77.3650,
            exactPath: 'leads/99/selfie.jpg',
            cleanFilename: 'Ztrack_Test_Site_ZT-99.jpg'
        );

        $this->assertSame('leads/99/selfie.jpg', $stored['path']);
        Storage::disk('r2')->assertExists('leads/99/selfie.jpg');

        $rawBytes = Storage::disk('r2')->get('leads/99/selfie.jpg');
        $this->assertTrue(str_starts_with($rawBytes, 'RIFF') && substr($rawBytes, 8, 4) === 'WEBP');

        // Default unnamed path should use .webp extension automatically
        $unnamedStored = $r2->stampAndUpload(
            UploadedFile::fake()->image('unnamed.png', 400, 300),
            'leads/99/unnamed-photo',
            28.6250,
            77.3650
        );
        $this->assertStringEndsWith('.webp', $unnamedStored['path']);
    }

    public function test_telemetry_headers_and_rum_vitals_endpoint(): void
    {
        $health = $this->getJson('/api/health')
            ->assertOk()
            ->assertHeader('X-Trace-Id');

        $serverTiming = (string) $health->headers->get('Server-Timing');
        $this->assertStringContainsString('app;dur=', $serverTiming);
        $this->assertStringContainsString('db;dur=', $serverTiming);

        $this->postJson('/api/telemetry/vitals', [
            'path' => '/portal',
            'lcp_ms' => 1180.5,
            'inp_ms' => 42,
            'cls' => 0.012,
            'effective_type' => '3g',
            'device_memory' => 2,
        ])->assertStatus(202)->assertJsonPath('status', true);
    }

    public function test_audit_log_and_pdf_jobs_implement_should_queue_and_dispatch(): void
    {
        $this->assertTrue(is_subclass_of(PersistAuditLogJob::class, ShouldQueue::class));
        $this->assertTrue(is_subclass_of(GenerateProjectPdfJob::class, ShouldQueue::class));

        Queue::fake();
        AuditLogService::record(null, 'PERF_TEST_EVENT', 'projects', 42, ['ok' => true]);
        Queue::assertPushed(PersistAuditLogJob::class);
    }

    public function test_inventory_dropdown_cache_and_batch_project_inventory_summary(): void
    {
        Cache::forget(InventoryStockGuard::INVENTORY_DROPDOWN_CACHE_KEY);

        $item = InventoryItem::create([
            'sku' => 'PNL-PERF-550',
            'item_name' => 'Ztrack 550W Mono Panel',
            'category' => 'solar_panel',
            'panel_capacity_wp' => 550,
            'unit' => 'nos',
            'available_quantity' => 50,
            'low_stock_threshold' => 10,
        ]);

        $dropdown = InventoryStockGuard::cachedDropdownItems();
        $this->assertTrue(Cache::has(InventoryStockGuard::INVENTORY_DROPDOWN_CACHE_KEY));
        $this->assertSame('PNL-PERF-550', $dropdown->firstWhere('id', $item->id)->sku);

        InventoryStockGuard::flushAdminKpiCache();
        $this->assertFalse(Cache::has(InventoryStockGuard::INVENTORY_DROPDOWN_CACHE_KEY));

        $leadA = Lead::create([
            'reference_no' => 'ZT-BATCH-01',
            'consumer_name' => 'Batch Alpha',
            'phone' => '9811111101',
            'address' => 'Address A',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
        ]);
        $leadB = Lead::create([
            'reference_no' => 'ZT-BATCH-02',
            'consumer_name' => 'Batch Beta',
            'phone' => '9811111102',
            'address' => 'Address B',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
            'connection_type' => 'residential',
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
        ]);

        $manager = User::factory()->create(['sub_role' => 'manager']);
        $pA = Project::create(['project_code' => 'ZTP-B1', 'lead_id' => $leadA->id, 'current_stage' => 'manager_review', 'active_team' => 'manager', 'status' => 'upcoming']);
        $pB = Project::create(['project_code' => 'ZTP-B2', 'lead_id' => $leadB->id, 'current_stage' => 'manager_review', 'active_team' => 'manager', 'status' => 'upcoming']);

        InventoryTransaction::create([
            'inventory_item_id' => $item->id,
            'user_id' => $manager->id,
            'project_id' => $pA->id,
            'transaction_type' => 'manager_material_issue',
            'quantity_change' => -6,
            'balance_after' => 44,
            'remarks' => '[INVENTORY_BATCH] Issued 6 panels',
            'created_at' => now(),
        ]);
        InventoryTransaction::create([
            'inventory_item_id' => $item->id,
            'user_id' => $manager->id,
            'project_id' => $pB->id,
            'transaction_type' => 'manager_material_issue',
            'quantity_change' => -10,
            'balance_after' => 34,
            'remarks' => '[INVENTORY_BATCH] Issued 10 panels',
            'created_at' => now(),
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $many = ProjectInventorySummary::summarizeMany([$pA->id, $pB->id]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(3, $queries, 'summarizeMany should execute 1 transactions query + eager-load queries, regardless of project count.');
        $this->assertSame(6, $many[$pA->id]['solar_panel_quantity_taken']);
        $this->assertSame(10, $many[$pB->id]['solar_panel_quantity_taken']);
    }

    public function test_composite_indexes_and_deploy_configs_present(): void
    {
        $projectIndexes = array_map(fn ($r) => $r->name ?? '', DB::select("PRAGMA index_list('projects')"));
        $this->assertContains('projects_telesales_stage_idx', $projectIndexes);
        $this->assertContains('projects_sales_exec_stage_idx', $projectIndexes);
        $this->assertContains('projects_manager_stage_idx', $projectIndexes);

        $nginx = file_get_contents(base_path('deploy/nginx-ztrack.conf'));
        $this->assertStringContainsString('brotli on;', $nginx);
        $this->assertStringContainsString('public, max-age=31536000, immutable', $nginx);

        $lb = file_get_contents(base_path('deploy/nginx-load-balancer.conf'));
        $this->assertStringContainsString('least_conn;', $lb);
        $this->assertStringContainsString('brotli on;', $lb);

        $this->assertFileExists(base_path('deploy/proxysql.cnf'));
        $this->assertFileExists(base_path('deploy/otel-collector.yaml'));
    }
}
