<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\DocumentatorController;
use App\Http\Controllers\Api\ForgotPasswordController;
use App\Http\Controllers\Api\FormEditController;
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
use Illuminate\Support\Facades\Route;

// ================= 1. PUBLIC & AUTHENTICATION ROUTES =================
Route::get('/health', fn () => response()->json([
    'status' => true,
    'success' => true,
    'message' => 'Ztrack Solar API healthy',
    'data' => [
        'service' => 'ztrack-solar-api',
        'health' => 'ok',
        'timestamp' => now()->toIso8601String(),
    ],
]));

Route::post('/public/inquiry', [LeadController::class, 'storePublic'])->middleware('throttle:public-leads');

Route::middleware('throttle:auth-login')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/installer/pin-login', [AuthController::class, 'installerPinLogin']);
});

Route::post('/password/otp-request', [ForgotPasswordController::class, 'sendResetOtp']);
Route::post('/password/verify-otp', [ForgotPasswordController::class, 'verifyOtp']);
Route::post('/password/reset', [ResetPasswordController::class, 'reset']);
Route::post('/validate-reset-token', [ResetPasswordController::class, 'validateResetToken']);

// ================= PROTECTED ROUTES =================
Route::middleware('auth:sanctum')->group(function () {

    // Session & Profile
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/user', [AuthController::class, 'me']);
    Route::post('/fcm-token', [AuthController::class, 'registerFcmToken']);
    Route::put('/profile/language', [AuthController::class, 'updateLanguage']);
    Route::get('/notifications', [AuthController::class, 'notifications']);
    Route::post('/notifications/read-all', [AuthController::class, 'markNotificationsRead']);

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
    });

    // ================= 2B. SUPER ADMIN & ADMIN OPERATIONAL CONTROLS =================
    Route::prefix('admin')->middleware('role:super_admin,admin')->group(function () {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/daily-occupancy', [AdminController::class, 'dailyOccupancy']);
        Route::get('/reports', [AdminController::class, 'reports']);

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
        Route::post('/inventory/{id}/resupply', [AdminController::class, 'resupplyInventory']);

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
        Route::get('/subsidies', [AdminController::class, 'subsidyOverview']);
    });

    // ================= 3. TELE-SALES ROUTES =================
    Route::prefix('telesales')->middleware('sub_role:tele_sales')->group(function () {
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
        Route::post('/visits/{leadId}/submit-assessment', [SalesExecutiveController::class, 'submitAssessment']);
        Route::post('/visits/{leadId}/submit-agreement', [SalesExecutiveController::class, 'submitAgreement']);
    });

    // ================= 4B. OPERATIONS MANAGER ROUTES =================
    Route::prefix('manager')->middleware('sub_role:manager')->group(function () {
        Route::get('/projects', [ManagerController::class, 'indexProjects']);
        Route::get('/projects/{id}', [ManagerController::class, 'showProject']);
        Route::post('/projects/{id}/inventory-quantities', [ManagerController::class, 'storeInventoryQuantities']);
        Route::put('/projects/{id}/inventory-quantities/{transactionId}', [ManagerController::class, 'updateInventoryQuantity']);
        Route::delete('/projects/{id}/inventory-quantities/{transactionId}', [ManagerController::class, 'destroyInventoryQuantity']);
        Route::get('/installers/available', [ManagerController::class, 'availableInstallers']);
        Route::post('/projects/{id}/assign-installer', [ManagerController::class, 'assignInstaller']);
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
        Route::post('/projects/{id}/forward-to-documentation', [InstallerController::class, 'forwardToDocumentation']);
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
        Route::post('/projects/{id}/forward-to-subsidy', [DocumentatorController::class, 'forwardToSubsidy']);
        Route::post('/projects/{id}/submit-pdf', [DocumentatorController::class, 'submitPdf']);
    });

    Route::prefix('subsidy')->middleware('sub_role:subsidy_team')->group(function () {
        Route::get('/projects', [SubsidyController::class, 'indexProjects']);
        Route::patch('/projects/{id}/update-status', [SubsidyController::class, 'updateStatus']);
    });

    Route::prefix('collection')->middleware('sub_role:collection_team')->group(function () {
        Route::get('/projects', [CollectionController::class, 'indexProjects']);
        Route::patch('/projects/{id}/reconcile', [CollectionController::class, 'reconcile']);
    });
});
