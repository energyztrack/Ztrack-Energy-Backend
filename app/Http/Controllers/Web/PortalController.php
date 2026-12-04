<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ConsumerDetailDiscrepancy;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\Quotation;
use App\Models\SiteAssessmentForm;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\R2MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;

class PortalController extends Controller
{
    public function __construct(
        private R2MediaService $r2
    ) {}

    public function publicInquiry()
    {
        return view('public.home');
    }

    public function publicServices()
    {
        return view('public.services');
    }

    public function publicProjects()
    {
        return view('public.projects');
    }

    public function publicAbout()
    {
        return view('public.about');
    }

    public function publicContact(Request $request)
    {
        return view('public.contact', [
            'prefillKw' => $request->query('kw'),
            'prefillSystem' => $request->query('system'),
            'prefillConnection' => $request->query('connection'),
        ]);
    }

    public function publicSubsidy()
    {
        return view('public.subsidy');
    }

    public function publicCalculator()
    {
        return view('public.calculator');
    }

    public function publicFaq()
    {
        return view('public.faq');
    }

    public function publicLocation(string $region)
    {
        $configs = [
            'sambhal-moradabad' => [
                'regionName' => 'Sambhal & Moradabad',
                'metaTitle' => 'Rooftop Solar EPC in Sambhal & Moradabad — UPNEDA & PM Surya Ghar | Ztrack Energy',
                'metaDescription' => 'Authorized PM Surya Ghar solar EPC vendor (SMB25052726) headquartered in Sambhal & Moradabad. Get up to ₹1,08,000 UP solar subsidy, Pay After Connection up to 3 kW, and PVVNL net-metering.',
                'metaKeywords' => 'solar panel Sambhal, rooftop solar Moradabad, UPNEDA subsidy vendor Moradabad, PVVNL solar net metering, Ztrack Energy Sambhal',
                'badge' => 'Headquarters — Sambhal, Moradabad & Western UP',
                'headline' => 'Rooftop Solar EPC in Sambhal, Moradabad & Western UP',
                'intro' => 'Headquartered in Sambhal, Ztrack Energy Private Limited engineers high-yield DCR bifacial solar plants across Moradabad, Sambhal, Amroha, and Rampur with direct PVVNL net-metering and up to ₹1,08,000 combined DBT subsidy.',
                'maxSubsidyHeadline' => 'Up to ₹1,08,000',
                'maxSubsidyNote' => 'Central MNRE ₹78,000 + UPNEDA State ₹30,000 direct bank transfer for 3 kW to 10 kW residential rooftops.',
                'discoms' => [
                    'PVVNL (Paschimanchal Vidyut Vitran Nigam)',
                    'UPNEDA State Portal Compliance',
                    'MVVNL & DVVNL Adjacent Districts',
                ],
                'districts' => ['Sambhal (244302)', 'Moradabad', 'Chandausi', 'Amroha', 'Hasanpur', 'Rampur', 'Gajraula', 'Bilari'],
                'prefillState' => 'UP',
            ],
            'delhi-ncr' => [
                'regionName' => 'Delhi NCR',
                'metaTitle' => 'Rooftop Solar EPC in Delhi NCR, Noida & Ghaziabad — Up to ₹1,56,000 Subsidy | Ztrack Energy',
                'metaDescription' => 'Install DCR bifacial rooftop solar in Delhi NCR, Noida, and Ghaziabad with Ztrack Energy (SMB25052726). Claim up to ₹1,56,000 subsidy in Delhi or ₹1,08,000 in Noida/Ghaziabad with BSES, TPDDL & PVVNL net-metering.',
                'metaKeywords' => 'rooftop solar Delhi NCR, Delhi solar subsidy 156000, BSES solar net metering, Noida solar EPC, Ghaziabad rooftop solar Ztrack',
                'badge' => 'Delhi NCR, Noida & Ghaziabad EPC Division',
                'headline' => 'Rooftop Solar EPC in Delhi NCR, Noida & Ghaziabad',
                'intro' => 'Engineered for high urban summer tariffs and elevated terrace pergolas across Delhi NCR, Ztrack Energy delivers full BSES/TPDDL/PVVNL net-metering approvals, RWA society plants, and maximum Central + State subsidies.',
                'maxSubsidyHeadline' => 'Up to ₹1,56,000',
                'maxSubsidyNote' => 'Delhi residential roofs qualify for ₹78,000 Central + ₹78,000 Delhi State top-up (Noida/Ghaziabad UP consumers receive up to ₹1,08,000).',
                'discoms' => [
                    'BSES Rajdhani Power Limited (BRPL)',
                    'BSES Yamuna Power Limited (BYPL)',
                    'Tata Power Delhi Distribution (TPDDL)',
                    'PVVNL Noida & Ghaziabad Division',
                ],
                'districts' => ['New Delhi', 'South & West Delhi', 'Noida', 'Greater Noida', 'Ghaziabad', 'Indirapuram', 'Faridabad', 'Gurugram'],
                'prefillState' => 'Delhi',
            ],
        ];

        abort_unless(isset($configs[$region]), 404);

        return view('public.location', $configs[$region]);
    }

    public function publicPrivacy()
    {
        return view('public.privacy');
    }

    public function publicTerms()
    {
        return view('public.terms');
    }

    public function sitemap()
    {
        $urls = [
            ['loc' => route('public.inquiry'), 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['loc' => route('public.subsidy'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['loc' => route('public.calculator'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['loc' => route('public.services'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['loc' => route('public.projects'), 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['loc' => route('public.faq'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => route('public.location.sambhal'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => route('public.location.delhi'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => route('public.about'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            ['loc' => route('public.contact'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => route('public.privacy'), 'changefreq' => 'yearly', 'priority' => '0.3'],
            ['loc' => route('public.terms'), 'changefreq' => 'yearly', 'priority' => '0.3'],
        ];

        $lastmod = now()->toDateString();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $item) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . e($item['loc']) . "</loc>\n";
            $xml .= '    <lastmod>' . $lastmod . "</lastmod>\n";
            $xml .= '    <changefreq>' . $item['changefreq'] . "</changefreq>\n";
            $xml .= '    <priority>' . $item['priority'] . "</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    public function showLogin()
    {
        $webGuard = Auth::guard('web');
        if ($webGuard->check()) {
            if ($webGuard->user()->effectiveRole() === 'collection_team') {
                $webGuard->logout();
            } else {
                return redirect()->route('portal.dashboard');
            }
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $webGuard = Auth::guard('web');
        if (!$webGuard->attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Invalid email or password.'])->withInput($request->only('email'));
        }

        $user = $webGuard->user();
        if (!$user->is_active) {
            $webGuard->logout();
            return back()->withErrors(['email' => 'This employee account is deactivated. Contact Ztrack Admin.']);
        }

        if ($user->effectiveRole() === 'collection_team') {
            $webGuard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors(['email' => 'Collection Team access is available exclusively on the Ztrack Mobile App.'])
                ->withInput($request->only('email'));
        }

        $request->session()->regenerate();
        $token = $user->createToken('web_portal_session')->plainTextToken;
        $request->session()->put('ztrack_api_token', $token);

        return redirect()->intended($this->defaultRouteFor($user));
    }

    public function logout(Request $request)
    {
        $webGuard = Auth::guard('web');
        $user = $webGuard->user() ?? Auth::user();
        $sessionToken = $request->hasSession() ? $request->session()->get('ztrack_api_token') : null;
        if (is_string($sessionToken) && $sessionToken !== '') {
            PersonalAccessToken::findToken($sessionToken)?->delete();
        } elseif ($user) {
            $user->tokens()->where('name', 'web_portal_session')->delete();
        }

        $webGuard->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login');
    }

    public function dashboard(Request $request, ?string $tab = null, ?int $focusLeadId = null, ?int $focusProjectId = null)
    {
        $user = (Auth::guard('web')->user() ?? Auth::user())->load('employeeProfile');

        $effectiveRole = $user->effectiveRole();
        if ($effectiveRole === 'collection_team') {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Collection Team access is available exclusively on the Ztrack Mobile App.',
            ]);
        }

        $cachedToken = $request->session()->get('ztrack_api_token');
        $validToken = false;
        if (is_string($cachedToken) && $cachedToken !== '') {
            $pat = PersonalAccessToken::findToken($cachedToken);
            $expiration = config('sanctum.expiration');
            $notExpired = !$expiration || ($pat && $pat->created_at && $pat->created_at->gt(now()->subMinutes((int) $expiration)));
            $validToken = $pat && (int) $pat->tokenable_id === (int) $user->id && $notExpired;
        }

        if (!$validToken) {
            $token = $user->createToken('web_portal_session')->plainTextToken;
            $request->session()->put('ztrack_api_token', $token);
        }

        $defaultTab = match ($effectiveRole) {
            'super_admin', 'admin' => 'admin_kpis',
            'tele_sales' => 'telesales_leads',
            'sales_executive' => 'sales_visits',
            'manager' => 'manager_projects',
            'documentator' => 'doc_incoming',
            'subsidy_team' => 'subsidy_queue',
            default => 'installer_notice',
        };

        return view('portal.dashboard', [
            'user' => $user,
            'effectiveRole' => $effectiveRole,
            'apiToken' => $request->session()->get('ztrack_api_token'),
            'defaultTab' => $tab ?? $request->query('tab', $defaultTab),
            'focusLeadId' => $focusLeadId,
            'focusProjectId' => $focusProjectId,
        ]);
    }

    /**
     * Signed R2 / media download endpoint: GET /downloads/media/{type}/{id}
     */
    public function downloadMedia(Request $request, string $type, int $id)
    {
        return $this->serveAuthenticatedMedia($request, $type, $id, $request->boolean('inline', false));
    }

    /**
     * Session/Token-authenticated portal media streaming/download endpoint: GET /portal/media/{type}/{id}
     */
    public function portalMedia(Request $request, string $type, int $id)
    {
        return $this->serveAuthenticatedMedia($request, $type, $id, $request->boolean('inline', true));
    }

    private function serveAuthenticatedMedia(Request $request, string $type, int $id, bool $inline)
    {
        /** @var User|null $user */
        $user = $request->user();
        if (!$user || !$user->is_active) {
            abort(403, 'Your account is inactive or unauthorized to view this media.');
        }

        [$record, $url] = $this->resolveMediaRecordAndUrl($type, $id);

        if (!$this->canUserAccessMedia($user, $type, $record)) {
            abort(403, 'You do not have permission to access this media file.');
        }

        if (empty($url)) {
            abort(404, 'Media file not found.');
        }

        $noStoreHeaders = [
            'Access-Control-Expose-Headers' => 'Content-Disposition, Content-Type, Content-Length',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $disk = $this->r2->disk();
        $path = $this->r2->extractPathFromUrl($url);

        if ($path && Storage::disk($disk)->exists($path)) {
            $filename = basename($path);
            if ($disk === 'r2_local_fallback') {
                $fullPath = Storage::disk($disk)->path($path);
                $disposition = $inline ? 'inline' : 'attachment';
                return response()->file($fullPath, array_merge($noStoreHeaders, [
                    'Accept-Ranges' => 'bytes',
                    'Content-Disposition' => $disposition . '; filename="' . addslashes($filename) . '"',
                ]));
            }

            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $contentType = match ($ext) {
                'pdf' => 'application/pdf',
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'mp4' => 'video/mp4',
                'mov' => 'video/quicktime',
                'webm' => 'video/webm',
                default => null,
            };
            if ($contentType) {
                $noStoreHeaders['Content-Type'] = $contentType;
            }

            return $inline
                ? Storage::disk($disk)->response($path, $filename, $noStoreHeaders, 'inline')
                : Storage::disk($disk)->download($path, $filename, $noStoreHeaders);
        }

        return redirect()->away($url, 302, $noStoreHeaders);
    }

    /**
     * @return array{0: mixed, 1: ?string}
     */
    private function resolveMediaRecordAndUrl(string $type, int $id): array
    {
        return match ($type) {
            'quotation' => [($r = Quotation::findOrFail($id)), $r->pdf_r2_url],
            'site_assessment' => [($r = SiteAssessmentForm::findOrFail($id)), $r->assessment_pdf_r2_url],
            'assessment_dev_sign' => [($r = SiteAssessmentForm::findOrFail($id)), $r->dev_done_by_sign_url],
            'discrepancy' => [($r = ConsumerDetailDiscrepancy::findOrFail($id)), $r->discrepancy_pdf_r2_url],
            'documentator_compiled' => [($r = ProjectKycDocument::findOrFail($id)), $r->documentator_compiled_pdf_r2_url],
            'notary' => [($r = ProjectKycDocument::findOrFail($id)), $r->notary_document_pdf_r2_url],
            'kyc_aadhaar_front' => [($r = ProjectKycDocument::findOrFail($id)), $r->aadhaar_front_r2_url],
            'kyc_aadhaar_back' => [($r = ProjectKycDocument::findOrFail($id)), $r->aadhaar_back_r2_url],
            'kyc_pan_front' => [($r = ProjectKycDocument::findOrFail($id)), $r->pan_front_r2_url],
            'kyc_cancelled_cheque' => [($r = ProjectKycDocument::findOrFail($id)), $r->cancelled_cheque_image_r2_url],
            'kyc_electricity_bill' => [($r = ProjectKycDocument::findOrFail($id)), $r->electricity_bill_pdf_r2_url],
            'kyc_agreement' => [($r = ProjectKycDocument::findOrFail($id)), $r->vendor_customer_agreement_pdf_r2_url],
            'kyc_site_image' => [($r = ProjectKycDocument::findOrFail($id)), $r->installation_site_image_r2_url],
            'kyc_signature' => [($r = ProjectKycDocument::findOrFail($id)), $r->consumer_signature_image_r2_url],
            'proof' => [($r = ProjectInstallerProof::findOrFail($id)), $r->photo_r2_url],
            'wiring_video' => [($r = Project::findOrFail($id)), $r->wiring_video_r2_url],
            'equipment_serial' => [($r = ProjectEquipmentSerial::findOrFail($id)), $r->equipment_photo_r2_url],
            'visit_selfie' => [($r = SiteVisit::findOrFail($id)), $r->executive_selfie_r2_url],
            default => abort(404, 'Unknown media type.'),
        };
    }

    private function canUserAccessMedia(User $user, string $type, mixed $record): bool
    {
        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return true;
        }

        $lead = null;
        $project = null;

        if ($record instanceof Project) {
            $project = $record;
            $record->loadMissing('lead');
            $lead = $record->lead;
        } elseif ($record instanceof Quotation || $record instanceof SiteAssessmentForm || $record instanceof ConsumerDetailDiscrepancy || $record instanceof ProjectKycDocument) {
            $record->loadMissing('project', 'lead.project');
            $lead = $record->lead;
            $project = $record->project ?? $lead?->project;
        } elseif ($record instanceof ProjectInstallerProof || $record instanceof ProjectEquipmentSerial) {
            $record->loadMissing('project.lead');
            $project = $record->project;
            $lead = $project?->lead;
        } elseif ($record instanceof SiteVisit) {
            $record->loadMissing('lead.project');
            $lead = $record->lead;
            $project = $lead?->project;
        }

        $isSupervisor = $user->isSupervisor();

        return match ($user->sub_role) {
            'tele_sales' => $type === 'quotation' && (
                $isSupervisor
                || (int) $record->created_by_user_id === (int) $user->id
                || !$lead
                || !$lead->tele_sales_id
                || (int) $lead->tele_sales_id === (int) $user->id
            ),
            'sales_executive' => in_array($type, [
                'quotation', 'site_assessment', 'assessment_dev_sign', 'discrepancy', 'visit_selfie',
                'kyc_aadhaar_front', 'kyc_aadhaar_back', 'kyc_pan_front', 'kyc_cancelled_cheque',
                'kyc_electricity_bill', 'kyc_agreement', 'kyc_site_image', 'kyc_signature',
            ], true) && (
                $isSupervisor
                || ($type === 'quotation' && (int) $record->created_by_user_id === (int) $user->id)
                || ($type === 'visit_selfie' && (int) $record->sales_executive_id === (int) $user->id)
                || !$lead
                || !$lead->sales_executive_id
                || (int) $lead->sales_executive_id === (int) $user->id
            ),
            'manager' => $isSupervisor || !$project || !$project->manager_id || (int) $project->manager_id === (int) $user->id,
            'documentator' => $isSupervisor || !$project || !$project->documentator_id || (int) $project->documentator_id === (int) $user->id,
            'subsidy_team' => in_array($type, [
                'documentator_compiled', 'notary', 'proof',
                'kyc_aadhaar_front', 'kyc_aadhaar_back', 'kyc_pan_front', 'kyc_cancelled_cheque',
                'kyc_electricity_bill', 'kyc_agreement', 'kyc_site_image', 'kyc_signature',
            ], true) && ($isSupervisor || !$project || !$project->subsidy_team_id || (int) $project->subsidy_team_id === (int) $user->id),
            'installer' => in_array($type, ['site_assessment', 'proof', 'equipment_serial', 'wiring_video', 'discrepancy'], true)
                && ($isSupervisor || ($project && (!$project->installer_id || (int) $project->installer_id === (int) $user->id))),
            'collection_team' => in_array($type, ['proof', 'documentator_compiled', 'wiring_video'], true)
                && ($isSupervisor || ($project && (!$project->collection_team_id || (int) $project->collection_team_id === (int) $user->id))),
            default => false,
        };
    }

    /**
     * Local offline fallback file server (ONLY active when R2_ACCESS_KEY_ID is unconfigured on dev/Windows).
     */
    public function localFallbackMedia(Request $request, string $path)
    {
        /** @var User|null $user */
        $user = $request->user();
        if (!$user || !$user->is_active) {
            abort(403, 'Account is deactivated or unauthorized.');
        }

        if ($this->r2->disk() !== 'r2_local_fallback') {
            abort(404);
        }

        $cleanPath = ltrim(str_replace('..', '', $path), '/');
        if ($cleanPath === '' || !Storage::disk('r2_local_fallback')->exists($cleanPath)) {
            abort(404, 'Fallback media file not found.');
        }

        $fullPath = Storage::disk('r2_local_fallback')->path($cleanPath);

        return response()->file($fullPath, [
            'Access-Control-Expose-Headers' => 'Content-Disposition, Content-Type, Content-Length, Content-Range, Accept-Ranges',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges' => 'bytes',
        ]);
    }

    private function defaultRouteFor($user): string
    {
        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return route('admin.dashboard');
        }

        return match ($user->sub_role) {
            'tele_sales' => route('telesales.dashboard'),
            'sales_executive' => route('executive.dashboard'),
            'manager' => route('manager.projects'),
            default => route('portal.dashboard'),
        };
    }
}
