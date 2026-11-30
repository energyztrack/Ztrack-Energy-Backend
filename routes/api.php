<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DocumentatorController;
use App\Http\Controllers\Api\ForgotPasswordController;
use App\Http\Controllers\Api\InstallerController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\ResetPasswordController;
use App\Http\Controllers\Api\SalesExecutiveController;
use App\Http\Controllers\Api\SubsidyController;
use Illuminate\Support\Facades\Route;

// ================= PUBLIC ROUTES =================
Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'ztrack-solar-api', 'timestamp' => now()->toIso8601String()]));

// Public Consumer Inquiry Form (Capacity Gate <=3kW post_connection | >3kW pre_payment)
Route::post('/leads', [LeadController::class, 'storePublic'])->middleware('throttle:public-leads');

// Employee & Admin Auth
Route::middleware('throttle:auth-login')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/pin', [AuthController::class, 'loginWithPin']);
});

// Password Reset OTP
Route::post('/password/otp-request', [ForgotPasswordController::class, 'sendResetOtp']);
Route::post('/password/verify-otp', [ForgotPasswordController::class, 'verifyOtp']);
Route::post('/password/reset', [ResetPasswordController::class, 'reset']);
Route::post('/validate-reset-token', [ResetPasswordController::class, 'validateResetToken']);

// ================= PROTECTED ROUTES =================
Route::middleware('auth:sanctum')->group(function () {

    // Profile, Language, FCM, Notifications
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/fcm-token', [AuthController::class, 'registerFcmToken']);
    Route::put('/profile/language', [AuthController::class, 'updateLanguage']);
    Route::get('/notifications', [AuthController::class, 'notifications']);
    Route::post('/notifications/read-all', [AuthController::class, 'markNotificationsRead']);

    // Shared Project Read Endpoints (scoped per role)
    Route::prefix('projects')->group(function () {
        Route::get('/', [ProjectController::class, 'index']);
        Route::get('/{project}', [ProjectController::class, 'show']);
        Route::get('/{project}/updates', [ProjectController::class, 'updates']);
    });

    // Quotations (Admin, Tele-Sales, Sales Executive)
    Route::prefix('quotations')->middleware('role:admin|tele_sales|sales_executive')->group(function () {
        Route::post('/generate', [QuotationController::class, 'generate']);
        Route::post('/{quotation}/share-whatsapp', [QuotationController::class, 'shareViaWhatsapp']);
        Route::get('/my-quotations', [QuotationController::class, 'myQuotations']);
        Route::get('/{id}', [QuotationController::class, 'show']);
    });

    // Tele-Sales Pipeline
    Route::prefix('tele-sales')->middleware('role:admin|tele_sales')->group(function () {
        Route::get('/leads', [LeadController::class, 'index']);
        Route::get('/leads/{lead}', [LeadController::class, 'show']);
        Route::put('/leads/{lead}/status', [LeadController::class, 'updateStatus']);
        Route::post('/leads/{lead}/quotation', [LeadController::class, 'generateInitialQuotation']);
        Route::get('/sales-executives/available', [LeadController::class, 'availableSalesExecutives']);
        Route::post('/leads/{lead}/assign-visit', [LeadController::class, 'assignVisit']);
        Route::get('/follow-ups', [LeadController::class, 'revertedFollowUps']);
        Route::put('/follow-ups/{followUp}', [LeadController::class, 'handleFollowUp']);
    });

    // Sales Executive Site Visits & Conversion Gate
    Route::prefix('sales-executive')->middleware('role:admin|sales_executive')->group(function () {
        Route::get('/visits', [SalesExecutiveController::class, 'assignedVisits']);
        Route::post('/leads/{lead}/site-selfie', [SalesExecutiveController::class, 'uploadSiteSelfie']);
        Route::post('/leads/{lead}/quotation', [SalesExecutiveController::class, 'generateOnSiteQuotation']);
        Route::post('/leads/{lead}/revert', [SalesExecutiveController::class, 'revertToTeleSales']);
        Route::post('/leads/{lead}/proceed-to-installation', [SalesExecutiveController::class, 'proceedToInstallation']);
    });

    // Installer Field App Workflow
    Route::prefix('installer')->middleware('role:admin|installer')->group(function () {
        Route::get('/projects', [InstallerController::class, 'assignedProjects']);
        Route::get('/projects/{project}/work-order', [InstallerController::class, 'showWorkOrder']);
        Route::post('/projects/{project}/scan-barcode', [InstallerController::class, 'scanBarcode']);
        Route::post('/projects/{project}/supply-checklist', [InstallerController::class, 'verifySupplyChecklist']);
        Route::post('/projects/{project}/stages/{stageKey}/photo', [InstallerController::class, 'uploadStagePhoto']);
        Route::post('/projects/{project}/voice-note', [InstallerController::class, 'uploadVoiceNote']);
        Route::post('/projects/{project}/security-cheque', [InstallerController::class, 'captureSecurityCheque']);
    });

    // Documentator Workflow
    Route::prefix('documentator')->middleware('role:admin|documentator')->group(function () {
        Route::get('/projects', [DocumentatorController::class, 'incomingProjects']);
        Route::post('/projects/{project}/documents', [DocumentatorController::class, 'uploadDocument']);
        Route::post('/projects/{project}/forward-subsidy', [DocumentatorController::class, 'forwardToSubsidy']);
    });

    // Subsidy Team Workflow (Dual Central + State Portal Tracking)
    Route::prefix('subsidy')->middleware('role:admin|subsidy_team')->group(function () {
        Route::get('/projects', [SubsidyController::class, 'pendingProjects']);
        Route::put('/projects/{project}/{portalType}', [SubsidyController::class, 'updatePortalStatus']);
        Route::post('/projects/{project}/close', [SubsidyController::class, 'closeProject']);
    });

    // Admin Oversight & Operations Control
    Route::prefix('admin')->middleware('role:admin')->group(function () {
        Route::get('/kpis', [AdminController::class, 'dashboardKpis']);
        Route::get('/reports', [AdminController::class, 'reports']);
        Route::get('/daily-occupancy', [AdminController::class, 'dailyOccupancy']);

        Route::get('/employees', [AdminController::class, 'indexEmployees']);
        Route::post('/employees', [AdminController::class, 'storeEmployee']);
        Route::put('/employees/{user}', [AdminController::class, 'updateEmployee']);
        Route::delete('/employees/{user}', [AdminController::class, 'destroyEmployee']);

        Route::get('/inventory', [AdminController::class, 'indexInventory']);
        Route::post('/inventory', [AdminController::class, 'storeInventory']);
        Route::put('/inventory/{inventoryItem}', [AdminController::class, 'updateInventory']);
        Route::delete('/inventory/{inventoryItem}', [AdminController::class, 'destroyInventory']);

        Route::get('/projects', [AdminController::class, 'projects']);
        Route::put('/projects/{project}/assign', [AdminController::class, 'assignProjectTeam']);
        Route::get('/leads', [AdminController::class, 'leads']);

        Route::get('/quotations', [AdminController::class, 'quotations']);
        Route::delete('/quotations/{id}', [QuotationController::class, 'destroy']);

        Route::get('/kyc-vault', [AdminController::class, 'kycVault']);
        Route::put('/kyc-vault/{kycDocument}/verify', [AdminController::class, 'verifyKycDocument']);

        Route::get('/security-cheques', [AdminController::class, 'securityCheques']);
        Route::put('/security-cheques/{securityCheque}/verify', [AdminController::class, 'verifySecurityCheque']);

        Route::get('/subsidies', [AdminController::class, 'subsidyOverview']);
    });
});
