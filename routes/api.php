<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\ApiDocsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\ComplaintController;
use App\Http\Controllers\Api\DocumentatorController;
use App\Http\Controllers\Api\FeatureFlagController;
use App\Http\Controllers\Api\ForgotPasswordController;
use App\Http\Controllers\Api\FormEditController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InstallerController;
use App\Http\Controllers\Api\LeadController;
use App\Http\Controllers\Api\ManagerController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\QuotationController;
use App\Http\Controllers\Api\ResetPasswordController;
use App\Http\Controllers\Api\SalesExecutiveController;
use App\Http\Controllers\Api\SubsidyController;
use App\Http\Controllers\Api\SuperAdminController;
use App\Http\Controllers\Api\SupervisorController;
use App\Http\Controllers\Api\TelemetryController;
use App\Http\Controllers\Api\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Loaded twice by RouteServiceProvider: `/api/v1/*` (versioned) and `/api/*` (backward-compatible alias).

// ================= 1. PUBLIC & AUTHENTICATION ROUTES =================
// Deep health probe: MySQL, Redis, queue heartbeat, Cloudflare R2 (200 ok / 503 degraded)
Route::get('/health', HealthController::class)->middleware('throttle:60,1');

Route::post('/public/inquiry', [LeadController::class, 'storePublic'])->middleware(['throttle:public-leads', 'idempotent']);
Route::post('/public/complaints', [ComplaintController::class, 'storePublic'])->middleware(['throttle:public-leads', 'idempotent']);
Route::get('/public/complaints/track', [ComplaintController::class, 'trackPublic'])->middleware('throttle:60,1');
Route::post('/telemetry/vitals', [TelemetryController::class, 'storeVitals'])->middleware('throttle:60,1');

Route::middleware('throttle:auth-login')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/installer/pin-login', [AuthController::class, 'installerPinLogin']);
});

// Password reset: email OTP -> verify -> single-use reset token (60 min)
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetOtp']);
Route::post('/reset-password', [ResetPasswordController::class, 'reset']);
Route::post('/password/otp-request', [ForgotPasswordController::class, 'sendResetOtp']);
Route::post('/password/verify-otp', [ForgotPasswordController::class, 'verifyOtp']);
Route::post('/password/reset', [ResetPasswordController::class, 'reset']);
Route::post('/validate-reset-token', [ResetPasswordController::class, 'validateResetToken']);

// ================= PROTECTED ROUTES =================
Route::middleware('auth:sanctum')->group(function () {

    // Session & Profile
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:10,1');
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/fcm-token', [AuthController::class, 'registerFcmToken']);
    Route::put('/profile/language', [AuthController::class, 'updateLanguage']);
    Route::get('/notifications', [AuthController::class, 'notifications']);
    Route::get('/notifications/unread', [AuthController::class, 'unreadNotifications']);
    Route::post('/notifications/read-all', [AuthController::class, 'markNotificationsRead']);
    Route::post('/notifications/{id}/read', [AuthController::class, 'markNotificationRead']);

    // Optional TOTP 2FA enrolment (Super Admin & Admin)
    Route::prefix('auth/2fa')->middleware('role:super_admin,admin')->group(function () {
        Route::get('/', [TwoFactorController::class, 'status']);
        Route::post('/setup', [TwoFactorController::class, 'setup']);
        Route::post('/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
        Route::post('/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1');
    });

    // Shared Dynamic Form Definitions (Read-only for authenticated staff)
    Route::get('/form-definitions', [SuperAdminController::class, 'activeFormDefinitions']);

    // Shared Project Reads (scoped per role) & Unified Form Edit Endpoints
    Route::prefix('projects')->group(function () {
        Route::get('/', [ProjectController::class, 'index']);
        Route::get('/{project}', [ProjectController::class, 'show']);
        Route::get('/{project}/updates', [ProjectController::class, 'updates']);

        Route::post('/{id}/documents/update', [FormEditController::class, 'updateDocuments']);
        Route::put('/{id}/equipment-serials/{serialId}', [FormEditController::class, 'updateEquipmentSerial']);
        Route::delete('/{id}/equipment-serials/{serialId}', [FormEditController::class, 'destroyEquipmentSerial']);
        Route::put('/{id}/subsidy-details', [FormEditController::class, 'updateSubsidyDetails']);
    });

    // Direct Lead & Site Assessment Edits (role-authorized in controllers)
    Route::put('/leads/{id}', [LeadController::class, 'update']);
    Route::put('/site-assessments/{id}', [FormEditController::class, 'updateSiteAssessment']);

    // Quotations
    Route::prefix('quotations')->middleware('role:super_admin,admin,tele_sales,sales_executive')->group(function () {
        Route::post('/generate', [QuotationController::class, 'generate']);
        Route::post('/{quotation}/share-whatsapp', [QuotationController::class, 'shareViaWhatsapp']);
        Route::get('/my-quotations', [QuotationController::class, 'myQuotations']);
        Route::get('/{id}', [QuotationController::class, 'show']);
        Route::put('/{id}', [QuotationController::class, 'update']);
    });

    // ================= 2. SUPER ADMIN GOVERNANCE ROUTES =================
    Route::prefix('super-admin')->middleware('role:super_admin')->group(function () {
        Route::get('/admins', [SuperAdminController::class, 'indexAdmins']);
        Route::post('/admins', [SuperAdminController::class, 'storeAdmin']);
        Route::delete('/admins/{id}', [SuperAdminController::class, 'destroyAdmin']);

        Route::get('/form-definitions', [SuperAdminController::class, 'indexFormDefinitions']);
        Route::post('/form-definitions', [SuperAdminController::class, 'storeFormDefinition']);
        Route::put('/form-definitions/{id}', [SuperAdminController::class, 'updateFormDefinition']);

        Route::get('/audit-logs', [SuperAdminController::class, 'auditLogs']);

        Route::get('/feature-flags', [FeatureFlagController::class, 'index']);
        Route::put('/feature-flags/{key}', [FeatureFlagController::class, 'update']);
    });

    // ================= 2B. SUPER ADMIN & ADMIN OPERATIONAL CONTROLS =================
    Route::prefix('admin')->middleware('role:super_admin,admin')->group(function () {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/daily-occupancy', [AdminController::class, 'dailyOccupancy']);
        Route::get('/reports', [AdminController::class, 'reports']);
        Route::get('/docs/openapi.json', ApiDocsController::class);

        // Projects
        Route::get('/projects', [AdminController::class, 'projects']);
        Route::get('/projects/{id}', [AdminController::class, 'showProject']);
        Route::put('/projects/{id}', [AdminController::class, 'updateProject']);
        Route::patch('/projects/{id}/assignments', [AdminController::class, 'updateProjectAssignments']);

        // Inventory Resupply & Stock Management
        Route::get('/inventory', [AdminController::class, 'indexInventory']);
        Route::post('/inventory', [AdminController::class, 'storeInventory']);
        Route::get('/inventory/transactions', [AdminController::class, 'inventoryTransactions']);
        Route::get('/equipment-serials', [AdminController::class, 'equipmentSerials']);
        Route::get('/serials/{barcode}', [AdminController::class, 'lookupSerial']);
        Route::put('/inventory/{id}', [AdminController::class, 'updateInventory']);
        Route::post('/inventory/{id}/resupply', [AdminController::class, 'resupplyInventory'])->middleware('idempotent');

        // Employees & ID Management
        Route::get('/employees', [AdminController::class, 'indexEmployees']);
        Route::post('/employees', [AdminController::class, 'storeEmployee']);
        Route::put('/employees/{id}', [AdminController::class, 'updateEmployee']);
        Route::delete('/employees/{id}', [AdminController::class, 'destroyEmployee']);

        // Supporting Admin Browsers
        Route::get('/leads', [AdminController::class, 'leads']);
        Route::get('/website-data', [AdminController::class, 'websiteData']);
        Route::get('/website-data/export', [AdminController::class, 'exportWebsiteData']);
        Route::get('/website-data/export-url', [AdminController::class, 'websiteDataExportUrl']);
        Route::get('/quotations', [AdminController::class, 'quotations']);
        Route::delete('/quotations/{id}', [QuotationController::class, 'destroy']);
        Route::get('/kyc-vault', [AdminController::class, 'kycVault']);
        Route::put('/kyc-vault/{kycDocument}/verify', [AdminController::class, 'verifyKycDocument']);
        Route::post('/kyc-vault/{kycDocument}/upload-pdf', [AdminController::class, 'uploadKycPdf']);
        Route::get('/subsidies', [AdminController::class, 'subsidyOverview']);

        // Customer Complaints (Admin alias for parity)
        Route::get('/complaints', [ComplaintController::class, 'indexManager']);
        Route::patch('/complaints/{id}', [ComplaintController::class, 'updateManager']);
        Route::post('/complaints/{id}/assign-installer', [ComplaintController::class, 'assignInstaller']);
    });

    // ================= 3. TELE-SALES ROUTES =================
    Route::prefix('telesales')->middleware('sub_role:tele_sales')->group(function () {
        Route::post('/supervisor/import-excel', [LeadController::class, 'importExcel']);
        Route::get('/supervisor/import-template', [LeadController::class, 'downloadImportTemplate']);
        Route::post('/supervisor/bulk-assign', [SupervisorController::class, 'bulkAssignWebsiteLeads']);
        Route::get('/website-data', [LeadController::class, 'websiteData']);
        Route::post('/website-data/{id}/claim', [LeadController::class, 'claimWebsiteData']);
        Route::get('/leads', [LeadController::class, 'index']);
        Route::post('/leads', [LeadController::class, 'storeDirect']);
        Route::get('/leads/{id}', [LeadController::class, 'show']);
        Route::put('/leads/{id}', [LeadController::class, 'update']);
        Route::post('/leads/{id}/quotation', [LeadController::class, 'generateQuotation']);
        Route::get('/executives/available', [LeadController::class, 'availableExecutives']);
        Route::post('/leads/{id}/forward-to-sales', [LeadController::class, 'forwardToSales']);
        Route::post('/leads/{id}/assign-visit', [LeadController::class, 'forwardToSales']);
        Route::post('/leads/{id}/follow-up', [LeadController::class, 'logFollowUp']);
        Route::get('/follow-ups', [LeadController::class, 'revertedFollowUps']);
        Route::put('/follow-ups/{followUp}', [LeadController::class, 'handleFollowUp']);
    });

    // ================= 4. SALES EXECUTIVE ROUTES =================
    Route::prefix('executive')->middleware('sub_role:sales_executive')->group(function () {
        Route::get('/visits', [SalesExecutiveController::class, 'assignedVisits']);
        Route::get('/visits/{leadId}', [SalesExecutiveController::class, 'showVisit']);
        Route::post('/visits/{leadId}/validate-selfie', [SalesExecutiveController::class, 'validateSelfie']);
        Route::post('/visits/{leadId}/upload-artifact', [SalesExecutiveController::class, 'uploadArtifact']);
        Route::post('/visits/{leadId}/quotation', [SalesExecutiveController::class, 'generateOnSiteQuotation']);
        Route::post('/visits/{leadId}/follow-up', [SalesExecutiveController::class, 'postponeFollowUp']);
        Route::post('/visits/{leadId}/submit-assessment', [SalesExecutiveController::class, 'submitAssessment'])->middleware('idempotent');
        Route::post('/visits/{leadId}/submit-agreement', [SalesExecutiveController::class, 'submitAgreement'])->middleware('idempotent');
    });

    // ================= 4B. OPERATIONS MANAGER ROUTES =================
    Route::prefix('manager')->middleware('sub_role:manager')->group(function () {
        Route::get('/projects', [ManagerController::class, 'indexProjects']);
        Route::get('/projects/{id}', [ManagerController::class, 'showProject']);
        Route::post('/projects/{id}/inventory-quantities', [ManagerController::class, 'storeInventoryQuantities'])->middleware('idempotent');
        Route::put('/projects/{id}/inventory-quantities/{transactionId}', [ManagerController::class, 'updateInventoryQuantity']);
        Route::delete('/projects/{id}/inventory-quantities/{transactionId}', [ManagerController::class, 'destroyInventoryQuantity']);
        Route::get('/installers/available', [ManagerController::class, 'availableInstallers']);
        Route::post('/projects/{id}/assign-installer', [ManagerController::class, 'assignInstaller']);

        // Customer Complaints & Repair Dispatch
        Route::get('/complaints', [ComplaintController::class, 'indexManager']);
        Route::patch('/complaints/{id}', [ComplaintController::class, 'updateManager']);
        Route::post('/complaints/{id}/assign-installer', [ComplaintController::class, 'assignInstaller']);
    });

    // ================= 5. INSTALLER ROUTES =================
    Route::prefix('installer')->middleware('sub_role:installer')->group(function () {
        Route::get('/projects', [InstallerController::class, 'assignedProjects']);
        Route::get('/projects/{id}', [InstallerController::class, 'showProject']);
        Route::post('/projects/{id}/unavailable', [InstallerController::class, 'markUnavailable']);
        Route::post('/projects/{id}/mark-unavailable', [InstallerController::class, 'markUnavailable']);
        Route::post('/projects/{id}/serials', [InstallerController::class, 'storeSerials']);
        Route::post('/projects/{id}/equipment-serials', [InstallerController::class, 'storeEquipmentSerials']);
        Route::post('/projects/{id}/proofs/{proofCode}', [InstallerController::class, 'uploadProof']);
        Route::post('/projects/{id}/wiring-video', [InstallerController::class, 'uploadWiringVideo']);
        Route::post('/projects/{id}/forward-to-documentation', [InstallerController::class, 'forwardToDocumentation'])->middleware('idempotent');

        // Assigned Service / Repair Tickets
        Route::get('/complaints', [ComplaintController::class, 'indexInstaller']);
        Route::post('/complaints/{id}/complete', [ComplaintController::class, 'completeInstaller']);
    });

    // ================= 5B. DEPARTMENT SUPERVISOR ROUTES =================
    Route::prefix('supervisor')->group(function () {
        Route::get('/members', [SupervisorController::class, 'availableMembers']);
        Route::post('/projects/{id}/assign-member', [SupervisorController::class, 'assignMember']);
        Route::post('/leads/{id}/assign-member', [SupervisorController::class, 'assignLeadMember']);
    });

    // ================= 6. DOCUMENTATOR, SUBSIDY & COLLECTION ROUTES =================
    Route::prefix('documentator')->middleware('sub_role:documentator')->group(function () {
        Route::get('/projects', [DocumentatorController::class, 'indexProjects']);
        Route::get('/projects/{id}', [DocumentatorController::class, 'showProject']);
        Route::post('/projects/{id}/upload-pdf', [DocumentatorController::class, 'uploadPdf']);
        Route::post('/projects/{id}/forward-to-subsidy', [DocumentatorController::class, 'forwardToSubsidy'])->middleware('idempotent');
        Route::post('/projects/{id}/submit-pdf', [DocumentatorController::class, 'submitPdf'])->middleware('idempotent');
    });

    Route::prefix('subsidy')->middleware('sub_role:subsidy_team')->group(function () {
        Route::get('/projects', [SubsidyController::class, 'indexProjects']);
        Route::get('/projects/{id}', [SubsidyController::class, 'showProject']);
        Route::patch('/projects/{id}/update-status', [SubsidyController::class, 'updateStatus']);
    });

    Route::prefix('collection')->middleware('sub_role:collection_team')->group(function () {
        Route::get('/projects', [CollectionController::class, 'indexProjects']);
        Route::get('/projects/{id}', [CollectionController::class, 'showProject']);
        Route::patch('/projects/{id}/reconcile', [CollectionController::class, 'reconcile'])->middleware('idempotent');
    });
});
