<?php

use App\Http\Controllers\Web\PortalController;
use Illuminate\Support\Facades\Route;

// Public Consumer Inquiry Form
Route::get('/', [PortalController::class, 'publicInquiry'])->name('public.inquiry');
Route::get('/inquiry', [PortalController::class, 'publicInquiry'])->name('public.inquiry.alias');

// Staff Web Authentication
Route::get('/login', [PortalController::class, 'showLogin'])->name('login');
Route::post('/login', [PortalController::class, 'login'])->name('login.submit');
Route::post('/logout', [PortalController::class, 'logout'])->name('logout');

// Authenticated Operations Portal (Admin, Tele-Sales, Sales Exec, Documentator, Subsidy Team)
Route::middleware('auth')->group(function () {
    Route::get('/portal', [PortalController::class, 'dashboard'])->name('portal.dashboard');
});
