@extends('layouts.portal')

@section('title', 'Ztrack Energy — Operations Portal')

@section('content')
<div class="min-h-screen flex bg-slate-100" x-data="ztrackPortal('{{ $apiToken }}', '{{ $effectiveRole }}', '{{ $defaultTab }}')" x-init="init()">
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
            @if ($effectiveRole === 'admin')
                <div class="px-3 pt-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Admin Oversight</div>
                <button @click="switchTab('admin_kpis')" :class="tab==='admin_kpis' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Dashboard KPIs &amp; Occupancy</button>
                <button @click="switchTab('admin_employees')" :class="tab==='admin_employees' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Employees &amp; PINs</button>
                <button @click="switchTab('admin_inventory')" :class="tab==='admin_inventory' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Inventory &amp; Barcodes</button>
                <button @click="switchTab('admin_leads')" :class="tab==='admin_leads' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">All Leads</button>
                <button @click="switchTab('admin_projects')" :class="tab==='admin_projects' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Projects Lifecycle</button>
                <button @click="switchTab('admin_quotations')" :class="tab==='admin_quotations' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Quotations Browser</button>
                <button @click="switchTab('admin_kyc')" :class="tab==='admin_kyc' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">KYC Vault &amp; Cheques</button>
                <button @click="switchTab('admin_subsidies')" :class="tab==='admin_subsidies' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Subsidy Overview</button>
            @endif

            @if (in_array($effectiveRole, ['admin', 'tele_sales']))
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Tele-Sales</div>
                <button @click="switchTab('telesales_leads')" :class="tab==='telesales_leads' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Lead Queue &amp; Visits</button>
                <button @click="switchTab('telesales_followups')" :class="tab==='telesales_followups' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Reverted Follow-Ups</button>
            @endif

            @if (in_array($effectiveRole, ['admin', 'sales_executive']))
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Sales Executive</div>
                <button @click="switchTab('sales_visits')" :class="tab==='sales_visits' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Assigned Site Visits</button>
            @endif

            @if (in_array($effectiveRole, ['admin', 'documentator']))
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Documentation</div>
                <button @click="switchTab('doc_incoming')" :class="tab==='doc_incoming' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Documentator Desk</button>
            @endif

            @if (in_array($effectiveRole, ['admin', 'subsidy_team']))
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Subsidy Team</div>
                <button @click="switchTab('subsidy_queue')" :class="tab==='subsidy_queue' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Dual Subsidy Tracker</button>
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
        <!-- Mobile Header -->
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

        <!-- Toast Alert -->
        <div x-show="toast.show" x-cloak class="mx-6 mt-4 p-3.5 rounded-xl text-sm font-medium flex items-center justify-between"
             :class="toast.type === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'">
            <span x-text="toast.message"></span>
            <button @click="toast.show = false" class="text-xs font-bold ml-4">&times;</button>
        </div>

        <main class="flex-1 p-4 sm:p-6 space-y-6 overflow-y-auto">
            @if ($effectiveRole === 'admin')
                @include('portal.partials.admin')
            @endif
            @if (in_array($effectiveRole, ['admin', 'tele_sales']))
                @include('portal.partials.telesales')
            @endif
            @if (in_array($effectiveRole, ['admin', 'sales_executive']))
                @include('portal.partials.sales_executive')
            @endif
            @include('portal.partials.operations')
        </main>
    </div>
</div>

<script>
function ztrackPortal(apiToken, role, defaultTab) {
    return {
        token: apiToken,
        role: role,
        tab: defaultTab,
        toast: { show: false, message: '', type: 'success' },

        // Admin State
        kpis: null,
        occupancy: { sales_executives: [], installers: [], date: '' },
        employees: [],
        empForm: { name: '', email: '', phone: '', password: 'Ztrack@123', role: 'employee', sub_role: 'sales_executive', pincodes_csv: '201301,110001', max_daily_visits: 5, pin_code: '' },
        inventory: [],
        invForm: { barcode_serial: '', equipment_type: 'solar_panel', brand: '', model_number: '', capacity_spec: '' },
        adminLeads: [],
        leadBucket: 'current',
        adminProjects: [],
        projectBucket: 'upcoming',
        quotations: [],
        kycVault: [],
        securityCheques: [],
        subsidyProjects: [],

        // Tele-Sales State
        tsLeads: [],
        tsFollowUps: [],
        tsFilters: { status: '', pincode: '', search: '' },
        quoteModal: { open: false, lead: null, rate: 55000, statesubsidy: 'Yes', centralsubsidy: 'Yes', tataKit: 'No', result: null },
        assignModal: { open: false, lead: null, executives: [], sales_executive_id: '', visit_scheduled_date: new Date().toISOString().slice(0,10), visit_slot: '10:00 AM - 01:00 PM' },

        // Sales Exec State
        seVisitsGrouped: [],
        selfieModal: { open: false, lead: null, latitude: '28.5355', longitude: '77.3910' },
        revertModal: { open: false, lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' },
        installModal: {
            open: false, lead: null,
            roof_type: 'rcc_flat', roof_area_sqft: 500, floors_count: 1, structure_type: 'standard',
            roof_orientation: 'south', discom_name: 'PVVNL', sanctioned_load_kw: 5, meter_phase: 'single_phase',
            remarks: ''
        },

        // Documentator & Subsidy State
        docProjects: [],
        docUpload: { projectId: null, doc_type: 'agreement', title: '' },
        subProjects: [],
        subEdit: { projectId: null, portalType: 'central', current_status: 'application_submitted', portal_reference_id: '', subsidy_amount: '', remarks: '' },

        notify(message, type = 'success') {
            this.toast = { show: true, message, type };
            setTimeout(() => { this.toast.show = false; }, 5000);
        },

        async api(url, options = {}) {
            const headers = { 'Accept': 'application/json', 'Authorization': `Bearer ${this.token}`, ...(options.headers || {}) };
            if (!(options.body instanceof FormData) && options.body && !headers['Content-Type']) {
                headers['Content-Type'] = 'application/json';
            }
            const res = await fetch(url, { ...options, headers });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Request failed');
                this.notify(msg, 'error');
                throw new Error(msg);
            }
            return data;
        },

        init() {
            this.switchTab(this.tab);
        },

        async switchTab(nextTab) {
            this.tab = nextTab;
            if (nextTab === 'admin_kpis') await this.loadAdminKpis();
            if (nextTab === 'admin_employees') await this.loadEmployees();
            if (nextTab === 'admin_inventory') await this.loadInventory();
            if (nextTab === 'admin_leads') await this.loadAdminLeads();
            if (nextTab === 'admin_projects') await this.loadAdminProjects();
            if (nextTab === 'admin_quotations') await this.loadQuotations();
            if (nextTab === 'admin_kyc') await this.loadKycAndCheques();
            if (nextTab === 'admin_subsidies') await this.loadAdminSubsidies();
            if (nextTab === 'telesales_leads') await this.loadTsLeads();
            if (nextTab === 'telesales_followups') await this.loadTsFollowUps();
            if (nextTab === 'sales_visits') await this.loadSalesVisits();
            if (nextTab === 'doc_incoming') await this.loadDocProjects();
            if (nextTab === 'subsidy_queue') await this.loadSubProjects();
        },

        async loadAdminKpis() {
            const [k, o] = await Promise.all([this.api('/api/admin/kpis'), this.api('/api/admin/daily-occupancy')]);
            this.kpis = k.kpis;
            this.occupancy = o;
        },
        async loadEmployees() {
            const d = await this.api('/api/admin/employees');
            this.employees = d.employees.data || [];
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
            const d = await this.api('/api/admin/inventory');
            this.inventory = d.inventory.data || [];
        },
        async createInventory() {
            await this.api('/api/admin/inventory', { method: 'POST', body: JSON.stringify(this.invForm) });
            this.notify('Inventory item added');
            this.invForm.barcode_serial = '';
            await this.loadInventory();
        },
        async loadAdminLeads() {
            const d = await this.api(`/api/admin/leads?bucket=${this.leadBucket}`);
            this.adminLeads = d.leads.data || [];
        },
        async loadAdminProjects() {
            const d = await this.api(`/api/admin/projects?bucket=${this.projectBucket}`);
            this.adminProjects = d.projects.data || [];
        },
        async loadQuotations() {
            const d = await this.api('/api/admin/quotations');
            this.quotations = d.quotations.data || [];
        },
        async loadKycAndCheques() {
            const [k, c] = await Promise.all([this.api('/api/admin/kyc-vault'), this.api('/api/admin/security-cheques')]);
            this.kycVault = k.kyc_documents.data || [];
            this.securityCheques = c.security_cheques.data || [];
        },
        async verifyKyc(id, status) {
            await this.api(`/api/admin/kyc-vault/${id}/verify`, { method: 'PUT', body: JSON.stringify({ verification_status: status }) });
            this.notify(`KYC marked ${status}`);
            await this.loadKycAndCheques();
        },
        async loadAdminSubsidies() {
            const d = await this.api('/api/admin/subsidies');
            this.subsidyProjects = d.projects.data || [];
        },

        // Tele-Sales
        async loadTsLeads() {
            const qs = new URLSearchParams(this.tsFilters).toString();
            const d = await this.api(`/api/tele-sales/leads?${qs}`);
            this.tsLeads = d.leads.data || [];
        },
        async loadTsFollowUps() {
            const d = await this.api('/api/tele-sales/follow-ups');
            this.tsFollowUps = d.follow_ups.data || [];
        },
        openQuoteModal(lead) {
            this.quoteModal = { open: true, lead, rate: 55000, statesubsidy: 'Yes', centralsubsidy: 'Yes', tataKit: 'No', result: null };
        },
        async submitQuoteModal(isOnSite = false) {
            const l = this.quoteModal.lead;
            const endpoint = isOnSite ? `/api/sales-executive/leads/${l.id}/quotation` : `/api/tele-sales/leads/${l.id}/quotation`;
            const d = await this.api(endpoint, {
                method: 'POST',
                body: JSON.stringify({
                    rate: this.quoteModal.rate,
                    statesubsidy: this.quoteModal.statesubsidy,
                    centralsubsidy: this.quoteModal.centralsubsidy,
                    tataKit: this.quoteModal.tataKit
                })
            });
            this.quoteModal.result = d;
            this.notify('PDF Quotation generated!');
        },
        async openAssignModal(lead) {
            const date = new Date().toISOString().slice(0,10);
            const d = await this.api(`/api/tele-sales/sales-executives/available?pincode=${lead.pincode}&visit_date=${date}`);
            this.assignModal = {
                open: true,
                lead,
                executives: d.sales_executives || [],
                sales_executive_id: d.sales_executives?.[0]?.id || '',
                visit_scheduled_date: date,
                visit_slot: '10:00 AM - 01:00 PM'
            };
        },
        async submitAssignVisit() {
            const m = this.assignModal;
            await this.api(`/api/tele-sales/leads/${m.lead.id}/assign-visit`, {
                method: 'POST',
                body: JSON.stringify({
                    sales_executive_id: m.sales_executive_id,
                    visit_scheduled_date: m.visit_scheduled_date,
                    visit_slot: m.visit_slot
                })
            });
            this.assignModal.open = false;
            this.notify('Visit assigned & FCM notification sent!');
            await this.loadTsLeads();
        },

        // Sales Exec
        async loadSalesVisits() {
            const d = await this.api('/api/sales-executive/visits');
            this.seVisitsGrouped = d.grouped_by_pincode || [];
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
            await this.api(`/api/sales-executive/leads/${this.selfieModal.lead.id}/site-selfie`, { method: 'POST', body: fd });
            this.selfieModal.open = false;
            this.notify('GPS Selfie captured and stamped!');
            await this.loadSalesVisits();
        },
        openRevertModal(lead) {
            this.revertModal = { open: true, lead, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' };
        },
        async submitRevert() {
            await this.api(`/api/sales-executive/leads/${this.revertModal.lead.id}/revert`, {
                method: 'POST',
                body: JSON.stringify({
                    callback_date: this.revertModal.callback_date,
                    reason: this.revertModal.reason,
                    remarks: this.revertModal.remarks
                })
            });
            this.revertModal.open = false;
            this.notify('Lead reverted to Tele-Sales');
            await this.loadSalesVisits();
        },
        openInstallModal(lead) {
            this.installModal.lead = lead;
            this.installModal.sanctioned_load_kw = lead.capacity_kw;
            this.installModal.open = true;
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
            const canvas = this.$refs.sigCanvas;
            if (canvas) {
                fd.set('consumer_signature_base64', canvas.toDataURL('image/png'));
            }
            const d = await this.api(`/api/sales-executive/leads/${this.installModal.lead.id}/proceed-to-installation`, { method: 'POST', body: fd });
            this.installModal.open = false;
            this.notify(`Project ${d.project.custom_id} created and pushed to Installers!`);
            await this.loadSalesVisits();
        },

        // Documentator & Subsidy
        async loadDocProjects() {
            const d = await this.api('/api/documentator/projects');
            this.docProjects = d.projects.data || [];
        },
        async submitDocUpload(e, projectId) {
            const fd = new FormData(e.target);
            await this.api(`/api/documentator/projects/${projectId}/documents`, { method: 'POST', body: fd });
            this.notify('Document uploaded!');
            e.target.reset();
            await this.loadDocProjects();
        },
        async forwardToSubsidy(projectId) {
            await this.api(`/api/documentator/projects/${projectId}/forward-subsidy`, { method: 'POST' });
            this.notify('Project forwarded to Subsidy Team!');
            await this.loadDocProjects();
        },
        async loadSubProjects() {
            const d = await this.api('/api/subsidy/projects');
            this.subProjects = d.projects.data || [];
        },
        async updateSubsidy(projectId, portalType, status, refId) {
            await this.api(`/api/subsidy/projects/${projectId}/${portalType}`, {
                method: 'PUT',
                body: JSON.stringify({ current_status: status, portal_reference_id: refId })
            });
            this.notify(`${portalType.toUpperCase()} subsidy updated to ${status}`);
            await this.loadSubProjects();
        },
        async closeSubsidyProject(projectId) {
            await this.api(`/api/subsidy/projects/${projectId}/close`, { method: 'POST' });
            this.notify('Project closed after dual subsidy disbursement!');
            await this.loadSubProjects();
        }
    };
}
</script>
@endsection
