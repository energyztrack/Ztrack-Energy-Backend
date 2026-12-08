<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicWebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_all_five_corporate_public_pages_render_authentic_ztrack_identity_without_demo_content(): void
    {
        $routes = [
            '/' => 'Power Your Home &amp; Business with',
            '/inquiry' => 'Book Free Solar Site Survey',
            '/services' => 'Complete Solar EPC, Financing &amp; Net-Metering Services',
            '/projects' => 'Commissioned Solar Installations Across Western UP',
            '/about' => 'ZTRACK ENERGY PRIVATE LIMITED',
            '/contact' => 'Schedule Your Engineering Rooftop Assessment',
        ];

        foreach ($routes as $uri => $expectedHeading) {
            $response = $this->get($uri);
            $response->assertOk();
            $html = $response->getContent();

            $this->assertStringContainsString($expectedHeading, $html);
            $this->assertStringContainsString('+91 9411226000', $html);
            $this->assertStringContainsString('admin@ztrackenergy.com', $html);
            $this->assertStringContainsString('09AACCZ6168K1ZN', $html);
            $this->assertStringContainsString('SMB25052726', $html);
            $this->assertStringContainsString('/login', $html);

            // Assert zero legacy placeholder text or broken demo links
            $this->assertStringNotContainsString('Ut tellus dolor', $html);
            $this->assertStringNotContainsString('Thomas Marker', $html);
            $this->assertStringNotContainsString('vecurosoft.com', $html);
            $this->assertStringNotContainsString('Lorem ipsum', $html);
        }

        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('1,56,000', $homeHtml);
        $this->assertStringContainsString('1,12,000', $homeHtml);
        $this->assertStringContainsString('56,000', $homeHtml);
        $this->assertStringContainsString('1,08,000', $homeHtml);
        $this->assertStringContainsString('90,000', $homeHtml);
        $this->assertStringContainsString('45,000', $homeHtml);
        $this->assertStringContainsString('<option value="Delhi">Delhi</option>', $homeHtml);
        $this->assertStringContainsString('<option value="UP">Uttar Pradesh</option>', $homeHtml);
        $this->assertStringContainsString('<input id="panel_capacity_wp"', $homeHtml);
        $this->assertStringNotContainsString('<select id="panel_capacity_wp"', $homeHtml);
        $this->assertStringContainsString('<option value="residential">Residential</option>', $homeHtml);
        $this->assertStringContainsString('<option value="commercial">Commercial</option>', $homeHtml);
        $this->assertStringContainsString('<option value="rwa_society">RWA/Society</option>', $homeHtml);
        $this->assertStringNotContainsString('value="domestic"', $homeHtml);
        $this->assertStringNotContainsString('value="single_phase"', $homeHtml);
        $this->assertStringNotContainsString('value="three_phase"', $homeHtml);
        $this->assertStringNotContainsString('value="five_phase"', $homeHtml);
        $this->assertStringNotContainsString('Single Phase', $homeHtml);
        $this->assertStringNotContainsString('Three Phase', $homeHtml);
        $this->assertStringNotContainsString('Five Phase', $homeHtml);
    }

    public function test_public_inquiry_api_enforces_only_residential_commercial_and_rwa_society_connection_types(): void
    {
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();

        // Missing connection_type -> 422 required
        $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Missing Conn Lead',
            'phone' => '9837011200',
            'address' => 'Civil Lines, Sambhal',
            'pincode' => '244302',
            'capacity_kw' => 3,
        ])->assertStatus(422)->assertJsonValidationErrors('connection_type');

        // Legacy connection types -> 422 rejected
        foreach (['domestic', 'single_phase', 'three_phase', 'five_phase'] as $legacyType) {
            $this->postJson('/api/public/inquiry', [
                'consumer_name' => 'Legacy Conn Lead',
                'phone' => '9837011201',
                'address' => 'Civil Lines, Sambhal',
                'pincode' => '244302',
                'capacity_kw' => 3,
                'connection_type' => $legacyType,
            ])->assertStatus(422)->assertJsonValidationErrors('connection_type');
        }

        // All 3 valid options save cleanly & rwa_society lands in Tele-Sales Data from Website queue
        foreach ([
            ['residential', 'RESIDENTIAL'],
            ['commercial', 'COMMERCIAL'],
            ['rwa_society', 'RWA'],
        ] as $idx => [$connType, $expectedPropertyType]) {
            $res = $this->postJson('/api/public/inquiry', [
                'consumer_name' => "Society Prospect {$idx}",
                'phone' => '983701121' . $idx,
                'address' => 'Sector 62, Noida',
                'pincode' => '201301',
                'capacity_kw' => 5,
                'connection_type' => $connType,
            ])->assertCreated();

            $res->assertJsonPath('data.lead.connection_type', $connType)
                ->assertJsonPath('data.lead.property_type', $expectedPropertyType);

            $this->assertDatabaseHas('leads', [
                'id' => (int) $res->json('data.lead.id'),
                'connection_type' => $connType,
                'property_type' => $expectedPropertyType,
                'source' => 'website_form',
            ]);
        }

        Sanctum::actingAs($teleSales);
        $this->getJson('/api/telesales/website-data')->assertStatus(403);

        $teleSup = User::factory()->supervisor('tele_sales')->create();
        Sanctum::actingAs($teleSup);
        $websitePool = $this->getJson('/api/telesales/website-data')->assertOk();
        $rwaLead = collect($websitePool->json('data.leads.data'))->firstWhere('connection_type', 'rwa_society');
        $this->assertNotNull($rwaLead);
        $this->assertSame('RWA', $rwaLead['property_type']);
    }

    public function test_public_inquiry_api_creates_live_lead_visible_to_telesales_supervisor(): void
    {
        $teleSupervisor = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Sambhal Tele-Sales Supervisor',
            'email' => 'tele.supervisor@ztrackenergy.com',
        ]);

        $res = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Imran Ali Khan',
            'phone' => '9837011223',
            'address' => 'Mohalla Sarai Tarin, Sambhal, Moradabad',
            'pincode' => '244302',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.5844,78.5718',
            'capacity_kw' => 3,
            'panel_capacity_wp' => 615,
            'connection_type' => 'residential',
        ]);

        $res->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.lead.consumer_name', 'Imran Ali Khan')
            ->assertJsonPath('data.lead.panel_capacity_wp', 615)
            ->assertJsonPath('data.lead.payment_mode', 'post_connection')
            ->assertJsonPath('data.lead.active_team', 'tele_sales')
            ->assertJsonPath('data.lead.current_stage', 'lead');

        $leadId = (int) $res->json('data.lead.id');
        $referenceNo = (string) $res->json('data.reference_no');
        $this->assertNotEmpty($referenceNo);

        Sanctum::actingAs($teleSupervisor);
        $queue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $ids = collect($queue->json('data.leads.data'))->pluck('id')->all();

        $this->assertContains($leadId, $ids);
        $this->assertDatabaseHas('leads', [
            'id' => $leadId,
            'reference_no' => $referenceNo,
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
            'pincode' => '244302',
            'panel_capacity_wp' => 615,
            'connection_type' => 'residential',
        ]);
    }

    public function test_regular_telesales_member_never_sees_unassigned_website_leads_even_without_supervisor_until_assigned(): void
    {
        $regularMember = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $this->assertFalse($regularMember->isSupervisor());

        // 1. Submit via web fallback route (POST /inquiry) with no active Tele-Sales Supervisor in system
        $this->post('/inquiry', [
            'consumer_name' => 'No Supervisor Website Lead',
            'phone' => '9812345678',
            'address' => 'Civil Lines, Moradabad',
            'pincode' => '244001',
            'capacity_kw' => 2.5,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call', // must be coerced to website_form on public endpoint
        ])->assertRedirect(route('public.inquiry'));

        $fallbackLead = Lead::where('phone', '9812345678')->firstOrFail();
        $this->assertSame('website_form', $fallbackLead->source);
        $this->assertSame('lead', $fallbackLead->current_stage);
        $this->assertSame('tele_sales', $fallbackLead->active_team);
        $this->assertNull($fallbackLead->tele_sales_id);

        // Regular member MUST NOT see unassigned leads or open their detail endpoint (403 Forbidden)
        Sanctum::actingAs($regularMember);
        $queueNoSup = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertNotContains($fallbackLead->id, collect($queueNoSup->json('data.leads.data'))->pluck('id')->all());
        $this->assertSame(0, $queueNoSup->json('data.counts.current'));
        $this->getJson("/api/telesales/leads/{$fallbackLead->id}")->assertStatus(403);

        // 2. Once an active Tele-Sales Supervisor exists, Supervisor owns unassigned incoming leads
        $supervisor = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Active Tele Supervisor',
            'email' => 'active.tele.sup@ztrackenergy.com',
        ]);

        $apiRes = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Supervisor Visible Website Lead',
            'phone' => '9876501234',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
            'connection_type' => 'rwa_society',
        ])->assertCreated();

        $supLeadId = (int) $apiRes->json('data.lead.id');

        Sanctum::actingAs($regularMember);
        $queueWithSup = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertNotContains($supLeadId, collect($queueWithSup->json('data.leads.data'))->pluck('id')->all());

        Sanctum::actingAs($supervisor);
        $supQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertContains($supLeadId, collect($supQueue->json('data.leads.data'))->pluck('id')->all());

        // Supervisor assigns to regular member -> regular member now sees it immediately
        $this->postJson("/api/supervisor/leads/{$supLeadId}/assign-member", [
            'member_id' => $regularMember->id,
        ])->assertOk();

        Sanctum::actingAs($regularMember);
        $memberAssignedQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertContains($supLeadId, collect($memberAssignedQueue->json('data.leads.data'))->pluck('id')->all());
    }

    public function test_seo_pages_metadata_canonical_json_ld_sitemap_and_robots(): void
    {
        $seoPages = [
            '/pm-surya-ghar-subsidy' => 'PM Surya Ghar Muft Bijli Yojana Subsidy Guide',
            '/solar-calculator' => 'Rooftop Solar Size &amp; Subsidy Calculator',
            '/faq' => 'Frequently Asked Questions',
            '/solar-epc-sambhal-moradabad' => 'Rooftop Solar EPC in Sambhal, Moradabad &amp; Western UP',
            '/solar-epc-delhi-ncr' => 'Rooftop Solar EPC in Delhi NCR, Noida &amp; Ghaziabad',
            '/privacy-policy' => 'Privacy Policy',
            '/terms' => 'Terms &amp; Conditions',
        ];

        $descriptions = [];
        foreach ($seoPages as $uri => $heading) {
            $html = $this->get($uri)->assertOk()->getContent();
            $this->assertStringContainsString($heading, $html);
            $this->assertStringContainsString('<meta name="description"', $html);
            $this->assertStringContainsString('<link rel="canonical"', $html);
            $this->assertStringContainsString('<meta property="og:title"', $html);
            $this->assertStringContainsString('<script type="application/ld+json">', $html);

            if (preg_match('/<meta name="description" content="([^"]+)"/', $html, $m)) {
                $descriptions[] = $m[1];
            }
        }

        // Every new SEO page must have a unique meta description
        $this->assertCount(count($seoPages), array_unique($descriptions));

        // FAQPage JSON-LD present on subsidy and faq pages
        $this->assertStringContainsString('"@type":"FAQPage"', $this->get('/pm-surya-ghar-subsidy')->getContent());
        $this->assertStringContainsString('"@type":"FAQPage"', $this->get('/faq')->getContent());

        // /inquiry alias canonicalizes to root URL /
        $inquiryHtml = $this->get('/inquiry')->assertOk()->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="' . url('/') . '">', $inquiryHtml);

        // Staff login must carry noindex, nofollow
        $this->get('/login')->assertOk()->assertSee('noindex, nofollow', false);

        // Dynamic XML sitemap lists public SEO pages and excludes portal/login URLs
        $sitemapRes = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('xml', strtolower((string) $sitemapRes->headers->get('Content-Type')));
        $sitemap = $sitemapRes->getContent();
        $this->assertStringContainsString(url('/pm-surya-ghar-subsidy'), $sitemap);
        $this->assertStringContainsString(url('/solar-calculator'), $sitemap);
        $this->assertStringContainsString(url('/solar-epc-sambhal-moradabad'), $sitemap);
        $this->assertStringContainsString(url('/solar-epc-delhi-ncr'), $sitemap);
        $this->assertStringNotContainsString(url('/login'), $sitemap);
        $this->assertStringNotContainsString(url('/portal'), $sitemap);

        // robots.txt restricts private routes and declares Sitemap
        $robotsTxt = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($robotsTxt);
        $this->assertStringContainsString('Disallow: /portal', $robotsTxt);
        $this->assertStringContainsString('Disallow: /login', $robotsTxt);
        $this->assertStringContainsString('Disallow: /downloads/', $robotsTxt);
        $this->assertStringContainsString('Disallow: /media-fallback/', $robotsTxt);
        $this->assertStringContainsString('Disallow: /architecture-map.html', $robotsTxt);
        $this->assertStringContainsString('Sitemap: https://ztrackenergy.in/sitemap.xml', $robotsTxt);
    }

    public function test_legal_pages_cookie_banner_form_consent_and_privacy_safe_map_facade(): void
    {
        $legalRoutes = [
            '/privacy-policy' => ['Privacy Policy', 'Digital Personal Data Protection Act, 2023', 'Cloudflare R2', 'admin@ztrackenergy.com'],
            '/terms-and-conditions' => ['Terms &amp; Conditions', '15 calendar days', 'Pay After Connection', 'Sambhal / Moradabad / Lucknow'],
            '/cookie-policy' => ['Cookie Policy', 'Manage Cookie Preferences', 'ztrack_session', 'XSRF-TOKEN'],
            '/refund-and-cancellation-policy' => ['Refund &amp; Cancellation Policy', '7 to 14 business days', 'original payment source', 'non-refundable'],
        ];

        foreach ($legalRoutes as $uri => $snippets) {
            $html = $this->get($uri)->assertOk()->getContent();
            foreach ($snippets as $snippet) {
                $this->assertStringContainsString($snippet, $html);
            }
            $this->assertStringContainsString('09AACCZ6168K1ZN', $html);
            $this->assertStringContainsString('SMB25052726', $html);
            $this->assertStringContainsString('244302', $html);
        }

        // Home page includes all 4 footer legal links, cookie banner, and inquiry form DPDP notice + consent
        $homeHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('/privacy-policy', $homeHtml);
        $this->assertStringContainsString('/terms-and-conditions', $homeHtml);
        $this->assertStringContainsString('/cookie-policy', $homeHtml);
        $this->assertStringContainsString('/refund-and-cancellation-policy', $homeHtml);
        $this->assertStringContainsString('Cookie &amp; Privacy Preferences', $homeHtml);
        $this->assertStringContainsString('Accept All', $homeHtml);
        $this->assertStringContainsString('Essential Only', $homeHtml);
        $this->assertStringContainsString('Data Collection Notice:', $homeHtml);
        $this->assertStringContainsString('name="dpdp_consent"', $homeHtml);

        // Contact page uses click-to-load facade so Google Maps iframe is not eagerly rendered in initial DOM
        $contactHtml = $this->get('/contact')->assertOk()->getContent();
        $this->assertStringContainsString('Load Interactive Map', $contactHtml);
        $this->assertStringContainsString('ztrackMapEmbed()', $contactHtml);
        $this->assertStringNotContainsString('<iframe', str_replace('</template>', '', preg_replace('/<template\b[^>]*>.*?<\/template>/s', '', $contactHtml)));
    }

    public function test_delhi_free_3kw_hero_dual_subsidy_discom_pills_and_seo_render_on_home(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<title>FREE 3kW Solar Installation in Delhi | Central &amp; State Subsidy</title>', $html);
        $this->assertStringContainsString('Get FREE 3kW Rooftop Solar Installation in Delhi under PM Surya Ghar &amp; Delhi Solar Policy.', $html);
        $this->assertStringContainsString('PM SURYA GHAR + DELHI SOLAR POLICY APPROVED VENDOR', $html);
        $this->assertStringContainsString('FREE 3 kW Rooftop Solar Installation in Delhi', $html);
        $this->assertStringContainsString('How FREE 3 kW Solar Works in Delhi', $html);
        $this->assertStringContainsString('BSES Rajdhani (BRPL)', $html);
        $this->assertStringContainsString('BSES Yamuna (BYPL)', $html);
        $this->assertStringContainsString('Tata Power-DDL (TPDDL)', $html);
        $this->assertStringContainsString('NDMC / UP DISCOM / Other', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('How is 3 kW solar installation free in Delhi?', $html);

        $res = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Delhi Homeowner',
            'phone' => '9811001122',
            'address' => 'Pocket B, Dwarka Sector 12, New Delhi',
            'pincode' => '110078',
            'state' => 'Delhi',
            'capacity_kw' => 3,
            'connection_type' => 'residential',
            'remark' => '[DISCOM: Tata Power-DDL (TPDDL)] Interested in 3 kW FREE Delhi solar',
            'dpdp_consent' => true,
            'dpdp_consent_required' => 1,
        ])->assertCreated();

        $this->assertStringContainsString('[DISCOM: Tata Power-DDL (TPDDL)]', (string) $res->json('data.lead.remark'));
    }
}
