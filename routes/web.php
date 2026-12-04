<?php

use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Web\PortalController;
use Illuminate\Support\Facades\Route;

// Public Corporate Website & Consumer Inquiry Pages
Route::get('/', [PortalController::class, 'publicInquiry'])->name('public.inquiry');
Route::post('/', [LeadController::class, 'storePublicWeb'])->middleware('throttle:public-leads')->name('public.inquiry.home.submit');
Route::get('/inquiry', [PortalController::class, 'publicInquiry'])->name('public.inquiry.alias');
Route::post('/inquiry', [LeadController::class, 'storePublicWeb'])->middleware('throttle:public-leads')->name('public.inquiry.submit');
Route::get('/services', [PortalController::class, 'publicServices'])->name('public.services');
Route::get('/projects', [PortalController::class, 'publicProjects'])->name('public.projects');
Route::get('/about', [PortalController::class, 'publicAbout'])->name('public.about');
Route::get('/contact', [PortalController::class, 'publicContact'])->name('public.contact');

// Staff Web Authentication
Route::get('/login', [PortalController::class, 'showLogin'])->name('login');
Route::post('/login', [PortalController::class, 'login'])->middleware('throttle:auth-login')->name('login.submit');
Route::post('/logout', [PortalController::class, 'logout'])->name('logout');

// Signed R2 Media Download Endpoint
Route::get('/downloads/media/{type}/{id}', [PortalController::class, 'downloadMedia'])
    ->middleware('signed')
    ->name('media.download');

// Signed Admin Website Data Excel/CSV Export (validates relative signature across LAN/ADB hosts)
Route::get('/downloads/website-data-export', [\App\Http\Controllers\Api\AdminController::class, 'exportWebsiteDataSigned'])
    ->name('admin.website_data.export.signed');

// Local offline Windows fallback media route (returns 404 in production when R2 is configured)
Route::get('/media-fallback/{path}', [PortalController::class, 'localFallbackMedia'])
    ->where('path', '.*')
    ->name('media.fallback');

// Authenticated Operations Portal + Clean Role Web Routes
Route::middleware('auth')->group(function () {
    Route::get('/portal', [PortalController::class, 'dashboard'])->name('portal.dashboard');

    Route::prefix('admin')->middleware('role:super_admin,admin')->group(function () {
        Route::get('/dashboard', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_kpis'))->name('admin.dashboard');
        Route::get('/employees', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_employees'))->name('admin.employees');
        Route::get('/inventory', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_inventory'))->name('admin.inventory');
        Route::get('/projects', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_projects'))->name('admin.projects');
        Route::get('/projects/{project}', fn (\Illuminate\Http\Request $r, int $project) => app(PortalController::class)->dashboard($r, 'admin_projects', null, $project))->whereNumber('project')->name('admin.projects.show');
        Route::get('/leads', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_leads'))->name('admin.leads');
        Route::get('/website-data', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_website_data'))->name('admin.website_data');
        Route::get('/quotations', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_quotations'))->name('admin.quotations');
        Route::get('/kyc-vault', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_kyc'))->name('admin.kyc');
        Route::get('/subsidies', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_subsidies'))->name('admin.subsidies');
        Route::get('/audit-logs', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_audit'))->name('admin.audit');
        Route::get('/form-definitions', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'admin_forms'))->name('admin.forms');
    });

    Route::prefix('telesales')->middleware('sub_role:tele_sales')->group(function () {
        Route::get('/dashboard', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'telesales_leads'))->name('telesales.dashboard');
        Route::get('/website-data', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'telesales_website_data'))->name('telesales.website_data');
        Route::get('/leads', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'telesales_leads'))->name('telesales.leads');
        Route::get('/leads/{lead}', fn (\Illuminate\Http\Request $r, int $lead) => app(PortalController::class)->dashboard($r, 'telesales_leads', $lead))->whereNumber('lead')->name('telesales.leads.show');
        Route::get('/follow-ups', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'telesales_followups'))->name('telesales.followups');
    });

    Route::prefix('executive')->middleware('sub_role:sales_executive')->group(function () {
        Route::get('/dashboard', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'sales_visits'))->name('executive.dashboard');
        Route::get('/visits', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'sales_visits'))->name('executive.visits');
        Route::get('/visits/{lead}', fn (\Illuminate\Http\Request $r, int $lead) => app(PortalController::class)->dashboard($r, 'sales_visits', $lead))->whereNumber('lead')->name('executive.visits.show');
        Route::get('/follow-ups', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'sales_followups'))->name('executive.followups');
    });

    Route::prefix('manager')->middleware('sub_role:manager')->group(function () {
        Route::get('/dashboard', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'manager_projects'))->name('manager.dashboard');
        Route::get('/projects', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'manager_projects'))->name('manager.projects');
        Route::get('/projects/{project}', fn (\Illuminate\Http\Request $r, int $project) => app(PortalController::class)->dashboard($r, 'manager_projects', null, $project))->whereNumber('project')->name('manager.projects.show');
    });

    Route::prefix('documentator')->middleware('sub_role:documentator')->group(function () {
        Route::get('/dashboard', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'doc_incoming'))->name('documentator.dashboard');
        Route::get('/projects', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'doc_incoming'))->name('documentator.projects');
        Route::get('/projects/{project}', fn (\Illuminate\Http\Request $r, int $project) => app(PortalController::class)->dashboard($r, 'doc_incoming', null, $project))->whereNumber('project')->name('documentator.projects.show');
    });

    Route::prefix('subsidy')->middleware('sub_role:subsidy_team')->group(function () {
        Route::get('/dashboard', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'subsidy_queue'))->name('subsidy.dashboard');
        Route::get('/projects', fn (\Illuminate\Http\Request $r) => app(PortalController::class)->dashboard($r, 'subsidy_queue'))->name('subsidy.projects');
    });
});
