@extends('layouts.portal')

@section('title', 'Ztrack Energy â€” Operations Portal')

@section('content')
@php
    $isAdminLevel = in_array($user->role, ['admin', 'super_admin'], true)
        || in_array($effectiveRole, ['admin', 'super_admin'], true);
    $portalConfig = [
        'role' => $effectiveRole,
        'defaultTab' => $defaultTab,
        'focusLeadId' => isset($focusLeadId) && $focusLeadId ? (int) $focusLeadId : null,
        'focusProjectId' => isset($focusProjectId) && $focusProjectId ? (int) $focusProjectId : null,
        'isSupervisor' => $user->isSupervisor(),
        'currentUserId' => (int) $user->id,
        'userRole' => $user->role,
        'sidebarCounts' => $sidebarCounts ?? [],
    ];
@endphp
<div id="ztrack-portal-root"
     class="min-h-screen flex bg-slate-100 overflow-x-clip"
     data-portal-config='@json($portalConfig)'
     x-data="ztrackPortal()">
    {{-- Mobile Drawer Backdrop --}}
    <div x-show="mobileMenuOpen"
         x-cloak
         x-transition.opacity.duration.200ms
         @click="mobileMenuOpen = false"
         class="fixed inset-0 z-30 bg-slate-900/60 md:hidden"
         aria-hidden="true"></div>

    {{-- Sidebar (Desktop sticky + independent scroll + Mobile slide-over drawer) --}}
    <aside id="portal-sidebar-drawer"
           @keydown.escape.window="mobileMenuOpen = false"
           :class="mobileMenuOpen ? 'translate-x-0 visible shadow-2xl' : '-translate-x-full invisible md:visible md:translate-x-0'"
           class="fixed inset-y-0 left-0 z-40 h-full w-72 max-w-[85vw] md:w-64 shrink-0 md:sticky md:top-0 md:h-screen overflow-y-auto overscroll-contain portal-sidebar-scroll bg-slate-900 text-slate-100 border-r border-slate-800 flex flex-col transform drawer-spring md:translate-x-0">
        <div class="p-4 sm:p-5 border-b border-slate-800 flex items-center gap-3">
            @include('public.partials.picture', [
                'src' => 'images/ztrack_logo.png',
                'alt' => 'Ztrack Energy Logo',
                'width' => 42,
                'height' => 42,
                'decoding' => 'async',
                'class' => 'w-[42px] h-[42px] rounded-[10px] bg-white p-0.5 object-contain shrink-0',
            ])
            <div class="min-w-0">
                <div class="font-bold text-sm truncate">Ztrack Energy</div>
                <div class="text-[11px] text-amber-400 uppercase tracking-wider truncate">
                    {{ str_replace('_', ' ', $effectiveRole) }}
                    @if ($effectiveRole === 'manager')
                        &bull; Installers Supervisor
                    @elseif ($user->isSupervisor() && in_array($effectiveRole, ['tele_sales', 'sales_executive', 'documentator', 'subsidy_team', 'collection_team'], true))
                        &bull; Supervisor
                    @endif
                </div>
            </div>
            <button type="button"
                    @click="mobileMenuOpen = false"
                    aria-label="Close navigation menu"
                    class="md:hidden ml-auto inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-xl bg-slate-800 text-slate-200 hover:bg-slate-700 hover:text-white text-xl font-bold shrink-0">
                &times;
            </button>
        </div>

        <nav @click="if ($event.target.closest('button, a')) mobileMenuOpen = false" class="flex-1 p-3 space-y-1 text-sm">
            @if ($user->role === 'super_admin' || $effectiveRole === 'super_admin')
                <div class="px-3 pt-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-amber-400">Super Admin Governance</div>
                <button @click="switchTab('admin_audit')" :class="tab==='admin_audit' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">System Audit Logs</button>
                <button @click="switchTab('admin_forms')" :class="tab==='admin_forms' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Dynamic Form Fields</button>
            @endif

            @if ($isAdminLevel)
                <div class="px-3 pt-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Admin Oversight</div>
                <button @click="switchTab('admin_kpis')" :class="tab==='admin_kpis' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Overview &amp; Occupancy</button>
                <button @click="switchTab('admin_employees')" :class="tab==='admin_employees' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Employees &amp; PINs</button>
                <button @click="switchTab('admin_inventory')" :class="tab==='admin_inventory' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Warehouse &amp; Resupply</button>
                <button @click="switchTab('admin_leads')" :class="tab==='admin_leads' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">All Leads</button>
                <button @click="switchTab('admin_website_data')" :class="tab==='admin_website_data' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Website Form Data</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="adminWebsiteCounts.unclaimed">{{ $sidebarCounts['adminWebsiteCounts']['unclaimed'] ?? 0 }}</span>
                </button>
                <button @click="switchTab('admin_projects')" :class="tab==='admin_projects' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Projects &amp; Assignments</button>
                <button @click="switchTab('admin_quotations')" :class="tab==='admin_quotations' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Quotations Browser</button>
                <button @click="switchTab('admin_kyc')" :class="tab==='admin_kyc' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">KYC Document Vault</button>
                <button @click="switchTab('admin_subsidies')" :class="tab==='admin_subsidies' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] flex items-center text-left px-3 py-2 rounded-xl transition">Subsidy Overview</button>
                <button @click="switchTab('admin_complaints')" :class="tab==='admin_complaints' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Customer Complaints</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="complaintCounts.active">{{ $sidebarCounts['complaintCounts']['active'] ?? 0 }}</span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'tele_sales')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Tele-Sales</div>
                @if ($isAdminLevel || $user->isSupervisor())
                <button @click="switchTab('telesales_website_data')" :class="tab==='telesales_website_data' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Data from Website</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="tsWebsiteCounts.unclaimed">{{ $sidebarCounts['tsWebsiteCounts']['unclaimed'] ?? 0 }}</span>
                </button>
                @endif
                <button @click="tsTab = 'current'; switchTab('telesales_leads')" :class="tab==='telesales_leads' && tsTab==='current' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Lead Queue &amp; Visits</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="tsCounts.current">{{ $sidebarCounts['tsCounts']['current'] ?? 0 }}</span>
                </button>
                <button @click="switchTab('telesales_followups')" :class="tab==='telesales_followups' || (tab==='telesales_leads' && tsTab==='follow_up') ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Follow-Ups Queue</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="tsCounts.follow_up">{{ $sidebarCounts['tsCounts']['follow_up'] ?? 0 }}</span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'sales_executive')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Sales Executive</div>
                <button @click="switchTab('sales_visits')" :class="tab==='sales_visits' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Assigned Site Visits</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="seCounts.assigned">{{ $sidebarCounts['seCounts']['assigned'] ?? 0 }}</span>
                </button>
                <button @click="switchTab('sales_followups')" :class="tab==='sales_followups' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Follow-Ups History</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="seCounts.follow_up">{{ $sidebarCounts['seCounts']['follow_up'] ?? 0 }}</span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'manager')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Operations Manager</div>
                <button @click="switchTab('manager_projects')" :class="tab==='manager_projects' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Manager Queue</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="managerCounts.pending">{{ $sidebarCounts['managerCounts']['pending'] ?? 0 }}</span>
                </button>
                <button @click="switchTab('manager_complaints')" :class="tab==='manager_complaints' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Customer Complaints</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="complaintCounts.active">{{ $sidebarCounts['complaintCounts']['active'] ?? 0 }}</span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'documentator')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Documentation</div>
                <button @click="switchTab('doc_incoming')" :class="tab==='doc_incoming' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Documentator Desk</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="docCounts.active">{{ $sidebarCounts['docCounts']['active'] ?? 0 }}</span>
                </button>
            @endif

            @if ($isAdminLevel || $effectiveRole === 'subsidy_team')
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Subsidy Team</div>
                <button @click="switchTab('subsidy_queue')" :class="tab==='subsidy_queue' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Dual Subsidy Tracker</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="subsidyCounts.active">{{ $sidebarCounts['subsidyCounts']['active'] ?? 0 }}</span>
                </button>
            @endif

            @if ($isAdminLevel)
                <div class="px-3 pt-4 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Collection Oversight</div>
                <button @click="switchTab('collection_queue')" :class="tab==='collection_queue' ? 'bg-amber-500 text-slate-950 font-semibold' : 'hover:bg-slate-800 text-slate-300'" class="w-full min-h-[40px] text-left px-3 py-2 rounded-xl transition flex items-center justify-between">
                    <span>Subsidy Reconciliation</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-amber-300 tabular-nums" x-text="collectionCounts.active">{{ $sidebarCounts['collectionCounts']['active'] ?? 0 }}</span>
                </button>
            @endif
        </nav>

        <div class="p-4 border-t border-slate-800 text-xs space-y-2">
            <div class="font-semibold text-white truncate">{{ $user->name }}</div>
            <div class="text-slate-400 truncate">{{ $user->custom_id }} &bull; {{ $user->email }}</div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full min-h-[40px] py-2 rounded-lg bg-slate-800 hover:bg-red-600 text-slate-200 font-medium transition">
                    Sign Out
                </button>
            </form>
        </div>
    </aside>

    {{-- Main Workspace --}}
    <div class="flex-1 flex flex-col min-w-0">
        <header class="bg-white border-b border-slate-200 px-3 sm:px-6 py-2.5 sm:py-3 flex items-center justify-between gap-2 sticky top-0 z-20">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                <button type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        :aria-expanded="mobileMenuOpen.toString()"
                        aria-controls="portal-sidebar-drawer"
                        aria-label="Open menu"
                        class="md:hidden w-11 h-11 rounded-xl flex items-center justify-center bg-[#0F172A] text-white shrink-0 hover:bg-slate-800 active:bg-slate-700 transition relative">
                    <span class="icon-blur-crossfade absolute inset-0"
                          :class="mobileMenuOpen ? 'opacity-0 blur-[2px] scale-90 pointer-events-none' : 'opacity-100 blur-0 scale-100'">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="4" y1="6" x2="20" y2="6" />
                            <line x1="4" y1="12" x2="20" y2="12" />
                            <line x1="4" y1="18" x2="20" y2="18" />
                        </svg>
                    </span>
                    <span class="icon-blur-crossfade absolute inset-0"
                          :class="mobileMenuOpen ? 'opacity-100 blur-0 scale-100' : 'opacity-0 blur-[2px] scale-90 pointer-events-none'">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18" />
                            <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
                    </span>
                </button>
                @include('public.partials.picture', [
                    'src' => 'images/ztrack_logo.png',
                    'alt' => 'Ztrack Energy Logo',
                    'width' => 42,
                    'height' => 42,
                    'decoding' => 'async',
                    'class' => 'md:hidden w-9 h-9 sm:w-[42px] sm:h-[42px] rounded-[10px] object-contain shrink-0',
                ])
                <div class="min-w-0">
                    <h1 class="font-bold text-slate-900 text-sm sm:text-lg truncate">Ztrack Solar Operations Portal</h1>
                    <p class="text-[11px] sm:text-xs text-slate-500 truncate">{{ $user->name }} ({{ str_replace('_', ' ', $effectiveRole) }})</p>
                </div>
            </div>
            <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                <a href="{{ route('public.inquiry') }}" target="_blank" class="inline-flex items-center justify-center min-h-[40px] md:min-h-0 px-2.5 sm:px-3 py-1.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 text-[11px] sm:text-xs font-semibold hover:bg-amber-100 whitespace-nowrap">
                    Public Form
                </a>
                <form method="POST" action="{{ route('logout') }}" class="md:hidden">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center min-h-[40px] px-2.5 py-1.5 rounded-lg bg-slate-900 text-white text-[11px] sm:text-xs font-semibold whitespace-nowrap">Logout</button>
                </form>
            </div>
        </header>

        <main class="flex-1 min-w-0 p-4 sm:p-6">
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
                @include('portal.partials.complaints')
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
    {{-- Shared Quotation Modal (Tele-Sales & Sales Executive) --}}
    <div x-show="quoteModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
            <div class="flex justify-between items-center">
                <div>
                    <h3 class="font-bold text-lg">Generate Solar Quotation</h3>
                    <p class="text-xs text-slate-500" x-show="quoteModal.lead" x-text="(quoteModal.lead?.reference_no || '') + ' â€” ' + (quoteModal.lead?.consumer_name || '')"></p>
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
                        <span x-show="quoteModal.result.calculations?.no_of_modules" x-text="' â€¢ ' + quoteModal.result.calculations.no_of_modules + ' Modules'"></span>
                        <span x-show="quoteModal.result.calculations?.inverter_capacity" x-text="' â€¢ Inverter: ' + quoteModal.result.calculations.inverter_capacity"></span>
                    </div>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <a :href="(quoteModal.result.quotation_id || quoteModal.result.quotation?.id) ? portalMediaUrl('quotation', quoteModal.result.quotation_id || quoteModal.result.quotation?.id, false) : (quoteModal.result.download_url || resolveMediaUrl(quoteModal.result.pdf_r2_url))"
                           :download="quoteModal.result.download_filename || cleanDocFilename('quotation', {refNo: quoteModal.result.quotation?.lead?.reference_no, quoteNumber: quoteModal.result.quote_number, consumerName: quoteModal.result.quotation?.lead?.consumer_name || quoteModal.form?.name})"
                           target="_blank" rel="noopener noreferrer"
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


@endsection

@push('scripts')
    @vite(['resources/js/portal.js'])
@endpush
