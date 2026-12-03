# Ztrack Energy — Complete System Data-Flow, Database ERD & API Map

> **Derived directly from the live codebase:** `database/migrations/`, `app/Models/`, `routes/api.php`, `routes/web.php`, `app/Services/`, `app/Observers/`, `app/Http/Controllers/`, `resources/views/`, and `ztrack_mobile_app/lib/`.
>
> Interactive browser viewer: [`public/architecture-map.html`](public/architecture-map.html) (open `http://127.0.0.1:8000/architecture-map.html` when running the Laravel server).

---

## Architecture Quick Reference

| Layer | Technology & Key Files |
| :--- | :--- |
| **Database** | MySQL / SQLite via 25 Laravel migrations (`database/migrations/`) |
| **API & Auth** | Laravel Sanctum (`auth:sanctum`), `RoleMiddleware` (`role`), `SubRoleMiddleware` (`sub_role`), Rate Limiters (`api`, `auth-login`, `public-leads`, `password-reset`) |
| **Media & Storage** | `R2MediaService` (`MediaStorageService` alias) + Intervention Image GD (`<= 300 KB` JPEG, 1440px max, bottom GPS+IST bar) -> Cloudflare R2 (`r2` disk) or local fallback (`r2_local_fallback`) |
| **PDF Engine** | `PdfDocumentService` + `QuotationCalculatorService` + `barryvdh/laravel-dompdf` (Quotations, Site Assessments, Consumer Discrepancy, Documentator Compiled Compliance) |
| **Push & Notifications** | `FcmNotificationService` (`firebase.messaging` via `users.fcm_token` + `SendFcmPushJob`) + Laravel DB `notifications` (`ZtrackPushNotification`, `PasswordResetOtpNotification`) |
| **Atomic Observers** | `ProjectEquipmentSerialObserver` (atomic stock decrement + `installer_out` ledger + `audit_logs`), `ProjectSubsidyAndCollectionObserver` (`disbursed` -> `subsidy_collection` + FCM alert) |
| **Clients** | Web Blade + Alpine.js (`resources/views/public/inquiry.blade.php`, `resources/views/portal/dashboard.blade.php`) & Flutter Mobile App (`ztrack_mobile_app/lib/core/network/api_client.dart` + role screens) |

---

## Diagram 1 — Complete Relational Database ERD (`erDiagram`)

Covers all 16 core domain tables plus `lead_follow_ups`, `project_updates`, `notifications`, and `personal_access_tokens` (including columns and enum expansions from `2026_12_02_000019_update_workflow_enums_and_assessment_fields.php`).

```mermaid
erDiagram
    users {
        bigint id PK
        varchar_20 custom_id UK "Auto SRS/SRA/SRE + seq"
        varchar name
        varchar email UK "Nullable"
        varchar_15 phone UK
        timestamp email_verified_at "Nullable"
        varchar password "Nullable"
        varchar_255 pin_hash "Nullable 4-digit bcrypt PIN"
        enum role "super_admin | admin | employee"
        enum sub_role "tele_sales | sales_executive | installer | documentator | subsidy_team | collection_team"
        enum preferred_language "en | hi"
        varchar_512 fcm_token "Nullable"
        boolean is_active
        varchar remember_token "Nullable"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "SoftDeletes"
    }

    employee_profiles {
        bigint id PK
        bigint user_id FK,UK "users.id cascade"
        varchar_30 employee_code UK "Auto ZEMP-xxxx"
        json assigned_pincodes "Array of 6-digit pincodes"
        int max_daily_visits "Default 5"
        varchar_100 designation "Nullable"
        varchar_100 department "Nullable"
        date joining_date "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    leads {
        bigint id PK
        varchar_30 reference_no UK "Auto ZTLxxxx"
        enum source "website_form | tele_sales_call"
        varchar consumer_name
        varchar_15 phone
        varchar email "Nullable"
        text address
        varchar_100 city "Nullable"
        varchar_60 state "Default UP"
        varchar_10 pincode
        text whatsapp_location_link "Nullable"
        decimal_10_8 latitude "Nullable"
        decimal_11_8 longitude "Nullable"
        decimal_8_2 capacity_kw
        int panel_capacity_wp "Nullable"
        enum connection_type "single_phase | three_phase | domestic | commercial"
        enum system_type "On-Grid | Off-Grid | Hybrid"
        enum property_type "RESIDENTIAL | COMMERCIAL | RWA"
        enum payment_mode "post_connection <=3kW | pre_payment >3kW"
        enum current_stage "lead | follow_up | tele_follow_up | reverted_follow_up | visit_assigned | installers_onsite | documentation | subsidy_processing | subsidy_collection | closed | lost"
        enum active_team "tele_sales | sales_executive | installer | documentator | subsidy_team | collection_team | none"
        bigint tele_sales_id FK "users.id nullOnDelete"
        bigint sales_executive_id FK "users.id nullOnDelete"
        date scheduled_visit_date "Nullable"
        varchar_50 visit_slot "Nullable"
        datetime next_follow_up_at "Nullable"
        text follow_up_remarks "Nullable"
        json custom_fields_json "Dynamic lead_form values"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "SoftDeletes"
    }

    lead_follow_ups {
        bigint id PK
        bigint lead_id FK "leads.id cascade"
        bigint reverted_by FK "users.id cascade"
        bigint assigned_to FK "users.id nullOnDelete"
        date callback_date
        text remarks
        enum reason "not_reachable | price_concern | need_time | site_issue | other"
        enum status "pending | contacted | resolved | lost"
        timestamp resolved_at "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    quotations {
        bigint id PK
        varchar_30 quote_number UK "Auto ZTQ-YYYY-xxxx"
        bigint lead_id FK "leads.id cascade, nullable"
        bigint project_id FK "projects.id indexed, nullable"
        bigint created_by_user_id FK "users.id cascade"
        enum generated_stage "tele_sales | on_site_executive"
        decimal_8_2 capacity_kw
        int panel_capacity_wp "Nullable"
        int no_of_modules "Nullable"
        varchar_60 inverter_capacity "Nullable"
        varchar_30 system_type
        varchar_30 quote_for
        varchar_60 state
        decimal_10_2 rate
        decimal_12_2 base_amount
        decimal_12_2 gst_amount
        decimal_12_2 central_subsidy_est
        decimal_12_2 state_subsidy_est
        decimal_12_2 net_payable
        varchar_512 pdf_r2_url "R2 PDF pointer"
        boolean shared_via_whatsapp
        timestamp whatsapp_shared_at "Nullable"
        json calculations_json "GBI, ROI, generation metrics"
        timestamp created_at
        timestamp updated_at
    }

    projects {
        bigint id PK
        varchar_30 project_code UK "Auto SRPxxxx"
        bigint lead_id FK,UK "leads.id cascade"
        bigint approved_quote_id FK "quotations.id nullOnDelete"
        bigint tele_sales_id FK "users.id nullOnDelete"
        bigint sales_executive_id FK "users.id nullOnDelete"
        bigint installer_id FK "users.id nullOnDelete"
        bigint documentator_id FK "users.id nullOnDelete"
        bigint subsidy_team_id FK "users.id nullOnDelete"
        bigint collection_team_id FK "users.id nullOnDelete"
        enum current_stage "lead | follow_up | visit_assigned | installers_onsite | documentation | subsidy_processing | subsidy_collection | closed"
        enum active_team "tele_sales | sales_executive | installer | documentator | subsidy_team | collection_team | none"
        enum status "upcoming | undergoing | completed"
        decimal_12_2 total_value
        date estimated_completion "Nullable"
        timestamp installation_started_at "Nullable"
        timestamp installation_completed_at "Nullable"
        timestamp documentation_completed_at "Nullable"
        timestamp subsidy_collected_at "Nullable"
        timestamp closed_at "Nullable"
        json custom_fields_json "Dynamic assessment fields"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "SoftDeletes"
    }

    project_updates {
        bigint id PK
        bigint project_id FK "projects.id cascade"
        bigint user_id FK "users.id nullOnDelete"
        text update_text
        varchar_50 update_type "status_change | lead_converted | installer_handoff | etc"
        varchar_60 from_status "Nullable"
        varchar_60 to_status "Nullable"
        json metadata "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    site_visits {
        bigint id PK
        bigint lead_id FK "leads.id cascade"
        bigint sales_executive_id FK "users.id cascade"
        varchar_512 executive_selfie_r2_url "R2 stamped GPS+IST selfie"
        decimal_10_8 visit_lat
        decimal_11_8 visit_lng
        timestamp visited_at
        enum visit_outcome "pending | postponed_follow_up | agreed_proceed"
        text remarks "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    consumer_detail_discrepancies {
        bigint id PK
        bigint lead_id FK "leads.id cascade"
        bigint project_id FK "projects.id nullOnDelete"
        bigint reported_by_user_id FK "users.id nullOnDelete"
        json telesales_data_json "name, phone, address, connection_type"
        json onsite_data_json "Verified onsite values"
        json mismatched_fields "Array of mismatched keys"
        varchar_512 discrepancy_pdf_r2_url "R2 DomPDF mismatch report"
        timestamp created_at
        timestamp updated_at
    }

    site_assessment_forms {
        bigint id PK
        bigint lead_id FK,UK "leads.id cascade"
        bigint project_id FK "projects.id nullOnDelete"
        bigint filled_by_user_id FK "users.id cascade"
        date date_of_dev_done
        varchar client_name
        varchar_80 state_name "Nullable"
        varchar location "Nullable"
        int no_of_floors "Nullable"
        decimal_8_2 project_capacity
        int no_of_modules "Nullable"
        int module_wp "Nullable"
        varchar_60 inverter_capacity "Nullable"
        varchar_120 inverter_make "Nullable"
        varchar_120 module_make "Nullable"
        varchar_60 rcc_slab_thickness "Nullable"
        varchar_60 ac_cable_length "Nullable"
        varchar_60 dc_cable_length "Nullable"
        varchar_60 conduit_length "Nullable"
        varchar_60 earthing_cable_length "Nullable"
        varchar_120 existing_battery_dg "Nullable"
        varchar_60 la_cable_length "Nullable"
        varchar_60 metallic_shed_tilt "Nullable"
        varchar_100 shed_structure_type "Nullable"
        varchar_100 roof_type
        varchar_60 shed_tilt_direction "Nullable"
        varchar_100 structure_type_rcc "Nullable"
        varchar_100 overhang_possibility "Nullable"
        varchar_60 structure_height "Nullable"
        text remark_details "Nullable"
        varchar_150 solar_consultant "Nullable"
        varchar_150 project_coordinator "Nullable"
        varchar_512 dev_done_by_sign_url "R2 signature pointer"
        varchar_512 client_signature_url "R2 signature pointer"
        json custom_fields_json "Dynamic site_assessment_form"
        json onsite_consumer_json "Added in 2026_12_02_000019"
        varchar_512 assessment_pdf_r2_url "R2 DomPDF assessment PDF"
        timestamp created_at
        timestamp updated_at
    }

    project_kyc_documents {
        bigint id PK
        bigint lead_id FK,UK "leads.id cascade"
        bigint project_id FK "projects.id nullOnDelete"
        bigint uploaded_by_user_id FK "users.id nullOnDelete"
        varchar_512 aadhaar_front_r2_url "R2 geotagged photo"
        varchar_512 aadhaar_back_r2_url "R2 geotagged photo"
        varchar_512 pan_front_r2_url "R2 geotagged photo"
        varchar_512 cancelled_cheque_image_r2_url "R2 geotagged photo"
        varchar_512 electricity_bill_pdf_r2_url "R2 PDF or photo"
        varchar_512 vendor_customer_agreement_pdf_r2_url "R2 PDF or photo"
        varchar_512 installation_site_image_r2_url "R2 geotagged photo"
        varchar_512 consumer_signature_image_r2_url "R2 stamped signature"
        varchar_512 documentator_compiled_pdf_r2_url "R2 compiled compliance PDF"
        varchar_512 notary_document_pdf_r2_url "R2 notary PDF"
        enum verification_status "pending | verified | rejected"
        bigint verified_by FK "users.id nullOnDelete"
        timestamp verified_at "Nullable"
        text rejection_reason "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    inventory_items {
        bigint id PK
        varchar_80 sku UK
        varchar item_name
        varchar_80 category
        int panel_capacity_wp "Nullable"
        varchar_150 make_model "Nullable"
        varchar_30 unit "Default nos"
        int available_quantity "Atomic stock count"
        int low_stock_threshold "Default 10"
        bigint updated_by FK "users.id nullOnDelete"
        timestamp created_at
        timestamp updated_at
    }

    inventory_transactions {
        bigint id PK
        bigint inventory_item_id FK "inventory_items.id cascade"
        bigint user_id FK "users.id cascade"
        bigint project_id FK "projects.id nullOnDelete"
        enum transaction_type "resupply_in | installer_out | admin_adjustment | damaged_return"
        int quantity_change "Signed delta"
        int balance_after
        varchar_100 supplier_invoice_no "Nullable"
        text remarks "Nullable"
        timestamp created_at
    }

    project_equipment_serials {
        bigint id PK
        bigint project_id FK "projects.id cascade"
        bigint inventory_item_id FK "inventory_items.id restrict"
        bigint installer_id FK "users.id cascade"
        enum equipment_type "21 enum types: solar_panel, solar_inverter, ..."
        int panel_capacity_wp "Nullable"
        varchar_150 make_and_type "Nullable"
        varchar_120 serial_number UK
        int quantity_used "Default 1"
        varchar_512 equipment_photo_r2_url "R2 geotagged photo"
        timestamp scanned_at
        timestamp created_at
        timestamp updated_at
    }

    project_installer_proofs {
        bigint id PK
        bigint project_id FK "projects.id cascade"
        bigint installer_id FK "users.id cascade"
        enum proof_code "21 mandatory codes, unique per project_id+proof_code"
        varchar_512 photo_r2_url "R2 thin-bar GPS+IST photo"
        decimal_10_8 latitude
        decimal_11_8 longitude
        timestamp captured_at
        text remarks "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    project_subsidy_and_collections {
        bigint id PK
        bigint project_id FK,UK "projects.id cascade"
        varchar_100 central_app_no "Nullable"
        enum central_subsidy_status "not_processed | pending | in_progress | disbursed | subsidy_disbursed | received"
        varchar_60 central_portal_stage "Nullable"
        decimal_12_2 central_expected_amount
        decimal_12_2 central_disbursed_amount "Added in 2026_12_02_000019"
        decimal_12_2 central_received_amount
        decimal_12_2 central_pending_amount "Auto expected - received"
        varchar_100 state_app_no "Nullable"
        enum state_subsidy_status "not_processed | pending | in_progress | disbursed | subsidy_disbursed | received"
        varchar_60 state_portal_stage "Nullable"
        decimal_12_2 state_expected_amount
        decimal_12_2 state_disbursed_amount "Added in 2026_12_02_000019"
        decimal_12_2 state_received_amount
        decimal_12_2 state_pending_amount "Auto expected - received"
        text collection_remarks "Nullable"
        bigint reconciled_by_user_id FK "users.id nullOnDelete"
        timestamp reconciled_at "Nullable"
        bigint updated_by_user_id FK "users.id nullOnDelete"
        timestamp created_at
        timestamp updated_at
    }

    dynamic_form_definitions {
        bigint id PK
        varchar_80 form_name "lead_form | site_assessment_form"
        varchar_80 field_key "Composite UK with form_name"
        varchar_150 field_label
        varchar_30 field_type "text | number | select | boolean | date | textarea"
        json options_json "Nullable"
        boolean is_required
        boolean is_active
        int sort_order
        timestamp created_at
        timestamp updated_at
    }

    audit_logs {
        bigint id PK
        bigint user_id FK "users.id nullOnDelete"
        varchar_50 role "Nullable"
        varchar_100 action
        varchar_80 target_table
        bigint target_id "Nullable"
        json changes_json "Nullable"
        timestamp created_at
    }

    notifications {
        uuid id PK
        varchar type "ZtrackPushNotification | PasswordResetOtpNotification"
        varchar notifiable_type "App\\Models\\User"
        bigint notifiable_id FK "Morph to users.id"
        text data "JSON title, body, payload"
        timestamp read_at "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    personal_access_tokens {
        bigint id PK
        varchar tokenable_type "App\\Models\\User"
        bigint tokenable_id FK "Morph to users.id"
        varchar name "ztrack_auth_token | ztrack_pin_token | web_portal_session"
        varchar_64 token UK
        text abilities "Nullable"
        timestamp last_used_at "Nullable"
        timestamp expires_at "Nullable"
        timestamp created_at
        timestamp updated_at
    }

    users ||--o| employee_profiles : "has one (user_id)"
    users ||--o{ leads : "tele_sales_id"
    users ||--o{ leads : "sales_executive_id"
    users ||--o{ lead_follow_ups : "reverted_by / assigned_to"
    users ||--o{ quotations : "created_by_user_id"
    users ||--o{ projects : "assigned team roles (6 FKs)"
    users ||--o{ project_updates : "user_id"
    users ||--o{ site_visits : "sales_executive_id"
    users ||--o{ consumer_detail_discrepancies : "reported_by_user_id"
    users ||--o{ site_assessment_forms : "filled_by_user_id"
    users ||--o{ project_kyc_documents : "uploaded_by / verified_by"
    users ||--o{ inventory_items : "updated_by"
    users ||--o{ inventory_transactions : "user_id"
    users ||--o{ project_equipment_serials : "installer_id"
    users ||--o{ project_installer_proofs : "installer_id"
    users ||--o{ project_subsidy_and_collections : "reconciled_by / updated_by"
    users ||--o{ audit_logs : "user_id"
    users ||--o{ notifications : "morph notifiable"
    users ||--o{ personal_access_tokens : "morph tokenable"

    leads ||--o{ lead_follow_ups : "has many"
    leads ||--o{ quotations : "has many"
    leads ||--o{ site_visits : "has many"
    leads ||--o{ consumer_detail_discrepancies : "has many"
    leads ||--o| site_assessment_forms : "has one"
    leads ||--o| project_kyc_documents : "has one"
    leads ||--o| projects : "converts to one"

    quotations ||--o{ projects : "approved_quote_id"
    projects ||--o{ quotations : "project_id"
    projects ||--o{ project_updates : "has many"
    projects ||--o{ consumer_detail_discrepancies : "has many"
    projects ||--o| site_assessment_forms : "has one"
    projects ||--o| project_kyc_documents : "has one"
    projects ||--o{ inventory_transactions : "has many"
    projects ||--o{ project_equipment_serials : "has many"
    projects ||--o{ project_installer_proofs : "has many (21 codes)"
    projects ||--o| project_subsidy_and_collections : "has one"

    inventory_items ||--o{ inventory_transactions : "has many"
    inventory_items ||--o{ project_equipment_serials : "restricts delete"

    dynamic_form_definitions ||..o{ leads : "validates custom_fields_json"
    dynamic_form_definitions ||..o{ site_assessment_forms : "validates custom_fields_json"
```

> **Additional Supporting Tables in `database/migrations/`:**
> - **Password Recovery:** `password_reset_otps` (`email`, hashed `otp`, `expires_at`), `password_reset_tokens` (`email`, hashed `token`), `password_resets` (`email`, `token`).
> - **Spatie RBAC (`2026_01_01_000016`):** `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` (synced via `$user->syncRoles([$user->effectiveRole()])`).
> - **Queue Failures:** `failed_jobs` (supports queued jobs such as `SendFcmPushJob`).

---

## Diagram 2 — End-to-End Lifecycle & State Machine Flowchart (`flowchart TD`)

Every transition arrow is labeled with the exact **HTTP Method + URI** from `routes/api.php` (and `routes/web.php` where applicable).

```mermaid
flowchart TD
    %% Entry Points
    WebInquiry["Public Consumer Web Form<br/>(GET / or GET /inquiry)"]
    DirectCall["Tele-Sales Outbound / Inbound Call<br/>(Tele-Sales Desk / Mobile)"]

    %% Tele-Sales Stages
    LeadQueue["Stage: lead<br/>active_team: tele_sales<br/>Auto payment_mode: <=3kW post_connection | >3kW pre_payment"]
    TeleFollowUp["Stage: tele_follow_up / follow_up / reverted_follow_up<br/>active_team: tele_sales<br/>(lead_follow_ups: pending / contacted)"]
    LostStage(["Stage: lost<br/>active_team: none<br/>(Lead Archived)"])

    %% Sales Executive Stage & Gates
    VisitAssigned["Stage: visit_assigned<br/>active_team: sales_executive<br/>(Daily capacity & pincode checked)"]
    SelfieGate{"Gate 1: Live GPS + IST<br/>Site Selfie Validated?<br/>(site_visits row created)"}
    AssessmentStep["Gate 2 (Step 1): Site Assessment Form Saved<br/>(site_assessment_forms + DomPDF on R2)"]

    %% Installer Stage & Gates
    InstallersOnsite["Stage: installers_onsite<br/>active_team: installer<br/>Project Created (SRPxxxx)<br/>status: upcoming -> undergoing"]
    ProofGate{"Gate 4: All 21 Mandatory<br/>Proofs + Security Cheques<br/>Uploaded?"}

    %% Documentator Stage & Gates
    Documentation["Stage: documentation<br/>active_team: documentator<br/>status: undergoing"]
    DocPdfGate{"Gate 5: Compiled Compliance<br/>PDF Saved on R2?"}

    %% Subsidy & Collection Stages
    SubsidyProcessing["Stage: subsidy_processing<br/>active_team: subsidy_team<br/>Central (PM Surya Ghar) & State Portals"]
    DisbursedGate{"Disbursed Trigger?<br/>central or state status in<br/>[disbursed, subsidy_disbursed]"}
    SubsidyCollection["Stage: subsidy_collection<br/>active_team: collection_team<br/>FCM + DB Alert Sent to Collector & Admins"]
    ClosedStage(["Stage: closed | status: completed<br/>active_team: none<br/>reconciled_at & closed_at set"])

    %% Admin & Super Admin Oversight
    AdminControls["Super Admin & Admin Oversight<br/>(RoleMiddleware: super_admin, admin)<br/>KPI Cache / Reassignments / Inventory / KYC / Audit / Forms"]

    %% Entry Transitions
    WebInquiry -->|"POST /api/public/inquiry (throttle:public-leads)"| LeadQueue
    DirectCall -->|"POST /api/telesales/leads"| LeadQueue

    %% Tele-Sales Actions & Loops
    LeadQueue -->|"POST /api/telesales/leads/{id}/quotation or POST /api/quotations/generate"| LeadQueue
    LeadQueue -->|"POST /api/quotations/{quotation}/share-whatsapp"| LeadQueue
    LeadQueue -->|"PUT /api/telesales/leads/{id} (current_stage=lost)"| LostStage
    LeadQueue -->|"POST /api/telesales/leads/{id}/follow-up"| TeleFollowUp
    TeleFollowUp -->|"PUT /api/telesales/follow-ups/{followUp} (status=contacted)"| TeleFollowUp
    TeleFollowUp -->|"PUT /api/telesales/follow-ups/{followUp} (status=lost)"| LostStage

    %% Assign Visit (allowed from lead or follow-up stages)
    LeadQueue -->|"GET /api/telesales/executives/available -> POST /api/telesales/leads/{id}/assign-visit"| VisitAssigned
    TeleFollowUp -->|"POST /api/telesales/leads/{id}/assign-visit (resolves pending follow-up)"| VisitAssigned

    %% Sales Executive Flow
    VisitAssigned -->|"POST /api/executive/visits/{leadId}/validate-selfie"| SelfieGate
    VisitAssigned -->|"POST /api/executive/visits/{leadId}/follow-up (postpone before/after visit)"| TeleFollowUp
    SelfieGate -->|"No / Rejected (422)"| VisitAssigned
    SelfieGate -->|"Yes: POST /api/executive/visits/{leadId}/quotation (optional re-quote)"| SelfieGate
    SelfieGate -->|"Yes: POST /api/executive/visits/{leadId}/follow-up"| TeleFollowUp
    SelfieGate -->|"Yes: POST /api/executive/visits/{leadId}/submit-assessment"| AssessmentStep
    AssessmentStep -->|"POST /api/executive/visits/{leadId}/submit-agreement (or combined legacy submit-assessment)"| InstallersOnsite

    %% Installer Flow
    InstallersOnsite -->|"POST /api/installer/projects/{id}/equipment-serials (Observer deducts inventory)"| InstallersOnsite
    InstallersOnsite -->|"POST /api/installer/projects/{id}/proofs/{proofCode} (x21 codes)"| ProofGate
    ProofGate -->|"Missing codes (<21/21 returns 422)"| InstallersOnsite
    ProofGate -->|"21/21 complete: POST /api/installer/projects/{id}/forward-to-documentation"| Documentation

    %% Documentator Flow
    Documentation -->|"GET /api/documentator/projects/{id} -> POST /api/documentator/projects/{id}/upload-pdf"| DocPdfGate
    DocPdfGate -->|"Missing compiled PDF (422)"| Documentation
    DocPdfGate -->|"POST /api/documentator/projects/{id}/forward-to-subsidy"| SubsidyProcessing
    Documentation -->|"Single-step alt: POST /api/documentator/projects/{id}/submit-pdf (upload or DomPDF auto-gen)"| SubsidyProcessing

    %% Subsidy & Collection Flow
    SubsidyProcessing -->|"PATCH /api/subsidy/projects/{id}/update-status"| DisbursedGate
    DisbursedGate -->|"not_processed / pending / in_progress"| SubsidyProcessing
    DisbursedGate -->|"disbursed / subsidy_disbursed (Controller or Observer)"| SubsidyCollection
    SubsidyCollection -->|"PATCH /api/collection/projects/{id}/reconcile"| ClosedStage

    %% Admin Oversight & Reassignments
    AdminControls -.->|"PATCH /api/admin/projects/{id}/assignments (reassign any of 6 user FKs)"| InstallersOnsite
    AdminControls -.->|"PATCH /api/admin/projects/{id}/assignments"| Documentation
    AdminControls -.->|"PATCH /api/admin/projects/{id}/assignments"| SubsidyProcessing
    AdminControls -.->|"PATCH /api/admin/projects/{id}/assignments"| SubsidyCollection
    AdminControls -.->|"PUT /api/admin/projects/{id} (override stage, status, subsidy figures)"| InstallersOnsite
    AdminControls -.->|"PUT /api/admin/kyc-vault/{kycDocument}/verify (pending -> verified/rejected)"| Documentation
    AdminControls -.->|"POST /api/admin/inventory/{id}/resupply & PUT /api/admin/inventory/{id}"| InstallersOnsite
    AdminControls -.->|"POST/PUT /api/super-admin/form-definitions -> GET /api/form-definitions"| AssessmentStep
    AdminControls -.->|"GET /api/admin/overview | /daily-occupancy | /reports | GET /api/super-admin/audit-logs"| ClosedStage
```

---

## Diagram 3 — Inside DB vs. Outside DB (Cloudflare R2, DomPDF, FCM & Thin Geotag Pipeline)

Shows the strict boundary between **outside-DB binary processing, object storage, and messaging channels** vs. **inside-DB relational rows, URL pointers, and atomic ledgers**.

```mermaid
flowchart LR
    subgraph Clients["Client Capture Layer (Mobile & Web)"]
        Camera["Mobile Camera / Gallery<br/>(Selfie, 21 Proofs, KYC, Equipment)"]
        Canvas["Signature Pad / Base64<br/>(dev_done_by_sign, consumer_signature)"]
        DocFiles["Uploaded PDFs<br/>(Electricity Bill, Agreement, Compiled PDF, Notary)"]
        JsonForms["Structured Forms & Barcodes<br/>(Lead, Assessment, Serials, Subsidy, Reconcile)"]
    end

    subgraph OutsideDB["OUTSIDE SQL DB — Media Processing, Object Storage & External Channels"]
        subgraph GeoPipe["R2MediaService + Intervention Image (GD)"]
            Orient["1. orient() & scaleDown(1440x1440)"]
            GeoBar["2. applyThinGeoBar(): 22-30px dark bar<br/>'Lat: X | Lng: Y | DD-MMM-YYYY hh:mm:ss A IST'"]
            Compress["3. encodeUnderLimit(): JPEG 82..36<br/>(<= 300 KB strict target)"]
            Orient --> GeoBar --> Compress
        end

        subgraph PdfPipe["PdfDocumentService + QuotationCalculatorService (DomPDF A4)"]
            QuotePdf["quotations.template<br/>-> quotations/{quote_number}.pdf"]
            AssessPdf["pdfs.site_assessment<br/>-> leads/{id}/assessments/*.pdf"]
            MismatchPdf["pdfs.consumer_discrepancy<br/>-> leads/{id}/discrepancies/*.pdf"]
            DocAutoPdf["pdfs.documentator_compiled<br/>-> projects/{id}/documents/*.pdf"]
        end

        subgraph Storage["Object Storage Target (R2MediaService::disk)"]
            R2["Cloudflare R2 Bucket ('r2' S3 disk)<br/>visits/{leadId}/selfie.jpg<br/>leads/{leadId}/kyc/* & /site/*<br/>projects/{id}/equipment/* & /proofs/*<br/>projects/{id}/documents/compiled & notary"]
            LocalFallback["Local Dev Fallback ('r2_local_fallback')<br/>storage/app/r2-local-fallback<br/>Served via GET /media-fallback/{path}"]
            SignedDownload["Signed Download Proxy<br/>GET /downloads/media/{type}/{id}<br/>(PortalController@downloadMedia, signed middleware)"]
            R2 --> SignedDownload
            LocalFallback --> SignedDownload
        end

        subgraph ExternalMsg["External Push, Share & Cache"]
            FCM["Firebase Cloud Messaging<br/>(FcmNotificationService / SendFcmPushJob)"]
            WhatsApp["WhatsApp Deep Link<br/>wa.me/{phone}?text=... + pdf_r2_url"]
            RedisCache["Cache ('ztrack:admin:overview:v1', 60s TTL)<br/>& API Rate Limiters"]
        end
    end

    subgraph InsideDB["INSIDE SQL DB (MySQL / SQLite) — Structured State, Pointers & Ledgers"]
        UrlCols["*_r2_url & *_url String(512) Pointers:<br/>- quotations.pdf_r2_url<br/>- site_visits.executive_selfie_r2_url<br/>- site_assessment_forms.assessment_pdf_r2_url / *_sign_url<br/>- consumer_detail_discrepancies.discrepancy_pdf_r2_url<br/>- project_kyc_documents.*_r2_url (10 columns)<br/>- project_equipment_serials.equipment_photo_r2_url<br/>- project_installer_proofs.photo_r2_url"]

        CoreSql["Structured Domain & Workflow State:<br/>users, employee_profiles, leads, lead_follow_ups,<br/>projects, project_updates, site_assessment_forms,<br/>project_subsidy_and_collections, dynamic_form_definitions"]

        AtomicSql["Atomic DB::transaction() + lockForUpdate() Ledgers:<br/>- inventory_items.available_quantity (decrement/resupply)<br/>- inventory_transactions (installer_out / resupply_in)<br/>- audit_logs (immutable actor/action/changes_json)<br/>- notifications (ZtrackPushNotification DB channel)"]
    end

    Camera -->|"uploadGeoTaggedPhoto()"| Orient
    Canvas -->|"uploadStampedBase64Image()"| Orient
    DocFiles -->|"uploadRawFile() / uploadPhotoOrPdf()"| Storage
    Compress -->|"Storage::disk(r2)->put()"| Storage
    PdfPipe -->|"storeBinary()"| Storage

    JsonForms -->|"Validated Request DTOs"| CoreSql
    JsonForms -->|"Triggers DomPDF rendering"| PdfPipe
    Storage -->|"Returns public/resolved URL -> saved in SQL"| UrlCols

    CoreSql -->|"ProjectEquipmentSerialObserver::created"| AtomicSql
    CoreSql -->|"FcmNotificationService::notifyUser()"| FCM
    CoreSql -->|"ZtrackPushNotification via database"| AtomicSql
    UrlCols -->|"Included in share text"| WhatsApp
    CoreSql -->|"Aggregated KPIs (60s)"| RedisCache
```

---

## Diagram 4 — Role-by-Role API & Screen Sequence Diagram (`sequenceDiagram`)

Chronological request/response handshake across **Public Consumer Web**, **Staff Web Portal**, **Flutter Mobile App**, **Laravel API & Middleware**, **Cloudflare R2 / DomPDF / FCM**, and **SQL Database**.

```mermaid
sequenceDiagram
    autonumber
    actor Consumer as Consumer Web<br/>(inquiry.blade.php)
    actor Web as Web Portal<br/>(portal/dashboard.blade.php)
    actor Mobile as Flutter Mobile App<br/>(ApiClient + Role Screens)
    participant API as Laravel API & Middleware<br/>(Sanctum / role / sub_role)
    participant Cloud as Cloudflare R2 / DomPDF<br/>/ FCM Services
    participant DB as SQL Database<br/>(MySQL / SQLite)

    %% 0. Public Lead Capture
    rect rgba(59, 130, 246, 0.14)
        Note over Consumer,DB: Phase 0 — Public Consumer Inquiry
        Consumer->>API: POST /api/public/inquiry (throttle:public-leads)
        API->>DB: INSERT leads (ZTLxxxx, payment_mode <=3kW post_connection | >3kW pre_payment)
        API->>Cloud: FcmNotificationService -> Push to pincode-matched Tele-Sales
        API-->>Consumer: 201 Created {reference_no, payment_mode_label}
    end

    %% 1. Staff Authentication
    rect rgba(148, 163, 184, 0.14)
        Note over Web,DB: Phase 1 — Authentication (Web Session + Sanctum Bearer / Installer 4-Digit PIN)
        Web->>API: POST /login (PortalController@login)
        API->>DB: Verify users.password + create personal_access_tokens (web_portal_session)
        API-->>Web: Session + ztrack_api_token -> /admin|telesales|executive|.../dashboard
        Mobile->>API: POST /api/login OR POST /api/installer/pin-login (LoginScreen)
        API->>DB: Verify password or pin_hash, update fcm_token, issue Sanctum Bearer token
        API-->>Mobile: 200 {token, user.effective_role} -> FlutterSecureStorage
    end

    %% 2. Tele-Sales
    rect rgba(234, 179, 8, 0.14)
        Note over Web,DB: Phase 2 — Tele-Sales Queue, Quotation & Visit Assignment (TeleSalesScreen / Portal)
        Mobile->>API: GET /api/telesales/leads?tab=current (sub_role:tele_sales)
        API->>DB: SELECT leads + quotations + latestFollowUp
        API-->>Mobile: 200 {counts, leads}
        Web->>API: POST /api/telesales/leads/{id}/quotation
        API->>Cloud: QuotationCalculatorService + DomPDF -> upload quotations/{quote_number}.pdf to R2
        API->>DB: INSERT quotations (pdf_r2_url, base_amount, gst_amount, subsidies)
        API-->>Web: 201 {quote_number, pdf_r2_url, download_url, whatsapp_share_url}
        Mobile->>API: GET /api/telesales/executives/available?pincode=...&visit_date=...
        API->>DB: Query users (sales_executive) + employee_profiles pincode & dailyVisitCount()
        API-->>Mobile: 200 {sales_executives with remaining_slots}
        Mobile->>API: POST /api/telesales/leads/{id}/assign-visit
        API->>DB: UPDATE leads (stage=visit_assigned, active_team=sales_executive) + resolve lead_follow_ups + audit_logs
        API->>Cloud: FCM Push to assigned Sales Executive
        API-->>Mobile: 200 {lead}
    end

    %% 3. Sales Executive & Follow-Up Loop
    rect rgba(249, 115, 22, 0.14)
        Note over Mobile,DB: Phase 3 — Sales Executive Site Visit, Follow-Up Loop & 2-Step Conversion (SalesExecScreen)
        Mobile->>API: GET /api/executive/visits?tab=assigned (sub_role:sales_executive)
        API-->>Mobile: 200 {grouped_by_pincode, visits}
        Mobile->>API: POST /api/executive/visits/{leadId}/validate-selfie (multipart photo, lat, lng)
        API->>Cloud: R2MediaService thin GPS+IST bar + <=300KB JPEG -> R2 visits/{leadId}/selfie.jpg
        API->>DB: INSERT site_visits (visit_outcome=pending, executive_selfie_r2_url) + audit_logs
        API-->>Mobile: 200 {executive_selfie_r2_url, stamp_text}
        alt Customer Postpones Visit (Reverted Follow-Up Loop)
            Mobile->>API: POST /api/executive/visits/{leadId}/follow-up
            API->>DB: INSERT lead_follow_ups (pending), UPDATE site_visits (postponed_follow_up) & leads (follow_up)
            API->>Cloud: FCM Push back to Tele-Sales
            API-->>Mobile: 200 {follow_up, lead}
        else Customer Agrees to Proceed (2-Step Gate)
            Mobile->>API: GET /api/form-definitions?form_name=site_assessment_form
            API->>DB: SELECT dynamic_form_definitions (is_active=true)
            API-->>Mobile: 200 {form_definitions}
            Mobile->>API: POST /api/executive/visits/{leadId}/submit-assessment (Step 1)
            API->>Cloud: Stamp sign -> DomPDF site_assessment PDF -> R2
            API->>DB: UPSERT site_assessment_forms (assessment_pdf_r2_url, onsite_consumer_json) + audit_logs
            API-->>Mobile: 201 {site_assessment_submitted: true, assessment_pdf_r2_url}
            Mobile->>API: POST /api/executive/visits/{leadId}/submit-agreement (Step 2: 8 KYC/Agreement files)
            API->>Cloud: Geotag & upload 8 files to R2 — if 4 consumer fields mismatch, render DomPDF discrepancy PDF to R2
            API->>DB: INSERT projects (SRPxxxx, installers_onsite), UPSERT project_kyc_documents, INSERT project_subsidy_and_collections, optional consumer_detail_discrepancies, UPDATE leads
            API->>Cloud: FCM Push to assigned Installer
            API-->>Mobile: 201 {project, discrepancy_detected, kyc_documents}
        end
    end

    %% 4. Installer
    rect rgba(34, 197, 94, 0.14)
        Note over Mobile,DB: Phase 4 — Installer Equipment Serials & 21 Geotagged Proofs (InstallerScreen)
        Mobile->>API: GET /api/installer/projects/{id} (sub_role:installer)
        API-->>Mobile: 200 {project, proof_checklist (21 items), available_inventory_skus}
        Mobile->>API: POST /api/installer/projects/{id}/equipment-serials (barcode, sku, photo, lat, lng)
        API->>Cloud: R2MediaService thin GPS+IST bar -> R2 projects/{id}/equipment/*.jpg
        API->>DB: INSERT project_equipment_serials -> Observer locks inventory_items, decrements qty, INSERT inventory_transactions (installer_out) + audit_logs
        API-->>Mobile: 201 {equipment_serial, inventory_balance_after}
        loop Repeat for all 21 proof_codes (incl. 2 security cheques)
            Mobile->>API: POST /api/installer/projects/{id}/proofs/{proofCode}
            API->>Cloud: R2MediaService thin GPS+IST bar -> R2 projects/{id}/proofs/{proofCode}/*.jpg
            API->>DB: UPSERT project_installer_proofs + project_updates + audit_logs
            API-->>Mobile: 200 {uploaded_proofs_count / 21, all_proofs_uploaded}
        end
        Mobile->>API: POST /api/installer/projects/{id}/forward-to-documentation
        API->>DB: Verify 21/21 proofs -> UPDATE projects & leads (stage=documentation, active_team=documentator)
        API->>Cloud: FCM Push to Documentator
        API-->>Mobile: 200 {current_stage: documentation}
    end

    %% 5. Documentator
    rect rgba(139, 92, 246, 0.14)
        Note over Web,DB: Phase 5 — Documentator Compliance Compilation (DocumentatorDetailScreen / Web Portal)
        Mobile->>API: GET /api/documentator/projects/{id} (sub_role:documentator)
        API->>DB: DocumentatorProjectResource (serials, earthing photos, cheques, KYC, discrepancy PDF)
        API-->>Mobile: 200 {project + signed /downloads/media/{type}/{id} URLs}
        Web->>API: POST /api/documentator/projects/{id}/upload-pdf (compiled PDF + optional notary)
        API->>Cloud: Upload PDFs to R2 projects/{id}/documents/compiled & /notary
        API->>DB: UPDATE project_kyc_documents (documentator_compiled_pdf_r2_url) + audit_logs
        API-->>Web: 200 {compiled_download_url}
        Web->>API: POST /api/documentator/projects/{id}/forward-to-subsidy
        API->>DB: Verify compiled PDF exists -> UPDATE projects & leads (stage=subsidy_processing, active_team=subsidy_team)
        API->>Cloud: FCM Push to Subsidy Team
        API-->>Web: 200 {current_stage: subsidy_processing}
    end

    %% 6. Subsidy & 7. Collection
    rect rgba(239, 68, 68, 0.14)
        Note over Web,DB: Phase 6 & 7 — Subsidy Tracking & Collection Reconciliation (SubsidyScreen / CollectionScreen)
        Mobile->>API: GET /api/subsidy/projects (sub_role:subsidy_team)
        API-->>Mobile: 200 {projects + tagged_compliance_pdf}
        Mobile->>API: PATCH /api/subsidy/projects/{id}/update-status (sub_role:subsidy_team)
        API->>DB: UPDATE project_subsidy_and_collections — if disbursed, UPDATE projects & leads (subsidy_collection)
        API->>Cloud: FCM + DB Alert (consumer + disbursed_amount) to Collection Team & Admins
        API-->>Mobile: 200 {subsidy, collection_alert_triggered: true}
        Web->>API: GET /api/collection/projects (sub_role:collection_team)
        API-->>Web: 200 {projects + collection_alert_summary}
        Web->>API: PATCH /api/collection/projects/{id}/reconcile (sub_role:collection_team)
        API->>DB: UPDATE project_subsidy_and_collections (reconciled_at), UPDATE projects & leads (stage=closed, status=completed)
        API->>Cloud: FCM Push to Admins & Super Admins
        API-->>Web: 200 {project (closed)}
    end

    %% 8. Admin & Super Admin
    rect rgba(100, 116, 139, 0.14)
        Note over Web,DB: Phase 8 — Super Admin & Admin Operations (AdminDashboardScreen / Web Portal)
        Web->>API: GET /api/admin/overview (role:super_admin,admin)
        API->>Cloud: Check Redis/Cache ztrack:admin:overview:v1 (60s TTL)
        API->>DB: Aggregate KPIs on cache miss
        API-->>Web: 200 {overview / kpis}
        Web->>API: PATCH /api/admin/projects/{id}/assignments
        API->>DB: Reassign any of 6 user FKs + project_updates + audit_logs
        API->>Cloud: FCM Push to newly assigned employee
        API-->>Web: 200 {project}
        Web->>API: POST /api/admin/inventory/{id}/resupply | PUT /api/admin/kyc-vault/{kycDocument}/verify
        API->>DB: Atomic stock resupply_in / KYC verified + audit_logs
        Web->>API: GET /api/super-admin/audit-logs | POST /api/super-admin/form-definitions (role:super_admin)
        API->>DB: Read audit_logs / Create dynamic_form_definitions
        API-->>Web: 200 / 201
    end
```

---

## Verified Route & Role Access Summary

| Prefix / Middleware | Key Verified Endpoints (`routes/api.php` & `routes/web.php`) |
| :--- | :--- |
| **Public** (`throttle:public-leads`, `throttle:auth-login`) | `GET /`, `GET /inquiry`, `GET /api/health`, `POST /api/public/inquiry`, `POST /api/login`, `POST /api/installer/pin-login`, `POST /api/password/otp-request`, `POST /api/password/verify-otp`, `POST /api/password/reset`, `POST /api/validate-reset-token` |
| **Signed Media & Fallback** (`web.php`) | `GET /downloads/media/{type}/{id}` (`signed`), `GET /media-fallback/{path}` |
| **Shared Authenticated** (`auth:sanctum`) | `POST /api/logout`, `GET /api/me`, `GET /api/user`, `POST /api/fcm-token`, `PUT /api/profile/language`, `GET /api/notifications`, `POST /api/notifications/read-all`, `GET /api/form-definitions`, `GET /api/projects`, `GET /api/projects/{project}`, `GET /api/projects/{project}/updates` |
| **Quotations** (`role:super_admin,admin,tele_sales,sales_executive`) | `POST /api/quotations/generate`, `POST /api/quotations/{quotation}/share-whatsapp`, `GET /api/quotations/my-quotations`, `GET /api/quotations/{id}` |
| **Super Admin** (`role:super_admin`) | `GET/POST /api/super-admin/admins`, `DELETE /api/super-admin/admins/{id}`, `GET/POST /api/super-admin/form-definitions`, `PUT /api/super-admin/form-definitions/{id}`, `GET /api/super-admin/audit-logs` |
| **Admin & Super Admin** (`role:super_admin,admin`) | `GET /api/admin/overview`, `GET /api/admin/daily-occupancy`, `GET /api/admin/reports`, `GET /api/admin/projects`, `GET/PUT /api/admin/projects/{id}`, `PATCH /api/admin/projects/{id}/assignments`, `GET/POST /api/admin/inventory`, `GET /api/admin/inventory/transactions`, `PUT /api/admin/inventory/{id}`, `POST /api/admin/inventory/{id}/resupply`, `GET/POST /api/admin/employees`, `PUT/DELETE /api/admin/employees/{id}`, `GET /api/admin/leads`, `GET /api/admin/quotations`, `DELETE /api/admin/quotations/{id}`, `GET /api/admin/kyc-vault`, `PUT /api/admin/kyc-vault/{kycDocument}/verify`, `GET /api/admin/subsidies` |
| **Tele-Sales** (`sub_role:tele_sales`) | `GET/POST /api/telesales/leads`, `GET/PUT /api/telesales/leads/{id}`, `POST /api/telesales/leads/{id}/quotation`, `GET /api/telesales/executives/available`, `POST /api/telesales/leads/{id}/assign-visit`, `POST /api/telesales/leads/{id}/follow-up`, `GET /api/telesales/follow-ups`, `PUT /api/telesales/follow-ups/{followUp}` |
| **Sales Executive** (`sub_role:sales_executive`) | `GET /api/executive/visits`, `GET /api/executive/visits/{leadId}`, `POST /api/executive/visits/{leadId}/validate-selfie`, `POST /api/executive/visits/{leadId}/quotation`, `POST /api/executive/visits/{leadId}/follow-up`, `POST /api/executive/visits/{leadId}/submit-assessment`, `POST /api/executive/visits/{leadId}/submit-agreement` |
| **Installer** (`sub_role:installer`) | `GET /api/installer/projects`, `GET /api/installer/projects/{id}`, `POST /api/installer/projects/{id}/equipment-serials`, `POST /api/installer/projects/{id}/proofs/{proofCode}`, `POST /api/installer/projects/{id}/forward-to-documentation` |
| **Documentator** (`sub_role:documentator`) | `GET /api/documentator/projects`, `GET /api/documentator/projects/{id}`, `POST /api/documentator/projects/{id}/upload-pdf`, `POST /api/documentator/projects/{id}/forward-to-subsidy`, `POST /api/documentator/projects/{id}/submit-pdf` |
| **Subsidy Team** (`sub_role:subsidy_team`) | `GET /api/subsidy/projects`, `PATCH /api/subsidy/projects/{id}/update-status` |
| **Collection Team** (`sub_role:collection_team`) | `GET /api/collection/projects`, `PATCH /api/collection/projects/{id}/reconcile` |
