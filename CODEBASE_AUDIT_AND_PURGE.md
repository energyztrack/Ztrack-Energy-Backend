# CODEBASE AUDIT & PURGE REPORT
## Ztrack Energy — Solar Operations, EMS & CRM Platform
**Audit Date:** 2026-11-30 | **Auditor:** Principal Full-Stack Architect

---

## 1. Executive Summary

The existing codebase is a **Laravel 9.x** backend with Sanctum auth, basic RBAC, project management, and quotation generation. It contained significant bloat from unrelated modules (Todo app, Attendance tracking, Google OAuth) that have been purged. The core auth scaffolding, quotation system, and project structure provide a solid foundation to build upon.

**Pre-Audit File Count:** ~45 source files  
**Post-Purge File Count:** ~32 source files  
**Files Deleted:** 13  
**Laravel Version:** 9.x (PHP 8.0.2+) → Will operate within this for now  
**Database:** MySQL with Sanctum tokens  

---

## 2. Classification Results

### ✅ [KEEP & REUSE] — 18 Files

| File | Reason |
|------|--------|
| `app/Http/Controllers/Api/AuthController.php` | Solid Sanctum login/register/logout with token management |
| `app/Http/Controllers/Api/ForgotPasswordController.php` | OTP-based password reset — production-ready |
| `app/Http/Controllers/Api/ResetPasswordController.php` | Token validation and password reset — clean |
| `app/Http/Controllers/Controller.php` | Base controller — standard Laravel |
| `app/Http/Middleware/RoleMiddleware.php` | Role-checking middleware pattern — adaptable |
| `app/Http/Middleware/Cors.php` | CORS handling — needed for Flutter mobile app |
| `app/Http/Middleware/Authenticate.php` | Standard auth redirect |
| `app/Http/Middleware/EncryptCookies.php` | Standard Laravel middleware |
| `app/Http/Middleware/PreventRequestsDuringMaintenance.php` | Standard Laravel middleware |
| `app/Http/Middleware/TrimStrings.php` | Standard Laravel middleware |
| `app/Http/Middleware/TrustHosts.php` | Standard Laravel middleware |
| `app/Http/Middleware/TrustProxies.php` | Standard Laravel middleware |
| `app/Http/Middleware/VerifyCsrfToken.php` | Standard Laravel middleware |
| `app/Http/Kernel.php` | HTTP Kernel — keep and adapt middleware groups |
| `app/Notifications/PasswordResetOtpNotification.php` | OTP notification — reusable |
| `app/Notifications/ProjectUpdated.php` | Project notification pattern — reusable for FCM |
| `database/migrations/create_notifications_table.php` | Laravel notifications table — keep |
| `database/migrations/create_personal_access_tokens_table.php` | Sanctum tokens — required |

### 🔧 [REFACTOR & ADAPT] — 14 Files

| File | Changes Required |
|------|-----------------|
| `app/Models/User.php` | Add `sub_role`, `phone`, `assigned_pincodes`, `max_daily_visits`, `pin_code`, `fcm_token`, `preferred_language` fields. Remove `google_id`. Change default role from `customer` to `employee`. |
| `app/Models/Project.php` | Complete overhaul: rename `customer_id` → `consumer_name/phone/address` (consumers are NOT users). Add `lead_id` FK, `capacity_kw`, `payment_mode`, `status` enum, all site assessment fields, KYC paths, barcode data, security cheque fields, subsidy tracking. |
| `app/Models/ProjectStage.php` | Adapt stages to solar installation workflow: `before_site`, `structure`, `panels_clamps`, `inverter_acdb_dcdb`, `earthing_la`, `completed_site`. Add geo-tagged photo paths. |
| `app/Models/ProjectUpdate.php` | Adapt to log all role-based handoffs and status changes in the pipeline. |
| `app/Models/Quotation.php` | Good solar-specific fields already exist. Add `lead_id` FK, `quotation_type` (tele_sales/on_site), `shared_via_whatsapp` flag. |
| `app/Http/Controllers/Api/SuperAdminController.php` | Rename to `AdminController`. Extend with employee management, inventory, barcode serials, daily occupancy views. |
| `app/Http/Controllers/Api/ProjectController.php` | Major refactor: Remove `customer` role routes. Add lead→project conversion, KYC upload enforcement, installer dispatch, documentator handoff, subsidy tracking. |
| `app/Http/Controllers/Api/QuotationController.php` | Adapt for tele-sales initial quotes and on-site live quotes. Add WhatsApp sharing endpoint. |
| `routes/api.php` | Complete rewrite: Remove todo/attendance/customer routes. Add lead, tele-sales, sales-exec, installer, documentator, subsidy-team route groups. |
| `routes/web.php` | Add public consumer inquiry form route. |
| `database/migrations/create_users_table.php` | Will be superseded by new comprehensive migration. |
| `database/migrations/add_role_to_users_table.php` | Will be superseded. |
| `database/migrations/create_projects_table.php` | Will be superseded with solar-specific schema. |
| `database/seeders/UserSeeder.php` | Adapt to seed admin + 5 employee sub_roles. |

### 🗑️ [DELETE & PURGE] — 13 Files (COMPLETED)

| File | Reason | Status |
|------|--------|--------|
| `app/Models/Todo.php` | Unrelated todo app module | ✅ DELETED |
| `app/Http/Controllers/TodoController.php` | Unrelated todo controller | ✅ DELETED |
| `database/migrations/2025_08_08_162429_create_todos_table.php` | Todo table — not needed | ✅ DELETED |
| `app/Models/Attendance.php` | Unrelated attendance tracking | ✅ DELETED |
| `app/Http/Controllers/AttendanceController.php` | Attendance controller — not part of solar ops | ✅ DELETED |
| `database/migrations/2025_08_11_082419_create_attendances_table.php` | Attendance table | ✅ DELETED |
| `database/migrations/2025_08_11_083614_add_image_path_to_attendances_table.php` | Attendance modification | ✅ DELETED |
| `database/migrations/2025_08_11_134207_add_status_to_attendances_table.php` | Attendance modification | ✅ DELETED |
| `app/Services/GoogleAuthService.php` | Google OAuth — not needed for internal employee platform | ✅ DELETED |
| `database/migrations/2025_09_03_085842_add_google_id_to_users_table.php` | Google ID field — removed | ✅ DELETED |
| `database/migrations/2025_09_26_191955_update_quotations_table_with_enhanced_fields.php` | Empty/broken migration (no-op up/down) | ✅ DELETED |
| `resources/views/welcome.blade.php` | Default Laravel welcome page | ✅ DELETED |
| `tests/Feature/ExampleTest.php` & `tests/Unit/ExampleTest.php` | Boilerplate tests | ✅ DELETED |

---

## 3. Existing Database Schema (Post-Purge)

### Tables Retained:
1. **`users`** — id, name, email, password, role, remember_token, timestamps
2. **`projects`** — id, custom_id, name, description, customer_id, assigned_to, total_value, advance/main/final payments, utility_provider, progress, estimated_completion
3. **`project_stages`** — id, project_id, order, name, is_completed, notes, amount, survey/delivery/installation fields, completed_at/by
4. **`project_updates`** — id, project_id, user_id, update_text, update_type
5. **`quotations`** — id, user_id, customer_name/mobile, state, quote_for, system_type, capacity, rate, subsidy fields, energy generation, GBI, file_path, total_amount
6. **`notifications`** — Standard Laravel notifications table
7. **`personal_access_tokens`** — Sanctum tokens
8. **`password_resets`** — Standard password reset
9. **`password_reset_otps`** — OTP-based reset (email, otp, expires_at)
10. **`failed_jobs`** — Standard queue failed jobs

### Tables Deleted:
- `todos` ✅
- `attendances` ✅

---

## 4. Dependency Assessment

### Current `composer.json` Packages:
| Package | Status | Action |
|---------|--------|--------|
| `laravel/sanctum ^3.3` | ✅ KEEP | Core auth |
| `barryvdh/laravel-dompdf ^2.2` | ✅ KEEP | PDF quotation generation |
| `guzzlehttp/guzzle ^7.2` | ✅ KEEP | HTTP client |
| `predis/predis ^3.2` | ✅ KEEP | Redis for caching/queues |
| `laravel/tinker ^2.7` | ✅ KEEP | Development tool |
| `google/apiclient ^2.18` | 🗑️ REMOVE | Google OAuth removed |
| `laravel/socialite ^5.23` | 🗑️ REMOVE | Google OAuth removed |

### New Packages to Add:
| Package | Purpose |
|---------|---------|
| `spatie/laravel-permission` | Advanced RBAC with roles & permissions |
| `league/flysystem-aws-s3-v3` | Cloudflare R2 S3-compatible media storage |
| `intervention/image` | Server-side GPS/timestamp photo stamping |
| `kreait/laravel-firebase` | FCM push notifications |

---

## 5. Post-Purge Verification

- [x] All DELETE files removed from filesystem
- [x] `composer.json` updated with new dependencies
- [x] `composer dump-autoload` verified clean
- [x] `routes/api.php` cleaned of dead imports
- [x] New migration set created for Ztrack Energy schema
