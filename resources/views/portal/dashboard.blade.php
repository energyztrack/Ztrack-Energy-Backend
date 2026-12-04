@extends('layouts.portal')

@section('title', 'Ztrack Energy — Operations Portal')

@section('content')
@php $isAdminLevel = in_array($effectiveRole, ['super_admin', 'admin'], true); @endphp
<div class="min-h-screen flex bg-slate-100" x-data="ztrackPortal('{{ $apiToken }}', '{{ $effectiveRole }}', '{{ $defaultTab }}', {{ isset($focusLeadId) && $focusLeadId ? (int) $focusLeadId : 'null' }}, {{ isset($focusProjectId) && $focusProjectId ? (int) $focusProjectId : 'null' }}, {{ $user->isSupervisor() ? 'true' : 'false' }}, {{ (int) $user->id }})">
    <!-- Sidebar -->
    <aside class="w-64 bg-slate-900 text-slate-100 flex-shrink-0 hidden md:flex flex-col">
        <div class="p-5 border-b border-slate-800 flex items-center gap-3">
            <img src="{{ asset('images/ztrack_logo.png') }}" alt="Ztrack Energy Logo" class="w-[42px] h-[42px] rounded-[10px] bg-white p-0.5 object-contain shrink-0">
            <div>
                <div class="font-bold text-sm">Ztrack Energy</div>
                <div class="text-[11px] text-amber-400 uppercase tracking-wider">
                    {{ str_replace('_', ' ', $effectiveRole) }}
                    @if ($effectiveRole === 'manager')
                        &bull; Installers Supervisor
                    @elseif ($user->isSupervisor() && in_array($effectiveRole, ['tele_sales', 'sales_executive', 'documentator', 'subsidy_team', 'collection_team'], true))
                        &bull; Supervisor
                    @endif
                </div>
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
                <button @click="switchTab('admin_website_data')" :class="tab==='admin_website_data' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Website Form Data</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="adminWebsiteCounts.unclaimed"></span>
                </button>
                <button @click="switchTab('admin_projects')" :class="tab==='admin_projects' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Projects &amp; Assignments</button>
                <button @click="switchTab('admin_quotations')" :class="tab==='admin_quotations' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Quotations Browser</button>
                <button @click="switchTab('admin_kyc')" :class="tab==='admin_kyc' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">KYC Document Vault</button>
                <button @click="switchTab('admin_subsidies')" :class="tab==='admin_subsidies' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Subsidy Overview</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'tele_sales')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Tele-Sales</div>
                <button @click="switchTab('telesales_website_data')" :class="tab==='telesales_website_data' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Data from Website</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="tsWebsiteCounts.unclaimed"></span>
                </button>
                <button @click="tsTab = 'current'; switchTab('telesales_leads')" :class="tab==='telesales_leads' && tsTab==='current' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Lead Queue &amp; Visits</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="tsCounts.current"></span>
                </button>
                <button @click="switchTab('telesales_followups')" :class="tab==='telesales_followups' || (tab==='telesales_leads' && tsTab==='follow_up') ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Follow-Ups Queue</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="tsCounts.follow_up"></span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'sales_executive')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Sales Executive</div>
                <button @click="switchTab('sales_visits')" :class="tab==='sales_visits' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Assigned Site Visits</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="seCounts.assigned"></span>
                </button>
                <button @click="switchTab('sales_followups')" :class="tab==='sales_followups' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Follow-Ups History</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="seCounts.follow_up"></span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'manager')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Operations Manager</div>
                <button @click="switchTab('manager_projects')" :class="tab==='manager_projects' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Manager Queue</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300" x-text="managerCounts.pending"></span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'documentator')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Documentation</div>
                <button @click="switchTab('doc_incoming')" :class="tab==='doc_incoming' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Documentator Desk</button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'subsidy_team')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Subsidy Team</div>
                <button @click="switchTab('subsidy_queue')" :class="tab==='subsidy_queue' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full text-left px-3 py-2 rounded-xl transition">Dual Subsidy Tracker</button>
            @endif

            @if ($isAdminLevel)
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Collection Oversight</div>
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
                <img src="{{ asset('images/ztrack_logo.png') }}" alt="Ztrack Energy Logo" class="md:hidden w-[42px] h-[42px] rounded-[10px] object-contain shrink-0">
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

        <main class="flex-1 p-4 sm:p-6 overflow-y-auto">
            @if ($isAdminLevel)
                @include('portal.partials.admin')
            @endif
            @if ($isAdminLevel || $effectiveRole === 'tele_sales')
                @include('portal.partials.telesales')
            @endif
            @if ($isAdminLevel || $effectiveRole === 'sales_executive')
                @include('portal.partials.sales_executive')
            @endif
            @if ($isAdminLevel || $effectiveRole === 'manager')
                @include('portal.partials.manager')
            @endif
            @include('portal.partials.operations')
        </main>
    </div>

    <div x-show="toast.show" x-cloak class="fixed top-4 right-4 z-[60] max-w-md shadow-lg p-3.5 rounded-xl text-sm font-medium flex items-center justify-between"
         :class="toast.type === 'error' ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200'">
        <span x-text="toast.message"></span>
        <button @click="toast.show = false" class="text-xs font-bold ml-4">&times;</button>
    </div>

    @if ($isAdminLevel || in_array($effectiveRole, ['tele_sales', 'sales_executive'], true))
    <!-- Shared Quotation Modal (Tele-Sales & Sales Executive) -->
    <div x-show="quoteModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
            <div class="flex justify-between items-center">
                <div>
                    <h3 class="font-bold text-lg">Generate Solar Quotation</h3>
                    <p class="text-xs text-slate-500" x-show="quoteModal.lead" x-text="(quoteModal.lead?.reference_no || '') + ' — ' + (quoteModal.lead?.consumer_name || '')"></p>
                </div>
                <button type="button" @click="quoteModal.open=false" class="text-slate-400 hover:text-slate-600 font-bold text-xl leading-none">&times;</button>
            </div>
            <div x-show="quoteModal.error" x-cloak class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium" x-text="quoteModal.error"></div>
            <div class="grid grid-cols-2 gap-3 text-sm">
                <div><label class="text-xs font-semibold">Capacity (kW)</label><input type="number" step="0.5" min="0.5" x-model="quoteModal.capacity" @input="syncQuoteDefaults()" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">Panel Wp</label><input type="number" min="100" x-model="quoteModal.panel_capacity_wp" @input="syncQuoteDefaults()" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">No. of Modules</label><input type="number" min="1" x-model="quoteModal.no_of_modules" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">Inverter Capacity</label><input type="text" x-model="quoteModal.inverter_capacity" placeholder="e.g., 3 kW" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">Rate / kW (Rs.)</label><input type="number" min="1" x-model="quoteModal.rate" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">State (Subsidy Scheme)</label><select x-model="quoteModal.state" class="w-full border rounded-xl px-3 py-2"><option value="Delhi">Delhi (Rs. 1,56,000)</option><option value="UP">Uttar Pradesh (Rs. 1,08,000)</option><template x-if="quoteModal.state && !['Delhi','UP'].includes(quoteModal.state)"><option :value="quoteModal.state" x-text="quoteModal.state"></option></template></select></div>
                <div><label class="text-xs font-semibold">Tata Kit</label><select x-model="quoteModal.tataKit" class="w-full border rounded-xl px-3 py-2"><option>No</option><option>Yes</option></select></div>
                <div><label class="text-xs font-semibold">Central Subsidy</label><select x-model="quoteModal.centralsubsidy" class="w-full border rounded-xl px-3 py-2"><option>Yes</option><option>No</option></select></div>
                <div><label class="text-xs font-semibold">State Subsidy</label><select x-model="quoteModal.statesubsidy" class="w-full border rounded-xl px-3 py-2"><option>Yes</option><option>No</option></select></div>
                <div><label class="text-xs font-semibold">Installation Charge (Rs.)</label><input type="number" min="0" x-model="quoteModal.installation_charge" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">Other Charge (Rs.)</label><input type="number" min="0" x-model="quoteModal.other_charge" class="w-full border rounded-xl px-3 py-2"></div>
            </div>
            <template x-if="quoteModal.result">
                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-xs space-y-2.5">
                    <div class="font-bold text-emerald-900">
                        Quotation <span class="font-mono" x-text="quoteModal.result.quote_number"></span> saved &amp; PDF ready!
                    </div>
                    <div class="text-emerald-800">
                        Net Payable: <strong x-text="'Rs. ' + (quoteModal.result.calculations?.net_payable ?? quoteModal.result.quotation?.net_payable ?? '-')"></strong>
                        <span x-show="quoteModal.result.calculations?.no_of_modules" x-text="' • ' + quoteModal.result.calculations.no_of_modules + ' Modules'"></span>
                        <span x-show="quoteModal.result.calculations?.inverter_capacity" x-text="' • Inverter: ' + quoteModal.result.calculations.inverter_capacity"></span>
                    </div>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <a :href="(quoteModal.result.quotation_id || quoteModal.result.quotation?.id) ? portalMediaUrl('quotation', quoteModal.result.quotation_id || quoteModal.result.quotation?.id) : (quoteModal.result.download_url || resolveMediaUrl(quoteModal.result.pdf_r2_url))" target="_blank" rel="noopener noreferrer"
                           class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold inline-flex items-center gap-1">
                            Download PDF
                        </a>
                        <a :href="quoteModal.result.whatsapp_share_url" target="_blank" rel="noopener noreferrer"
                           @click="markQuoteWhatsappShared(quoteModal.result.quotation_id || quoteModal.result.quotation?.id)"
                           class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold inline-flex items-center gap-1">
                            Share on WhatsApp
                        </a>
                    </div>
                </div>
            </template>
            <button type="button"
                    @click="submitQuoteModal(tab === 'sales_visits' || role === 'sales_executive')"
                    :disabled="quoteModal.submitting"
                    class="w-full py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:opacity-60 text-slate-950 font-bold text-sm">
                <span x-text="quoteModal.submitting ? 'Generating Ztrack PDF...' : 'Generate PDF Quotation'"></span>
            </button>
        </div>
    </div>
    @endif

    @stack('modals')
</div>

<script>
function ztrackPortal(apiToken, role, defaultTab, focusLeadId = null, focusProjectId = null, isSupervisor = false, currentUserId = null) {
    const portalSections = new Set([
        'admin_kpis', 'admin_employees', 'admin_inventory', 'admin_leads', 'admin_website_data', 'admin_projects',
        'admin_quotations', 'admin_kyc', 'admin_subsidies', 'admin_audit', 'admin_forms',
        'telesales_website_data', 'telesales_leads', 'telesales_followups', 'sales_visits', 'sales_followups',
        'manager_projects', 'doc_incoming', 'subsidy_queue', 'collection_queue', 'installer_notice'
    ]);
    const roleFallbackTab = {
        super_admin: 'admin_kpis',
        admin: 'admin_kpis',
        tele_sales: 'telesales_leads',
        sales_executive: 'sales_visits',
        manager: 'manager_projects',
        documentator: 'doc_incoming',
        subsidy_team: 'subsidy_queue'
    }[role] || 'installer_notice';
    const resolvedTab = portalSections.has(defaultTab) ? defaultTab : roleFallbackTab;
    const initialTsSubTab = ['current', 'new', 'follow_up', 'reverted_follow_up', 'visit_assigned', 'converted', 'all'].includes(defaultTab)
        ? defaultTab
        : 'current';

    return {
        token: apiToken,
        role: role,
        isSupervisor: Boolean(isSupervisor),
        currentUserId: currentUserId ? Number(currentUserId) : null,
        tab: resolvedTab,
        focusLeadId: focusLeadId,
        focusProjectId: focusProjectId,
        toast: { show: false, message: '', type: 'success' },
        supervisorMembers: [],
        supervisorAssignSelections: {},
        supervisorVisitDates: {},
        supervisorAssigningKey: '',
        forwardingLeadId: null,

        // Admin & Super Admin State
        kpis: null,
        occupancy: { sales_executives: [], installers: [], date: '' },
        employees: [],
        empForm: { name: '', email: '', phone: '', password: 'Ztrack@123', role: 'employee', sub_role: 'sales_executive', is_supervisor: false, pincodes_csv: '201301,110001', max_daily_visits: 5, pin_code: '' },
        editEmpModal: { open: false, saving: false, id: null, name: '', email: '', phone: '', password: '', role: 'employee', sub_role: 'sales_executive', is_supervisor: false, is_active: true, pincodes_csv: '', max_daily_visits: 5, pin_code: '', clear_pin: false },
        inventory: [],
        lowStockAlerts: [],
        invTransactions: [],
        invForm: { sku: '', item_name: '', category: 'solar_panel', panel_capacity_wp: 550, make_model: '', available_quantity: 20, low_stock_threshold: 10 },
        resupplyModal: { open: false, item: null, resupply_quantity: 10, supplier_invoice_no: '', remarks: '' },
        adminLeads: [],
        leadBucket: 'current',
        adminLeadFilters: { status: '', pincode: '' },
        adminWebsiteLeads: [],
        adminWebsiteAgents: [],
        adminWebsiteCounts: { total: 0, unclaimed: 0, occupied: 0, filtered_total: 0, showing_total: 0 },
        adminWebsiteFilters: { occupancy: 'all', tele_sales_id: '', date_from: '', date_to: '', pincode: '', search: '', from: '', to: '' },
        adminWebsiteExporting: false,
        adminProjects: [],
        assignProjectModal: { open: false, project: null, tele_sales_id: '', sales_executive_id: '', manager_id: '', installer_id: '', documentator_id: '', subsidy_team_id: '', collection_team_id: '' },
        projectDetailModal: { open: false, project: null, media: null, perms: {} },
        projectBucket: 'upcoming',
        adminProjectFilters: { status: '', search: '' },
        serialLookup: { query: '', loading: false, error: '', result: null },
        quotations: [],
        kycVault: [],
        subsidyProjects: [],
        auditLogs: [],
        formDefinitions: [],
        newFormDef: { form_name: 'site_assessment_form', field_key: '', field_label: '', field_type: 'text', is_required: false },

        // Pagination metadata + active query filters per section
        pagination: {
            employees: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            inventory: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            invTransactions: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            adminLeads: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            adminWebsiteData: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            adminProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            quotations: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            kycVault: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            subsidyProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            auditLogs: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            tsWebsiteData: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            tsLeads: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            tsFollowUps: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            seVisits: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            seFollowUps: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            managerProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            docProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            subProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
            collectionProjects: { current_page: 1, last_page: 1, total: 0, per_page: 25, queryParams: {} },
        },
        seFilters: { pincode: '', date: '' },

        // Tele-Sales State
        tsTab: initialTsSubTab,
        tsLeads: [],
        tsWebsiteLeads: [],
        tsWebsiteCounts: { total: 0, unclaimed: 0, occupied: 0, my_claimed: 0 },
        tsWebsiteFilters: { occupancy: 'all', pincode: '', search: '' },
        claimingWebsiteLeadId: null,
        tsFollowUps: [],
        tsCounts: { current: 0, follow_up: 0, visit_assigned: 0, converted: 0 },
        tsDetailModal: { open: false, lead: null, perms: {} },
        tsFollowUpModal: { open: false, lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' },
        tsFilters: { pincode: '', search: '', status: '' },
        directLeadModal: {
            open: false, submitting: false, error: '', errors: {},
            consumer_name: '', phone: '', address: '', city: '', state: 'Delhi', pincode: '',
            whatsapp_location_link: '', capacity_kw: 3, panel_capacity_wp: 550, connection_type: 'residential',
            system_type: 'On-Grid', property_type: 'RESIDENTIAL', follow_up_remarks: ''
        },
        quoteModal: {
            open: false, submitting: false, error: '', lead: null,
            capacity: '', panel_capacity_wp: 550, no_of_modules: 6, inverter_capacity: '3 kW',
            rate: 55000, state: 'Delhi', installation_charge: 0, other_charge: 0,
            statesubsidy: 'Yes', centralsubsidy: 'Yes', tataKit: 'No', result: null
        },

        // Sales Exec State
        seVisitsGrouped: [],
        seFollowUpLeads: [],
        seCounts: { assigned: 0, follow_up: 0 },
        seVisitPage: { active: false, loading: false, submitting: false, visit: null, has_site_assessment: false, has_vendor_agreement: false, perms: {} },
        assessmentFormDefs: [],

        // Operations Manager State
        managerTab: 'pending',
        managerFilters: { search: '', pincode: '' },
        managerCounts: { pending: 0, ongoing: 0, dispatched: 0, all: 0 },
        managerProjects: [],
        managerDetailPage: { active: false, loading: false, issuing: false, dispatching: false, data: null },
        managerInventoryRows: [{ inventory_item_id: '', quantity_used: 1 }],
        managerAvailableInstallers: [],
        managerSelectedInstallerId: '',
        managerDispatchRemarks: '',
        managerQuickInstallerSelections: {},
        managerQuickAssigningId: null,
        hoveredInstallerId: null,
        selfieModal: { open: false, lead: null, latitude: '28.5355', longitude: '77.3910' },
        revertModal: { open: false, lead: null, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' },
        installModal: {
            open: false, lead: null,
            latitude: '28.5355', longitude: '77.3910',
            site_consumer_name: '', site_phone: '', site_address: '', site_connection_type: 'residential',
            date_of_dev_done: new Date().toISOString().slice(0,10),
            client_name: '', ca_number: '', state_name: 'Delhi', location: '',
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
        docDetailPage: { active: false, loading: false, uploading: false, forwarding: false, project: null, perms: {}, compiledFileName: '', compiledFileSize: '' },
        subProjects: [],
        subEdits: {},
        collectionProjects: [],

        // Unified Inline Edit State
        editState: { kind: null, title: '', endpoint: '', method: 'PUT', fields: [], values: {}, files: {}, saving: false, after: null },

        isPortalAdmin() {
            return ['super_admin', 'admin'].includes(this.role);
        },

        canBeSupervisor(subRole) {
            return ['tele_sales', 'sales_executive', 'documentator', 'subsidy_team', 'collection_team'].includes(subRole);
        },

        isEditing(kind) {
            return this.editState.kind === kind;
        },

        cancelEdit() {
            this.editState = { kind: null, title: '', endpoint: '', method: 'PUT', fields: [], values: {}, files: {}, saving: false, after: null };
        },

        startEdit(kind, endpoint, fields, record = {}, after = null, method = 'PUT', title = 'Edit Details') {
            const values = {};
            const source = record || {};
            for (const f of fields) {
                if (f.type === 'file') continue;
                let raw = source[f.key];
                if (raw === undefined || raw === null) raw = f.default ?? '';
                if (f.type === 'date' && raw) {
                    raw = String(raw).slice(0, 10);
                } else if (f.type === 'datetime-local' && raw) {
                    raw = String(raw).replace(' ', 'T').slice(0, 16);
                }
                values[f.key] = raw;
            }
            this.editState = { kind, title, endpoint, method, fields, values, files: {}, saving: false, after };
        },

        async saveEdit() {
            if (this.editState.saving) return;
            const st = this.editState;
            st.saving = true;
            try {
                let res;
                if (st.method === 'POST') {
                    const fd = new FormData();
                    let fileCount = 0;
                    for (const [k, file] of Object.entries(st.files || {})) {
                        if (file) {
                            fd.append(k, file);
                            fileCount++;
                        }
                    }
                    if (fileCount === 0) {
                        this.notify('Please select at least one file to upload.', 'error');
                        return;
                    }
                    for (const [k, val] of Object.entries(st.values || {})) {
                        if (val !== undefined && val !== null && String(val).trim() !== '') {
                            fd.append(k, String(val));
                        }
                    }
                    res = await this.api(st.endpoint, { method: 'POST', body: fd });
                } else {
                    const payload = {};
                    const customFields = {};
                    let hasCustom = false;
                    for (const f of st.fields) {
                        if (f.type === 'file') continue;
                        let val = st.values[f.key];
                        if (f.type === 'number') {
                            val = (val === '' || val === null || val === undefined) ? null : Number(val);
                        } else if (val === '') {
                            val = null;
                        }
                        if (f.key.startsWith('cf__')) {
                            customFields[f.key.slice(4)] = val;
                            hasCustom = true;
                        } else {
                            payload[f.key] = val;
                        }
                    }
                    if (hasCustom) {
                        payload.custom_fields_json = customFields;
                    }
                    res = await this.api(st.endpoint, { method: st.method || 'PUT', body: JSON.stringify(payload) });
                }

                const afterFn = st.after;
                this.cancelEdit();
                this.notify('Changes saved successfully.');
                if (this.isPortalAdmin()) {
                    this.kpis = null;
                }
                if (typeof afterFn === 'function') {
                    await afterFn(res);
                }
            } finally {
                this.editState.saving = false;
            }
        },

        leadEditFields() {
            return [
                { key: 'consumer_name', label: 'Consumer Name', type: 'text' },
                { key: 'phone', label: 'Phone', type: 'text' },
                { key: 'ca_number', label: 'CA Number (Consumer Account No.)', type: 'text' },
                { key: 'pincode', label: 'Pincode', type: 'text' },
                { key: 'capacity_kw', label: 'Capacity (kW)', type: 'number' },
                { key: 'panel_capacity_wp', label: 'Panel Capacity (Wp)', type: 'number' },
                { key: 'connection_type', label: 'Connection Type', type: 'select', options: [
                    { value: 'residential', label: 'Residential' },
                    { value: 'commercial', label: 'Commercial' },
                    { value: 'rwa_society', label: 'RWA/Society' }
                ] },
                { key: 'whatsapp_location_link', label: 'WhatsApp Location Link', type: 'text', full: true },
                { key: 'address', label: 'Address', type: 'textarea', full: true },
                { key: 'remark', label: 'Website Remark', type: 'textarea', full: true },
                { key: 'next_follow_up_at', label: 'Next Follow-Up', type: 'datetime-local' },
                { key: 'follow_up_remarks', label: 'Follow-Up Remarks', type: 'textarea', full: true }
            ];
        },

        quotationEditFields() {
            return [
                { key: 'capacity', label: 'Capacity (kW)', type: 'number' },
                { key: 'panel_capacity_wp', label: 'Panel Wp', type: 'number' },
                { key: 'no_of_modules', label: 'No. of Modules', type: 'number' },
                { key: 'inverter_capacity', label: 'Inverter Capacity', type: 'text' },
                { key: 'rate', label: 'Rate (Rs./kW)', type: 'number' },
                { key: 'installation_charge', label: 'Installation Charge (Rs.)', type: 'number' },
                { key: 'other_charge', label: 'Other Charge (Rs.)', type: 'number' },
                { key: 'state', label: 'State', type: 'text' },
                { key: 'statesubsidy', label: 'State Subsidy', type: 'select', options: ['Yes', 'No'] },
                { key: 'centralsubsidy', label: 'Central Subsidy', type: 'select', options: ['Yes', 'No'] },
                { key: 'tataKit', label: 'Tata Kit', type: 'select', options: ['No', 'Yes'] }
            ];
        },

        normalizeQuoteRecord(q) {
            if (!q) return {};
            const calc = q.calculations_json || {};
            return {
                ...q,
                capacity: q.capacity ?? q.capacity_kw,
                installation_charge: q.installation_charge ?? calc.installation_charge ?? 0,
                other_charge: q.other_charge ?? calc.other_charge ?? 0,
                statesubsidy: q.statesubsidy ?? calc.statesubsidy ?? (Number(q.state_subsidy_est || 0) > 0 ? 'Yes' : 'No'),
                centralsubsidy: q.centralsubsidy ?? calc.centralsubsidy ?? (Number(q.central_subsidy_est || 0) > 0 ? 'Yes' : 'No'),
                tataKit: q.tataKit ?? calc.tataKit ?? calc.tata_kit_selected ?? 'No'
            };
        },

        assessmentEditFields() {
            const fields = [
                { key: 'site_consumer_name', label: 'Verified Consumer Name', type: 'text' },
                { key: 'site_phone', label: 'Verified Phone', type: 'text' },
                { key: 'site_address', label: 'Verified Address', type: 'textarea', full: true },
                { key: 'site_connection_type', label: 'Verified Connection Type', type: 'select', options: [
                    { value: 'residential', label: 'Residential' },
                    { value: 'commercial', label: 'Commercial' },
                    { value: 'rwa_society', label: 'RWA/Society' }
                ] },
                { key: 'date_of_dev_done', label: 'Date of Dev Done', type: 'date' },
                { key: 'client_name', label: 'Client Name', type: 'text' },
                { key: 'ca_number', label: 'CA Number (Consumer Account No.)', type: 'text' },
                { key: 'state_name', label: 'State Name', type: 'text' },
                { key: 'location', label: 'Location', type: 'text' },
                { key: 'roof_type', label: 'Roof Type', type: 'text' },
                { key: 'no_of_floors', label: 'Floors', type: 'number' },
                { key: 'project_capacity', label: 'Project Capacity (kW)', type: 'number' },
                { key: 'no_of_modules', label: 'No. of Modules', type: 'number' },
                { key: 'module_wp', label: 'Module Wp', type: 'number' },
                { key: 'module_make', label: 'Module Make', type: 'text' },
                { key: 'inverter_capacity', label: 'Inverter Capacity', type: 'text' },
                { key: 'inverter_make', label: 'Inverter Make', type: 'text' },
                { key: 'rcc_slab_thickness', label: 'RCC Slab Thickness', type: 'text' },
                { key: 'ac_cable_length', label: 'AC Cable Length', type: 'text' },
                { key: 'dc_cable_length', label: 'DC Cable Length', type: 'text' },
                { key: 'conduit_length', label: 'Conduit Length', type: 'text' },
                { key: 'earthing_cable_length', label: 'Earthing Cable Length', type: 'text' },
                { key: 'la_cable_length', label: 'LA Cable Length', type: 'text' },
                { key: 'existing_battery_dg', label: 'Existing Battery/DG', type: 'text' },
                { key: 'metallic_shed_tilt', label: 'Metallic Shed Tilt', type: 'text' },
                { key: 'shed_structure_type', label: 'Shed Structure Type', type: 'text' },
                { key: 'shed_tilt_direction', label: 'Shed Tilt Direction', type: 'text' },
                { key: 'structure_type_rcc', label: 'Structure Type (RCC)', type: 'text' },
                { key: 'overhang_possibility', label: 'Overhang Possibility', type: 'text' },
                { key: 'structure_height', label: 'Structure Height', type: 'text' },
                { key: 'solar_consultant', label: 'Solar Consultant', type: 'text' },
                { key: 'project_coordinator', label: 'Project Coordinator', type: 'text' },
                { key: 'remark_details', label: 'Remark Details', type: 'textarea', full: true }
            ];
            for (const def of (this.assessmentFormDefs || [])) {
                fields.push({ key: 'cf__' + def.field_key, label: def.field_label, type: 'text' });
            }
            return fields;
        },

        flattenAssessmentRecord(form, lead = null) {
            const f = form || {};
            const onsite = f.onsite_consumer_json || {};
            const cf = f.custom_fields_json || lead?.custom_fields_json || {};
            const out = {
                ...f,
                ca_number: f.ca_number || lead?.ca_number || '',
                site_consumer_name: onsite.site_consumer_name || lead?.consumer_name || '',
                site_phone: onsite.site_phone || lead?.phone || '',
                site_address: onsite.site_address || lead?.address || '',
                site_connection_type: onsite.site_connection_type || lead?.connection_type || 'residential',
            };
            for (const [k, v] of Object.entries(cf || {})) {
                out['cf__' + k] = v;
            }
            return out;
        },

        subsidyEditFields(allowed = []) {
            const statusOpts = [
                { value: 'not_processed', label: 'Not Processed' },
                { value: 'pending', label: 'Pending' },
                { value: 'in_progress', label: 'In Progress' },
                { value: 'disbursed', label: 'Subsidy Disbursed' },
                { value: 'subsidy_reimbursed', label: 'Subsidy Reimbursed' },
                { value: 'received', label: 'Received' }
            ];
            const catalog = [
                { key: 'central_app_no', label: 'Central Application No.', type: 'text' },
                { key: 'central_subsidy_status', label: 'Central Status', type: 'select', options: statusOpts },
                { key: 'central_portal_stage', label: 'Central Portal Stage', type: 'text' },
                { key: 'central_expected_amount', label: 'Central Expected (Rs.)', type: 'number' },
                { key: 'central_disbursed_amount', label: 'Central Disbursed (Rs.)', type: 'number' },
                { key: 'central_received_amount', label: 'Central Received (Rs.)', type: 'number' },
                { key: 'state_app_no', label: 'State Application No.', type: 'text' },
                { key: 'state_subsidy_status', label: 'State Status', type: 'select', options: statusOpts },
                { key: 'state_portal_stage', label: 'State Portal Stage', type: 'text' },
                { key: 'state_expected_amount', label: 'State Expected (Rs.)', type: 'number' },
                { key: 'state_disbursed_amount', label: 'State Disbursed (Rs.)', type: 'number' },
                { key: 'state_received_amount', label: 'State Received (Rs.)', type: 'number' },
                { key: 'collection_remarks', label: 'Collection Remarks', type: 'textarea', full: true }
            ];
            if (!allowed || allowed.length === 0) return catalog;
            const set = new Set(allowed);
            return catalog.filter(f => set.has(f.key));
        },

        serialEditFields() {
            return [
                { key: 'serial_number', label: 'Serial Number', type: 'text' },
                { key: 'quantity_used', label: 'Quantity Used', type: 'number' },
                { key: 'make_and_type', label: 'Make & Type', type: 'text' }
            ];
        },

        documentEditFields(slots = []) {
            const meta = {
                aadhaar_front: { label: 'Aadhaar Front (Image)', accept: 'image/*' },
                aadhaar_back: { label: 'Aadhaar Back (Image)', accept: 'image/*' },
                pan_front: { label: 'PAN Front (Image)', accept: 'image/*' },
                cancelled_cheque_image: { label: 'Cancelled Cheque (Image)', accept: 'image/*' },
                installation_site_image: { label: 'Installation Site (Image)', accept: 'image/*' },
                consumer_signature_image: { label: 'Consumer Signature (Image)', accept: 'image/*' },
                electricity_bill_pdf: { label: 'Electricity Bill (PDF/Image)', accept: '.pdf,image/*' },
                vendor_customer_agreement_pdf: { label: 'Vendor-Customer Agreement (PDF/Image)', accept: '.pdf,image/*' },
                documentator_compiled_pdf: { label: 'Compiled Compliance PDF (PDF)', accept: 'application/pdf' },
                notary_document_pdf: { label: 'Notary Document (PDF/Image)', accept: '.pdf,image/*' }
            };
            const fields = slots.filter(s => meta[s]).map(s => ({
                key: s,
                label: meta[s].label,
                type: 'file',
                accept: meta[s].accept
            }));
            fields.push({ key: 'remarks', label: 'Replacement Remarks (Optional)', type: 'text', full: true });
            return fields;
        },

        async confirmDeleteSerial(projectId, serial) {
            if (!confirm(`Delete equipment serial "${serial.serial_number}" and restock ${serial.quantity_used || 1} unit(s)?`)) return;
            await this.api(`/api/projects/${projectId}/equipment-serials/${serial.id}`, { method: 'DELETE' });
            this.notify('Equipment serial deleted and inventory restocked.');
            if (this.isPortalAdmin()) this.kpis = null;
            if (this.projectDetailModal.open && this.projectDetailModal.project?.id === projectId) {
                await this.openAdminProject(projectId);
            }
        },

        notify(message, type = 'success') {
            this.toast = { show: true, message, type };
            setTimeout(() => { this.toast.show = false; }, 5000);
        },

        copyText(text, label = 'Copied') {
            if (!text) return;
            navigator.clipboard?.writeText(String(text));
            this.notify(`${label}: ${text}`);
        },

        formatDate(val) {
            if (!val) return '';
            return String(val).slice(0, 10);
        },

        formatDateTime(val) {
            if (!val) return '';
            const s = String(val).replace('T', ' ');
            return s.slice(0, 16);
        },

        canAssignVisit(lead) {
            if (!lead) return false;
            const stage = String(lead.current_stage || '').toLowerCase();
            return ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up'].includes(stage);
        },

        subsidyStatusLabel(status) {
            switch (status) {
                case 'pending': return 'Pending';
                case 'in_progress': return 'In Progress';
                case 'disbursed':
                case 'subsidy_disbursed': return 'Subsidy Disbursed';
                case 'subsidy_reimbursed': return 'Subsidy Reimbursed';
                case 'received': return 'Received';
                default: return 'Not Processed';
            }
        },

        subsidyStatusBadgeClass(status) {
            switch (status) {
                case 'pending': return 'bg-amber-100 text-amber-800';
                case 'in_progress': return 'bg-blue-100 text-blue-800';
                case 'disbursed':
                case 'subsidy_disbursed':
                case 'subsidy_reimbursed':
                case 'received': return 'bg-emerald-100 text-emerald-800';
                default: return 'bg-slate-200 text-slate-700';
            }
        },

        portalMediaUrl(type, id, inline = true) {
            if (!type || !id) return '';
            return '/portal/media/' + encodeURIComponent(type) + '/' + encodeURIComponent(id) + (inline ? '?inline=1' : '?inline=0');
        },

        resolveMediaUrl(url) {
            if (!url) return '';
            const raw = String(url).trim();
            if (raw.startsWith('http://') || raw.startsWith('https://')) {
                return raw;
            }
            return raw.startsWith('/') ? raw : '/' + raw;
        },

        canViewConsumerLocationLink() {
            return ['super_admin', 'admin', 'sales_executive', 'installer', 'collection_team'].includes(this.role);
        },

        resolveLocationUrl(rawUrl) {
            if (!rawUrl) return '';
            const raw = String(rawUrl).trim();
            if (!raw) return '';
            if (raw.startsWith('http://') || raw.startsWith('https://')) {
                return raw;
            }
            return 'https://' + raw;
        },

        sanitizeErrorMessage(status, json = null, err = null) {
            if (!status) {
                return 'Unable to reach server. Please check your internet connection and try again.';
            }
            if (status === 401 || status === 419) {
                return 'Your session has expired. Please sign in again.';
            }
            if (status >= 500) {
                return 'Something went wrong on our end. Please try again in a moment.';
            }

            const techPattern = /(SQLSTATE|PDOException|QueryException|DioException|SocketException|HttpException|Stack\s*trace|Internal Server Error|<!doctype|<html|\bHTTP\s*[45]\d{2}\b|\bError\s*[45]\d{2}\b|Too Many Attempts)/i;
            const cleanText = (val) => {
                if (typeof val !== 'string') return '';
                const t = val
                    .replace(/<[^>]*>/g, ' ')
                    .replace(/\s+/g, ' ')
                    .replace(/^(?:Error|HTTP)\s*\d{3}\s*[:\-–]\s*/i, '')
                    .replace(/\s*\(and \d+ more errors?\)\.?$/i, '')
                    .trim();
                if (!t || techPattern.test(t)) return '';
                return t;
            };

            const validationErrors = (json && typeof json.errors === 'object' && json.errors !== null) ? json.errors : {};
            const firstFieldMsg = cleanText(Object.values(validationErrors).flat().find(Boolean));
            const rawMsg = (json && json.message && json.message !== 'The given data was invalid.') ? json.message : '';
            const cleanMsg = cleanText(rawMsg);

            if (status === 422) {
                return firstFieldMsg || cleanMsg || 'Please check the entered details and try again.';
            }
            if (status === 403) {
                if (cleanMsg && /deactivated|assigned to another/i.test(cleanMsg)) {
                    return cleanMsg;
                }
                return 'You do not have permission to perform this action.';
            }
            if (status === 404) {
                return 'The requested record could not be found.';
            }
            if (status === 429) {
                return cleanMsg || 'Too many requests. Please wait a moment and try again.';
            }

            return firstFieldMsg || cleanMsg || 'Unable to process your request. Please try again.';
        },

        async api(url, options = {}) {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(this.token ? { 'Authorization': `Bearer ${this.token}` } : {}),
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                ...(options.headers || {})
            };
            if (!(options.body instanceof FormData) && options.body && !headers['Content-Type']) {
                headers['Content-Type'] = 'application/json';
            }
            let res;
            try {
                res = await fetch(url, {
                    credentials: 'same-origin',
                    ...options,
                    headers
                });
            } catch (networkErr) {
                const msg = this.sanitizeErrorMessage(0, null, networkErr);
                this.notify(msg, 'error');
                const err = new Error(msg);
                err.status = 0;
                err.errors = {};
                throw err;
            }
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.status === false) {
                const validationErrors = (json && typeof json.errors === 'object' && json.errors !== null) ? json.errors : {};
                const msg = this.sanitizeErrorMessage(res.status, json);
                this.notify(msg, 'error');
                if ((res.status === 401 || res.status === 419) && !this._sessionRedirecting) {
                    this._sessionRedirecting = true;
                    setTimeout(() => { window.location.assign('/login'); }, 900);
                }
                const err = new Error(msg);
                err.status = res.status;
                err.errors = validationErrors;
                err.payload = json;
                throw err;
            }
            return {
                status: json.status ?? true,
                message: json.message ?? '',
                data: (json.data !== undefined && json.data !== null) ? json.data : json
            };
        },

        cleanQueryParams(raw = {}) {
            const clean = {};
            for (const [k, v] of Object.entries(raw)) {
                if (v !== undefined && v !== null && String(v).trim() !== '') {
                    clean[k] = String(v).trim();
                }
            }
            return clean;
        },

        setPageMeta(key, paginator, queryParams = {}) {
            this.pagination[key] = {
                current_page: Number(paginator?.current_page || 1),
                last_page: Math.max(1, Number(paginator?.last_page || 1)),
                total: Number(paginator?.total || 0),
                per_page: Number(paginator?.per_page || 25),
                prev_page_url: paginator?.prev_page_url || null,
                next_page_url: paginator?.next_page_url || null,
                queryParams: this.cleanQueryParams(queryParams),
            };
        },

        buildPageHref(key, targetPage) {
            const meta = this.pagination[key] || { queryParams: {} };
            const pageNum = Math.max(1, Math.min(Number(targetPage || 1), Number(meta.last_page || 1)));
            const params = new URLSearchParams();
            const active = meta.queryParams || {};
            for (const [k, v] of Object.entries(active)) {
                if (v !== undefined && v !== null && String(v) !== '') {
                    params.set(k, String(v));
                }
            }
            params.set('page', String(pageNum));
            return `${window.location.pathname}?${params.toString()}`;
        },

        syncBrowserQuery(queryParams = {}, page = 1) {
            if (!window.history?.replaceState) return;
            const params = new URLSearchParams(this.cleanQueryParams({ ...queryParams, page }));
            const qs = params.toString();
            window.history.replaceState({}, '', qs ? `${window.location.pathname}?${qs}` : window.location.pathname);
        },

        async init() {
            const urlParams = new URLSearchParams(window.location.search);
            const initialPage = Math.max(1, parseInt(urlParams.get('page') || '1', 10) || 1);
            if (urlParams.get('tab') && ['current', 'new', 'follow_up', 'reverted_follow_up', 'visit_assigned', 'converted', 'all'].includes(urlParams.get('tab'))) {
                this.tsTab = urlParams.get('tab');
            }
            if (urlParams.has('pincode')) {
                this.tsFilters.pincode = urlParams.get('pincode') || '';
                this.adminLeadFilters.pincode = urlParams.get('pincode') || '';
                this.seFilters.pincode = urlParams.get('pincode') || '';
            }
            if (urlParams.has('search')) {
                this.tsFilters.search = urlParams.get('search') || '';
                this.adminProjectFilters.search = urlParams.get('search') || '';
            }
            if (urlParams.has('status')) {
                this.tsFilters.status = urlParams.get('status') || '';
                this.adminLeadFilters.status = urlParams.get('status') || '';
                this.adminProjectFilters.status = urlParams.get('status') || '';
            }
            if (urlParams.get('bucket')) {
                if (this.tab === 'admin_leads') this.leadBucket = urlParams.get('bucket');
                if (this.tab === 'admin_projects') this.projectBucket = urlParams.get('bucket');
            }
            if (urlParams.has('date')) {
                this.seFilters.date = urlParams.get('date') || '';
            }

            window.addEventListener('popstate', () => {
                if (this.tab === 'doc_incoming' && window.location.pathname === '/documentator/projects') {
                    this.docDetailPage.active = false;
                } else if (this.tab === 'manager_projects' && window.location.pathname === '/manager/projects') {
                    this.managerDetailPage.active = false;
                } else if (this.tab === 'sales_visits' && window.location.pathname === '/executive/visits') {
                    this.seVisitPage.active = false;
                }
            });
            await this.switchTab(this.tab, initialPage);
            if (this.focusLeadId) {
                if (this.tab === 'telesales_leads') {
                    await this.openTsLeadDetail(this.focusLeadId);
                } else if (this.tab === 'sales_visits') {
                    await this.openSeVisitPage(this.focusLeadId, false);
                }
            }
            if (this.focusProjectId && this.tab === 'manager_projects') {
                await this.openManagerProjectDetail(this.focusProjectId, false);
            }
            if (this.focusProjectId && this.tab === 'doc_incoming') {
                await this.openDocProjectDetail(this.focusProjectId, false);
            }
            if (this.focusProjectId && this.tab === 'admin_projects') {
                await this.openAdminProject(this.focusProjectId);
            }
        },

        async switchTab(nextTab, initialPage = 1) {
            this.tab = nextTab;
            if (nextTab !== 'sales_visits') this.seVisitPage.active = false;
            if (nextTab !== 'manager_projects') this.managerDetailPage.active = false;
            if (nextTab !== 'doc_incoming') this.docDetailPage.active = false;
            if (nextTab === 'admin_kpis') await this.loadAdminKpis();
            if (nextTab === 'admin_employees') await this.loadEmployees(initialPage);
            if (nextTab === 'admin_inventory') await this.loadInventory(initialPage, 1);
            if (nextTab === 'admin_leads') await this.loadAdminLeads(initialPage);
            if (nextTab === 'admin_website_data') await this.loadAdminWebsiteData(initialPage);
            if (nextTab === 'admin_projects') await this.loadAdminProjects(initialPage);
            if (nextTab === 'admin_quotations') await this.loadQuotations(initialPage);
            if (nextTab === 'admin_kyc') await this.loadKycVault(initialPage);
            if (nextTab === 'admin_subsidies') await this.loadAdminSubsidies(initialPage);
            if (nextTab === 'admin_audit') await this.loadAuditLogs(initialPage);
            if (nextTab === 'admin_forms') await this.loadFormDefinitions();
            if (nextTab === 'telesales_website_data') await this.loadTsWebsiteData(initialPage);
            if (nextTab === 'telesales_leads') await this.loadTsLeads(initialPage);
            if (nextTab === 'telesales_followups') await this.loadTsFollowUps(initialPage);
            if (nextTab === 'sales_visits') await this.loadSalesVisits(initialPage);
            if (nextTab === 'sales_followups') await this.loadSalesFollowUps(initialPage);
            if (nextTab === 'manager_projects') await this.loadManagerProjects(initialPage);
            if (nextTab === 'doc_incoming') await this.loadDocProjects(initialPage);
            if (nextTab === 'subsidy_queue') await this.loadSubProjects(initialPage);
            if (nextTab === 'collection_queue') await this.loadCollectionProjects(initialPage);
            if (this.isSupervisor) await this.loadSupervisorMembers();
        },

        async loadSupervisorMembers(subRoleOverride = null) {
            if (!this.isSupervisor && !['super_admin', 'admin'].includes(this.role)) return;
            try {
                const qs = subRoleOverride ? `?sub_role=${encodeURIComponent(subRoleOverride)}` : '';
                const d = await this.api(`/api/supervisor/members${qs}`);
                this.supervisorMembers = d.data?.members || [];
            } catch (_) {
                this.supervisorMembers = [];
            }
        },
        async supervisorAssignProject(projectId, memberId, key = null) {
            const targetId = memberId || this.supervisorAssignSelections[key || `proj_${projectId}`];
            if (!targetId) {
                this.notify('Select a team member first.', 'error');
                return;
            }
            const lockKey = key || `proj_${projectId}`;
            this.supervisorAssigningKey = lockKey;
            try {
                const res = await this.api(`/api/supervisor/projects/${projectId}/assign-member`, {
                    method: 'POST',
                    body: JSON.stringify({ member_id: Number(targetId) })
                });
                this.notify(res.message || 'Project assigned to team member.');
                await Promise.all([
                    this.loadSupervisorMembers(),
                    this.tab === 'manager_projects' ? this.loadManagerProjects(this.pagination.managerProjects.current_page) : Promise.resolve(),
                    this.tab === 'doc_incoming' ? this.loadDocProjects(this.pagination.docProjects.current_page) : Promise.resolve(),
                    this.tab === 'doc_incoming' && this.docDetailPage.active && this.docDetailPage.project?.id === projectId ? this.openDocProjectDetail(projectId, false) : Promise.resolve(),
                    this.tab === 'subsidy_queue' ? this.loadSubProjects(this.pagination.subProjects.current_page) : Promise.resolve(),
                ]);
            } finally {
                this.supervisorAssigningKey = '';
            }
        },
        async supervisorAssignLead(leadId, memberId, key = null, visitDate = null) {
            const targetId = memberId || this.supervisorAssignSelections[key || `lead_${leadId}`];
            if (!targetId) {
                this.notify('Select a team member first.', 'error');
                return;
            }
            const lockKey = key || `lead_${leadId}`;
            this.supervisorAssigningKey = lockKey;
            try {
                const payload = { member_id: Number(targetId) };
                if (visitDate) {
                    payload.scheduled_visit_date = visitDate;
                }
                const res = await this.api(`/api/supervisor/leads/${leadId}/assign-member`, {
                    method: 'POST',
                    body: JSON.stringify(payload)
                });
                this.notify(res.message || 'Assigned to team member.');
                await Promise.all([
                    this.loadSupervisorMembers(),
                    this.tab === 'telesales_leads' ? this.loadTsLeads(this.pagination.tsLeads.current_page) : Promise.resolve(),
                    this.tab === 'telesales_followups' ? this.loadTsFollowUps(this.pagination.tsFollowUps.current_page) : Promise.resolve(),
                    this.tab === 'sales_visits' ? this.loadSalesVisits(this.pagination.seVisits.current_page) : Promise.resolve(),
                    this.tab === 'sales_visits' && this.seVisitPage.active && this.seVisitPage.visit?.id === leadId ? this.openSeVisitPage(leadId, false) : Promise.resolve(),
                ]);
            } finally {
                this.supervisorAssigningKey = '';
            }
        },

        async loadAdminKpis() {
            const [k, o] = await Promise.all([this.api('/api/admin/overview'), this.api('/api/admin/daily-occupancy')]);
            this.kpis = k.data.overview;
            this.occupancy = o.data;
        },
        async loadEmployees(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/admin/employees?${params.toString()}`);
            this.employees = d.data.employees.data || [];
            this.setPageMeta('employees', d.data.employees, qp);
        },
        async createEmployee() {
            const payload = {
                ...this.empForm,
                is_supervisor: this.canBeSupervisor(this.empForm.sub_role) ? Boolean(this.empForm.is_supervisor) : false,
                assigned_pincodes: this.empForm.pincodes_csv.split(',').map(s => s.trim()).filter(Boolean)
            };
            await this.api('/api/admin/employees', { method: 'POST', body: JSON.stringify(payload) });
            this.empForm.name = '';
            this.empForm.email = '';
            this.empForm.phone = '';
            this.empForm.pin_code = '';
            this.empForm.is_supervisor = false;
            this.notify('Employee created');
            await this.loadEmployees(1);
        },
        openEditEmployee(emp) {
            const pincodes = Array.isArray(emp.assigned_pincodes)
                ? emp.assigned_pincodes
                : (emp.employee_profile?.assigned_pincodes || []);
            this.editEmpModal = {
                open: true,
                saving: false,
                id: emp.id,
                name: emp.name || '',
                email: emp.email || '',
                phone: emp.phone || '',
                password: '',
                role: emp.role || 'employee',
                sub_role: emp.sub_role || 'sales_executive',
                is_supervisor: this.canBeSupervisor(emp.sub_role) ? Boolean(emp.is_supervisor) : false,
                is_active: emp.is_active !== false,
                pincodes_csv: pincodes.join(','),
                max_daily_visits: emp.max_daily_visits || emp.employee_profile?.max_daily_visits || 5,
                pin_code: '',
                clear_pin: false
            };
        },
        async saveEditEmployee() {
            const m = this.editEmpModal;
            if (!m.id) return;
            m.saving = true;
            try {
                const payload = {
                    name: m.name,
                    email: m.email || null,
                    phone: m.phone,
                    role: m.role,
                    sub_role: m.role === 'employee' ? m.sub_role : null,
                    is_supervisor: (m.role === 'employee' && this.canBeSupervisor(m.sub_role)) ? Boolean(m.is_supervisor) : false,
                    is_active: Boolean(m.is_active),
                    assigned_pincodes: String(m.pincodes_csv || '').split(',').map(s => s.trim()).filter(Boolean),
                    max_daily_visits: Number(m.max_daily_visits || 5),
                    clear_pin: Boolean(m.clear_pin),
                };
                if (m.password && m.password.trim().length > 0) {
                    payload.password = m.password.trim();
                }
                if (m.pin_code && m.pin_code.trim().length > 0) {
                    payload.pin_code = m.pin_code.trim();
                }
                await this.api(`/api/admin/employees/${m.id}`, { method: 'PUT', body: JSON.stringify(payload) });
                this.editEmpModal.open = false;
                this.notify('Employee updated successfully');
                await this.loadEmployees(this.pagination.employees.current_page || 1);
            } finally {
                m.saving = false;
            }
        },
        async loadInventory(invPage = null, txPage = null) {
            const targetInvPage = invPage ?? this.pagination.inventory.current_page ?? 1;
            const targetTxPage = txPage ?? this.pagination.invTransactions.current_page ?? 1;
            const invQp = this.cleanQueryParams({ per_page: 25 });
            const txQp = this.cleanQueryParams({ per_page: 25 });
            const [inv, tx] = await Promise.all([
                this.api(`/api/admin/inventory?${new URLSearchParams({ ...invQp, page: String(targetInvPage) }).toString()}`),
                this.api(`/api/admin/inventory/transactions?${new URLSearchParams({ ...txQp, page: String(targetTxPage) }).toString()}`)
            ]);
            this.inventory = inv.data.inventory.data || [];
            this.lowStockAlerts = inv.data.low_stock_alerts || [];
            this.invTransactions = tx.data.transactions.data || [];
            this.setPageMeta('inventory', inv.data.inventory, invQp);
            this.setPageMeta('invTransactions', tx.data.transactions, txQp);
        },
        async loadInventoryPage(page = 1) {
            await this.loadInventory(page, this.pagination.invTransactions.current_page || 1);
        },
        async loadInvTransactionsPage(page = 1) {
            await this.loadInventory(this.pagination.inventory.current_page || 1, page);
        },
        async createInventory() {
            await this.api('/api/admin/inventory', { method: 'POST', body: JSON.stringify(this.invForm) });
            this.notify('Inventory SKU added');
            this.invForm.sku = '';
            this.invForm.item_name = '';
            await this.loadInventory(1, 1);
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
        async loadAdminLeads(page = 1) {
            const qp = this.cleanQueryParams({
                bucket: this.leadBucket,
                current_stage: this.adminLeadFilters.status,
                status: this.adminLeadFilters.status,
                pincode: this.adminLeadFilters.pincode,
                per_page: 25,
            });
            const apiParams = this.cleanQueryParams({
                bucket: this.leadBucket,
                current_stage: this.adminLeadFilters.status,
                pincode: this.adminLeadFilters.pincode,
                per_page: 25,
                page,
            });
            const d = await this.api(`/api/admin/leads?${new URLSearchParams(apiParams).toString()}`);
            this.adminLeads = d.data.leads.data || [];
            this.setPageMeta('adminLeads', d.data.leads, qp);
            if (this.tab === 'admin_leads') this.syncBrowserQuery(qp, this.pagination.adminLeads.current_page);
        },
        adminWebsiteQueryParams() {
            const f = this.adminWebsiteFilters;
            return this.cleanQueryParams({
                occupancy: f.occupancy && f.occupancy !== 'all' ? f.occupancy : '',
                tele_sales_id: f.tele_sales_id,
                date_from: f.date_from,
                date_to: f.date_to,
                pincode: f.pincode,
                search: f.search,
                from: f.from,
                to: f.to,
            });
        },
        async loadAdminWebsiteData(page = 1) {
            const qp = this.cleanQueryParams({
                ...this.adminWebsiteQueryParams(),
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/admin/website-data?${params.toString()}`);
            this.adminWebsiteLeads = d.data.website_leads?.data || [];
            this.adminWebsiteAgents = d.data.tele_sales_agents || [];
            if (d.data.counts) {
                this.adminWebsiteCounts = d.data.counts;
            }
            this.setPageMeta('adminWebsiteData', d.data.website_leads, qp);
            if (this.tab === 'admin_website_data') {
                this.syncBrowserQuery(qp, this.pagination.adminWebsiteData.current_page);
            }
        },
        async applyAdminWebsiteQuickRange(fromVal, toVal) {
            this.adminWebsiteFilters.from = String(fromVal);
            this.adminWebsiteFilters.to = String(toVal);
            await this.loadAdminWebsiteData(1);
        },
        async resetAdminWebsiteFilters() {
            this.adminWebsiteFilters = { occupancy: 'all', tele_sales_id: '', date_from: '', date_to: '', pincode: '', search: '', from: '', to: '' };
            await this.loadAdminWebsiteData(1);
        },
        async downloadAdminWebsiteExcel(format = 'xlsx') {
            if (this.adminWebsiteExporting) return;
            this.adminWebsiteExporting = true;
            try {
                const qp = this.cleanQueryParams({
                    ...this.adminWebsiteQueryParams(),
                    format,
                });
                const qs = new URLSearchParams(qp).toString();
                const res = await fetch(`/api/admin/website-data/export?${qs}`, {
                    credentials: 'same-origin',
                    headers: {
                        'Accept': '*/*',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(this.token ? { 'Authorization': `Bearer ${this.token}` } : {}),
                    },
                });
                if (!res.ok) {
                    const errJson = await res.json().catch(() => ({}));
                    this.notify(this.sanitizeErrorMessage(res.status, errJson), 'error');
                    return;
                }
                const blob = await res.blob();
                const cd = res.headers.get('Content-Disposition') || '';
                const match = cd.match(/filename="?([^"]+)"?/i);
                const fallbackName = `ztrack_website_data.${format === 'csv' ? 'csv' : 'xlsx'}`;
                const filename = match ? match[1] : fallbackName;
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(url);
                this.notify(`Exported ${filename}`);
            } catch (err) {
                this.notify(this.sanitizeErrorMessage(0, null, err), 'error');
            } finally {
                this.adminWebsiteExporting = false;
            }
        },
        async loadAdminProjects(page = 1) {
            const qp = this.cleanQueryParams({
                bucket: this.projectBucket,
                status: this.adminProjectFilters.status,
                search: this.adminProjectFilters.search,
                per_page: 25,
            });
            const apiParams = new URLSearchParams({ ...qp, page: String(page) });
            const requests = [this.api(`/api/admin/projects?${apiParams.toString()}`)];
            if (this.employees.length === 0) {
                requests.push(this.api('/api/admin/employees?per_page=100'));
            }
            const [d, empRes] = await Promise.all(requests);
            this.adminProjects = d.data.projects.data || [];
            this.setPageMeta('adminProjects', d.data.projects, qp);
            if (this.tab === 'admin_projects') this.syncBrowserQuery(qp, this.pagination.adminProjects.current_page);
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
                manager_id: project.manager_id ? String(project.manager_id) : '',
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
                    manager_id: toIntOrNull(m.manager_id),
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
            this.cancelEdit();
            const d = await this.api(`/api/admin/projects/${projectId}`);
            this.projectDetailModal = {
                open: true,
                project: d.data.project,
                media: d.data.media_summary,
                perms: d.data.edit_permissions || {}
            };
        },
        async lookupAdminSerial() {
            const code = String(this.serialLookup.query || '').trim().toUpperCase();
            if (!code) {
                this.serialLookup.error = 'Enter a barcode or serial number.';
                this.serialLookup.result = null;
                return;
            }
            this.serialLookup.loading = true;
            this.serialLookup.error = '';
            this.serialLookup.result = null;
            try {
                const d = await this.api(`/api/admin/serials/${encodeURIComponent(code)}`);
                this.serialLookup.result = d.data;
            } catch (err) {
                this.serialLookup.error = err?.message || 'Serial number not found.';
            } finally {
                this.serialLookup.loading = false;
            }
        },
        groupProjectSerials(serials = []) {
            const defs = [
                { key: 'solar_panel', label: 'Solar Panels' },
                { key: 'solar_inverter', label: 'Solar Inverter' },
                { key: 'data_logger', label: 'Data Logger' },
            ];
            const known = new Set(defs.map(d => d.key));
            const groups = defs
                .map(d => ({ ...d, items: serials.filter(s => s.equipment_type === d.key) }))
                .filter(g => g.items.length > 0);
            const others = serials.filter(s => !known.has(s.equipment_type));
            if (others.length > 0) {
                groups.push({ key: 'other', label: 'Other Equipment', items: others });
            }
            return groups;
        },
        copyDocSerials(project) {
            if (!project) return;
            const lines = [`Project: ${project.project_code || ''}`];
            const append = (label, arr) => {
                lines.push(`\n${label} (${(arr || []).length}):`);
                (arr || []).forEach((s, i) => {
                    const extra = [s.panel_capacity_wp ? `${s.panel_capacity_wp} Wp` : null, s.make_and_type || null].filter(Boolean).join(' | ');
                    lines.push(`${i + 1}. ${s.serial_number}${extra ? ' (' + extra + ')' : ''}`);
                });
            };
            append('Solar Panel Serials', project.panel_serials);
            append('Inverter Serial No.', project.inverter_serials);
            append('Data Logger Serial No.', project.data_logger_serials);
            this.copyText(lines.join('\n'), 'All serials copied');
        },
        downloadDocSerialsCsv(project) {
            if (!project) return;
            const rows = ['equipment_type,serial_number,panel_capacity_wp,make_and_type,quantity_used,scanned_at'];
            const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
            const pushGroup = (type, arr) => {
                (arr || []).forEach(s => {
                    rows.push([esc(s.equipment_type || type), esc(s.serial_number), esc(s.panel_capacity_wp), esc(s.make_and_type), esc(s.quantity_used || 1), esc(s.scanned_at)].join(','));
                });
            };
            pushGroup('solar_panel', project.panel_serials);
            pushGroup('solar_inverter', project.inverter_serials);
            pushGroup('data_logger', project.data_logger_serials);
            const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `${project.project_code || 'project'}_equipment_serials.csv`;
            a.click();
            URL.revokeObjectURL(url);
            this.notify('Equipment serials CSV downloaded.');
        },
        async loadQuotations(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/admin/quotations?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.quotations = d.data.quotations.data || [];
            this.setPageMeta('quotations', d.data.quotations, qp);
        },
        async loadKycVault(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const k = await this.api(`/api/admin/kyc-vault?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.kycVault = k.data.kyc_documents.data || [];
            this.setPageMeta('kycVault', k.data.kyc_documents, qp);
        },
        async verifyKyc(id, status) {
            await this.api(`/api/admin/kyc-vault/${id}/verify`, { method: 'PUT', body: JSON.stringify({ verification_status: status }) });
            this.notify(`KYC marked ${status}`);
            await this.loadKycVault(this.pagination.kycVault.current_page);
        },
        async loadAdminSubsidies(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/admin/subsidies?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.subsidyProjects = d.data.projects.data || [];
            this.setPageMeta('subsidyProjects', d.data.projects, qp);
        },
        async loadAuditLogs(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/super-admin/audit-logs?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.auditLogs = d.data.audit_logs.data || [];
            this.setPageMeta('auditLogs', d.data.audit_logs, qp);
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
        async loadTsWebsiteData(page = 1) {
            const f = this.tsWebsiteFilters;
            const qp = this.cleanQueryParams({
                occupancy: f.occupancy && f.occupancy !== 'all' ? f.occupancy : '',
                pincode: f.pincode,
                search: f.search,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/telesales/website-data?${params.toString()}`);
            this.tsWebsiteLeads = d.data.leads?.data || [];
            if (d.data.counts) {
                this.tsWebsiteCounts = d.data.counts;
            }
            this.setPageMeta('tsWebsiteData', d.data.leads, qp);
            if (this.tab === 'telesales_website_data') {
                this.syncBrowserQuery(qp, this.pagination.tsWebsiteData.current_page);
            }
        },
        async claimTsWebsiteLead(lead) {
            if (!lead?.id || this.claimingWebsiteLeadId === lead.id) return;
            this.claimingWebsiteLeadId = lead.id;
            try {
                const res = await this.api(`/api/telesales/website-data/${lead.id}/claim`, {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                const claimed = res.data?.lead;
                if (claimed) {
                    this.tsWebsiteLeads = this.tsWebsiteLeads.map(row => row.id === lead.id ? { ...row, ...claimed } : row);
                    if (this.tsWebsiteFilters.occupancy === 'unclaimed') {
                        this.tsWebsiteLeads = this.tsWebsiteLeads.filter(row => row.id !== lead.id);
                    }
                    this.tsLeads = [claimed, ...this.tsLeads.filter(row => row.id !== claimed.id)];
                }
                this.notify(res.message || 'Lead claimed and moved to Current / My Leads!');
                await Promise.all([
                    this.loadTsWebsiteData(this.pagination.tsWebsiteData.current_page || 1),
                    this.loadTsLeads(1),
                ]);
            } catch (err) {
                await this.loadTsWebsiteData(this.pagination.tsWebsiteData.current_page || 1).catch(() => {});
            } finally {
                this.claimingWebsiteLeadId = null;
            }
        },
        async switchTsTab(nextTsTab) {
            this.tsTab = nextTsTab;
            await this.loadTsLeads(1);
        },
        async loadTsLeads(page = 1) {
            const qp = this.cleanQueryParams({
                tab: this.tsTab || 'current',
                status: this.tsFilters.status,
                pincode: this.tsFilters.pincode,
                search: this.tsFilters.search,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/telesales/leads?${params.toString()}`);
            this.tsLeads = d.data.leads.data || [];
            for (const l of this.tsLeads) {
                if (this.supervisorAssignSelections['ts_' + l.id] === undefined) {
                    this.supervisorAssignSelections['ts_' + l.id] = l.tele_sales_id ? String(l.tele_sales_id) : '';
                }
            }
            this.setPageMeta('tsLeads', d.data.leads, qp);
            if (this.tab === 'telesales_leads') this.syncBrowserQuery(qp, this.pagination.tsLeads.current_page);
            if (d.data.counts) {
                this.tsCounts = d.data.counts;
                if (d.data.counts.website_unclaimed !== undefined) {
                    this.tsWebsiteCounts = { ...this.tsWebsiteCounts, unclaimed: d.data.counts.website_unclaimed };
                }
            }
        },
        async openTsLeadDetail(leadId) {
            this.cancelEdit();
            const d = await this.api(`/api/telesales/leads/${leadId}`);
            this.tsDetailModal = { open: true, lead: d.data.lead, perms: d.data.edit_permissions || {} };
        },
        openTsFollowUpModal(lead) {
            this.tsFollowUpModal = {
                open: true,
                lead,
                callback_date: new Date(Date.now() + 86400000).toISOString().slice(0, 10),
                reason: 'need_time',
                remarks: ''
            };
        },
        async submitTsFollowUp() {
            const m = this.tsFollowUpModal;
            const prevStage = String(m.lead.current_stage || '').toLowerCase();
            const d = await this.api(`/api/telesales/leads/${m.lead.id}/follow-up`, {
                method: 'POST',
                body: JSON.stringify({
                    callback_date: m.callback_date,
                    reason: m.reason,
                    remarks: m.remarks
                })
            });
            this.tsFollowUpModal.open = false;

            // Immediate UI State Update: remove from Current/Assigned list and update Follow-Up counter
            if (this.tsTab !== 'follow_up') {
                this.tsLeads = this.tsLeads.filter(x => x.id !== m.lead.id);
            }
            if (prevStage === 'lead') {
                this.tsCounts.current = Math.max(0, Number(this.tsCounts.current || 0) - 1);
                this.tsCounts.follow_up = Number(this.tsCounts.follow_up || 0) + 1;
            } else if (prevStage === 'visit_assigned') {
                this.tsCounts.visit_assigned = Math.max(0, Number(this.tsCounts.visit_assigned || 0) - 1);
                this.tsCounts.follow_up = Number(this.tsCounts.follow_up || 0) + 1;
            }
            if (d.data?.lead) {
                const updatedLead = d.data.lead;
                this.tsFollowUps = [updatedLead, ...this.tsFollowUps.filter(x => x.id !== updatedLead.id)];
            }

            this.notify('Follow-up logged. Lead moved exclusively to the Follow-Up list with Assign Visit re-enabled.');
            await this.loadTsLeads();
            if (this.tab === 'telesales_followups') {
                await this.loadTsFollowUps();
            }
            if (this.tsDetailModal.open && this.tsDetailModal.lead?.id === m.lead.id) {
                await this.openTsLeadDetail(m.lead.id);
            }
        },
        openDirectLeadModal() {
            this.directLeadModal = {
                open: true, submitting: false, error: '', errors: {},
                consumer_name: '', phone: '', address: '', city: '', state: 'Delhi', pincode: '',
                whatsapp_location_link: '', capacity_kw: 3, panel_capacity_wp: 550, connection_type: 'residential',
                system_type: 'On-Grid', property_type: 'RESIDENTIAL', follow_up_remarks: ''
            };
        },
        async submitDirectLead() {
            const m = this.directLeadModal;
            if (m.submitting) return;
            m.submitting = true;
            m.error = '';
            m.errors = {};
            try {
                const payload = {
                    consumer_name: (m.consumer_name || '').trim(),
                    phone: (m.phone || '').trim(),
                    address: (m.address || '').trim(),
                    city: (m.city || '').trim() || null,
                    state: (m.state || '').trim() || 'Delhi',
                    pincode: (m.pincode || '').trim(),
                    whatsapp_location_link: (m.whatsapp_location_link || '').trim() || null,
                    capacity_kw: m.capacity_kw === '' || m.capacity_kw === null ? null : Number(m.capacity_kw),
                    panel_capacity_wp: m.panel_capacity_wp === '' || m.panel_capacity_wp === null ? null : Number(m.panel_capacity_wp),
                    connection_type: m.connection_type || 'residential',
                    system_type: m.system_type || 'On-Grid',
                    property_type: m.property_type || 'RESIDENTIAL',
                    follow_up_remarks: (m.follow_up_remarks || '').trim() || null,
                };
                const d = await this.api('/api/telesales/leads', {
                    method: 'POST',
                    body: JSON.stringify(payload)
                });
                this.directLeadModal.open = false;
                this.notify(`Lead ${d.data.reference_no || d.data.lead?.reference_no} created!`);
                this.tsTab = 'current';
                await this.loadTsLeads(1);
            } catch (err) {
                m.error = err.message || 'Failed to save lead. Please check your inputs.';
                m.errors = err.errors || {};
            } finally {
                m.submitting = false;
            }
        },
        async loadTsFollowUps(page = 1) {
            const qp = this.cleanQueryParams({
                tab: 'follow_up',
                status: this.tsFilters.status,
                pincode: this.tsFilters.pincode,
                search: this.tsFilters.search,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/telesales/leads?${params.toString()}`);
            this.tsFollowUps = d.data.leads.data || [];
            this.setPageMeta('tsFollowUps', d.data.leads, qp);
            if (this.tab === 'telesales_followups') this.syncBrowserQuery(qp, this.pagination.tsFollowUps.current_page);
            if (d.data.counts) {
                this.tsCounts = d.data.counts;
                if (d.data.counts.website_unclaimed !== undefined) {
                    this.tsWebsiteCounts = { ...this.tsWebsiteCounts, unclaimed: d.data.counts.website_unclaimed };
                }
            }
        },
        async markLeadLost(lead) {
            await this.api(`/api/leads/${lead.id}`, {
                method: 'PUT',
                body: JSON.stringify({ current_stage: 'lost' })
            });
            this.tsFollowUps = this.tsFollowUps.filter(x => x.id !== lead.id);
            this.tsLeads = this.tsLeads.filter(x => x.id !== lead.id);
            this.notify('Lead marked lost.');
            await Promise.all([this.loadTsLeads(), this.loadTsFollowUps()]);
        },
        syncQuoteDefaults() {
            const cap = Number(this.quoteModal.capacity || 0);
            const wp = Number(this.quoteModal.panel_capacity_wp || 550);
            if (cap > 0 && wp > 0) {
                this.quoteModal.no_of_modules = Math.max(1, Math.ceil((cap * 1000) / wp));
                this.quoteModal.inverter_capacity = `${cap} kW`;
            }
        },
        normalizeQuoteState(rawState) {
            const val = String(rawState || '').trim().toLowerCase();
            if (['delhi', 'new delhi', 'dl', 'delhi ncr', 'nct of delhi'].includes(val)) return 'Delhi';
            if (['up', 'u.p.', 'uttar pradesh'].includes(val)) return 'UP';
            return rawState ? String(rawState).trim() : 'Delhi';
        },
        defaultCentralSubsidyFor(project) {
            const cap = Number(project?.lead?.capacity_kw || 3);
            if (cap <= 2) return Math.round(cap * 30000);
            if (cap < 3) return Math.round(60000 + (cap - 2) * 18000);
            return 78000;
        },
        defaultStateSubsidyFor(project) {
            const rawState = String(project?.lead?.state || project?.consumer_details?.state || '').trim().toLowerCase();
            const isUp = ['up', 'u.p.', 'uttar pradesh'].includes(rawState);
            const cap = Number(project?.lead?.capacity_kw || 3);
            return isUp ? Math.min(30000, Math.round(cap * 15000)) : Math.min(78000, Math.round(cap * 26000));
        },
        openQuoteModal(lead) {
            const cap = Number(lead?.capacity_kw || 3);
            const wp = Number(lead?.panel_capacity_wp || 550);
            const modules = Math.max(1, Math.ceil((cap * 1000) / Math.max(1, wp)));
            this.quoteModal = {
                open: true,
                submitting: false,
                error: '',
                lead,
                capacity: cap,
                panel_capacity_wp: wp,
                no_of_modules: modules,
                inverter_capacity: `${cap} kW`,
                rate: (this.tab === 'sales_visits' || this.role === 'sales_executive') ? 54000 : 55000,
                state: this.normalizeQuoteState(lead?.state),
                installation_charge: 0,
                other_charge: 0,
                statesubsidy: 'Yes',
                centralsubsidy: 'Yes',
                tataKit: 'No',
                result: null
            };
        },
        async submitQuoteModal(isOnSite = false) {
            if (this.quoteModal.submitting) return;
            const l = this.quoteModal.lead;
            if (!l?.id) return;
            this.quoteModal.submitting = true;
            this.quoteModal.error = '';
            try {
                const endpoint = isOnSite ? `/api/executive/visits/${l.id}/quotation` : `/api/telesales/leads/${l.id}/quotation`;
                const cap = Number(this.quoteModal.capacity || l.capacity_kw || 3);
                const wp = Number(this.quoteModal.panel_capacity_wp || 550);
                const modules = Number(this.quoteModal.no_of_modules || Math.max(1, Math.ceil((cap * 1000) / Math.max(1, wp))));
                const invCap = String(this.quoteModal.inverter_capacity || `${cap} kW`).trim();
                const d = await this.api(endpoint, {
                    method: 'POST',
                    body: JSON.stringify({
                        capacity: cap,
                        panel_capacity_wp: wp,
                        no_of_modules: modules,
                        inverter_capacity: invCap,
                        rate: Number(this.quoteModal.rate || 54000),
                        state: this.quoteModal.state || 'Delhi',
                        installation_charge: Number(this.quoteModal.installation_charge || 0),
                        other_charge: Number(this.quoteModal.other_charge || 0),
                        statesubsidy: this.quoteModal.statesubsidy,
                        centralsubsidy: this.quoteModal.centralsubsidy,
                        tataKit: this.quoteModal.tataKit
                    })
                });
                this.quoteModal.result = d.data;
                this.notify(`Quotation ${d.data?.quote_number || ''} generated and PDF saved!`);
                if (isOnSite) {
                    await this.loadSalesVisits();
                    if (this.seVisitPage.active && this.seVisitPage.visit?.id === l.id) {
                        await this.openSeVisitPage(l.id, false);
                    }
                } else {
                    await this.loadTsLeads();
                    if (this.tsDetailModal.open && this.tsDetailModal.lead?.id === l.id) {
                        await this.openTsLeadDetail(l.id);
                    }
                }
            } catch (err) {
                this.quoteModal.error = err.message || 'Failed to generate quotation.';
            } finally {
                this.quoteModal.submitting = false;
            }
        },
        async markQuoteWhatsappShared(quotationId) {
            if (!quotationId) return;
            try {
                await this.api(`/api/quotations/${quotationId}/share-whatsapp`, { method: 'POST', body: JSON.stringify({}) });
            } catch (_) {}
        },
        async forwardLeadToSales(lead) {
            if (!lead?.id || this.forwardingLeadId === lead.id) return;
            this.forwardingLeadId = lead.id;
            try {
                const res = await this.api(`/api/telesales/leads/${lead.id}/forward-to-sales`, {
                    method: 'POST',
                    body: JSON.stringify({})
                });
                this.tsLeads = this.tsLeads.filter(x => x.id !== lead.id);
                this.tsFollowUps = this.tsFollowUps.filter(x => x.id !== lead.id);
                this.notify(res.message || 'Lead forwarded to Sales Executive Supervisor!');
                await Promise.all([this.loadTsLeads(), this.loadTsFollowUps()]);
                if (this.tsDetailModal.open && this.tsDetailModal.lead?.id === lead.id) {
                    await this.openTsLeadDetail(lead.id);
                }
            } finally {
                this.forwardingLeadId = null;
            }
        },

        // Sales Exec
        async loadSalesVisits(page = 1) {
            const qp = this.cleanQueryParams({
                tab: 'assigned',
                pincode: this.seFilters.pincode,
                date: this.seFilters.date,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const [d, f] = await Promise.all([
                this.api(`/api/executive/visits?${params.toString()}`),
                this.api('/api/form-definitions?form_name=site_assessment_form').catch(() => ({ data: { form_definitions: [] } }))
            ]);
            this.seVisitsGrouped = d.data.grouped_by_pincode || [];
            const today = new Date().toISOString().slice(0, 10);
            for (const g of this.seVisitsGrouped) {
                for (const v of (g.visits || [])) {
                    this.supervisorAssignSelections['se_' + v.id] = v.sales_executive_id ? String(v.sales_executive_id) : '';
                    if (!this.supervisorVisitDates['se_' + v.id]) {
                        this.supervisorVisitDates['se_' + v.id] = v.scheduled_visit_date ? String(v.scheduled_visit_date).slice(0, 10) : today;
                    }
                }
            }
            this.setPageMeta('seVisits', d.data.pagination || { current_page: page, last_page: 1, total: d.data.total_visits || 0, per_page: 25 }, qp);
            if (this.tab === 'sales_visits' && !this.seVisitPage.active) this.syncBrowserQuery(qp, this.pagination.seVisits.current_page);
            if (d.data.counts) {
                this.seCounts = d.data.counts;
            }
            this.assessmentFormDefs = f.data.form_definitions || [];
        },
        async loadSalesFollowUps(page = 1) {
            const qp = this.cleanQueryParams({
                tab: 'follow_up',
                pincode: this.seFilters.pincode,
                date: this.seFilters.date,
                per_page: 25,
            });
            const params = new URLSearchParams({ ...qp, page: String(page) });
            const d = await this.api(`/api/executive/visits?${params.toString()}`);
            this.seFollowUpLeads = d.data.visits || [];
            this.setPageMeta('seFollowUps', d.data.pagination || { current_page: page, last_page: 1, total: d.data.total_visits || 0, per_page: 25 }, qp);
            if (this.tab === 'sales_followups') this.syncBrowserQuery(qp, this.pagination.seFollowUps.current_page);
            if (d.data.counts) {
                this.seCounts = d.data.counts;
            }
        },
        async openSeVisitPage(leadId, pushUrl = true) {
            this.cancelEdit();
            this.seVisitPage = {
                active: true,
                loading: true,
                submitting: false,
                visit: null,
                has_site_assessment: false,
                has_vendor_agreement: false,
                perms: {}
            };
            if (pushUrl && window.history?.pushState) {
                window.history.pushState({}, '', `/executive/visits/${leadId}`);
            }
            try {
                const [visitRes, formRes] = await Promise.all([
                    this.api(`/api/executive/visits/${leadId}`),
                    this.assessmentFormDefs.length > 0
                        ? Promise.resolve({ data: { form_definitions: this.assessmentFormDefs } })
                        : this.api('/api/form-definitions?form_name=site_assessment_form').catch(() => ({ data: { form_definitions: [] } }))
                ]);
                const lead = visitRes.data.visit;
                this.supervisorAssignSelections['se_detail_' + lead.id] = lead.sales_executive_id ? String(lead.sales_executive_id) : '';
                this.supervisorVisitDates['se_detail_' + lead.id] = lead.scheduled_visit_date
                    ? String(lead.scheduled_visit_date).slice(0, 10)
                    : new Date().toISOString().slice(0, 10);
                this.assessmentFormDefs = formRes.data.form_definitions || [];
                const hasSiteAssessment = Boolean(visitRes.data.has_site_assessment ?? lead?.has_site_assessment);
                const hasVendorAgreement = Boolean(visitRes.data.has_vendor_agreement ?? lead?.has_vendor_agreement);
                const savedAssessment = lead?.site_assessment || {};
                const savedOnsite = savedAssessment?.onsite_consumer_json || {};

                this.installModal = {
                    open: false,
                    lead,
                    latitude: '28.5355',
                    longitude: '77.3910',
                    site_consumer_name: savedOnsite.site_consumer_name || lead.consumer_name || '',
                    site_phone: savedOnsite.site_phone || lead.phone || '',
                    site_address: savedOnsite.site_address || lead.address || '',
                    site_connection_type: savedOnsite.site_connection_type || lead.connection_type || 'residential',
                    date_of_dev_done: savedAssessment.date_of_dev_done ? String(savedAssessment.date_of_dev_done).slice(0, 10) : new Date().toISOString().slice(0, 10),
                    client_name: savedAssessment.client_name || lead.consumer_name || '',
                    ca_number: savedAssessment.ca_number || lead.ca_number || '',
                    state_name: savedAssessment.state_name || lead.state || 'Delhi',
                    location: savedAssessment.location || lead.address || '',
                    roof_type: savedAssessment.roof_type || 'rcc_flat',
                    no_of_floors: savedAssessment.no_of_floors || 1,
                    project_capacity: savedAssessment.project_capacity || lead.capacity_kw || 3,
                    no_of_modules: savedAssessment.no_of_modules || 6,
                    module_wp: savedAssessment.module_wp || lead.panel_capacity_wp || 550,
                    inverter_capacity: savedAssessment.inverter_capacity || ((lead.capacity_kw || 3) + ' kW'),
                    inverter_make: savedAssessment.inverter_make || 'Sungrow',
                    module_make: savedAssessment.module_make || 'Tata Power Solar',
                    rcc_slab_thickness: savedAssessment.rcc_slab_thickness || '',
                    ac_cable_length: savedAssessment.ac_cable_length || '',
                    dc_cable_length: savedAssessment.dc_cable_length || '',
                    conduit_length: savedAssessment.conduit_length || '',
                    earthing_cable_length: savedAssessment.earthing_cable_length || '',
                    existing_battery_dg: savedAssessment.existing_battery_dg || '',
                    la_cable_length: savedAssessment.la_cable_length || '',
                    metallic_shed_tilt: savedAssessment.metallic_shed_tilt || '',
                    shed_structure_type: savedAssessment.shed_structure_type || '',
                    shed_tilt_direction: savedAssessment.shed_tilt_direction || '',
                    structure_type_rcc: savedAssessment.structure_type_rcc || '',
                    overhang_possibility: savedAssessment.overhang_possibility || '',
                    structure_height: savedAssessment.structure_height || '',
                    solar_consultant: savedAssessment.solar_consultant || '',
                    project_coordinator: savedAssessment.project_coordinator || '',
                    remark_details: savedAssessment.remark_details || '',
                    custom_fields: savedAssessment.custom_fields_json || {}
                };

                this.seVisitPage = {
                    active: true,
                    loading: false,
                    submitting: false,
                    visit: lead,
                    has_site_assessment: hasSiteAssessment,
                    has_vendor_agreement: hasVendorAgreement,
                    perms: visitRes.data.edit_permissions || {}
                };

                if (navigator.geolocation) {
                    navigator.geolocation.getCurrentPosition(p => {
                        this.installModal.latitude = p.coords.latitude.toFixed(6);
                        this.installModal.longitude = p.coords.longitude.toFixed(6);
                    });
                }

                if (hasSiteAssessment && !hasVendorAgreement) {
                    this.$nextTick(() => this.initSignaturePad());
                }
            } catch (err) {
                this.seVisitPage.loading = false;
                this.seVisitPage.active = false;
            }
        },
        closeSeVisitPage() {
            this.seVisitPage.active = false;
            this.seVisitPage.visit = null;
            if (window.history?.pushState && window.location.pathname.startsWith('/executive/visits/')) {
                window.history.pushState({}, '', '/executive/visits');
            }
            this.loadSalesVisits();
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
            const leadId = this.selfieModal.lead.id;
            await this.api(`/api/executive/visits/${leadId}/validate-selfie`, { method: 'POST', body: fd });
            this.selfieModal.open = false;
            this.notify('GPS Selfie captured and stamped on R2!');
            await this.loadSalesVisits();
            if (this.seVisitPage.active && this.seVisitPage.visit?.id === leadId) {
                await this.openSeVisitPage(leadId, false);
            }
        },
        openRevertModal(lead) {
            this.revertModal = { open: true, lead, callback_date: new Date(Date.now()+86400000).toISOString().slice(0,10), reason: 'need_time', remarks: '' };
        },
        async submitRevert() {
            const leadId = this.revertModal.lead.id;
            const res = await this.api(`/api/executive/visits/${leadId}/follow-up`, {
                method: 'POST',
                body: JSON.stringify({
                    callback_date: this.revertModal.callback_date,
                    reason: this.revertModal.reason,
                    remarks: this.revertModal.remarks
                })
            });
            this.revertModal.open = false;

            // Immediately vanish from Sales Executive active visit list
            this.seVisitsGrouped = this.seVisitsGrouped
                .map(group => {
                    const remaining = (group.visits || []).filter(v => v.id !== leadId);
                    return { ...group, visits: remaining, count: remaining.length };
                })
                .filter(group => group.count > 0);
            this.seCounts.assigned = Math.max(0, Number(this.seCounts.assigned || 0) - 1);
            this.seCounts.follow_up = Number(this.seCounts.follow_up || 0) + 1;
            if (res.data?.lead) {
                this.seFollowUpLeads = [res.data.lead, ...this.seFollowUpLeads.filter(x => x.id !== leadId)];
            }

            this.notify('Lead postponed and reverted to Tele-Sales for follow-up');
            if (this.seVisitPage.active && this.seVisitPage.visit?.id === leadId) {
                this.closeSeVisitPage();
            } else {
                await this.loadSalesVisits();
            }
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
        async submitSiteAssessmentStep1(e) {
            const leadId = this.seVisitPage.visit?.id;
            if (!leadId) return;
            const fd = new FormData(e.target);
            if (Object.keys(this.installModal.custom_fields || {}).length > 0) {
                fd.set('custom_fields_json', JSON.stringify(this.installModal.custom_fields));
            }
            this.seVisitPage.submitting = true;
            try {
                const d = await this.api(`/api/executive/visits/${leadId}/submit-assessment`, { method: 'POST', body: fd });
                if (d.data.site_assessment_submitted) {
                    this.seVisitPage.has_site_assessment = true;
                    this.seVisitPage.visit = {
                        ...this.seVisitPage.visit,
                        has_site_assessment: true,
                        site_assessment: d.data.site_assessment_form
                    };
                    this.notify('Step 1 Completed! Vendor-Customer Agreement Form (Step 2) is now unlocked.');
                    this.$nextTick(() => this.initSignaturePad());
                    await this.loadSalesVisits();
                }
            } finally {
                this.seVisitPage.submitting = false;
            }
        },
        async submitVendorAgreementStep2(e) {
            const leadId = this.seVisitPage.visit?.id;
            if (!leadId) return;
            const fd = new FormData(e.target);
            const sigInput = e.target.querySelector('input[name="consumer_signature_image"]');
            const hasSigFile = sigInput && sigInput.files && sigInput.files.length > 0;
            const canvas = this.$refs.sigCanvas;
            if (!hasSigFile && canvas) {
                fd.set('consumer_signature_base64', canvas.toDataURL('image/png'));
            }
            this.seVisitPage.submitting = true;
            try {
                const d = await this.api(`/api/executive/visits/${leadId}/submit-agreement`, { method: 'POST', body: fd });
                this.seVisitPage.has_vendor_agreement = true;
                this.seVisitPage.visit = {
                    ...this.seVisitPage.visit,
                    has_vendor_agreement: true,
                    project: d.data.project,
                    kyc_documents: d.data.kyc_documents
                };
                this.notify(`Project ${d.data.project?.project_code || ''} submitted for Manager review!`);
                await this.loadSalesVisits();
            } finally {
                this.seVisitPage.submitting = false;
            }
        },

        // Operations Manager Methods
        async loadManagerProjects(page = 1) {
            const qp = this.cleanQueryParams({
                tab: this.managerTab,
                search: this.managerFilters.search,
                pincode: this.managerFilters.pincode,
                per_page: 25,
            });
            const [d] = await Promise.all([
                this.api(`/api/manager/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`),
                this.loadManagerAvailableInstallers().catch(() => null),
            ]);
            this.managerProjects = d.data.projects.data || [];
            const nextSelections = { ...this.managerQuickInstallerSelections };
            for (const p of this.managerProjects) {
                nextSelections[p.id] = p.installer_id ? String(p.installer_id) : '';
            }
            this.managerQuickInstallerSelections = nextSelections;
            if (d.data.counts) this.managerCounts = d.data.counts;
            this.setPageMeta('managerProjects', d.data.projects, qp);
        },
        async quickAssignManagerInstaller(projectId) {
            const installerId = this.managerQuickInstallerSelections[projectId];
            if (!installerId) {
                this.notify('Select an Installer first.', 'error');
                return;
            }
            this.managerQuickAssigningId = projectId;
            try {
                const res = await this.api(`/api/manager/projects/${projectId}/assign-installer`, {
                    method: 'POST',
                    body: JSON.stringify({ installer_id: Number(installerId) })
                });
                this.notify(res.message || 'Installer assigned!');
                await this.loadManagerProjects(this.pagination.managerProjects.current_page || 1);
            } finally {
                this.managerQuickAssigningId = null;
            }
        },
        async openManagerProjectDetail(projectId, pushUrl = true) {
            this.managerDetailPage = { active: true, loading: true, issuing: false, dispatching: false, data: null };
            this.managerInventoryRows = [{ inventory_item_id: '', quantity_used: 1 }];
            this.managerSelectedInstallerId = '';
            this.managerDispatchRemarks = '';
            if (pushUrl && window.history?.pushState) {
                window.history.pushState({}, '', `/manager/projects/${projectId}`);
            }
            try {
                const d = await this.api(`/api/manager/projects/${projectId}`);
                const data = d.data || {};
                data.inventory_issue_entries = (data.inventory_issue_entries || []).map(e => ({ ...e, _editQty: e.quantity_used }));
                this.managerDetailPage.data = data;
                if (data.project?.installer_id) {
                    this.managerSelectedInstallerId = String(data.project.installer_id);
                }
                await this.loadManagerAvailableInstallers(data.consumer_details?.pincode);
            } finally {
                this.managerDetailPage.loading = false;
            }
        },
        closeManagerProjectDetail() {
            this.managerDetailPage.active = false;
            this.managerDetailPage.data = null;
            if (window.history?.pushState && window.location.pathname.startsWith('/manager/projects/')) {
                window.history.pushState({}, '', '/manager/projects');
            }
            this.loadManagerProjects();
        },
        async loadManagerAvailableInstallers(pincode = null) {
            const qs = pincode ? `?pincode=${encodeURIComponent(pincode)}` : '';
            const d = await this.api(`/api/manager/installers/available${qs}`);
            this.managerAvailableInstallers = d.data?.installers || [];
        },
        addManagerInvRow() {
            this.managerInventoryRows.push({ inventory_item_id: '', quantity_used: 1 });
        },
        removeManagerInvRow(idx) {
            if (this.managerInventoryRows.length > 1) {
                this.managerInventoryRows.splice(idx, 1);
            }
        },
        async submitManagerInventoryBatch() {
            const projectId = this.managerDetailPage.data?.project?.id;
            if (!projectId) return;
            const items = this.managerInventoryRows
                .filter(r => r.inventory_item_id && Number(r.quantity_used) > 0)
                .map(r => ({ inventory_item_id: Number(r.inventory_item_id), quantity_used: Number(r.quantity_used) }));
            if (items.length === 0) {
                this.notify('Select at least one SKU and quantity.', 'error');
                return;
            }
            this.managerDetailPage.issuing = true;
            try {
                const res = await this.api(`/api/manager/projects/${projectId}/inventory-quantities`, {
                    method: 'POST',
                    body: JSON.stringify({ items })
                });
                this.applyManagerInvSummary(res.data);
                this.managerInventoryRows = [{ inventory_item_id: '', quantity_used: 1 }];
                this.notify('Materials issued & warehouse stock deducted.');
                await this.loadManagerProjects();
            } finally {
                this.managerDetailPage.issuing = false;
            }
        },
        async updateManagerInvTx(entry) {
            const projectId = this.managerDetailPage.data?.project?.id;
            if (!projectId || !entry?.transaction_id) return;
            const res = await this.api(`/api/manager/projects/${projectId}/inventory-quantities/${entry.transaction_id}`, {
                method: 'PUT',
                body: JSON.stringify({ quantity_used: Number(entry._editQty || entry.quantity_used) })
            });
            this.applyManagerInvSummary(res.data);
            this.notify('Issued quantity updated.');
        },
        async deleteManagerInvTx(entry) {
            const projectId = this.managerDetailPage.data?.project?.id;
            if (!projectId || !entry?.transaction_id) return;
            const res = await this.api(`/api/manager/projects/${projectId}/inventory-quantities/${entry.transaction_id}`, {
                method: 'DELETE'
            });
            this.applyManagerInvSummary(res.data);
            this.notify('Material removed & warehouse stock restored.');
        },
        applyManagerInvSummary(data) {
            if (!this.managerDetailPage.data || !data) return;
            this.managerDetailPage.data.inventory_quantities_taken = data.inventory_quantities_taken || [];
            this.managerDetailPage.data.inventory_issue_entries = (data.inventory_issue_entries || []).map(e => ({ ...e, _editQty: e.quantity_used }));
            this.managerDetailPage.data.solar_panel_quantity_taken = data.solar_panel_quantity_taken || 0;
            this.managerDetailPage.data.solar_inverter_quantity_taken = data.solar_inverter_quantity_taken || 0;
            this.managerDetailPage.data.data_logger_quantity_taken = data.data_logger_quantity_taken || 0;
            if (data.available_inventory_skus) {
                this.managerDetailPage.data.available_inventory_skus = data.available_inventory_skus;
            }
        },
        async assignManagerInstaller() {
            const projectId = this.managerDetailPage.data?.project?.id;
            if (!projectId || !this.managerSelectedInstallerId) {
                this.notify('Select an Installer team first.', 'error');
                return;
            }
            const isReassign = this.managerDetailPage.data?.project?.current_stage === 'installers_onsite';
            this.managerDetailPage.dispatching = true;
            try {
                await this.api(`/api/manager/projects/${projectId}/assign-installer`, {
                    method: 'POST',
                    body: JSON.stringify({
                        installer_id: Number(this.managerSelectedInstallerId),
                        remarks: this.managerDispatchRemarks || null
                    })
                });
                this.notify(isReassign ? 'Installer reassigned on ongoing installation!' : 'Installer assigned and project dispatched!');
                this.closeManagerProjectDetail();
            } finally {
                this.managerDetailPage.dispatching = false;
            }
        },

        // Documentator, Subsidy & Collection
        async loadDocProjects(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/documentator/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.docProjects = d.data.projects.data || [];
            for (const p of this.docProjects) {
                this.supervisorAssignSelections['doc_' + p.id] = p.documentator_id ? String(p.documentator_id) : '';
            }
            this.setPageMeta('docProjects', d.data.projects, qp);
        },
        async openDocProjectDetail(projectId, pushUrl = true) {
            this.cancelEdit();
            this.docDetailPage = {
                active: true,
                loading: true,
                uploading: false,
                forwarding: false,
                project: null,
                perms: {},
                compiledFileName: '',
                compiledFileSize: ''
            };
            if (pushUrl && window.history?.pushState) {
                window.history.pushState({}, '', `/documentator/projects/${projectId}`);
            }
            try {
                const d = await this.api(`/api/documentator/projects/${projectId}`);
                if (d.data?.project?.id) {
                    this.supervisorAssignSelections['doc_detail_' + d.data.project.id] = d.data.project.documentator_id ? String(d.data.project.documentator_id) : '';
                }
                this.docDetailPage = {
                    active: true,
                    loading: false,
                    uploading: false,
                    forwarding: false,
                    project: d.data.project,
                    perms: d.data.edit_permissions || {},
                    compiledFileName: '',
                    compiledFileSize: ''
                };
            } catch (err) {
                this.docDetailPage.loading = false;
                this.docDetailPage.active = false;
            }
        },
        closeDocProjectDetail() {
            this.docDetailPage.active = false;
            this.docDetailPage.project = null;
            if (window.history?.pushState && window.location.pathname.startsWith('/documentator/projects/')) {
                window.history.pushState({}, '', '/documentator/projects');
            }
            this.loadDocProjects();
        },
        handleDocPdfSelect(e) {
            const file = e.target?.files?.[0];
            if (!file) {
                this.docDetailPage.compiledFileName = '';
                this.docDetailPage.compiledFileSize = '';
                return;
            }
            this.docDetailPage.compiledFileName = file.name;
            const kb = Math.max(1, Math.round(file.size / 1024));
            this.docDetailPage.compiledFileSize = kb >= 1024 ? (kb / 1024).toFixed(2) + ' MB' : kb + ' KB';
        },
        async uploadDocumentatorPdf(e, projectId) {
            const fileInput = e.target.querySelector('input[name="documentator_compiled_pdf"]');
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                this.notify('Please select a Compiled Compliance PDF file before uploading.', 'error');
                return;
            }
            const fd = new FormData(e.target);
            this.docDetailPage.uploading = true;
            try {
                const res = await this.api(`/api/documentator/projects/${projectId}/upload-pdf`, { method: 'POST', body: fd });
                if (res.data?.project) {
                    this.docDetailPage.project = res.data.project;
                }
                this.docDetailPage.compiledFileName = '';
                this.docDetailPage.compiledFileSize = '';
                e.target.reset();
                this.notify('Compliance PDF uploaded & saved! You can now click Submit & Forward to Subsidy Team.');
                await this.loadDocProjects();
            } finally {
                this.docDetailPage.uploading = false;
            }
        },
        async forwardDocumentatorToSubsidy(projectId) {
            this.docDetailPage.forwarding = true;
            try {
                await this.api(`/api/documentator/projects/${projectId}/forward-to-subsidy`, {
                    method: 'POST',
                    body: JSON.stringify({})
                });
                this.docProjects = this.docProjects.filter(p => p.id !== projectId);
                this.notify('Project forwarded to Subsidy Team!');
                this.closeDocProjectDetail();
            } finally {
                this.docDetailPage.forwarding = false;
            }
        },
        async loadSubProjects(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/subsidy/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.subProjects = d.data.projects.data || [];
            for (const p of this.subProjects) {
                this.supervisorAssignSelections['sub_' + p.id] = p.subsidy_team_id ? String(p.subsidy_team_id) : '';
            }
            this.setPageMeta('subProjects', d.data.projects, qp);
            const edits = {};
            for (const p of this.subProjects) {
                const s = p.subsidy_and_collection || {};
                const defaultCentralExp = this.defaultCentralSubsidyFor(p);
                const defaultStateExp = this.defaultStateSubsidyFor(p);
                edits[p.id] = {
                    central_app_no: s.central_app_no || '',
                    central_subsidy_status: s.central_subsidy_status === 'subsidy_disbursed' ? 'disbursed' : (s.central_subsidy_status || 'not_processed'),
                    central_expected_amount: s.central_expected_amount ?? defaultCentralExp,
                    central_disbursed_amount: Number(s.central_disbursed_amount || 0) > 0 ? s.central_disbursed_amount : (s.central_expected_amount ?? defaultCentralExp),
                    state_app_no: s.state_app_no || '',
                    state_subsidy_status: s.state_subsidy_status === 'subsidy_disbursed' ? 'disbursed' : (s.state_subsidy_status || 'not_processed'),
                    state_expected_amount: s.state_expected_amount ?? defaultStateExp,
                    state_disbursed_amount: Number(s.state_disbursed_amount || 0) > 0 ? s.state_disbursed_amount : (s.state_expected_amount ?? defaultStateExp),
                };
            }
            this.subEdits = edits;
        },
        async submitSubsidyForm(projectId) {
            const e = this.subEdits[projectId];
            if (!e) return;
            const payload = {
                central_app_no: e.central_app_no || null,
                central_subsidy_status: e.central_subsidy_status,
                central_expected_amount: Number(e.central_expected_amount || 0),
                state_app_no: e.state_app_no || null,
                state_subsidy_status: e.state_subsidy_status,
                state_expected_amount: Number(e.state_expected_amount || 0),
            };
            if (['disbursed', 'subsidy_reimbursed'].includes(e.central_subsidy_status)) {
                payload.central_disbursed_amount = Number(e.central_disbursed_amount || e.central_expected_amount || 0);
            }
            if (['disbursed', 'subsidy_reimbursed'].includes(e.state_subsidy_status)) {
                payload.state_disbursed_amount = Number(e.state_disbursed_amount || e.state_expected_amount || 0);
            }
            await this.updateSubsidyStatus(projectId, payload);
        },
        async updateSubsidyStatus(projectId, payload) {
            const res = await this.api(`/api/subsidy/projects/${projectId}/update-status`, {
                method: 'PATCH',
                body: JSON.stringify(payload)
            });
            if (res.data?.collection_alert_triggered) {
                this.notify('Subsidy Reimbursed! Collection Team alerted with consumer details.');
            } else {
                this.notify('Subsidy status updated (remains in Subsidy Processing queue).');
            }
            await this.loadSubProjects();
        },
        async loadCollectionProjects(page = 1) {
            const qp = this.cleanQueryParams({ per_page: 25 });
            const d = await this.api(`/api/collection/projects?${new URLSearchParams({ ...qp, page: String(page) }).toString()}`);
            this.collectionProjects = d.data.projects.data || [];
            this.setPageMeta('collectionProjects', d.data.projects, qp);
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
            this.notify('Collection received, reconciled & project closed!');
            await this.loadCollectionProjects();
        }
    };
}
</script>
@endsection
