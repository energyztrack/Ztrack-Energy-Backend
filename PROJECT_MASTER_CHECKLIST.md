# PROJECT MASTER CHECKLIST
## Ztrack Energy — Enterprise Solar Operations, EMS & CRM Platform
**Last Updated:** 2026-12-01

---

## Stage 0: Codebase Audit, Salvage & Purge
- [x] Exhaustive file inventory & assessment
- [x] Classify all files into KEEP / REFACTOR / DELETE buckets
- [x] Delete all purge-target files (Todo, Attendance, GoogleOAuth, broken migrations)
- [x] Generate `CODEBASE_AUDIT_AND_PURGE.md`
- [x] Update `composer.json` — remove `google/apiclient`, `laravel/socialite`
- [x] Add new dependencies: `spatie/laravel-permission`, `intervention/image`, `kreait/laravel-firebase`, `league/flysystem-aws-s3-v3`
- [x] Run `composer update` to install new packages
- [x] Verify clean autoload with `composer dump-autoload`

---

## Stage 1: Database Schema & Migrations
- [x] **1.1** Drop & recreate `users` table migration with all Ztrack fields (`sub_role`, `phone`, `assigned_pincodes`, `max_daily_visits`, `pin_code`, `fcm_token`, `preferred_language`, `is_active`) + `employee_profiles` table
- [x] **1.2** Create `leads` table migration (consumer inquiry capture: name, phone, address, pincode, whatsapp_location, capacity_kw, payment_mode, status, assigned_tele_sales_id, assigned_sales_exec_id)
- [x] **1.3** Create `lead_follow_ups` table (revert tracking: lead_id, reverted_by, callback_date, remarks, status)
- [x] **1.4** Refactor `projects` table (remove customer_id FK to users → link to leads, add all solar fields: capacity_kw, payment_mode, site assessment JSON, kyc_paths JSON, barcode_data JSON, security_cheque fields, subsidy tracking)
- [x] **1.5** Refactor `project_stages` table → solar installation stages with geo-tagged photo support
- [x] **1.6** Create `inventory_items` table (barcode serials, equipment types, project assignment tracking)
- [x] **1.7** Create `quotations` table refactor (add lead_id, quotation_type, shared_via_whatsapp)
- [x] **1.8** Create `site_assessments` table (all Ztrack Energy Form fields)
- [x] **1.9** Create `kyc_documents` table (project_id, doc_type enum, file_path, verified_at)
- [x] **1.10** Create `installation_photos` table (project_id, stage, photo_path, latitude, longitude, server_timestamp, uploaded_by)
- [x] **1.11** Create `work_order_checklists` table (20-item checklist with barcode serials)
- [x] **1.12** Create `subsidy_tracking` table (project_id, portal_type [central/state], status milestones, portal_reference_id)
- [x] **1.13** Create `documents` table (project_id, doc_type [agreement/notary/compliance], file_path, uploaded_by, created_at)
- [x] **1.14** Create `security_cheques` table (project_id, cheque_number, photo_path, captured_by)
- [x] **1.15** Run all migrations successfully (verified on SQLite + Spatie permission tables)
- [x] **1.16** Create database seeders for admin + test employees (`RolePermissionSeeder`, `UserSeeder`, `InventorySeeder`)

---

## Stage 2: Models & Relationships
- [x] **2.1** Refactor `User` model — add sub_role, relationships, scopes (`bySubRole`, `byPincode`, `available`) + `EmployeeProfile`
- [x] **2.2** Create `Lead` model — with status workflow, assignment scopes, followUp relationship, capacity payment gate
- [x] **2.3** Create `LeadFollowUp` model
- [x] **2.4** Refactor `Project` model — full solar lifecycle relationships
- [x] **2.5** Refactor `ProjectStage` model — 6-stage bilingual installation workflow
- [x] **2.6** Create `InventoryItem` model — barcode uniqueness validation
- [x] **2.7** Create `SiteAssessment` model — all Ztrack form fields
- [x] **2.8** Create `KycDocument` model
- [x] **2.9** Create `InstallationPhoto` model — GPS metadata
- [x] **2.10** Create `WorkOrderChecklist` model — 20-item bilingual template
- [x] **2.11** Create `SubsidyTracking` model — dual portal milestone tracking
- [x] **2.12** Create `Document` model
- [x] **2.13** Create `SecurityCheque` model
- [x] **2.14** Refactor `Quotation` model — lead linkage, type enum, WhatsApp sharing

---

## Stage 3: RBAC & Authentication
- [x] **3.1** Configure `spatie/laravel-permission` — define roles: `admin`, `tele_sales`, `sales_executive`, `installer`, `documentator`, `subsidy_team`
- [x] **3.2** Refactor `RoleMiddleware` to use Spatie's `role:` middleware + `effectiveRole` & `is_active` enforcement
- [x] **3.3** Create role-specific permissions seeder (`RolePermissionSeeder`)
- [x] **3.4** Implement PIN-based login for installers (4-digit PIN + phone at `POST /api/login/pin`)
- [x] **3.5** FCM token registration endpoint (`POST /api/fcm-token`)
- [x] **3.6** Secure all API routes with role-based middleware groups

---

## Stage 4: Backend API — Lead Management & Tele-Sales
- [x] **4.1** Public consumer inquiry API (`POST /api/leads`) — captures name, phone, address, pincode, whatsapp_location, capacity_kw → auto-determines `payment_mode` (`<= 3.00` `post_connection`, `> 3.00` `pre_payment`)
- [x] **4.2** Tele-Sales: List assigned leads with filters (status, date, pincode, search)
- [x] **4.3** Tele-Sales: Generate initial PDF quotation for a lead
- [x] **4.4** Tele-Sales: Assign visit to Sales Executive (filter by pincode + daily occupancy)
- [x] **4.5** Tele-Sales: Handle reverted follow-up leads
- [x] **4.6** FCM notification on visit assignment
- [x] **4.7** Lead status workflow enforcement (`new → contacted → visit_assigned → visit_completed → quotation_sent → converted / reverted`)

---

## Stage 5: Backend API — Sales Executive Site Visits
- [x] **5.1** Sales Exec: View assigned visits grouped by pincode
- [x] **5.2** Sales Exec: Upload mandatory GPS site selfie (validate GPS + server timestamp stamping + `<300KB` compression)
- [x] **5.3** Sales Exec: Generate on-site PDF quotation
- [x] **5.4** Sales Exec: Share quotation via WhatsApp (deep link)
- [x] **5.5** Sales Exec: Revert to Tele-Sales (callback date + remarks + push notification)
- [x] **5.6** Sales Exec: Proceed to Installation gate — enforce mandatory uploads:
  - [x] KYC documents (electricity bill, 2x cancelled cheques, Aadhaar, PAN)
  - [x] Consumer digital signature (file or base64 canvas)
  - [x] Site photos (building + roof)
  - [x] Complete site assessment form
- [x] **5.7** Auto-create Project from converted lead with all data inside `DB::transaction()`

---

## Stage 6: Backend API — Installer Workflow
- [x] **6.1** Installer: View assigned installations (push notification triggered)
- [x] **6.2** Installer: 20-item Work Order barcode scanning (4 mandatory serial scans + 16 supply verification items)
- [x] **6.3** Barcode serial uniqueness validation across all projects & inventory
- [x] **6.4** Installer: Stage-by-stage geo-tagged photo uploads (6 stages, `<300KB` compressed & stamped)
- [x] **6.5** Installer: Voice note upload endpoint (10-sec max)
- [x] **6.6** Installer: Security cheque capture (photo + cheque number, unlocks after final stage + barcodes)
- [x] **6.7** Auto-transfer complete packet to Documentators on completion

---

## Stage 7: Backend API — Documentator & Subsidy Team
- [x] **7.1** Documentator: View incoming completed project packets
- [x] **7.2** Documentator: Upload agreement, notary, and compliance PDFs
- [x] **7.3** Documentator: Forward to Subsidy Acquisition Team
- [x] **7.4** Subsidy Team: View projects pending subsidy
- [x] **7.5** Subsidy Team: Track Central Portal (PM Surya Ghar) status milestones
- [x] **7.6** Subsidy Team: Track State Portal (UPNEDA etc.) status milestones independently
- [x] **7.7** Subsidy Team: Close project when both subsidies disbursed

---

## Stage 8: Backend API — Admin Dashboard & Inventory
- [x] **8.1** Admin: Full employee CRUD with role/sub_role assignment & 4-digit PIN
- [x] **8.2** Admin: Inventory management with barcode serial tracking
- [x] **8.3** Admin: Daily occupancy view (employees × visits × capacity)
- [x] **8.4** Admin: Project views — Upcoming / Undergoing / Completed with filters
- [x] **8.5** Admin: Lead views — Past / Current / Converted with analytics
- [x] **8.6** Admin: All quotations view (tele-sales + on-site)
- [x] **8.7** Admin: KYC document vault browser + verification
- [x] **8.8** Admin: Security cheque register + verification
- [x] **8.9** Admin: Subsidy status overview (central + state dual tracking)
- [x] **8.10** Admin: Reports & analytics endpoints + 60s Redis/Cache KPIs

---

## Stage 9: Web Portal (Blade + Tailwind + Alpine.js)
- [x] **9.1** Public consumer inquiry form (responsive, mobile-friendly)
- [x] **9.2** Admin dashboard — master overview with KPIs & daily occupancy
- [x] **9.3** Admin — employee management panel
- [x] **9.4** Admin — inventory & barcode serial management
- [x] **9.5** Admin — lead management with assignment controls
- [x] **9.6** Admin — project lifecycle tracking views
- [x] **9.7** Admin — quotation browser
- [x] **9.8** Admin — KYC vault & document viewer
- [x] **9.9** Admin — subsidy tracking dashboard
- [x] **9.10** Tele-Sales — lead queue & quotation generation
- [x] **9.11** Sales Executive — visit schedule, GPS selfie, signature pad & form submission
- [x] **9.12** Documentator & Subsidy Team — web views

---

## Unified Flutter Mobile App (`ztrack_mobile_app/`)
- [x] **F.1** App architecture, `pubspec.yaml`, secure Sanctum `ApiClient`, `AuthProvider`, `AppStrings` (`हिंदी / English` + icons)
- [x] **F.2** Dual login (`Email + Password` and `4-Digit PIN + Phone` for installers)
- [x] **F.3** Admin, Tele-Sales, Sales Executive, Installer, Documentator, and Subsidy Team modules implemented (`flutter pub get` / device build pending on target Flutter SDK machine)

---

## Stage 10: Security, Performance & Deployment
- [x] **10.1** Rate limiting on all API endpoints (`api`, `auth-login`, `public-leads`, `password-reset`)
- [x] **10.2** Input validation & sanitization on all controllers
- [x] **10.3** File upload validation (image types, max sizes, `<300KB` compression)
- [x] **10.4** Redis caching for dashboard queries (`AdminController::dashboardKpis` 60s TTL)
- [x] **10.5** Queue workers & job scaffolding (`SendFcmPushJob`, `deploy/supervisor-ztrack-worker.conf`)
- [x] **10.6** API response pagination on all list endpoints
- [x] **10.7** Cloudflare R2 storage configuration for media files (`config/filesystems.php` `r2` disk)
- [x] **10.8** VPS deployment configuration (`deploy/nginx-ztrack.conf`, `deploy/supervisor-ztrack-worker.conf`)
- [ ] **10.9** SSL certificate setup (HTTPS Nginx server block ready in `deploy/nginx-ztrack.conf`; run `certbot` on live VPS)
- [x] **10.10** Database backup automation (`deploy/backup-mysql.sh`)
- [x] **10.11** Environment-specific configuration (`.env.example`)
- [x] **10.12** Final end-to-end testing (`php artisan test` — 8 feature tests passing covering API + Web Portal)
