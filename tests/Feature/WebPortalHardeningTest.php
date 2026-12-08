<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPortalHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_web_responses_attach_security_headers_and_strip_html_comments(): void
    {
        foreach (['/', '/services', '/projects', '/about', '/contact', '/login'] as $uri) {
            $response = $this->get($uri);
            $response->assertOk();
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'DENY');
            $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

            $html = $response->getContent();
            $this->assertStringNotContainsString('<!--', $html, "HTML comment leaked on {$uri}");
        }
    }

    public function test_authenticated_portal_serves_vite_bundle_without_tokens_or_inline_script(): void
    {
        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();

        $response = $this->actingAs($admin)->get('/admin/dashboard');
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
            $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $html = $response->getContent();
        $this->assertStringNotContainsString('<!--', $html);
        $this->assertStringNotContainsString('function ztrackPortal(', $html);
        $this->assertStringNotContainsString('Ztrack@123', $html);
        $this->assertStringNotContainsString('Authorization', $html);
        $this->assertStringNotContainsString(base_path(), $html);
        $this->assertStringContainsString('data-portal-config=', $html);
        $this->assertStringContainsString('/build/assets/portal-', $html);

        $configAttrMatch = [];
        $this->assertSame(1, preg_match("/data-portal-config='([^']+)'/", $html, $configAttrMatch));
        $decodedConfig = json_decode(html_entity_decode($configAttrMatch[1], ENT_QUOTES, 'UTF-8'), true);
        $this->assertIsArray($decodedConfig);
        $this->assertArrayNotHasKey('apiToken', $decodedConfig);
        $this->assertArrayNotHasKey('token', $decodedConfig);
        $this->assertSame('admin', $decodedConfig['role']);

        // Confirm Sanctum stateful session cookie + Referer authenticates portal API calls without Bearer token in HTML
        $this->actingAs($admin)
            ->withHeader('Referer', config('app.url') . '/admin/dashboard')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->getJson('/api/admin/overview')
            ->assertOk();
    }

    public function test_vite_build_has_no_source_maps_or_hot_file_and_production_config_hardened(): void
    {
        $this->assertFileDoesNotExist(public_path('hot'));

        $buildFiles = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(public_path('build'), \FilesystemIterator::SKIP_DOTS)
        );
        $mapFiles = [];
        foreach ($buildFiles as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.map')) {
                $mapFiles[] = $file->getPathname();
            }
        }
        $this->assertSame([], $mapFiles, 'Source map files must never exist in public/build');

        $viteConfig = file_get_contents(base_path('vite.config.js'));
        $this->assertIsString($viteConfig);
        $this->assertStringContainsString('sourcemap: false', $viteConfig);
        $this->assertStringContainsString("minify: 'esbuild'", $viteConfig);

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertIsString($envExample);
        $this->assertStringContainsString('APP_DEBUG=false', $envExample);

        $appConfig = file_get_contents(config_path('app.php'));
        $this->assertIsString($appConfig);
        $this->assertStringContainsString("'production' ? false", $appConfig);

        $htaccess = file_get_contents(public_path('.htaccess'));
        $this->assertIsString($htaccess);
        $this->assertStringContainsString('.env', $htaccess);
        $this->assertStringContainsString('.git', $htaccess);
        $this->assertStringContainsString('storage', $htaccess);
        $this->assertStringContainsString('.map', $htaccess);

        $nginxConf = file_get_contents(base_path('deploy/nginx-ztrack.conf'));
        $this->assertIsString($nginxConf);
        $this->assertStringContainsString('location ~ /\.(?!well-known).*', $nginxConf);
        $this->assertStringContainsString('location ~* ^/storage(?:/|$)', $nginxConf);
        $this->assertStringContainsString('location ~* \.map$', $nginxConf);
    }
}
