# Ztrack Energy — Manual Test Flow & Telemetry Report

**Generated:** 2026-12-03 15:21 IST (`+05:30`)  
**Sources Parsed:**
- `storage/logs/manual_test_flow.log` (42 logged HTTP API requests, `15:15:13.305` – `15:16:48.535 +05:30`)
- `storage/logs/laravel.log` (fatal OOM entry during manual test at `2026-12-03 09:46:43 UTC` / `15:16:43 +05:30`, plus CLI reproduction confirmation at `09:49:42 UTC`)

---

## 1. Executive Summary & Traffic Metrics

| Metric | Value | Notes |
|---|---|---|
| **Total Logged API Requests** | **42** | From `manual_test_flow.log` (`15:15:13` – `15:16:48 IST`) |
| **Unlogged Fatal Crash (500 / OOM)** | **1** *(manual test)* | `GET /api/executive/visits?tab=assigned` (`userId: 4`) crashed PHP at `15:16:43 IST` before telemetry `finally` could run |
| **Success Responses (`2xx`)** | **7** (`200 OK`: 7, `201`: 0) | `16.67%` of logged requests |
| **Client Errors (`4xx`)** | **35** (`401`: 35) | `1` `PUT /api/profile/language` + `34` `POST /api/logout` |
| **Server Errors (`5xx`)** | **1** *(in `laravel.log`)* | Fatal `512 MB` memory exhaustion (`Carbon\Traits\Converter.php:74`) |
| **Overall Avg Latency (Logged)** | **30.41 ms** | Min: `23.22 ms` / Max: `113.00 ms` |
| **Avg Latency (`200 OK`)** | **59.38 ms** | Min: `34.93 ms` / Max: `113.00 ms` |
| **Avg Latency (`401`)** | **24.62 ms** | Min: `23.22 ms` / Max: `32.44 ms` |

### Endpoint Latency & Status Breakdown

| Method | Endpoint | Status | Hits | Avg (`ms`) | Min (`ms`) | Max (`ms`) | Storage Target |
|---|---|---|---|---:|---:|---:|---|
| `GET` | `/api/admin/overview` | `200` | 2 | 61.50 | 43.87 | 79.12 | `SQL (Read)` |
| `GET` | `/api/admin/daily-occupancy` | `200` | 2 | 50.88 | 49.53 | 52.22 | `SQL (Read)` |
| `POST` | `/api/login` | `200` | 1 | 113.00 | 113.00 | 113.00 | `SQL (Read)` *(Sanctum token created)* |
| `GET` | `/api/executive/visits` *(follow-up)* | `200` | 1 | 43.00 | 43.00 | 43.00 | `SQL (Read)` |
| `GET` | `/api/executive/visits` *(assigned)* | `Fatal` | 1 | — | — | — | Crashed at `512 MB` OOM (`laravel.log`) |
| `POST` | `/api/logout` | `200` | 1 | 34.93 | 34.93 | 34.93 | `SQL (Read)` *(Sanctum token deleted)* |
| `PUT` | `/api/profile/language` | `401` | 1 | 25.90 | 25.90 | 25.90 | `SQL (Read)` |
| `POST` | `/api/logout` | `401` | 34 | 24.58 | 23.22 | 32.44 | `SQL (Read)` |

---

## 2. Chronological End-to-End Data Flow Trace Across Roles

| Time (IST `+05:30`) | Actor (`user_id`, `role` / `sub_role`) | Action / Request | Status & Latency | Storage Target | State Transitions / Data Effects |
|---|---|---|---|---|---|
| `15:15:13.305` | `#2` (`admin`) | `GET /api/admin/overview` | `200` (`79.12 ms`) | `SQL (Read)` | Loaded KPI metrics from SQLite (cold cache) |
| `15:15:13.515` | `#2` (`admin`) | `GET /api/admin/daily-occupancy` | `200` (`52.22 ms`) | `SQL (Read)` | Loaded daily executive/installer occupancy counts |
| `15:15:13.703` | `#2` (`admin`) | `GET /api/admin/overview` | `200` (`43.87 ms`) | `SQL (Read)` | **Duplicate init call** from Web Portal Alpine hydration |
| `15:15:13.868` | `#2` (`admin`) | `GET /api/admin/daily-occupancy` | `200` (`49.53 ms`) | `SQL (Read)` | **Duplicate init call** from Web Portal Alpine hydration |
| `15:16:21.369` | `#4` (`employee` / `sales_executive`) | `POST /api/login` (`email`) | `200` (`113.00 ms`) | `SQL (Read)` | Authenticated `sales@ztrackenergy.com`, issued `ztrack_auth_token` |
| `15:16:43.505` | `#4` (`employee` / `sales_executive`) | `GET /api/executive/visits?tab=...&per_page=...&page=...` | `200` (`43.00 ms`) | `SQL (Read)` | `tab=follow_up` returned `0` leads (`SalesExecScreen._fetchVisits()` sends `assigned` & `follow_up` concurrently) |
| `15:16:43` *(UTC `09:46:43`)* | `#4` (`employee` / `sales_executive`) | `GET /api/executive/visits` (`tab=assigned`) | **Fatal OOM** | — | **512 MB memory exhausted** serializing Lead `#1` (`ZTL0001`) circular `Lead <-> Quotation` relations |
| `15:16:43.670` | `#4` (`employee` / `sales_executive`) | `POST /api/logout` | `200` (`34.93 ms`) | `SQL (Read)` | Deleted `currentAccessToken()` on server |
| `15:16:43.825` | `guest` (`null`) | `PUT /api/profile/language` (`preferred_language`) | `401` (`25.90 ms`) | `SQL (Read)` | Rejected (`Unauthenticated.`) because bearer token was already revoked at `.670` |
| `15:16:43.964` – `15:16:48.535` | `guest` (`null`) | **34×** `POST /api/logout` (~135 ms apart) | `401` (`23.22–32.44 ms`) | `SQL (Read)` | Rejected (`Unauthenticated.`) because token was already revoked |

### Coverage Summary Across Pipeline Artifacts
- **SQL Writes (`Lead` / `Project` / `Quotation` / `Assessment`):** `0` recorded (session halted at Sales Executive visit list crash).
- **Cloudflare R2 / Local Media (`r2_local_fallback`) Uploads:** `0` recorded.
- **Inventory Deductions (`InventoryTransaction`):** `0` recorded.
- **Stage / Team Transitions:** `0` recorded.
- **Untested Roles in This Session:** `super_admin`, `tele_sales`, `installer`, `documentator`, `subsidy_team`, `collection_team`.

---

## 3. Caught Errors, Performance Anomalies & Root Causes

### Issue 1 (CRITICAL — 500 Fatal Crash): 512 MB Memory Exhaustion on `GET /api/executive/visits?tab=assigned`
- **Evidence:**
  - `storage/logs/laravel.log` `[2026-12-03 09:46:43]` (`15:16:43 IST`), `{"userId":4}`:  
    `Symfony\Component\ErrorHandler\Error\FatalError: Allowed memory size of 536870912 bytes exhausted (tried to allocate 2097152 bytes) at vendor/nesbot/carbon/src/Carbon/Traits/Converter.php:74`
  - **Confirmed reproducible:** Directly calling `SalesExecutiveController::assignedVisits()` for `user_id = 4` with `tab=assigned` reproduced the exact 512 MB OOM error (`laravel.log` `[2026-12-03 09:49:42]`), while `tab=follow_up` succeeded because user `#4` has 0 leads in `FOLLOW_UP_STAGES`.
  - Why it bypassed `manual_test_flow.log`: PHP fatal OOM immediately kills the request lifecycle before Laravel returns a `Response` through `LogManualTestFlow`'s `finally` block.
- **Exact Root Cause:**
  1. `SalesExecutiveController::assignedVisits()` (`app/Http/Controllers/Api/SalesExecutiveController.php:115`) eager-loads `'quotations:...'` on `$lead`.
  2. Lead `#1` (`ZTL0001`, assigned to `sales_executive_id = 4` in `visit_assigned` stage) has an existing `Quotation`.
  3. Inside `SalesExecutiveController::serializeVisitLead()` (`app/Http/Controllers/Api/SalesExecutiveController.php:937-940`):
     ```php
     $q->setRelation('lead', $lead);
     $qArr = $q->toArray();
     ```
     Attaching `$lead` back onto `$q` while `$lead` already holds `$q` in `$lead->relations['quotations']` creates a **mutual circular Eloquent relation graph** (`$lead -> quotations -> $q -> lead -> quotations -> ...`). Calling `$q->toArray()` triggers infinite recursion inside `Model::relationsToArray()` until PHP hits the `512 MB` memory limit formatting dates in `Carbon\Traits\Converter::rawFormat()`.
- **Fix Recommendation:**
  - In `SalesExecutiveController::serializeVisitLead()` (`app/Http/Controllers/Api/SalesExecutiveController.php:937-944`), serialize `$q` **without** the cyclic `lead` relation (or unset it right after building the WhatsApp URL):
    ```php
    $qArr = $q->attributesToArray(); // or $q->withoutRelations()->toArray()
    $q->setRelation('lead', $lead);
    $qArr['download_url'] = $this->r2->signedDownloadUrl('quotation', $q->id);
    $qArr['whatsapp_share_url'] = QuotationCalculatorService::buildWhatsAppShareUrl($q, $q->pdf_r2_url);
    $q->unsetRelation('lead');
    ```
  - Also pass `$lead` directly into `QuotationCalculatorService::buildWhatsAppShareUrl` as an optional parameter in future cleanup so `setRelation('lead', $lead)` is unnecessary.

---

### Issue 2 (HIGH — `401` Error Storm): 1× `PUT /api/profile/language` + 34× `POST /api/logout` Returning `401 Unauthenticated`
- **Evidence:**
  - `storage/logs/manual_test_flow.log` lines `7–42` (`15:16:43.670` – `15:16:48.535`):
    - `15:16:43.670`: `POST /api/logout` -> `200` (`user_id: 4`, deleted token)
    - `15:16:43.825`: `PUT /api/profile/language` -> `401` (`Unauthenticated.`)
    - `15:16:43.964` – `15:16:48.535`: 34 identical `POST /api/logout` requests spaced ~135 ms apart -> `401` (`Unauthenticated.`)
- **Exact Root Cause:**
  1. In `ztrack_mobile_app/lib/core/state/auth_provider.dart` (`logout()`, lines `133-140`), `await _api.post('/logout')` runs **before** `await _api.clearToken()` and `_user = null`, with **no re-entrancy / in-flight lock** (`_loggingOut`).
  2. In `ztrack_mobile_app/lib/core/widgets/ztrack_scaffold.dart` (lines `109-117`), the logout `IconButton` does not disable itself while `auth.logout()` is executing, and `toggleLanguage()` (`auth_provider.dart:113`) only checks `if (_user != null)`—so overlapping taps/key-repeat while `logout()` is awaiting (or stale queued calls after server token deletion) send `PUT /api/profile/language` and repeated `POST /api/logout` requests using the already-revoked Bearer token.
- **Fix Recommendation:**
  - Add a `bool _loggingOut = false;` guard in `AuthProvider.logout()`, snapshot the bearer token if needed, clear `_user = null` and notify/navigate immediately (or clear local token in `finally` while rejecting concurrent `logout()` calls with `if (_loggingOut) return;`), and ignore `toggleLanguage()` API sync when `_loggingOut` is true.
  - Disable the logout `IconButton` in `ZtrackScaffold` while `auth.loggingOut` is true.
  - Optionally add a `401` handler in `ApiClient` (`ztrack_mobile_app/lib/core/network/api_client.dart`) to clear the stale token automatically on `401` for authenticated endpoints.

---

### Issue 3 (MEDIUM — Redundant Requests): Duplicate Web Portal Initialization (`GET /api/admin/overview` & `GET /api/admin/daily-occupancy`)
- **Evidence:**
  - `storage/logs/manual_test_flow.log` lines `1–4`:
    - `15:15:13.305` `GET /api/admin/overview` (`79.12 ms`) & `15:15:13.515` `GET /api/admin/daily-occupancy` (`52.22 ms`)
    - `15:15:13.703` `GET /api/admin/overview` (`43.87 ms`) & `15:15:13.868` `GET /api/admin/daily-occupancy` (`49.53 ms`)
- **Exact Root Cause:**
  - In `resources/views/portal/dashboard.blade.php` line `7`:
    ```html
    <div class="min-h-screen flex bg-slate-100" x-data="ztrackPortal(...)" x-init="init()">
    ```
    Alpine.js 3 (`alpinejs@3.14.1`) automatically calls any method named `init()` on an `x-data` component upon mount. Explicitly adding `x-init="init()"` executes `init()` **twice** on every Web Portal load, doubling initial API calls across all roles.
- **Fix Recommendation:**
  - Remove `x-init="init()"` from `resources/views/portal/dashboard.blade.php:7` (letting Alpine 3 invoke `init()` once automatically), or rename the method to `boot()` and keep `x-init="boot()"`.

---

### Slow Endpoints Summary (`> 50 ms` locally on SQLite)
- `POST /api/login`: **`113.00 ms`** — expected due to `Hash::check()` (bcrypt cost) + Sanctum token insert; healthy.
- `GET /api/admin/overview`: **`79.12 ms`** first hit -> **`43.87 ms`** second hit (benefits from KPI caching once duplicate `init()` is removed).
- `GET /api/admin/daily-occupancy`: **`52.22 ms`** / **`49.53 ms`** — healthy.
- `GET /api/executive/visits` (`tab=assigned`): **Timed out / crashed at 512 MB OOM** on leads with quotations (see Issue 1 above).
