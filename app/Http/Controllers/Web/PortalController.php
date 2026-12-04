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

    public function showLogin()
    {
        if (Auth::check()) {
            if (Auth::user()->effectiveRole() === 'collection_team') {
                Auth::logout();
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

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Invalid email or password.'])->withInput($request->only('email'));
        }

        $user = Auth::user();
        if (!$user->is_active) {
            Auth::logout();
            return back()->withErrors(['email' => 'This employee account is deactivated. Contact Ztrack Admin.']);
        }

        if ($user->effectiveRole() === 'collection_team') {
            Auth::logout();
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
        $user = Auth::user();
        $sessionToken = $request->hasSession() ? $request->session()->get('ztrack_api_token') : null;
        if (is_string($sessionToken) && $sessionToken !== '') {
            PersonalAccessToken::findToken($sessionToken)?->delete();
        } elseif ($user) {
            $user->tokens()->where('name', 'web_portal_session')->delete();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function dashboard(Request $request, ?string $tab = null, ?int $focusLeadId = null, ?int $focusProjectId = null)
    {
        $user = Auth::user()->load('employeeProfile');

        $effectiveRole = $user->effectiveRole();
        if ($effectiveRole === 'collection_team') {
            Auth::logout();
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
        $url = match ($type) {
            'quotation' => Quotation::findOrFail($id)->pdf_r2_url,
            'site_assessment' => SiteAssessmentForm::findOrFail($id)->assessment_pdf_r2_url,
            'assessment_dev_sign' => SiteAssessmentForm::findOrFail($id)->dev_done_by_sign_url,
            'discrepancy' => ConsumerDetailDiscrepancy::findOrFail($id)->discrepancy_pdf_r2_url,
            'documentator_compiled' => ProjectKycDocument::findOrFail($id)->documentator_compiled_pdf_r2_url,
            'notary' => ProjectKycDocument::findOrFail($id)->notary_document_pdf_r2_url,
            'kyc_aadhaar_front' => ProjectKycDocument::findOrFail($id)->aadhaar_front_r2_url,
            'kyc_aadhaar_back' => ProjectKycDocument::findOrFail($id)->aadhaar_back_r2_url,
            'kyc_pan_front' => ProjectKycDocument::findOrFail($id)->pan_front_r2_url,
            'kyc_cancelled_cheque' => ProjectKycDocument::findOrFail($id)->cancelled_cheque_image_r2_url,
            'kyc_electricity_bill' => ProjectKycDocument::findOrFail($id)->electricity_bill_pdf_r2_url,
            'kyc_agreement' => ProjectKycDocument::findOrFail($id)->vendor_customer_agreement_pdf_r2_url,
            'kyc_site_image' => ProjectKycDocument::findOrFail($id)->installation_site_image_r2_url,
            'kyc_signature' => ProjectKycDocument::findOrFail($id)->consumer_signature_image_r2_url,
            'proof' => ProjectInstallerProof::findOrFail($id)->photo_r2_url,
            'wiring_video' => Project::findOrFail($id)->wiring_video_r2_url,
            'equipment_serial' => ProjectEquipmentSerial::findOrFail($id)->equipment_photo_r2_url,
            'visit_selfie' => SiteVisit::findOrFail($id)->executive_selfie_r2_url,
            default => abort(404, 'Unknown media type.'),
        };

        if (empty($url)) {
            abort(404, 'Media file not found.');
        }

        $disk = $this->r2->disk();
        $path = $this->r2->extractPathFromUrl($url);

        if ($path && Storage::disk($disk)->exists($path)) {
            $filename = basename($path);
            $response = Storage::disk($disk)->download($path, $filename, [
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Expose-Headers' => 'Content-Disposition, Content-Type, Content-Length',
                'Cache-Control' => 'private, max-age=3600',
            ]);

            return $response;
        }

        return redirect()->away($url, 302, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }

    /**
     * Local offline fallback file server (ONLY active when R2_ACCESS_KEY_ID is unconfigured on dev/Windows).
     */
    public function localFallbackMedia(string $path)
    {
        if ($this->r2->disk() !== 'r2_local_fallback') {
            abort(404);
        }

        $cleanPath = ltrim(str_replace('..', '', $path), '/');
        if ($cleanPath === '' || !Storage::disk('r2_local_fallback')->exists($cleanPath)) {
            abort(404, 'Fallback media file not found.');
        }

        $fullPath = Storage::disk('r2_local_fallback')->path($cleanPath);

        return response()->file($fullPath, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Expose-Headers' => 'Content-Disposition, Content-Type, Content-Length, Content-Range, Accept-Ranges',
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
