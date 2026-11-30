<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PortalController extends Controller
{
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

        return redirect()->intended(route('portal.dashboard'));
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

    public function dashboard(Request $request)
    {
        $user = Auth::user()->load('employeeProfile');

        if (!$request->session()->has('ztrack_api_token')) {
            $token = $user->createToken('web_portal_session')->plainTextToken;
            $request->session()->put('ztrack_api_token', $token);
        }

        $defaultTab = match ($user->effectiveRole()) {
            'admin' => 'admin_kpis',
            'tele_sales' => 'telesales_leads',
            'sales_executive' => 'sales_visits',
            'documentator' => 'doc_incoming',
            'subsidy_team' => 'subsidy_queue',
            default => 'installer_notice',
        };

        return view('portal.dashboard', [
            'user' => $user,
            'effectiveRole' => $user->effectiveRole(),
            'apiToken' => $request->session()->get('ztrack_api_token'),
            'defaultTab' => $request->query('tab', $defaultTab),
        ]);
    }
}
