@extends('layouts.portal')

@section('title', 'Ztrack Energy — Operations Portal')

@section('content')
@php $isAdminLevel = in_array($effectiveRole, ['super_admin', 'admin'], true); @endphp
<div class="min-h-screen flex bg-slate-100" x-data="ztrackPortal('{{ $apiToken }}', '{{ $effectiveRole }}', '{{ $defaultTab }}', {{ isset($focusLeadId) && $focusLeadId ? (int) $focusLeadId : 'null' }})" x-init="init()">
    <!-- Sidebar -->
    <aside class="w-64 bg-slate-900 text-slate-100 flex-shrink-0 hidden md:flex flex-col">
        <div class="p-5 border-b border-slate-800 flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-amber-500 text-slate-950 font-black flex items-center justify-center">Z</div>
            <div>
                <div class="font-bold text-sm">Ztrack Energy</div>
                <div class="text-[11px] text-amber-400 uppercase tracking-wider">{{ str_replace('_', ' ', $effectiveRole) }}</div>
            </div>
        </div>

        <nav class="flex-1 p-3 space-y-1 text-sm overflow-y-auto">
            @if ($effectiveRole === 'super_admin')
                <div class="px-3 pt-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-amber-400">Super Admin Governance</div>
                <button @click="switchTab('admin_audit')" :class="tab==='admin_audit' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">System Audit Logs</button>
                <button @click="switchTab('admin_forms')" :class="tab==='admin_forms' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Dynamic Form Fields</button>
            @endif

            @if ($isAdminLevel)
                <div class="px-3 pt-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Admin Oversight</div>
                <button @click="switchTab('admin_kpis')" :class="tab==='admin_kpis' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Overview &amp; Occupancy</button>
                <button @click="switchTab('admin_employees')" :class="tab==='admin_employees' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Employees &amp; PINs</button>
                <button @click="switchTab('admin_inventory')" :class="tab==='admin_inventory' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Warehouse &amp; Resupply</button>
                <button @click="switchTab('admin_leads')" :class="tab==='admin_leads' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">All Leads</button>
                <button @click="switchTab('admin_projects')" :class="tab==='admin_projects' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Projects &amp; Assignments</button>
                <button @click="switchTab('admin_quotations')" :class="tab==='admin_quotations' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Quotations Browser</button>
                <button @click="switchTab('admin_kyc')" :class="tab==='admin_kyc' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">KYC Document Vault</button>
                <button @click="switchTab('admin_subsidies')" :class="tab==='admin_subsidies' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Subsidy Overview</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'tele_sales')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Tele-Sales</div>
                <button @click="switchTab('telesales_leads')" :class="tab==='telesales_leads' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Lead Queue &amp; Visits</button>
                <button @click="switchTab('telesales_followups')" :class="tab==='telesales_followups' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Follow-Ups Queue</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'sales_executive')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Sales Executive</div>
                <button @click="switchTab('sales_visits')" :class="tab==='sales_visits' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Assigned Site Visits</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'documentator')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Documentation</div>
                <button @click="switchTab('doc_incoming')" :class="tab==='doc_incoming' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Documentator Desk</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'subsidy_team')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Subsidy Team</div>
                <button @click="switchTab('subsidy_queue')" :class="tab==='subsidy_queue' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Dual Subsidy Tracker</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'collection_team')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Collection Team</div>
                <button @click="switchTab('collection_queue')" :class="tab==='collection_queue' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Subsidy Reconciliation</button>
            @endif
        </nav>

        <div class="p-4 border-t border-slate-800 text-xs space-y-2">
            <div class="font-semibold text-white">{{ $user->name }}</div>
            <div class="text-slate-400">{{ $user->custom_id }} &bull; {{ $user->email }}</div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full py-2 rounded-lg bg-slate-800 hover:bg-red-600 text-slate-200 font-medium transition">
                    Sign Out
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Workspace -->
    <div class="flex-1 flex flex-col min-w-0">
        <header class="bg-white border-b border-slate-200 px-4 sm:px-6 py-3 flex items-center justify-between sticky top-0 z-20">
            <div class="flex items-center gap-3">
                <span class="md:hidden w-8 h-8 rounded-lg bg-amber-500 text-slate-950 font-black flex items-center justify-center">Z</span>
                <div>
                    <h1 class="font-bold text-slate-900 text-base sm:text-lg">Ztrack Solar Operations Portal</h1>
                    <p class="text-xs text-slate-500">{{ $user->name }} ({{ str_replace('_', ' ', $effectiveRole) }})</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('public.inquiry') }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 text-xs font-semibold hover:bg-amber-100">
                    Public Form
                </a>
                <form method="POST" action="{{ route('logout') }}" class="md:hidden">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">Logout</button>
                </form>
            </div>
        </header>

        <div x-show="toast.show" x-cloak class="mx-6 mt-4 p-3.5 rounded-xl text-sm font-medium flex items-center justify-between"
             :class="toast.type === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'">
            <span x-text="toast.message"></span>
            <button @click="toast.show = false" class="text-xs font-bold ml-4">&times;</button>
        </div>

        <main class="flex-1 p-4 sm:p-6 space-y-6 overflow-y-auto">
            @if ($isAdminLevel)
                @include('portal.partials.admin')
            @endif
            @if ($isAdminLevel || $effectiveRole === 'tele_sales')
                @include('portal.partials.telesales')
            @endif
            @if ($isAdminLevel || $effectiveRole === 'sales_executive')
                @include('portal.partials.sales_executive')
            @endif
            @include('portal.partials.operations')
        </main>
    </div>
</div>

<script>
function ztrackPortal(apiToken, role, defaultTab, focusLeadId = null) {
    return {
        token: apiToken,
        role: role,
        tab: defaultTab,
        focusLeadId: focusLeadId,
        toast: { show: false, message: '', type: 'success' },

        // Admin & Super Admin State
        kpis: null,
        occupancy: { sales_executives: [], installers: [], date: '' },
        employees: [],
        empForm: { name: '', email: '', phone: '', password: 'Ztrack@123', role: 'employee', sub_role: 'sales_executive', pincodes_csv: '201301,110001', max_daily_visits: 5, pin_code: '' },
        inventory: [],
        lowStockAlerts: [],
        invTransactions: [],
        invForm: { sku: '', item_name: '', category: 'solar_panel', panel_capacity_wp: 550, make_model: '', available_quantity: 20, low_stock_threshold: 10 },
        resupplyModal: { open: false, item: null, resupply_quantity: 10, supplier_invoice_no: '', remarks: '' },
        adminLeads: [],
        leadBucket: 'current',
        adminProjects: [],
        assignProjectModal: { open: false, project: null, tele_sales_id: '', sales_executive_id: '', installer_id: '', documentator_id: '', subsidy_team_id: '', collection_team_id: '' },
        projectDetailModal: { open: false, project: null, media: null },
        projectBucket: 'upcoming',
        quotations: [],
        kycVault: [],
        subsidyProjects: [],
        auditLogs: [],
        formDefinitions: [],
        newFormDef: { form_name: 'site_assessment_form', field_key: '', field_label: '', field_type: 'text', is_required: false },

        // Tele-Sales State
        tsLeads: [],
        tsFollowUps: [],
        tsDetailModal: { open: false, lead: null },
        tsFilters: { current_stage: '', pincode: '', search: '' },
        directLeadModal: {
            open: false, consumer_name: '', phone: '', address: '', city: '', state: 'UP', pincode: '',
            whatsapp_location_link: '', capacity_kw: 3, panel_capacity_wp: 550, connection_type: 'domestic',
            system_type: 'On-Grid', property_type: 'RESIDENTIAL', follow_up_remarks: ''
        },
        quoteModal: { open: false, lead: null, capacity: '', panel_capacity_wp: 550, rate: 55000, statesubsidy: 'Yes', centralsubsidy: 'Yes', tataKit: 'No', result: null },
        assignModal: { open: false, lead: null, executives: [], sales_executive_id: '', scheduled_visit_date: new Date().toISOString().slice(0,10), visit_slot: '10:00 AM - 01:00 PM' },

        // Sales Exec State
        seVisitsGrouped: [],
        seDetailModal: { open: false, visit: null },
        assessmentFormDefs: [],
        selfieModal: { open: false, lead: null, latitude: '28.5355', longitude: '77.3910' },
        revertModal: { open: false, lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' },
        installModal: {
            open: false, lead: null,
            latitude: '28.5355', longitude: '77.3910',
            site_consumer_name: '', site_phone: '', site_address: '', site_connection_type: 'domestic',
            date_of_dev_done: new Date().toISOString().slice(0,10),
            client_name: '', state_name: 'UP', location: '',
            roof_type: 'rcc_flat', no_of_floors: 1, project_capacity: 3, no_of_modules: 6, module_wp: 550,
            inverter_capacity: '3 kW', inverter_make: 'Sungrow', module_make: 'Tata Power Solar',
            rcc_slab_thickness: '', ac_cable_length: '', dc_cable_length: '', conduit_length: '',
            earthing_cable_length: '', existing_battery_dg: '', la_cable_length: '',
            metallic_shed_tilt: '', shed_structure_type: '', shed_tilt_direction: '',
            structure_type_rcc: '', overhang_possibility: '', structure_height: '',
            solar_consultant: '', project_coordinator: '', remark_details: '',
            custom_fields: {}
        },

        // Documentator, Subsidy & Collection State
        docProjects: [],
        docPacketModal: { open: false, project: null },
        subProjects: [],
        subEdits: {},
        collectionProjects: [],

        notify(message, type = 'success') {
            this.toast = { show: true, message, type };
            setTimeout(() => { this.toast.show = false; }, 5000);
        },

        resolveMediaUrl(url) {
            if (!url) return '';
            const raw = String(url).trim();
            if (raw.startsWith('http://') || raw.startsWith('https://')) {
                return raw;
            }
            return raw.startsWith('/') ? raw : '/' + raw;
        },

        async api(url, options = {}) {
            const headers = { 'Accept': 'application/json', 'Authorization': `Bearer ${this.token}`, ...(options.headers || {}) };
            if (!(options.body instanceof FormData) && options.body && !headers['Content-Type']) {
                headers['Content-Type'] = 'application/json';
            }
            const res = await fetch(url, { ...options, headers });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status === false) {
                const msg = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'Request failed');
                this.notify(msg, 'error');
                throw new Error(msg);
            }
            return {
                status: json.status ?? true,
                message: json.message ?? '',
                data: (json.data !== undefined && json.data !== null) ? json.data : json
            };
        },

        async init() {
            await this.switchTab(this.tab);
            if (this.focusLeadId) {
                if (this.tab === 'telesales_leads') {
                    await this.openTsLeadDetail(this.focusLeadId);
                } else if (this.tab === 'sales_visits') {
                    await this.openSeVisitDetail(this.focusLeadId);
                }
            }
        },

        async switchTab(nextTab) {
            this.tab = nextTab;
            if (nextTab === 'admin_kpis') await this.loadAdminKpis();
            if (nextTab === 'admin_employees') await this.loadEmployees();
            if (nextTab === 'admin_inventory') await this.loadInventory();
            if (nextTab === 'admin_leads') await this.loadAdminLeads();
            if (nextTab === 'admin_projects') await this.loadAdminProjects();
            if (nextTab === 'admin_quotations') await this.loadQuotations();
            if (nextTab === 'admin_kyc') await this.loadKycVault();
            if (nextTab === 'admin_subsidies') await this.loadAdminSubsidies();
            if (nextTab === 'admin_audit') await this.loadAuditLogs();
            if (nextTab === 'admin_forms') await this.loadFormDefinitions();
            if (nextTab === 'telesales_leads') await this.loadTsLeads();
            if (nextTab === 'telesales_followups') await this.loadTsFollowUps();
            if (nextTab === 'sales_visits') await this.loadSalesVisits();
            if (nextTab === 'doc_incoming') await this.loadDocProjects();
            if (nextTab === 'subsidy_queue') await this.loadSubProjects();
            if (nextTab === 'collection_queue') await this.loadCollectionProjects();
        },

        async loadAdminKpis() {
            const [k, o] = await Promise.all([this.api('/api/admin/overview'), this.api('/api/admin/daily-occupancy')]);
            this.kpis = k.data.overview;
            this.occupancy = o.data;
        },
        async loadEmployees() {
            const d = await this.api('/api/admin/employees');
            this.employees = d.data.employees.data || [];
        },
        async createEmployee() {
            const payload = {
                ...this.empForm,
                assigned_pincodes: this.empForm.pincodes_csv.split(',').map(s => s.trim()).filter(Boolean)
            };
            await this.api('/api/admin/employees', { method: 'POST', body: JSON.stringify(payload) });
            this.notify('Employee created');
            await this.loadEmployees();
        },
        async loadInventory() {
            const [inv, tx] = await Promise.all([
                this.api('/api/admin/inventory'),
                this.api('/api/admin/inventory/transactions')
            ]);
            this.inventory = inv.data.inventory.data || [];
            this.lowStockAlerts = inv.data.low_stock_alerts || [];
            this.invTransactions = tx.data.transactions.data || [];
        },
        async createInventory() {
            await this.api('/api/admin/inventory', { method: 'POST', body: JSON.stringify(this.invForm) });
            this.notify('Inventory SKU added');
            this.invForm.sku = '';
            this.invForm.item_name = '';
            await this.loadInventory();
        },
        openResupplyModal(item) {
            this.resupplyModal = { open: true, item, resupply_quantity: 20, supplier_invoice_no: '', remarks: '' };
        },
        async submitResupply() {
            const m = this.resupplyModal;
            await this.api(`/api/admin/inventory/${m.item.id}/resupply`, {
                method: 'POST',
                body: JSON.stringify({
                    resupply_quantity: Number(m.resupply_quantity),
                    supplier_invoice_no: m.supplier_invoice_no,
                    remarks: m.remarks
                })
            });
            this.resupplyModal.open = false;
            this.notify('Stock resupplied!');
            await this.loadInventory();
        },
        async loadAdminLeads() {
            const d = await this.api(`/api/admin/leads?bucket=${this.leadBucket}`);
            this.adminLeads = d.data.leads.data || [];
        },
        async loadAdminProjects() {
            const requests = [this.api(`/api/admin/projects?bucket=${this.projectBucket}`)];
            if (this.employees.length === 0) {
                requests.push(this.api('/api/admin/employees?per_page=100'));
            }
            const [d, empRes] = await Promise.all(requests);
            this.adminProjects = d.data.projects.data || [];
            if (empRes) {
                this.employees = empRes.data.employees.data || [];
            }
        },
        employeesForRole(subRole) {
            return (this.employees || []).filter(e => e.sub_role === subRole && e.is_active !== false);
        },
        openAssignProjectModal(project) {
            this.assignProjectModal = {
                open: true,
                project,
                tele_sales_id: project.tele_sales_id ? String(project.tele_sales_id) : '',
                sales_executive_id: project.sales_executive_id ? String(project.sales_executive_id) : '',
                installer_id: project.installer_id ? String(project.installer_id) : '',
                documentator_id: project.documentator_id ? String(project.documentator_id) : '',
                subsidy_team_id: project.subsidy_team_id ? String(project.subsidy_team_id) : '',
                collection_team_id: project.collection_team_id ? String(project.collection_team_id) : '',
            };
        },
        async saveProjectAssignments() {
            const m = this.assignProjectModal;
            const toIntOrNull = (val) => val ? Number(val) : null;
            await this.api(`/api/admin/projects/${m.project.id}/assignments`, {
                method: 'PATCH',
                body: JSON.stringify({
                    tele_sales_id: toIntOrNull(m.tele_sales_id),
                    sales_executive_id: toIntOrNull(m.sales_executive_id),
                    installer_id: toIntOrNull(m.installer_id),
                    documentator_id: toIntOrNull(m.documentator_id),
                    subsidy_team_id: toIntOrNull(m.subsidy_team_id),
                    collection_team_id: toIntOrNull(m.collection_team_id),
                })
            });
            this.assignProjectModal.open = false;
            this.notify('Project team assignments updated!');
            await this.loadAdminProjects();
        },
        async openAdminProject(projectId) {
            const d = await this.api(`/api/admin/projects/${projectId}`);
            this.projectDetailModal = { open: true, project: d.data.project, media: d.data.media_summary };
        },
        async loadQuotations() {
            const d = await this.api('/api/admin/quotations');
            this.quotations = d.data.quotations.data || [];
        },
        async loadKycVault() {
            const k = await this.api('/api/admin/kyc-vault');
            this.kycVault = k.data.kyc_documents.data || [];
        },
        async verifyKyc(id, status) {
            await this.api(`/api/admin/kyc-vault/${id}/verify`, { method: 'PUT', body: JSON.stringify({ verification_status: status }) });
            this.notify(`KYC marked ${status}`);
            await this.loadKycVault();
        },
        async loadAdminSubsidies() {
            const d = await this.api('/api/admin/subsidies');
            this.subsidyProjects = d.data.projects.data || [];
        },
        async loadAuditLogs() {
            const d = await this.api('/api/super-admin/audit-logs');
            this.auditLogs = d.data.audit_logs.data || [];
        },
        async loadFormDefinitions() {
            const d = await this.api('/api/super-admin/form-definitions');
            this.formDefinitions = d.data.form_definitions || [];
        },
        async createFormDefinition() {
            await this.api('/api/super-admin/form-definitions', { method: 'POST', body: JSON.stringify(this.newFormDef) });
            this.notify('Dynamic form field added!');
            this.newFormDef.field_key = '';
            this.newFormDef.field_label = '';
            this.newFormDef.is_required = false;
            await this.loadFormDefinitions();
        },
        async toggleFormDef(def, field) {
            await this.api(`/api/super-admin/form-definitions/${def.id}`, {
                method: 'PUT',
                body: JSON.stringify({ [field]: !def[field] })
            });
            this.notify('Dynamic form field updated!');
            await this.loadFormDefinitions();
        },

        // Tele-Sales
        async loadTsLeads() {
            const qs = new URLSearchParams(this.tsFilters).toString();
            const d = await this.api(`/api/telesales/leads?${qs}`);
            this.tsLeads = d.data.leads.data || [];
        },
        async openTsLeadDetail(leadId) {
            const d = await this.api(`/api/telesales/leads/${leadId}`);
            this.tsDetailModal = { open: true, lead: d.data.lead };
        },
        openDirectLeadModal() {
            this.directLeadModal = {
                open: true, consumer_name: '', phone: '', address: '', city: '', state: 'UP', pincode: '',
                whatsapp_location_link: '', capacity_kw: 3, panel_capacity_wp: 550, connection_type: 'domestic',
                system_type: 'On-Grid', property_type: 'RESIDENTIAL', follow_up_remarks: ''
            };
        },
        async submitDirectLead() {
            const d = await this.api('/api/telesales/leads', {
                method: 'POST',
                body: JSON.stringify(this.directLeadModal)
            });
            this.directLeadModal.open = false;
            this.notify(`Lead ${d.data.reference_no || d.data.lead?.reference_no} created!`);
            await this.loadTsLeads();
        },
        async loadTsFollowUps() {
            const d = await this.api('/api/telesales/follow-ups');
            this.tsFollowUps = d.data.follow_ups.data || [];
        },
        async updateFollowUpStatus(followUpId, status) {
            await this.api(`/api/telesales/follow-ups/${followUpId}`, {
                method: 'PUT',
                body: JSON.stringify({ status })
            });
            this.notify(`Follow-up marked ${status}`);
            await this.loadTsFollowUps();
        },
        openQuoteModal(lead) {
            this.quoteModal = {
                open: true,
                lead,
                capacity: lead.capacity_kw || 3,
                panel_capacity_wp: lead.panel_capacity_wp || 550,
                rate: 55000,
                statesubsidy: 'Yes',
                centralsubsidy: 'Yes',
                tataKit: 'No',
                result: null
            };
        },
        async submitQuoteModal(isOnSite = false) {
            const l = this.quoteModal.lead;
            const endpoint = isOnSite ? `/api/executive/visits/${l.id}/quotation` : `/api/telesales/leads/${l.id}/quotation`;
            const d = await this.api(endpoint, {
                method: 'POST',
                body: JSON.stringify({
                    capacity: Number(this.quoteModal.capacity || l.capacity_kw),
                    panel_capacity_wp: Number(this.quoteModal.panel_capacity_wp || 550),
                    rate: Number(this.quoteModal.rate),
                    statesubsidy: this.quoteModal.statesubsidy,
                    centralsubsidy: this.quoteModal.centralsubsidy,
                    tataKit: this.quoteModal.tataKit
                })
            });
            this.quoteModal.result = d.data;
            this.notify('PDF Quotation generated on R2!');
            if (isOnSite) await this.loadSalesVisits(); else await this.loadTsLeads();
        },
        async openAssignModal(lead) {
            const date = new Date().toISOString().slice(0,10);
            const d = await this.api(`/api/telesales/executives/available?pincode=${lead.pincode}&visit_date=${date}`);
            const executives = d.data.sales_executives || [];
            this.assignModal = {
                open: true,
                lead,
                executives,
                sales_executive_id: executives?.[0]?.id || '',
                scheduled_visit_date: date,
                visit_slot: '10:00 AM - 01:00 PM'
            };
        },
        async submitAssignVisit() {
            const m = this.assignModal;
            await this.api(`/api/telesales/leads/${m.lead.id}/assign-visit`, {
                method: 'POST',
                body: JSON.stringify({
                    sales_executive_id: m.sales_executive_id,
                    scheduled_visit_date: m.scheduled_visit_date,
                    visit_slot: m.visit_slot
                })
            });
            this.assignModal.open = false;
            this.notify('Visit assigned & FCM notification sent!');
            await this.loadTsLeads();
        },

        // Sales Exec
        async loadSalesVisits() {
            const [d, f] = await Promise.all([
                this.api('/api/executive/visits'),
                this.api('/api/form-definitions?form_name=site_assessment_form').catch(() => ({ data: { form_definitions: [] } }))
            ]);
            this.seVisitsGrouped = d.data.grouped_by_pincode || [];
            this.assessmentFormDefs = f.data.form_definitions || [];
        },
        async openSeVisitDetail(leadId) {
            if (this.seVisitsGrouped.length === 0) {
                await this.loadSalesVisits();
            }
            for (const g of this.seVisitsGrouped) {
                const found = (g.visits || []).find(v => Number(v.id) === Number(leadId));
                if (found) {
                    this.seDetailModal = { open: true, visit: found };
                    return;
                }
            }
            this.notify('Site visit not found in active assigned visits.', 'error');
        },
        openSelfieModal(lead) {
            this.selfieModal = { open: true, lead, latitude: '28.5355', longitude: '77.3910' };
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(p => {
                    this.selfieModal.latitude = p.coords.latitude.toFixed(6);
                    this.selfieModal.longitude = p.coords.longitude.toFixed(6);
                });
            }
        },
        async submitSelfie(e) {
            const fd = new FormData(e.target);
            await this.api(`/api/executive/visits/${this.selfieModal.lead.id}/validate-selfie`, { method: 'POST', body: fd });
            this.selfieModal.open = false;
            this.notify('GPS Selfie captured and stamped on R2!');
            await this.loadSalesVisits();
        },
        openRevertModal(lead) {
            this.revertModal = { open: true, lead, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' };
        },
        async submitRevert() {
            await this.api(`/api/executive/visits/${this.revertModal.lead.id}/follow-up`, {
                method: 'POST',
                body: JSON.stringify({
                    callback_date: this.revertModal.callback_date,
                    reason: this.revertModal.reason,
                    remarks: this.revertModal.remarks
                })
            });
            this.revertModal.open = false;
            this.notify('Lead postponed for Tele-Sales follow-up');
            await this.loadSalesVisits();
        },
        openInstallModal(lead) {
            this.installModal = {
                open: true,
                lead,
                latitude: '28.5355',
                longitude: '77.3910',
                site_consumer_name: lead.consumer_name || '',
                site_phone: lead.phone || '',
                site_address: lead.address || '',
                site_connection_type: lead.connection_type || 'domestic',
                date_of_dev_done: new Date().toISOString().slice(0,10),
                client_name: lead.consumer_name || '',
                state_name: lead.state || 'UP',
                location: lead.address || '',
                roof_type: 'rcc_flat',
                no_of_floors: 1,
                project_capacity: lead.capacity_kw || 3,
                no_of_modules: 6,
                module_wp: lead.panel_capacity_wp || 550,
                inverter_capacity: (lead.capacity_kw || 3) + ' kW',
                inverter_make: 'Sungrow',
                module_make: 'Tata Power Solar',
                rcc_slab_thickness: '', ac_cable_length: '', dc_cable_length: '', conduit_length: '',
                earthing_cable_length: '', existing_battery_dg: '', la_cable_length: '',
                metallic_shed_tilt: '', shed_structure_type: '', shed_tilt_direction: '',
                structure_type_rcc: '', overhang_possibility: '', structure_height: '',
                solar_consultant: '', project_coordinator: '', remark_details: '',
                custom_fields: {}
            };
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(p => {
                    this.installModal.latitude = p.coords.latitude.toFixed(6);
                    this.installModal.longitude = p.coords.longitude.toFixed(6);
                });
            }
            this.$nextTick(() => this.initSignaturePad());
        },
        initSignaturePad() {
            const canvas = this.$refs.sigCanvas;
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            let drawing = false;
            const pos = (ev) => {
                const rect = canvas.getBoundingClientRect();
                const clientX = ev.touches ? ev.touches[0].clientX : ev.clientX;
                const clientY = ev.touches ? ev.touches[0].clientY : ev.clientY;
                return { x: clientX - rect.left, y: clientY - rect.top };
            };
            canvas.onmousedown = canvas.ontouchstart = (ev) => { drawing = true; const p = pos(ev); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
            canvas.onmousemove = canvas.ontouchmove = (ev) => { if (!drawing) return; ev.preventDefault(); const p = pos(ev); ctx.lineWidth = 2; ctx.strokeStyle = '#0f172a'; ctx.lineTo(p.x, p.y); ctx.stroke(); };
            canvas.onmouseup = canvas.ontouchend = () => { drawing = false; };
        },
        clearSignaturePad() {
            const canvas = this.$refs.sigCanvas;
            if (!canvas) return;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
        },
        async submitProceedToInstallation(e) {
            const fd = new FormData(e.target);
            const sigInput = e.target.querySelector('input[name="consumer_signature_image"]');
            const hasSigFile = sigInput && sigInput.files && sigInput.files.length > 0;
            const canvas = this.$refs.sigCanvas;
            if (!hasSigFile && canvas) {
                fd.set('consumer_signature_base64', canvas.toDataURL('image/png'));
            }
            if (Object.keys(this.installModal.custom_fields || {}).length > 0) {
                fd.set('custom_fields_json', JSON.stringify(this.installModal.custom_fields));
            }
            const d = await this.api(`/api/executive/visits/${this.installModal.lead.id}/submit-assessment`, { method: 'POST', body: fd });
            this.installModal.open = false;
            this.notify(`Project ${d.data.project.project_code} created and pushed to Installers!`);
            await this.loadSalesVisits();
        },

        // Documentator, Subsidy & Collection
        async loadDocProjects() {
            const d = await this.api('/api/documentator/projects');
            this.docProjects = d.data.projects.data || [];
        },
        async openDocPacket(projectId) {
            const d = await this.api(`/api/documentator/projects/${projectId}`);
            this.docPacketModal = { open: true, project: d.data.project };
        },
        async submitCompiledPdf(e, projectId) {
            const fd = new FormData(e.target);
            await this.api(`/api/documentator/projects/${projectId}/submit-pdf`, { method: 'POST', body: fd });
            this.notify('Compliance PDF uploaded to R2 & forwarded to Subsidy Team!');
            await this.loadDocProjects();
        },
        async loadSubProjects() {
            const d = await this.api('/api/subsidy/projects');
            this.subProjects = d.data.projects.data || [];
            const edits = {};
            for (const p of this.subProjects) {
                const s = p.subsidy_and_collection || {};
                edits[p.id] = {
                    central_app_no: s.central_app_no || '',
                    central_subsidy_status: s.central_subsidy_status || 'not_processed',
                    central_expected_amount: s.central_expected_amount ?? 78000,
                    central_received_amount: s.central_received_amount ?? 0,
                    state_app_no: s.state_app_no || '',
                    state_subsidy_status: s.state_subsidy_status || 'not_processed',
                    state_expected_amount: s.state_expected_amount ?? 30000,
                    state_received_amount: s.state_received_amount ?? 0,
                };
            }
            this.subEdits = edits;
        },
        async submitSubsidyForm(projectId) {
            const e = this.subEdits[projectId];
            if (!e) return;
            await this.updateSubsidyStatus(projectId, {
                central_app_no: e.central_app_no || null,
                central_subsidy_status: e.central_subsidy_status,
                central_expected_amount: Number(e.central_expected_amount || 0),
                central_received_amount: Number(e.central_received_amount || 0),
                state_app_no: e.state_app_no || null,
                state_subsidy_status: e.state_subsidy_status,
                state_expected_amount: Number(e.state_expected_amount || 0),
                state_received_amount: Number(e.state_received_amount || 0),
            });
        },
        async updateSubsidyStatus(projectId, payload) {
            await this.api(`/api/subsidy/projects/${projectId}/update-status`, {
                method: 'PATCH',
                body: JSON.stringify(payload)
            });
            this.notify('Subsidy updated & Collection Team alerted!');
            await this.loadSubProjects();
        },
        async loadCollectionProjects() {
            const d = await this.api('/api/collection/projects');
            this.collectionProjects = d.data.projects.data || [];
        },
        async reconcileCollection(projectId, payload = {}) {
            await this.api(`/api/collection/projects/${projectId}/reconcile`, {
                method: 'PATCH',
                body: JSON.stringify({
                    central_subsidy_status: 'received',
                    state_subsidy_status: 'received',
                    ...payload
                })
            });
            this.notify('Subsidy reconciled & project closed!');
            await this.loadCollectionProjects();
        }
    };
}
</script>
@endsection
