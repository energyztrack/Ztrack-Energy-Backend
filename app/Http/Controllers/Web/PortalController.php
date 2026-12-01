<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ConsumerDetailDiscrepancy;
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

class PortalController extends Controller
{
    public function __construct(
        private R2MediaService $r2
    ) {}

    public function publicInquiry()
    {
        return view('public.inquiry');
    }

    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('portal.dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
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

        $request->session()->regenerate();
        $token = $user->createToken('web_portal_session')->plainTextToken;
        $request->session()->put('ztrack_api_token', $token);

        return redirect()->intended($this->defaultRouteFor($user));
    }

    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            $user->tokens()->where('name', 'web_portal_session')->delete();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function dashboard(Request $request, ?string $tab = null)
    {
        $user = Auth::user()->load('employeeProfile');

        if (!$request->session()->has('ztrack_api_token')) {
            $token = $user->createToken('web_portal_session')->plainTextToken;
            $request->session()->put('ztrack_api_token', $token);
        }

        $effectiveRole = $user->effectiveRole();

        $defaultTab = match ($effectiveRole) {
            'super_admin', 'admin' => 'admin_kpis',
            'tele_sales' => 'telesales_leads',
            'sales_executive' => 'sales_visits',
            'documentator' => 'doc_incoming',
            'subsidy_team' => 'subsidy_queue',
            'collection_team' => 'collection_queue',
            default => 'installer_notice',
        };

        return view('portal.dashboard', [
            'user' => $user,
            'effectiveRole' => $effectiveRole,
            'apiToken' => $request->session()->get('ztrack_api_token'),
            'defaultTab' => $tab ?? $request->query('tab', $defaultTab),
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
            'discrepancy' => ConsumerDetailDiscrepancy::findOrFail($id)->discrepancy_pdf_r2_url,
            'documentator_compiled' => ProjectKycDocument::findOrFail($id)->documentator_compiled_pdf_r2_url,
            'notary' => ProjectKycDocument::findOrFail($id)->notary_document_pdf_r2_url,
            'kyc_electricity_bill' => ProjectKycDocument::findOrFail($id)->electricity_bill_pdf_r2_url,
            'kyc_agreement' => ProjectKycDocument::findOrFail($id)->vendor_customer_agreement_pdf_r2_url,
            'proof' => ProjectInstallerProof::findOrFail($id)->photo_r2_url,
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
            return Storage::disk($disk)->download($path, basename($path));
        }

        return redirect()->away($url);
    }

    private function defaultRouteFor($user): string
    {
        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return route('admin.dashboard');
        }

        return match ($user->sub_role) {
            'tele_sales' => route('telesales.dashboard'),
            'sales_executive' => route('executive.dashboard'),
            default => route('portal.dashboard'),
        };
    }
}
