# PROJECT MASTER CHECKLIST
## Ztrack Energy — Enterprise Solar Operations, EMS & CRM Platform
**Last Updated:** 2026-12-02

---

## Stage 0: Audio Purge & Architecture Alignment
- [x] Complete removal of all audio recording / `voice_note` columns, endpoints, permissions, Flutter `record` package, `RECORD_AUDIO` manifest permission, and audio UI controls across the repository
- [x] Normalized SQLite + MySQL 8.0 compatible database migrations (`users`, `employee_profiles`, `leads`, `lead_follow_ups`, `quotations`, `projects`, `project_updates`, `site_visits`, `consumer_detail_discrepancies`, `site_assessment_forms`, `project_kyc_documents`, `inventory_items`, `inventory_transactions`, `project_equipment_serials`, `project_installer_proofs`, `project_subsidy_and_collections`, `dynamic_form_definitions`, `audit_logs`, Spatie permission tables)
- [x] Zero binary files in SQL — Cloudflare R2 (`Storage::disk('r2')`) HTTPS URLs + metadata only

---

## Stage 1: RBAC, Governance & Authentication
- [x] **1.1** `users` (`super_admin`, `admin`, `employee` + `tele_sales`, `sales_executive`, `installer`, `documentator`, `subsidy_team`, `collection_team`), `pin_hash`, `softDeletes()`, and `employee_profiles` (`employee_code`, `assigned_pincodes`, `max_daily_visits`)
- [x] **1.2** `RoleMiddleware` & `SubRoleMiddleware` enforcing unrestricted `super_admin` governance, full operational `admin` controls, and strict `sub_role` team isolation
- [x] **1.3** `SuperAdminController` (`/api/super-admin/admins`, `/api/super-admin/form-definitions`, `/api/super-admin/audit-logs`)
- [x] **1.4** Auth routes: `POST /api/public/inquiry`, `POST /api/login`, `POST /api/installer/pin-login`, `POST /api/logout`, `GET /api/me`
- [x] **1.5** `AuditLogService` tracking governance, inventory resupply/deductions, project edits/reassignments, and stage handoffs

---

## Stage 2: R2 Media Pipeline & PDF Generation Engine
- [x] **2.1** `R2MediaService` uploading compressed `< 300 KB` images & PDFs to Cloudflare R2 (`Storage::disk('r2')`)
- [x] **2.2** Mandatory thin semi-transparent dark bottom overlay bar (`Lat: {latitude} | Lng: {longitude} | {DD-MMM-YYYY hh:mm:ss A} IST`) via `intervention/image` on every uploaded photo
- [x] **2.3** `PdfDocumentService` generating & uploading to R2: Quotations PDF, Site Assessment Form PDF, Consumer Detail Discrepancy PDF, and Documentator Compiled Compliance PDF
- [x] **2.4** Signed R2 media download endpoint (`GET /downloads/media/{type}/{id}`)

---

## Stage 3: Tele-Sales & Sales Executive Pipeline
- [x] **3.1** Public consumer inquiry (`POST /api/public/inquiry`) with `<= 3.00 kW` (`post_connection`) / `> 3.00 kW` (`pre_payment`) gate & Tele-Sales push alert
- [x] **3.2** Tele-Sales queue, direct call leads, R2 quotation PDF + WhatsApp link, pincode + daily occupancy executive filter, and visit assignment
- [x] **3.3** Sales Executive pincode-grouped visits, mandatory GPS + IST thin-bar selfie (`site_visits`), live on-site quotation, and postpone follow-up (`POST /api/executive/visits/{leadId}/follow-up`)
- [x] **3.4** Site Assessment & KYC Gate (`POST /api/executive/visits/{leadId}/submit-assessment`) inside `DB::transaction()` with `lockForUpdate()`, preserving baseline `leads` record untouched and auto-generating Discrepancy PDF (`consumer_detail_discrepancies`) whenever `consumer_name`, `phone`, `address`, or `connection_type` differ
- [x] **3.5** Self-adjustable schema support (`custom_fields_json` + `dynamic_form_definitions` validation)

---

## Stage 4: Inventory Resupply, Auto-Sync & Installer 21-Point Workflow
- [x] **4.1** Admin warehouse inventory CRUD, low-stock alerts, and atomic resupply (`POST /api/admin/inventory/{id}/resupply`) with `lockForUpdate()` & `inventory_transactions` ledger
- [x] **4.2** Installer equipment photo + barcode/manual serial logging (`POST /api/installer/projects/{id}/equipment-serials`) across all 21 Ztrack Work Order equipment types
- [x] **4.3** `ProjectEquipmentSerialObserver` atomically decrementing `inventory_items.available_quantity` and recording `installer_out` in `inventory_transactions` + `audit_logs` (with rollback on insufficient stock)
- [x] **4.4** Installer 21-point geotagged proof upload (`POST /api/installer/projects/{id}/proofs/{proofCode}` including `state_subsidy_security_cheque` & `central_subsidy_security_cheque`), auto-advancing to `documentation` / `documentator` on 21/21 completion

---

## Stage 5: Documentator, Subsidy Team & Collection Team Alerts
- [x] **5.1** `DocumentatorProjectResource` returning downloadable R2 & signed URLs for Panel Serials, Inverter Serial, Earthing Pit Photos, Both Security Cheques, Discrepancy PDF, Site Assessment PDF, and all Sales Executive files
- [x] **5.2** Documentator compiled compliance PDF submission (`POST /api/documentator/projects/{id}/submit-pdf`) forwarding to `subsidy_processing`
- [x] **5.3** Subsidy Team dual Central + State update (`PATCH /api/subsidy/projects/{id}/update-status`) firing `ProjectSubsidyAndCollectionObserver` to transition to `subsidy_collection` / `collection_team` and alert Collection Team + Admins + Super Admins
- [x] **5.4** Collection Team reconciliation (`PATCH /api/collection/projects/{id}/reconcile`) closing project (`current_stage: closed`, `status: completed`)

---

## Stage 6: Unified Web Portal, Mobile App Parity & Verification
- [x] **6.1** Web routes (`/`, `/inquiry`, `/login`, `/portal`, `/admin/*`, `/telesales/*`, `/executive/*`, `/downloads/media/{type}/{id}`) & Blade + Alpine.js portal views aligned
- [x] **6.2** Flutter mobile app (`ztrack_mobile_app/`) updated for `super_admin`, `admin`, `collection_team`, 21-point proofs, new endpoints, and zero audio permissions/dependencies
- [x] **6.3** Full PHPUnit test suite passing (`WebPortalTest` + `ZtrackEndToEndWorkflowTest`)
