{{-- Admin KPIs & Daily Occupancy --}}
<section x-show="tab === 'admin_kpis'" x-cloak class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-bold text-slate-900">Master Operations Overview (Redis 60s Cached)</h2>
        <button @click="loadAdminKpis()" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-xs font-semibold hover:bg-slate-50">Refresh KPIs</button>
    </div>

    <template x-if="!kpis || isSectionLoading('adminKpis')">
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4" aria-label="Loading KPI cards">
            <template x-for="i in 4" :key="i">
                <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm space-y-3">
                    <div class="h-3 w-24 rounded ztrack-skeleton"></div>
                    <div class="h-8 w-20 rounded ztrack-skeleton"></div>
                    <div class="h-3 w-40 rounded ztrack-skeleton"></div>
                </div>
            </template>
        </div>
    </template>

    <template x-if="kpis && !isSectionLoading('adminKpis')">
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Total Leads</div>
                <div class="text-3xl font-black text-slate-900 mt-1" x-text="kpis.leads.total"></div>
                <div class="text-xs text-slate-600 mt-2">Today: <span x-text="kpis.leads.today_inquiries"></span> &bull; Visits Assigned: <span x-text="kpis.employees.total_visits_assigned"></span></div>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Projects Pipeline</div>
                <div class="text-3xl font-black text-slate-900 mt-1" x-text="kpis.projects.total"></div>
                <div class="text-xs text-slate-600 mt-2">
                    <span x-text="kpis.projects.upcoming"></span> Upcoming &bull;
                    <span x-text="kpis.projects.undergoing"></span> Undergoing &bull;
                    <span x-text="kpis.projects.completed"></span> Closed
                </div>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Total Solar Capacity</div>
                <div class="text-3xl font-black text-amber-600 mt-1"><span x-text="kpis.projects.total_capacity_kw"></span> kW</div>
                <div class="text-xs text-slate-500 mt-2">Post-Conn: <span x-text="kpis.leads.post_connection_count"></span> | Pre-Pay: <span x-text="kpis.leads.pre_payment_count"></span></div>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Warehouse &amp; Subsidies</div>
                <div class="text-3xl font-black text-slate-900 mt-1" x-text="kpis.inventory.total_units_available + ' Units'"></div>
                <div class="text-xs text-slate-500 mt-2">Low Stock: <span class="text-red-600 font-bold" x-text="kpis.inventory.low_stock_count"></span> | Subsidies Recv: <span x-text="kpis.subsidies.received"></span></div>
            </div>
        </div>
    </template>

    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-3">Sales Executive Daily Visit Occupancy (<span x-text="occupancy.date"></span>)</h3>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[580px] text-sm text-left">
                <thead class="text-xs uppercase text-slate-500 border-b">
                    <tr>
                        <th class="py-2 pr-3 whitespace-nowrap">Executive</th>
                        <th class="py-2 pr-3 whitespace-nowrap">Pincodes</th>
                        <th class="py-2 pr-3 whitespace-nowrap">Today / Max</th>
                        <th class="py-2 pr-3 whitespace-nowrap">Total Assigned</th>
                        <th class="py-2 whitespace-nowrap">Capacity kW</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <template x-for="se in occupancy.sales_executives" :key="se.employee_id">
                        <tr>
                            <td class="py-2.5 font-medium" x-text="se.name"></td>
                            <td class="py-2.5 text-xs font-mono" x-text="(se.assigned_pincodes||[]).join(', ')"></td>
                            <td class="py-2.5"><span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800" x-text="se.booked_visits + ' / ' + se.max_daily_visits"></span></td>
                            <td class="py-2.5 text-xs font-bold" x-text="se.total_visits_assigned"></td>
                            <td class="py-2.5 font-semibold" x-text="se.total_capacity_kw + ' kW'"></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- Employees --}}
<section x-show="tab === 'admin_employees'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">Employee &amp; Role Management</h2>
    <form @submit.prevent="createEmployee" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 grid sm:grid-cols-4 gap-3">
        <input type="text" x-model="empForm.name" placeholder="Full Name" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="email" x-model="empForm.email" placeholder="Work Email" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="empForm.phone" placeholder="10-digit Phone" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <select x-model="empForm.sub_role" @change="if (!canBeSupervisor(empForm.sub_role)) empForm.is_supervisor = false" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm bg-white">
            <option value="tele_sales">Tele-Sales</option>
            <option value="sales_executive">Sales Executive</option>
            <option value="manager">Manager</option>
            <option value="installer">Installer</option>
            <option value="documentator">Documentator</option>
            <option value="subsidy_team">Subsidy Team</option>
            <option value="collection_team">Collection Team</option>
        </select>
        <input type="text" x-model="empForm.pincodes_csv" placeholder="Pincodes CSV (201301,110001)" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="number" x-model="empForm.max_daily_visits" placeholder="Max Daily Visits" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="empForm.pin_code" maxlength="4" placeholder="4-digit Installer PIN (opt)" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="password" x-model="empForm.password" placeholder="Login Password (min 8)" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <label x-show="canBeSupervisor(empForm.sub_role)" x-cloak class="inline-flex items-center gap-2 min-h-[40px] border rounded-xl px-3 py-2 text-xs font-semibold bg-slate-50 cursor-pointer sm:col-span-2">
            <input type="checkbox" x-model="empForm.is_supervisor" class="rounded border-slate-300 text-amber-600 focus:ring-amber-500">
            <span>Is Department Supervisor (sees full team stage + assigns members)</span>
        </label>
        <div x-show="empForm.sub_role === 'manager'" x-cloak class="inline-flex items-center gap-2 min-h-[40px] border border-amber-200 rounded-xl px-3 py-2 text-xs font-semibold bg-amber-50 text-amber-900 sm:col-span-2">
            <span>Acts as Supervisor for the Installers team</span>
        </div>
        <div x-show="empFormError" x-cloak role="alert" class="sm:col-span-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium space-y-1">
            <div x-text="empFormError"></div>
            <template x-if="Object.values(empFormErrors || {}).flat().length > 1">
                <ul class="list-disc pl-4 space-y-0.5">
                    <template x-for="(msg, idx) in Object.values(empFormErrors || {}).flat()" :key="idx">
                        <li x-text="msg"></li>
                    </template>
                </ul>
            </template>
        </div>
        <button type="submit" :disabled="empFormSaving" class="min-h-[40px] bg-slate-900 text-white rounded-xl px-4 py-2 text-sm font-semibold hover:bg-slate-800 disabled:opacity-50 sm:col-span-2">
            <span x-text="empFormSaving ? 'Adding Employee...' : '+ Add Employee'"></span>
        </button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[720px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="p-3 whitespace-nowrap">ID / Code</th><th class="p-3 whitespace-nowrap">Name &amp; Login</th><th class="p-3 whitespace-nowrap">Team Role</th><th class="p-3 whitespace-nowrap">Phone</th><th class="p-3 whitespace-nowrap">Pincodes</th><th class="p-3 whitespace-nowrap">Visits Assigned</th><th class="p-3 whitespace-nowrap">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="emp in employees" :key="emp.id">
                    <tr :class="pulsedKey === ('emp_' + emp.id) ? 'confirm-pulse bg-emerald-50/50' : ''">
                        <td class="p-3 font-mono text-xs whitespace-nowrap" x-text="(emp.employee_profile?.employee_code || emp.custom_id)"></td>
                        <td class="p-3">
                            <div class="font-medium text-slate-900" x-text="emp.name"></div>
                            <div class="text-[11px] text-slate-500" x-text="emp.email || 'Phone/PIN login'"></div>
                        </td>
                        <td class="p-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-full text-xs bg-slate-100 font-semibold" x-text="emp.sub_role || emp.role"></span>
                                <span x-show="emp.is_supervisor && canBeSupervisor(emp.sub_role)" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">Supervisor</span>
                                <span x-show="emp.sub_role === 'manager'" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-900 border border-blue-200">Installers Supervisor</span>
                                <span x-show="emp.is_active === false" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700">Inactive</span>
                            </div>
                        </td>
                        <td class="p-3 text-xs whitespace-nowrap" x-text="emp.phone"></td>
                        <td class="p-3 text-xs font-mono" x-text="(emp.assigned_pincodes||[]).join(', ')"></td>
                        <td class="p-3 text-xs font-bold" x-text="emp.total_visits_assigned ?? 0"></td>
                        <td class="p-3 whitespace-nowrap">
                            <button type="button" @click="openEditEmployee(emp)" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50 whitespace-nowrap">Edit</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'employees', 'loader' => 'loadEmployees'])
</section>

{{-- Inventory & Resupply --}}
<section x-show="tab === 'admin_inventory'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">Warehouse Inventory &amp; Resupply Ledger</h2>
    <form @submit.prevent="createInventory" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 grid sm:grid-cols-6 gap-3">
        <input type="text" x-model="invForm.sku" placeholder="SKU *" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm uppercase">
        <input type="text" x-model="invForm.item_name" placeholder="Item Name *" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <select x-model="invForm.category" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm bg-white">
            <option value="solar_panel">Solar Panel</option>
            <option value="solar_inverter">Solar Inverter</option>
            <option value="data_logger">Data Logger</option>
            <option value="acdb_box">ACDB Box</option>
            <option value="dcdb_box">DCDB Box</option>
            <option value="dc_wire">DC Wire</option>
            <option value="earthing_wire">Earthing Wire</option>
            <option value="ac_cable_1">AC Cable 1</option>
            <option value="ac_cable_2">AC Cable 2</option>
            <option value="structure">Structure</option>
            <option value="base_plate">Base Plate</option>
            <option value="fastener">Fastener</option>
            <option value="nut_bolt_washer">Nut Bolt Washer</option>
            <option value="end_middle_clamp">End / Middle Clamp</option>
            <option value="mc4_connector">MC4 Connector</option>
            <option value="earthing_rod">Earthing Rod</option>
            <option value="earthing_la_bag">Earthing / LA Bag</option>
            <option value="cable_tray">Cable Tray</option>
            <option value="pvc_pipe">PVC Pipe</option>
            <option value="pvc_band">PVC Band</option>
            <option value="name_plate">Name Plate</option>
        </select>
        <input type="number" x-model="invForm.panel_capacity_wp" placeholder="Wp (opt)" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="number" x-model="invForm.available_quantity" placeholder="Initial Qty" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <button type="submit" class="min-h-[40px] bg-amber-500 text-slate-950 rounded-xl px-4 py-2 text-sm font-bold">+ Add SKU</button>
    </form>

    <template x-if="lowStockAlerts.length > 0">
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-xs text-red-800 flex flex-wrap items-center gap-2">
            <strong class="uppercase tracking-wider">Low Stock Alerts:</strong>
            <template x-for="ls in lowStockAlerts" :key="ls.id">
                <span class="px-2.5 py-1 rounded-full bg-red-100 font-semibold" x-text="ls.sku + ' (' + ls.available_quantity + ' left)'"></span>
            </template>
        </div>
    </template>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[660px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3 whitespace-nowrap">SKU</th><th class="p-3 whitespace-nowrap">Item</th><th class="p-3 whitespace-nowrap">Category</th><th class="p-3 whitespace-nowrap">Available Qty</th><th class="p-3 whitespace-nowrap">Threshold</th><th class="p-3 whitespace-nowrap">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="item in inventory" :key="item.id">
                    <tr>
                        <td class="p-3 font-mono font-bold text-xs whitespace-nowrap" x-text="item.sku"></td>
                        <td class="p-3 text-xs font-semibold" x-text="item.item_name"></td>
                        <td class="p-3 text-xs whitespace-nowrap" x-text="item.category"></td>
                        <td class="p-3 whitespace-nowrap"><span class="px-2 py-0.5 rounded-full text-xs font-bold" :class="item.is_low_stock ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-800'" x-text="item.available_quantity + ' ' + item.unit"></span></td>
                        <td class="p-3 text-xs whitespace-nowrap" x-text="item.low_stock_threshold"></td>
                        <td class="p-3 whitespace-nowrap"><button @click="openResupplyModal(item)" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 whitespace-nowrap">+ Resupply</button></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'inventory', 'loader' => 'loadInventoryPage'])

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-bold text-sm text-slate-900">Inventory Transactions Ledger</h3>
            <span class="text-xs text-slate-500" x-text="(pagination.invTransactions?.total || invTransactions.length) + ' entries'"></span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[780px] text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr><th class="p-3 whitespace-nowrap">Time</th><th class="p-3 whitespace-nowrap">SKU &amp; Item</th><th class="p-3 whitespace-nowrap">Type</th><th class="p-3 whitespace-nowrap">Change</th><th class="p-3 whitespace-nowrap">Balance</th><th class="p-3 whitespace-nowrap">Project / Invoice</th><th class="p-3 whitespace-nowrap">Actor &amp; Remarks</th></tr>
                </thead>
            <tbody class="divide-y">
                <template x-for="tx in invTransactions" :key="tx.id">
                    <tr>
                        <td class="p-3 text-xs font-mono text-slate-500" x-text="(tx.created_at || '').slice(0,19).replace('T',' ')"></td>
                        <td class="p-3 text-xs"><span class="font-mono font-bold" x-text="tx.inventory_item?.sku || '-'"></span> <span x-text="tx.inventory_item?.item_name || ''"></span></td>
                        <td class="p-3 text-xs"><span class="px-2 py-0.5 rounded-full font-semibold" :class="tx.quantity_change >= 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'" x-text="tx.transaction_type"></span></td>
                        <td class="p-3 text-xs font-bold" :class="tx.quantity_change >= 0 ? 'text-emerald-700' : 'text-red-700'" x-text="(tx.quantity_change >= 0 ? '+' : '') + tx.quantity_change"></td>
                        <td class="p-3 text-xs font-bold" x-text="tx.balance_after"></td>
                        <td class="p-3 text-xs font-mono" x-text="tx.project?.project_code || tx.supplier_invoice_no || '-'"></td>
                        <td class="p-3 text-xs text-slate-600" x-text="(tx.user?.name ? tx.user.name + ' — ' : '') + (tx.remarks || '')"></td>
                    </tr>
                </template>
            </tbody>
        </table>
        </div>
    </div>
    @include('portal.partials.pagination', ['key' => 'invTransactions', 'loader' => 'loadInvTransactionsPage'])
</section>

{{-- Admin Leads --}}
<section x-show="tab === 'admin_leads'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-bold text-slate-900">Lead Pipeline</h2>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <button @click="leadBucket='current'; loadAdminLeads(1)" :class="leadBucket==='current' ? 'bg-slate-900 text-white' : 'bg-white'" class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">Current</button>
            <button @click="leadBucket='converted'; loadAdminLeads(1)" :class="leadBucket==='converted' ? 'bg-slate-900 text-white' : 'bg-white'" class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">Converted</button>
            <button @click="leadBucket='past'; loadAdminLeads(1)" :class="leadBucket==='past' ? 'bg-slate-900 text-white' : 'bg-white'" class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">Past</button>
            <select x-model="adminLeadFilters.status" @change="loadAdminLeads(1)" class="min-h-[40px] border rounded-lg px-2.5 py-1.5 bg-white">
                <option value="">All Stages</option>
                <option value="lead">Lead</option>
                <option value="follow_up">Follow-Up</option>
                <option value="tele_follow_up">Tele Follow-Up</option>
                <option value="visit_assigned">Visit Assigned</option>
                <option value="manager_review">Manager Review</option>
                <option value="installers_onsite">Installers Onsite</option>
                <option value="documentation">Documentation</option>
                <option value="subsidy_processing">Subsidy Processing</option>
                <option value="subsidy_collection">Subsidy Collection</option>
                <option value="closed">Closed</option>
                <option value="lost">Lost</option>
            </select>
            <input type="text" x-model="adminLeadFilters.pincode" @input.debounce.350ms="loadAdminLeads(1)" placeholder="Pincode" class="min-h-[40px] border rounded-lg px-2.5 py-1.5 bg-white w-28">
        </div>
    </div>
    <div x-show="editState.kind && String(editState.kind).startsWith('adminLead:')" x-cloak>
        @include('portal.partials.edit_form', ['kindExpr' => "editState.kind && String(editState.kind).startsWith('adminLead:') ? editState.kind : '__none__'"])
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[720px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3 whitespace-nowrap">Ref</th><th class="p-3 whitespace-nowrap">Consumer</th><th class="p-3 whitespace-nowrap">Pincode</th><th class="p-3 whitespace-nowrap">kW &amp; Gate</th><th class="p-3 whitespace-nowrap">Stage / Team</th><th class="p-3 whitespace-nowrap">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-if="isSectionLoading('adminLeads') && adminLeads.length === 0">
                    <tr><td colspan="6" class="p-4 space-y-2.5 animate-pulse">
                        <div class="h-9 bg-slate-100 rounded-lg"></div>
                        <div class="h-9 bg-slate-100 rounded-lg"></div>
                        <div class="h-9 bg-slate-100 rounded-lg"></div>
                    </td></tr>
                </template>
                <template x-for="l in adminLeads" :key="l.id">
                    <tr>
                        <td class="p-3 font-mono text-xs whitespace-nowrap" x-text="l.reference_no"></td>
                        <td class="p-3">
                            <div class="font-semibold" x-text="l.consumer_name"></div>
                            <div class="text-xs text-slate-500" x-text="l.phone"></div>
                            <template x-if="canViewConsumerLocationLink() && l.whatsapp_location_link">
                                <a :href="resolveLocationUrl(l.whatsapp_location_link)" target="_blank" rel="noopener noreferrer" class="inline-flex items-center mt-1 px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold hover:bg-blue-100">Open Location Link</a>
                            </template>
                        </td>
                        <td class="p-3 font-mono text-xs whitespace-nowrap" x-text="l.pincode"></td>
                        <td class="p-3 text-xs whitespace-nowrap"><span class="font-bold" x-text="l.capacity_kw + ' kW'"></span> &bull; <span x-text="l.payment_mode"></span></td>
                        <td class="p-3 whitespace-nowrap"><span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-800 font-semibold" x-text="l.current_stage + ' (' + l.active_team + ')'"></span></td>
                        <td class="p-3 whitespace-nowrap">
                            <button x-show="isPortalAdmin()" @click="startEdit('adminLead:' + l.id, '/api/leads/' + l.id, leadEditFields(), l, () => loadAdminLeads(pagination.adminLeads.current_page), 'PUT', 'Edit Lead (' + l.reference_no + ')')" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50 whitespace-nowrap">Edit Details</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'adminLeads', 'loader' => 'loadAdminLeads'])
</section>

{{-- Admin Website Form Data Monitor & Excel Export --}}
<section x-show="tab === 'admin_website_data'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Website Form Data Monitor</h2>
            <div class="flex flex-wrap items-center gap-2 mt-1.5 text-xs">
                <span class="px-2.5 py-0.5 rounded-full bg-slate-200 text-slate-800 font-bold">Total: <span x-text="adminWebsiteCounts.total"></span></span>
                <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">Unclaimed: <span x-text="adminWebsiteCounts.unclaimed"></span></span>
                <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-900 font-bold">Occupied: <span x-text="adminWebsiteCounts.occupied"></span></span>
                <span class="px-2.5 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-bold">Showing: <span x-text="adminWebsiteCounts.showing_total"></span></span>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="downloadAdminWebsiteExcel('xlsx')"
                    :disabled="adminWebsiteExporting"
                    class="min-h-[40px] px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm disabled:opacity-50 inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                <span x-text="adminWebsiteExporting ? 'Preparing Excel...' : 'Download Excel (.xlsx)'"></span>
            </button>
            <button type="button"
                    @click="downloadAdminWebsiteExcel('csv')"
                    :disabled="adminWebsiteExporting"
                    class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-800 text-xs font-bold disabled:opacity-50 whitespace-nowrap">
                Download CSV
            </button>
        </div>
    </div>

    {{-- Filters & Serial Row Range Selector --}}
    <form @submit.prevent="loadAdminWebsiteData(1)" class="bg-white rounded-2xl border border-slate-200 p-4 space-y-3 shadow-sm">
        <div class="grid sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Occupancy Status</label>
                <select x-model="adminWebsiteFilters.occupancy" @change="loadAdminWebsiteData(1)" class="w-full min-h-[40px] border rounded-xl px-2.5 py-2 bg-white">
                    <option value="all">All Website Leads</option>
                    <option value="unclaimed">Unclaimed / Available</option>
                    <option value="occupied">Occupied / Assigned</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Tele-Sales Employee</label>
                <select x-model="adminWebsiteFilters.tele_sales_id" @change="loadAdminWebsiteData(1)" class="w-full min-h-[40px] border rounded-xl px-2.5 py-2 bg-white">
                    <option value="">All Tele-Sales Agents</option>
                    <template x-for="ag in adminWebsiteAgents" :key="ag.id">
                        <option :value="String(ag.id)" x-text="ag.name + (ag.custom_id ? ' (' + ag.custom_id + ')' : '')"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">From Date</label>
                <input type="date" x-model="adminWebsiteFilters.date_from" @change="loadAdminWebsiteData(1)" class="w-full min-h-[40px] border rounded-xl px-2.5 py-2 bg-white">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">To Date</label>
                <input type="date" x-model="adminWebsiteFilters.date_to" @change="loadAdminWebsiteData(1)" class="w-full min-h-[40px] border rounded-xl px-2.5 py-2 bg-white">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Pincode</label>
                <input type="text" x-model="adminWebsiteFilters.pincode" @input.debounce.350ms="loadAdminWebsiteData(1)" placeholder="e.g. 244302" maxlength="6" class="w-full min-h-[40px] border rounded-xl px-2.5 py-2 bg-white">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 mb-1">Search</label>
                <input type="text" x-model="adminWebsiteFilters.search" @input.debounce.350ms="loadAdminWebsiteData(1)" placeholder="Name, phone, remark..." class="w-full min-h-[40px] border rounded-xl px-2.5 py-2 bg-white">
            </div>
        </div>

        <div class="flex flex-wrap items-end justify-between gap-3 pt-2 border-t border-slate-100 text-xs">
            <div class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Serial Row From (#)</label>
                    <input type="number" min="1" x-model="adminWebsiteFilters.from" placeholder="1" class="w-24 min-h-[40px] border rounded-xl px-2.5 py-1.5 bg-white font-mono">
                </div>
                <div>
                    <label class="block font-semibold text-slate-600 mb-1">Serial Row To (#)</label>
                    <input type="number" min="1" x-model="adminWebsiteFilters.to" placeholder="10" class="w-24 min-h-[40px] border rounded-xl px-2.5 py-1.5 bg-white font-mono">
                </div>
                <button type="submit" class="min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-900 text-white font-bold hover:bg-slate-800">Apply Filters &amp; Range</button>
                <button type="button" @click="applyAdminWebsiteQuickRange(1, 10)" class="min-h-[40px] px-3 py-2 rounded-xl bg-amber-100 text-amber-900 font-bold hover:bg-amber-200">Rows 1 to 10</button>
                <button type="button" @click="resetAdminWebsiteFilters()" class="min-h-[40px] px-3 py-2 rounded-xl bg-slate-100 text-slate-700 font-semibold hover:bg-slate-200">Reset</button>
            </div>
            <div class="text-[11px] text-slate-500">
                <span x-show="adminWebsiteFilters.from || adminWebsiteFilters.to" x-text="'Slicing rows #' + (adminWebsiteFilters.from || 1) + ' to #' + (adminWebsiteFilters.to || ((Number(adminWebsiteFilters.from || 1)) + 9)) + ' for table & Excel export'"></span>
            </div>
        </div>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
        <table class="w-full min-w-[960px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b">
                <tr>
                    <th class="p-3 whitespace-nowrap">Serial #</th>
                    <th class="p-3 whitespace-nowrap">Consumer Name</th>
                    <th class="p-3 whitespace-nowrap">Phone</th>
                    <th class="p-3 whitespace-nowrap">Address</th>
                    <th class="p-3 whitespace-nowrap">Pincode</th>
                    <th class="p-3 whitespace-nowrap">Capacity kW</th>
                    <th class="p-3 whitespace-nowrap">Remark</th>
                    <th class="p-3 whitespace-nowrap">Submitted At</th>
                    <th class="p-3 whitespace-nowrap">Occupied / Called By</th>
                    <th class="p-3 whitespace-nowrap">Stage</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <template x-if="isSectionLoading('adminWebsiteData') && adminWebsiteLeads.length === 0">
                    <tr><td colspan="10" class="p-4 space-y-2.5 animate-pulse">
                        <div class="h-10 bg-slate-100 rounded-lg"></div>
                        <div class="h-10 bg-slate-100 rounded-lg"></div>
                        <div class="h-10 bg-slate-100 rounded-lg"></div>
                    </td></tr>
                </template>
                <template x-if="!isSectionLoading('adminWebsiteData') && adminWebsiteLeads.length === 0">
                    <tr>
                        <td colspan="10" class="p-8 text-center text-sm text-slate-500">No website form entries match these filters.</td>
                    </tr>
                </template>
                <template x-for="l in adminWebsiteLeads" :key="l.id">
                    <tr class="hover:bg-slate-50/70">
                        <td class="p-3 font-mono text-xs font-bold text-slate-700" x-text="'#' + l.serial_no"></td>
                        <td class="p-3">
                            <div class="font-bold text-slate-900" x-text="l.consumer_name"></div>
                            <div class="font-mono text-[11px] text-amber-700" x-text="l.reference_no"></div>
                        </td>
                        <td class="p-3 text-xs font-mono" x-text="l.phone"></td>
                        <td class="p-3 text-xs text-slate-700 max-w-[240px]" x-text="l.address"></td>
                        <td class="p-3 text-xs font-mono" x-text="l.pincode"></td>
                        <td class="p-3 text-xs">
                            <div class="font-bold" x-text="l.capacity_kw + ' kW'"></div>
                            <div class="text-[10px] text-slate-500" x-text="l.payment_mode === 'post_connection' ? 'Post-Conn' : 'Pre-Pay'"></div>
                        </td>
                        <td class="p-3 text-xs text-slate-700 max-w-[220px]" x-text="l.remark || '-'"></td>
                        <td class="p-3 text-xs font-mono text-slate-600" x-text="formatDateTime(l.submitted_at || l.created_at)"></td>
                        <td class="p-3 text-xs">
                            <template x-if="l.occupied_by_name || l.tele_sales?.name">
                                <div>
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900"
                                          x-text="'Occupied by: ' + (l.occupied_by_name || l.tele_sales?.name)"></span>
                                    <div x-show="l.claimed_at" class="text-[10px] font-mono text-slate-500 mt-0.5" x-text="'Claimed: ' + formatDateTime(l.claimed_at)"></div>
                                </div>
                            </template>
                            <template x-if="!l.occupied_by_name && !l.tele_sales?.name">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">Unassigned</span>
                            </template>
                        </td>
                        <td class="p-3 text-xs">
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-semibold" x-text="l.current_stage"></span>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'adminWebsiteData', 'loader' => 'loadAdminWebsiteData'])
</section>

{{-- Admin Projects --}}
<section x-show="tab === 'admin_projects'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-bold text-slate-900">Solar Projects Lifecycle</h2>
        <div class="flex flex-wrap items-center gap-2 text-xs w-full sm:w-auto">
            <button @click="projectBucket='upcoming'; loadAdminProjects(1)" :class="projectBucket==='upcoming' ? 'bg-slate-900 text-white' : 'bg-white'" class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">Upcoming</button>
            <button @click="projectBucket='undergoing'; loadAdminProjects(1)" :class="projectBucket==='undergoing' ? 'bg-slate-900 text-white' : 'bg-white'" class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">Undergoing</button>
            <button @click="projectBucket='completed'; loadAdminProjects(1)" :class="projectBucket==='completed' ? 'bg-slate-900 text-white' : 'bg-white'" class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">Completed</button>
            <input type="text" x-model="adminProjectFilters.search" @input.debounce.350ms="loadAdminProjects(1)" placeholder="Search code, consumer, serial..." class="min-h-[40px] border rounded-lg px-2.5 py-1.5 bg-white w-full sm:w-auto">
        </div>
    </div>
    {{-- Global Serial Lookup --}}
    <form @submit.prevent="lookupAdminSerial()" class="bg-white rounded-2xl border border-slate-200 p-3 flex flex-wrap items-center gap-2 text-xs">
        <span class="font-bold text-slate-700">Global Serial Lookup:</span>
        <input type="text" x-model="serialLookup.query" @input.debounce.350ms="if (serialLookup.query.trim().length >= 3) lookupAdminSerial()" placeholder="Enter exact Barcode / Serial No." class="min-h-[40px] border rounded-lg px-2.5 py-1.5 bg-slate-50 font-mono uppercase flex-1 min-w-[200px]">
        <button type="submit" :disabled="serialLookup.loading" class="min-h-[40px] px-3.5 py-1.5 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-800 disabled:opacity-50" x-text="serialLookup.loading ? 'Searching...' : 'Lookup Serial'"></button>
        <template x-if="serialLookup.error">
            <span class="text-red-600 font-semibold" x-text="serialLookup.error"></span>
        </template>
        <template x-if="serialLookup.result">
            <div class="w-full mt-1 p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="font-mono font-bold text-slate-900" x-text="serialLookup.result.equipment_serial?.serial_number"></span>
                    <span class="text-slate-600 ml-2" x-text="'(' + (serialLookup.result.equipment_serial?.equipment_type || '') + (serialLookup.result.equipment_serial?.panel_capacity_wp ? ' • ' + serialLookup.result.equipment_serial.panel_capacity_wp + ' Wp' : '') + ') • Project: ' + (serialLookup.result.project?.project_code || '-') + ' — ' + (serialLookup.result.project?.lead?.consumer_name || '-')"></span>
                </div>
                <button type="button" x-show="serialLookup.result.project?.id" @click="openAdminProject(serialLookup.result.project.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-emerald-700 text-white font-semibold">Open Project</button>
            </div>
        </template>
    </form>
    <div class="overflow-x-auto">
                <template x-if="isSectionLoading('adminProjects') && adminProjects.length === 0">
            <div class="grid md:grid-cols-2 gap-4">
                <template x-for="i in 4" :key="i">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                        <div class="h-4 w-32 ztrack-skeleton rounded"></div>
                        <div class="h-5 w-48 ztrack-skeleton rounded"></div>
                        <div class="h-3 w-36 ztrack-skeleton rounded"></div>
                    </div>
                </template>
            </div>
        </template>
        <div class="grid md:grid-cols-2 gap-4" x-show="!isSectionLoading('adminProjects') || adminProjects.length > 0">
            <template x-for="p in adminProjects" :key="p.id">
                <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 space-y-3 min-w-0 focus-staged-card"
                     :class="[
                         pulsedKey === ('adminProj_' + p.id) ? 'confirm-pulse' : '',
                         isFocusedCard(['adminAssign_' + p.id]) ? 'focus-staged-active' : (hasActiveInlineFocus() ? 'focus-staged-dim' : '')
                     ]">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-xs font-mono text-amber-700 font-bold" x-text="p.project_code"></span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800" x-text="(p.lead?.capacity_kw || '-') + ' kW'"></span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700" x-text="'PIN ' + (p.lead?.pincode || '-')"></span>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100" x-text="p.current_stage + ' / ' + p.active_team"></span>
                            </div>
                            <h3 class="font-bold text-slate-900 break-words" x-text="p.lead ? p.lead.consumer_name : p.project_code"></h3>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button type="button"
                                    @click="toggleCardExpand('adminProj_' + p.id)"
                                    :aria-expanded="isCardExpanded('adminProj_' + p.id).toString()"
                                    class="min-h-[40px] px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 inline-flex items-center gap-1">
                                <span x-text="isCardExpanded('adminProj_' + p.id) ? 'Hide' : 'Team &amp; Meta'"></span>
                                <svg class="w-3.5 h-3.5 icon-blur-crossfade" :class="isCardExpanded('adminProj_' + p.id) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <button type="button" @click="openAssignProjectModal(p, true); toggleInlineAssign('adminAssign_' + p.id)" class="inline-flex items-center justify-center min-h-[40px] px-3 py-2 rounded-lg bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600 whitespace-nowrap">Assign / Reassign</button>
                            <a :href="'/admin/projects/' + p.id" @click.prevent="openAdminProject(p.id)" class="btn-fitts-primary inline-flex items-center justify-center min-h-[40px] px-3 py-2 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 whitespace-nowrap">Media &amp; Serials</a>
                        </div>
                    </div>

                    {{-- Progressive Disclosure: Secondary Team & Subsidy Metadata --}}
                    <div class="in-place-morph" :class="isCardExpanded('adminProj_' + p.id) ? 'is-open' : ''">
                        <div class="in-place-morph-inner">
                            <div class="pt-2 border-t border-slate-100 space-y-2 text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-slate-500" x-text="'Phone: ' + (p.lead?.phone || '-')"></span>
                                    <span x-show="p.ca_number || p.lead?.ca_number" class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 font-mono text-[10px] font-bold text-amber-900" x-text="'CA: ' + (p.ca_number || p.lead?.ca_number)"></span>
                                    <template x-if="canViewConsumerLocationLink() && p.lead?.whatsapp_location_link">
                                        <a :href="resolveLocationUrl(p.lead.whatsapp_location_link)" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold hover:bg-blue-100">Open Location Link</a>
                                    </template>
                                </div>
                                <div class="text-[11px] text-slate-600 grid sm:grid-cols-2 gap-1">
                                    <div>Tele-Sales: <strong x-text="p.tele_sales?.name || 'Unassigned'"></strong></div>
                                    <div>Sales Exec: <strong x-text="p.sales_executive?.name || 'Unassigned'"></strong></div>
                                    <div>Manager: <strong x-text="p.manager?.name || 'Unassigned'"></strong></div>
                                    <div>Installer: <strong x-text="p.installer?.name || 'Unassigned'"></strong></div>
                                    <div>Documentator: <strong x-text="p.documentator?.name || 'Unassigned'"></strong></div>
                                    <div>Subsidy: <strong x-text="p.subsidy_team?.name || 'Unassigned'"></strong></div>
                                    <div>Collection: <strong x-text="p.collection_team?.name || 'Unassigned'"></strong></div>
                                </div>
                                <div class="flex flex-wrap justify-between gap-2 text-xs text-slate-600 pt-2 border-t">
                                    <span>Status: <strong x-text="p.status"></strong></span>
                                    <span>Central: <strong x-text="p.subsidy_and_collection?.central_subsidy_status || 'not_processed'"></strong> | State: <strong x-text="p.subsidy_and_collection?.state_subsidy_status || 'not_processed'"></strong></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- In-Place Morphing: Assign Team Member --}}
                    <div class="in-place-morph" :class="inlineAssignKey === ('adminAssign_' + p.id) ? 'is-open' : ''">
                        <div class="in-place-morph-inner">
                            <form @submit.prevent="saveProjectAssignments(); inlineAssignKey = ''" class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 space-y-3 text-xs">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-900">Assign Team Members (<span x-text="p.project_code"></span>)</span>
                                    <button type="button" @click="toggleInlineAssign('adminAssign_' + p.id)" class="text-slate-500 hover:text-slate-800 font-bold text-base px-2">&times;</button>
                                </div>
                                <div class="grid sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="font-semibold block mb-1">Tele-Sales</label>
                                        <select x-model="assignProjectModal.tele_sales_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('tele_sales')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="font-semibold block mb-1">Sales Exec</label>
                                        <select x-model="assignProjectModal.sales_executive_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('sales_executive')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="font-semibold block mb-1">Manager</label>
                                        <select x-model="assignProjectModal.manager_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('manager')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="font-semibold block mb-1">Installer</label>
                                        <select x-model="assignProjectModal.installer_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('installer')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="font-semibold block mb-1">Documentator</label>
                                        <select x-model="assignProjectModal.documentator_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('documentator')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="font-semibold block mb-1">Subsidy Team</label>
                                        <select x-model="assignProjectModal.subsidy_team_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('subsidy_team')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="font-semibold block mb-1">Collection Team</label>
                                        <select x-model="assignProjectModal.collection_team_id" class="w-full min-h-[40px] border rounded-lg px-2 py-1.5 bg-white">
                                            <option value="">-- Unassigned --</option>
                                            <template x-for="emp in employeesForRole('collection_team')" :key="emp.id"><option :value="String(emp.id)" x-text="emp.name"></option></template>
                                        </select>
                                    </div>
                                </div>
                                <div class="flex flex-wrap justify-end gap-3">
                                    <button type="button" @click="toggleInlineAssign('adminAssign_' + p.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                                    <button type="submit" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800">Save Team Assignments</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
    @include('portal.partials.pagination', ['key' => 'adminProjects', 'loader' => 'loadAdminProjects'])
</section>

{{-- Admin Quotations --}}
<section x-show="tab === 'admin_quotations'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Quotations Browser</h2>
    <div x-show="editState.kind && String(editState.kind).startsWith('adminQuote:')" x-cloak>
        @include('portal.partials.edit_form', ['kindExpr' => "editState.kind && String(editState.kind).startsWith('adminQuote:') ? editState.kind : '__none__'"])
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[740px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3 whitespace-nowrap">Quote No</th><th class="p-3 whitespace-nowrap">Consumer</th><th class="p-3 whitespace-nowrap">Stage</th><th class="p-3 whitespace-nowrap">Capacity</th><th class="p-3 whitespace-nowrap">Net Payable</th><th class="p-3 whitespace-nowrap">R2 PDF</th><th class="p-3 whitespace-nowrap">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="q in quotations" :key="q.id">
                    <tr>
                        <td class="p-3 font-mono text-xs whitespace-nowrap" x-text="q.quote_number"></td>
                        <td class="p-3" x-text="q.lead ? q.lead.consumer_name + ' (' + q.lead.phone + ')' : '-'"></td>
                        <td class="p-3 text-xs whitespace-nowrap" x-text="q.generated_stage"></td>
                        <td class="p-3 text-xs font-bold whitespace-nowrap" x-text="q.capacity_kw + ' kW'"></td>
                        <td class="p-3 font-semibold whitespace-nowrap" x-text="'Rs. ' + q.net_payable"></td>
                        <td class="p-3 whitespace-nowrap"><a :href="portalMediaUrl('quotation', q.id, false)" :download="q.download_filename || cleanDocFilename('quotation', {refNo: q.lead?.reference_no, quoteNumber: q.quote_number, consumerName: q.lead?.consumer_name})" target="_blank" class="inline-flex items-center min-h-[40px] px-2 text-xs text-amber-600 underline font-semibold">Download PDF</a></td>
                        <td class="p-3 whitespace-nowrap">
                            <button x-show="isPortalAdmin()" @click="startEdit('adminQuote:' + q.id, '/api/quotations/' + q.id, quotationEditFields(), normalizeQuoteRecord(q), () => loadQuotations(pagination.quotations.current_page), 'PUT', 'Edit Quotation (' + q.quote_number + ')')" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50 whitespace-nowrap">Edit Details</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'quotations', 'loader' => 'loadQuotations'])
</section>

{{-- Admin KYC Vault --}}
<section x-show="tab === 'admin_kyc'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">KYC Document Vault</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[700px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3 whitespace-nowrap">Project</th><th class="p-3 whitespace-nowrap">Status</th><th class="p-3 whitespace-nowrap">R2 Links</th><th class="p-3 whitespace-nowrap">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="doc in kycVault" :key="doc.id">
                    <tr :class="pulsedKey === ('kyc_' + doc.id) ? 'confirm-pulse bg-emerald-50/50' : ''">
                        <td class="p-3 text-xs font-mono" x-text="doc.project ? doc.project.project_code + ' - ' + (doc.lead?.consumer_name || '') : '-'"></td>
                        <td class="p-3 text-xs" x-text="doc.verification_status"></td>
                        <td class="p-3 text-xs space-x-2">
                            <template x-if="doc.aadhaar_front_r2_url"><a :href="portalMediaUrl('kyc_aadhaar_front', doc.id, false)" :download="cleanDocFilename('kyc_aadhaar_front', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, url: doc.aadhaar_front_r2_url})" target="_blank" class="text-amber-600 underline">Aadhaar F</a></template>
                            <template x-if="doc.aadhaar_back_r2_url"><a :href="portalMediaUrl('kyc_aadhaar_back', doc.id, false)" :download="cleanDocFilename('kyc_aadhaar_back', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, url: doc.aadhaar_back_r2_url})" target="_blank" class="text-amber-600 underline">Aadhaar B</a></template>
                            <template x-if="doc.pan_front_r2_url"><a :href="portalMediaUrl('kyc_pan_front', doc.id, false)" :download="cleanDocFilename('kyc_pan_front', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, url: doc.pan_front_r2_url})" target="_blank" class="text-amber-600 underline">PAN</a></template>
                            <template x-if="doc.cancelled_cheque_image_r2_url"><a :href="portalMediaUrl('kyc_cancelled_cheque', doc.id, false)" :download="cleanDocFilename('kyc_cancelled_cheque', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, url: doc.cancelled_cheque_image_r2_url})" target="_blank" class="text-amber-600 underline">Cheque</a></template>
                            <template x-if="doc.electricity_bill_pdf_r2_url"><a :href="portalMediaUrl('kyc_electricity_bill', doc.id, false)" :download="cleanDocFilename('kyc_electricity_bill', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, consumerName: doc.lead?.consumer_name, url: doc.electricity_bill_pdf_r2_url})" target="_blank" class="text-amber-600 underline">Bill</a></template>
                            <template x-if="doc.vendor_customer_agreement_pdf_r2_url"><a :href="portalMediaUrl('kyc_agreement', doc.id, false)" :download="cleanDocFilename('kyc_agreement', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, consumerName: doc.lead?.consumer_name, url: doc.vendor_customer_agreement_pdf_r2_url})" target="_blank" class="text-amber-600 underline">Agreement</a></template>
                            <template x-if="doc.installation_site_image_r2_url"><a :href="portalMediaUrl('kyc_site_image', doc.id, false)" :download="cleanDocFilename('kyc_site_image', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, url: doc.installation_site_image_r2_url})" target="_blank" class="text-amber-600 underline">Site</a></template>
                            <template x-if="doc.consumer_signature_image_r2_url"><a :href="portalMediaUrl('kyc_signature', doc.id, false)" :download="cleanDocFilename('kyc_signature', {refNo: doc.lead?.reference_no, projectCode: doc.project?.project_code, url: doc.consumer_signature_image_r2_url})" target="_blank" class="text-amber-600 underline">Sign</a></template>
                            <template x-if="doc.documentator_compiled_pdf_r2_url"><a :href="portalMediaUrl('documentator_compiled', doc.id, false)" :download="cleanDocFilename('documentator_compiled', {projectCode: doc.project?.project_code, refNo: doc.lead?.reference_no, consumerName: doc.lead?.consumer_name})" target="_blank" class="text-emerald-700 font-bold underline">Compiled PDF</a></template>
                            <template x-if="doc.location_map_url">
                                <a :href="doc.location_map_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                            </template>
                        </td>
                        <td class="p-3 whitespace-nowrap">
                            <div class="flex flex-wrap gap-2">
                                <button @click="verifyKyc(doc.id, 'verified')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-semibold hover:bg-emerald-200 whitespace-nowrap">Verify</button>
                                <button @click="verifyKyc(doc.id, 'rejected')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg bg-red-100 text-red-800 text-xs font-semibold hover:bg-red-200 whitespace-nowrap">Reject</button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'kycVault', 'loader' => 'loadKycVault'])
</section>

{{-- Admin Subsidies --}}
<section x-show="tab === 'admin_subsidies'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Dual Subsidy Status Overview</h2>
    <div class="grid md:grid-cols-2 gap-4">
        <template x-for="sp in subsidyProjects" :key="sp.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                <div class="flex justify-between">
                    <div>
                        <div class="font-bold text-slate-900" x-text="sp.project_code + ' — ' + (sp.lead?.consumer_name || '')"></div>
                        <div x-show="sp.site_assessment_form?.ca_number || sp.lead?.ca_number" class="mt-0.5 inline-flex items-center gap-1.5 text-[11px] font-mono font-bold text-amber-900 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded">
                            <span x-text="'CA No: ' + (sp.site_assessment_form?.ca_number || sp.lead?.ca_number)"></span>
                            <button type="button" @click="copyText(sp.site_assessment_form?.ca_number || sp.lead?.ca_number, 'CA Number copied')" class="text-amber-700 underline text-[10px]">Copy</button>
                        </div>
                    </div>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 h-fit" x-text="sp.current_stage"></span>
                </div>
                <div class="text-xs text-slate-600">
                    Central: <strong x-text="sp.subsidy_and_collection?.central_subsidy_status"></strong> |
                    State: <strong x-text="sp.subsidy_and_collection?.state_subsidy_status"></strong>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'subsidyProjects', 'loader' => 'loadAdminSubsidies'])
</section>

{{-- Super Admin Audit Logs --}}
<section x-show="tab === 'admin_audit'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">System Audit Logs (Super Admin)</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3 whitespace-nowrap">Time</th><th class="p-3 whitespace-nowrap">Actor</th><th class="p-3 whitespace-nowrap">Action</th><th class="p-3 whitespace-nowrap">Target</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="log in auditLogs" :key="log.id">
                    <tr>
                        <td class="p-3 text-xs font-mono whitespace-nowrap" x-text="log.created_at"></td>
                        <td class="p-3 text-xs" x-text="(log.user?.name || 'System') + ' (' + log.role + ')'"></td>
                        <td class="p-3 text-xs font-bold" x-text="log.action"></td>
                        <td class="p-3 text-xs font-mono whitespace-nowrap" x-text="log.target_table + '#' + log.target_id"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'auditLogs', 'loader' => 'loadAuditLogs'])
</section>

{{-- Super Admin Dynamic Form Definitions --}}
<section x-show="tab === 'admin_forms'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Dynamic Form Definitions (Self-Adjustable Schema)</h2>
    <form @submit.prevent="createFormDefinition" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 grid sm:grid-cols-6 gap-3 items-center">
        <select x-model="newFormDef.form_name" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm bg-white">
            <option value="site_assessment_form">Site Assessment Form</option>
            <option value="lead_form">Lead Form</option>
        </select>
        <input type="text" x-model="newFormDef.field_key" placeholder="field_key *" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="newFormDef.field_label" placeholder="Field Label *" required class="min-h-[40px] border rounded-xl px-3 py-2 text-sm">
        <select x-model="newFormDef.field_type" class="min-h-[40px] border rounded-xl px-3 py-2 text-sm bg-white">
            <option value="text">Text</option>
            <option value="number">Number</option>
            <option value="select">Select</option>
            <option value="boolean">Boolean</option>
            <option value="date">Date</option>
        </select>
        <label class="inline-flex items-center gap-2 min-h-[40px] text-xs font-semibold text-slate-700">
            <input type="checkbox" x-model="newFormDef.is_required" class="rounded"> Required
        </label>
        <button type="submit" class="min-h-[40px] bg-slate-900 text-white rounded-xl px-4 py-2 text-sm font-semibold">+ Add Field</button>
    </form>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full min-w-[660px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3 whitespace-nowrap">Form</th><th class="p-3 whitespace-nowrap">Key</th><th class="p-3 whitespace-nowrap">Label</th><th class="p-3 whitespace-nowrap">Type</th><th class="p-3 whitespace-nowrap">Required</th><th class="p-3 whitespace-nowrap">Active</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="def in formDefinitions" :key="def.id">
                    <tr :class="pulsedKey === ('formDef_' + def.id) ? 'confirm-pulse bg-emerald-50/50' : ''">
                        <td class="p-3 text-xs font-mono whitespace-nowrap" x-text="def.form_name"></td>
                        <td class="p-3 text-xs font-mono font-bold whitespace-nowrap" x-text="def.field_key"></td>
                        <td class="p-3 text-xs" x-text="def.field_label"></td>
                        <td class="p-3 text-xs whitespace-nowrap" x-text="def.field_type"></td>
                        <td class="p-3 text-xs whitespace-nowrap"><button @click="toggleFormDef(def, 'is_required')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1 rounded bg-slate-100 font-semibold" x-text="def.is_required ? 'Yes' : 'No'"></button></td>
                        <td class="p-3 text-xs whitespace-nowrap"><button @click="toggleFormDef(def, 'is_active')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1 rounded font-semibold" :class="def.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'" x-text="def.is_active ? 'Active' : 'Inactive'"></button></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

@push('modals')
{{-- Resupply Modal --}}
<div x-show="resupplyModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center gap-2">
            <h3 class="font-bold text-lg">Resupply <span x-text="resupplyModal.item?.sku"></span></h3>
            <button @click="resupplyModal.open=false" class="inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-lg text-slate-500 hover:bg-slate-100 font-bold text-xl">&times;</button>
        </div>
        <div class="space-y-3 text-sm">
            <div><label class="text-xs font-semibold">Resupply Quantity *</label><input type="number" min="1" x-model="resupplyModal.resupply_quantity" class="w-full min-h-[40px] border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Supplier Invoice No</label><input type="text" x-model="resupplyModal.supplier_invoice_no" class="w-full min-h-[40px] border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Remarks</label><input type="text" x-model="resupplyModal.remarks" class="w-full min-h-[40px] border rounded-xl px-3 py-2"></div>
        </div>
        <button @click="submitResupply()" class="w-full min-h-[44px] py-2.5 rounded-xl bg-amber-500 text-slate-950 font-bold text-sm">Confirm Resupply</button>
    </div>
</div>

{{-- Admin Project Team Assignment / Reassignment Modal --}}
<div x-show="assignProjectModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="saveProjectAssignments()" class="bg-white rounded-2xl max-w-xl w-full p-5 sm:p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center border-b pb-3 gap-2">
            <div class="min-w-0">
                <h3 class="font-bold text-lg truncate">Assign / Reassign Team — <span x-text="assignProjectModal.project?.project_code"></span></h3>
                <p class="text-xs text-slate-500 truncate" x-text="assignProjectModal.project?.lead?.consumer_name || ''"></p>
            </div>
            <button type="button" @click="assignProjectModal.open=false" class="inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-lg text-slate-500 hover:bg-slate-100 font-bold text-xl shrink-0">&times;</button>
        </div>
        <div class="grid sm:grid-cols-2 gap-3 text-xs">
            <div>
                <label class="font-semibold block mb-1">Tele-Sales</label>
                <select x-model="assignProjectModal.tele_sales_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('tele_sales')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.tele_sales_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Sales Executive</label>
                <select x-model="assignProjectModal.sales_executive_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('sales_executive')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.sales_executive_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Operations Manager</label>
                <select x-model="assignProjectModal.manager_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('manager')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.manager_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Installer</label>
                <select x-model="assignProjectModal.installer_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('installer')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.installer_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Documentator</label>
                <select x-model="assignProjectModal.documentator_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('documentator')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.documentator_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Subsidy Team</label>
                <select x-model="assignProjectModal.subsidy_team_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('subsidy_team')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.subsidy_team_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Collection Team</label>
                <select x-model="assignProjectModal.collection_team_id" class="w-full border rounded-xl px-3 py-2">
                    <option value="">-- Unassigned --</option>
                    <template x-for="emp in employeesForRole('collection_team')" :key="emp.id">
                        <option :value="String(emp.id)" :selected="String(emp.id) === assignProjectModal.collection_team_id" x-text="emp.name"></option>
                    </template>
                </select>
            </div>
        </div>
        <button type="submit" class="w-full min-h-[44px] py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm hover:bg-slate-800">Save Team Assignments</button>
    </form>
</div>

{{-- Admin Employee Edit Modal --}}
<div x-show="editEmpModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="saveEditEmployee()" class="bg-white rounded-2xl max-w-lg w-full p-5 sm:p-6 space-y-3 my-auto shadow-xl text-xs">
        <div class="flex justify-between items-center border-b pb-3 gap-2">
            <h3 class="font-bold text-base text-slate-900">Edit Employee &amp; Supervisor Role</h3>
            <button type="button" @click="editEmpModal.open=false" class="inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-lg text-slate-500 hover:bg-slate-100 font-bold text-xl shrink-0">&times;</button>
        </div>
        <div class="grid sm:grid-cols-2 gap-3">
            <div>
                <label class="font-semibold block mb-1">Full Name *</label>
                <input type="text" x-model="editEmpModal.name" required class="w-full border rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="font-semibold block mb-1">Phone *</label>
                <input type="text" x-model="editEmpModal.phone" required class="w-full border rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="font-semibold block mb-1">Work Email</label>
                <input type="email" x-model="editEmpModal.email" class="w-full border rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="font-semibold block mb-1">Department Role</label>
                <select x-model="editEmpModal.sub_role" @change="if (!canBeSupervisor(editEmpModal.sub_role)) editEmpModal.is_supervisor = false" :disabled="editEmpModal.role !== 'employee'" class="w-full border rounded-xl px-3 py-2">
                    <option value="tele_sales">Tele-Sales</option>
                    <option value="sales_executive">Sales Executive</option>
                    <option value="manager">Manager</option>
                    <option value="installer">Installer</option>
                    <option value="documentator">Documentator</option>
                    <option value="subsidy_team">Subsidy Team</option>
                    <option value="collection_team">Collection Team</option>
                </select>
            </div>
            <div>
                <label class="font-semibold block mb-1">Assigned Pincodes (CSV)</label>
                <input type="text" x-model="editEmpModal.pincodes_csv" class="w-full border rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="font-semibold block mb-1">Max Daily Visits</label>
                <input type="number" x-model="editEmpModal.max_daily_visits" class="w-full border rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="font-semibold block mb-1">Reset Password (optional)</label>
                <input type="password" x-model="editEmpModal.password" placeholder="Leave blank to keep" class="w-full border rounded-xl px-3 py-2">
            </div>
            <div>
                <label class="font-semibold block mb-1">New 4-Digit PIN (optional)</label>
                <input type="text" x-model="editEmpModal.pin_code" maxlength="4" placeholder="e.g. 1234" class="w-full border rounded-xl px-3 py-2">
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-4 pt-1">
            <label x-show="editEmpModal.role === 'employee' && canBeSupervisor(editEmpModal.sub_role)" x-cloak class="inline-flex items-center gap-2 font-semibold text-slate-800 cursor-pointer">
                <input type="checkbox" x-model="editEmpModal.is_supervisor" class="rounded border-slate-300 text-amber-600">
                <span>Is Department Supervisor</span>
            </label>
            <div x-show="editEmpModal.role === 'employee' && editEmpModal.sub_role === 'manager'" x-cloak class="px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 font-semibold">
                Acts as Supervisor for the Installers team
            </div>
            <label class="inline-flex items-center gap-2 font-semibold text-slate-800 cursor-pointer">
                <input type="checkbox" x-model="editEmpModal.is_active" class="rounded border-slate-300 text-emerald-600">
                <span>Active Account</span>
            </label>
        </div>
        <div x-show="editEmpModal.error" x-cloak role="alert" class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium space-y-1">
            <div x-text="editEmpModal.error"></div>
            <template x-if="Object.values(editEmpModal.errors || {}).flat().length > 1">
                <ul class="list-disc pl-4 space-y-0.5">
                    <template x-for="(msg, idx) in Object.values(editEmpModal.errors || {}).flat()" :key="idx">
                        <li x-text="msg"></li>
                    </template>
                </ul>
            </template>
        </div>
        <button type="submit" :disabled="editEmpModal.saving" class="w-full min-h-[44px] py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm hover:bg-slate-800 disabled:opacity-50">
            <span x-text="editEmpModal.saving ? 'Saving...' : 'Save Changes'"></span>
        </button>
    </form>
</div>

{{-- Admin Project Media Modal --}}
<div x-show="projectDetailModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <div x-show="projectDetailModal.loading" class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 my-auto shadow-xl animate-pulse">
        <div class="h-5 w-48 bg-slate-200 rounded"></div>
        <div class="grid sm:grid-cols-2 gap-3">
            <div class="h-20 bg-slate-100 rounded-xl"></div>
            <div class="h-20 bg-slate-100 rounded-xl"></div>
        </div>
        <div class="h-28 bg-slate-100 rounded-xl"></div>
    </div>
    <div class="bg-white rounded-2xl max-w-2xl w-full p-4 sm:p-6 space-y-4 my-auto max-h-[85vh] overflow-y-auto shadow-xl" x-show="!projectDetailModal.loading && projectDetailModal.project">
        <div class="flex justify-between items-center border-b pb-3 gap-2">
            <h3 class="font-bold text-base sm:text-lg min-w-0 break-words" x-text="projectDetailModal.project?.project_code + ' — Details & R2 Media Vault'"></h3>
            <button @click="projectDetailModal.open=false; cancelEdit()" class="inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-lg text-slate-500 hover:bg-slate-100 font-bold text-xl shrink-0">&times;</button>
        </div>
        <div class="space-y-4 text-xs">
            {{-- Consumer & Lead Details --}}
            <template x-if="projectDetailModal.project?.lead">
                <div class="rounded-xl border border-slate-200 p-3 bg-slate-50 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-slate-800">Consumer &amp; Lead Details</div>
                        <button x-show="projectDetailModal.perms?.lead" @click="startEdit('projLead', '/api/leads/' + projectDetailModal.project.lead.id, leadEditFields(), projectDetailModal.project.lead, () => Promise.all([openAdminProject(projectDetailModal.project.id), loadAdminProjects()]), 'PUT', 'Edit Lead Details')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                    </div>
                    <div x-show="!isEditing('projLead')" class="grid sm:grid-cols-2 gap-1.5 text-slate-700">
                        <div><strong>Consumer:</strong> <span x-text="projectDetailModal.project.lead.consumer_name"></span></div>
                        <div><strong>Phone:</strong> <span x-text="projectDetailModal.project.lead.phone"></span></div>
                        <div>
                            <strong>CA Number:</strong>
                            <span class="font-mono font-bold text-amber-900" x-text="projectDetailModal.project.ca_number || projectDetailModal.project.lead.ca_number || '-'"></span>
                            <button type="button" x-show="projectDetailModal.project.ca_number || projectDetailModal.project.lead.ca_number" @click="copyText(projectDetailModal.project.ca_number || projectDetailModal.project.lead.ca_number, 'CA Number copied')" class="ml-1 text-[10px] text-indigo-700 underline font-semibold">Copy</button>
                        </div>
                        <div><strong>Capacity:</strong> <span x-text="projectDetailModal.project.lead.capacity_kw + ' kW (' + (projectDetailModal.project.lead.payment_mode || '-') + ')'"></span></div>
                        <div><strong>Pincode / Conn:</strong> <span x-text="(projectDetailModal.project.lead.pincode || '-') + ' / ' + (projectDetailModal.project.lead.connection_type || '-')"></span></div>
                        <div class="sm:col-span-2"><strong>Address:</strong> <span x-text="projectDetailModal.project.lead.address"></span></div>
                    </div>
                    @include('portal.partials.edit_form', ['kindExpr' => "'projLead'"])
                </div>
            </template>

            {{-- Quotations --}}
            <template x-if="(projectDetailModal.project?.lead?.quotations || []).length > 0">
                <div class="rounded-xl border border-slate-200 p-3 bg-slate-50 space-y-2">
                    <div class="font-bold text-slate-800">Quotations</div>
                    <div class="space-y-1.5">
                        <template x-for="q in (projectDetailModal.project.lead.quotations || [])" :key="q.id">
                            <div class="flex flex-wrap items-center justify-between gap-2 bg-white border rounded-lg px-2.5 py-1.5">
                                <div>
                                    <span class="font-mono font-bold" x-text="q.quote_number"></span>
                                    <span class="text-slate-600 ml-2" x-text="q.capacity_kw + ' kW • Rate Rs. ' + q.rate + ' • Net Rs. ' + q.net_payable"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <a :href="portalMediaUrl('quotation', q.id, false)" :download="cleanDocFilename('quotation', {refNo: projectDetailModal.project?.lead?.reference_no, quoteNumber: q.quote_number, consumerName: projectDetailModal.project?.lead?.consumer_name})" target="_blank" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1 rounded bg-amber-100 text-amber-900 font-semibold">PDF</a>
                                    <button x-show="(projectDetailModal.perms?.quotation_ids || []).includes(q.id)" @click="startEdit('projQuote:' + q.id, '/api/quotations/' + q.id, quotationEditFields(), normalizeQuoteRecord(q), () => openAdminProject(projectDetailModal.project.id), 'PUT', 'Edit Quotation (' + q.quote_number + ')')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div x-show="editState.kind && String(editState.kind).startsWith('projQuote:')" x-cloak>
                        @include('portal.partials.edit_form', ['kindExpr' => "editState.kind && String(editState.kind).startsWith('projQuote:') ? editState.kind : '__none__'"])
                    </div>
                </div>
            </template>

            {{-- Site Assessment Form --}}
            <template x-if="projectDetailModal.project?.site_assessment_form">
                <div class="rounded-xl border border-slate-200 p-3 bg-slate-50 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-slate-800">Site Assessment Form</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="projectDetailModal.media?.site_assessment_pdf_r2_url">
                                <a :href="(projectDetailModal.project?.site_assessment_form?.id || projectDetailModal.media?.site_assessment_form_id) ? portalMediaUrl('site_assessment', projectDetailModal.project?.site_assessment_form?.id || projectDetailModal.media?.site_assessment_form_id, false) : resolveMediaUrl(projectDetailModal.media.site_assessment_pdf_r2_url)" :download="projectDetailModal.media?.site_assessment_filename || cleanDocFilename('site_assessment', {refNo: projectDetailModal.project?.lead?.reference_no, projectCode: projectDetailModal.project?.project_code, consumerName: projectDetailModal.project?.lead?.consumer_name})" target="_blank" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1 rounded bg-amber-100 text-amber-900 font-bold">Assessment PDF</a>
                            </template>
                            <button x-show="projectDetailModal.perms?.site_assessment" @click="startEdit('projAssessment', '/api/site-assessments/' + projectDetailModal.project.site_assessment_form.id, assessmentEditFields(), flattenAssessmentRecord(projectDetailModal.project.site_assessment_form, projectDetailModal.project.lead), () => openAdminProject(projectDetailModal.project.id), 'PUT', 'Edit Site Assessment Form')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                        </div>
                    </div>
                    <div x-show="!isEditing('projAssessment')" class="grid sm:grid-cols-2 gap-1.5 text-slate-700">
                        <div><strong>Client:</strong> <span x-text="projectDetailModal.project.site_assessment_form.client_name"></span></div>
                        <div><strong>CA Number:</strong> <span class="font-mono font-bold text-amber-900" x-text="projectDetailModal.project.site_assessment_form.ca_number || projectDetailModal.project.ca_number || '-'"></span></div>
                        <div><strong>Roof Type:</strong> <span x-text="projectDetailModal.project.site_assessment_form.roof_type || '-'"></span></div>
                        <div><strong>Capacity / Modules:</strong> <span x-text="(projectDetailModal.project.site_assessment_form.project_capacity || '-') + ' kW (' + (projectDetailModal.project.site_assessment_form.no_of_modules || '-') + ' x ' + (projectDetailModal.project.site_assessment_form.module_wp || '-') + ' Wp)'"></span></div>
                        <div><strong>Inverter / Module Make:</strong> <span x-text="(projectDetailModal.project.site_assessment_form.inverter_make || '-') + ' / ' + (projectDetailModal.project.site_assessment_form.module_make || '-')"></span></div>
                        <div class="sm:col-span-2"><strong>Remarks:</strong> <span x-text="projectDetailModal.project.site_assessment_form.remark_details || '-'"></span></div>
                    </div>
                    @include('portal.partials.edit_form', ['kindExpr' => "'projAssessment'"])
                </div>
            </template>

            <div class="flex flex-wrap gap-2">
                <template x-if="canViewConsumerLocationLink() && projectDetailModal.project?.lead?.whatsapp_location_link">
                    <a :href="resolveLocationUrl(projectDetailModal.project.lead.whatsapp_location_link)" target="_blank" rel="noopener noreferrer" class="px-2.5 py-1 rounded bg-blue-50 text-blue-700 border border-blue-200 font-bold hover:bg-blue-100">Open Location Link</a>
                </template>
                <template x-for="(dItem, idx) in (projectDetailModal.media?.discrepancy_items || [])" :key="dItem.id || idx">
                    <a :href="dItem.id ? portalMediaUrl('discrepancy', dItem.id, false) : (dItem.download_url || resolveMediaUrl(dItem.url))" :download="dItem.download_filename || cleanDocFilename('discrepancy', {refNo: projectDetailModal.project?.lead?.reference_no, projectCode: projectDetailModal.project?.project_code, consumerName: projectDetailModal.project?.lead?.consumer_name})" target="_blank" class="px-2.5 py-1 rounded bg-red-100 text-red-800 font-bold">Discrepancy PDF</a>
                </template>
                <template x-if="projectDetailModal.media?.kyc_documents?.documentator_compiled_pdf_r2_url">
                    <a :href="portalMediaUrl('documentator_compiled', projectDetailModal.media.kyc_documents.id, false)" :download="cleanDocFilename('documentator_compiled', {projectCode: projectDetailModal.project?.project_code, refNo: projectDetailModal.project?.lead?.reference_no, consumerName: projectDetailModal.project?.lead?.consumer_name})" target="_blank" class="px-2.5 py-1 rounded bg-emerald-100 text-emerald-800 font-bold">Compiled Compliance PDF</a>
                </template>
                <template x-if="projectDetailModal.media?.kyc_documents?.notary_document_pdf_r2_url">
                    <a :href="portalMediaUrl('notary', projectDetailModal.media.kyc_documents.id, false)" :download="cleanDocFilename('notary', {projectCode: projectDetailModal.project?.project_code, refNo: projectDetailModal.project?.lead?.reference_no, consumerName: projectDetailModal.project?.lead?.consumer_name, url: projectDetailModal.media.kyc_documents.notary_document_pdf_r2_url})" target="_blank" class="px-2.5 py-1 rounded bg-slate-100 text-slate-800 font-bold">Notary PDF</a>
                </template>
                <template x-if="projectDetailModal.media?.kyc_documents?.electricity_bill_pdf_r2_url">
                    <a :href="portalMediaUrl('kyc_electricity_bill', projectDetailModal.media.kyc_documents.id, false)" :download="cleanDocFilename('kyc_electricity_bill', {refNo: projectDetailModal.project?.lead?.reference_no, projectCode: projectDetailModal.project?.project_code, consumerName: projectDetailModal.project?.lead?.consumer_name, url: projectDetailModal.media.kyc_documents.electricity_bill_pdf_r2_url})" target="_blank" class="px-2.5 py-1 rounded bg-slate-100 text-slate-800 font-bold">Electricity Bill</a>
                </template>
                <template x-if="projectDetailModal.media?.kyc_documents?.vendor_customer_agreement_pdf_r2_url">
                    <a :href="portalMediaUrl('kyc_agreement', projectDetailModal.media.kyc_documents.id, false)" :download="cleanDocFilename('kyc_agreement', {refNo: projectDetailModal.project?.lead?.reference_no, projectCode: projectDetailModal.project?.project_code, consumerName: projectDetailModal.project?.lead?.consumer_name, url: projectDetailModal.media.kyc_documents.vendor_customer_agreement_pdf_r2_url})" target="_blank" class="px-2.5 py-1 rounded bg-blue-100 text-blue-800 font-bold">Vendor Agreement</a>
                </template>
            </div>
            <template x-if="projectDetailModal.media?.executive_selfie_r2_url">
                <div>
                    <div class="font-bold text-slate-700 mb-2">Sales Executive GPS Selfie</div>
                    <div class="rounded-xl border border-slate-200 p-2 bg-slate-50 flex items-center gap-3">
                        <a :href="projectDetailModal.media?.executive_selfie_visit_id ? portalMediaUrl('visit_selfie', projectDetailModal.media.executive_selfie_visit_id) : resolveMediaUrl(projectDetailModal.media.executive_selfie_r2_url)" :download="cleanDocFilename('visit_selfie', {refNo: projectDetailModal.project?.lead?.reference_no, projectCode: projectDetailModal.project?.project_code, url: projectDetailModal.media.executive_selfie_r2_url})" target="_blank" class="flex-shrink-0">
                            <img :src="projectDetailModal.media?.executive_selfie_visit_id ? portalMediaUrl('visit_selfie', projectDetailModal.media.executive_selfie_visit_id) : resolveMediaUrl(projectDetailModal.media.executive_selfie_r2_url)" alt="Executive Selfie" loading="lazy" decoding="async" class="w-24 h-20 object-cover rounded-lg bg-slate-200">
                        </a>
                        <div class="space-y-1.5">
                            <div class="font-semibold text-slate-800">Site Visit Selfie</div>
                            <template x-if="projectDetailModal.media?.executive_selfie_map_url">
                                <a :href="projectDetailModal.media.executive_selfie_map_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
            <template x-if="projectDetailModal.media?.kyc_documents || (projectDetailModal.perms?.kyc_slots || []).length > 0">
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div class="font-bold text-slate-700">KYC, Agreement &amp; Documentator Files</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="projectDetailModal.media?.kyc_documents?.location_map_url">
                                <a :href="projectDetailModal.media.kyc_documents.location_map_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center min-h-[40px] px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                            </template>
                            <button x-show="(projectDetailModal.perms?.kyc_slots || []).length > 0" @click="startEdit('projDocs', '/api/projects/' + projectDetailModal.project.id + '/documents/update', documentEditFields(projectDetailModal.perms.kyc_slots), {}, () => openAdminProject(projectDetailModal.project.id), 'POST', 'Replace KYC / Compliance Documents')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                        </div>
                    </div>
                    @include('portal.partials.edit_form', ['kindExpr' => "'projDocs'"])
                    <div x-show="projectDetailModal.media?.kyc_documents" class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 mt-2">
                        <template x-for="item in [
                            {key: 'aadhaar_front', type: 'kyc_aadhaar_front', label: 'Aadhaar Front', url: projectDetailModal.media?.kyc_documents?.aadhaar_front_r2_url},
                            {key: 'aadhaar_back', type: 'kyc_aadhaar_back', label: 'Aadhaar Back', url: projectDetailModal.media?.kyc_documents?.aadhaar_back_r2_url},
                            {key: 'pan_front', type: 'kyc_pan_front', label: 'PAN Front', url: projectDetailModal.media?.kyc_documents?.pan_front_r2_url},
                            {key: 'cancelled_cheque_image', type: 'kyc_cancelled_cheque', label: 'Cancelled Cheque', url: projectDetailModal.media?.kyc_documents?.cancelled_cheque_image_r2_url},
                            {key: 'installation_site_image', type: 'kyc_site_image', label: 'Installation Site', url: projectDetailModal.media?.kyc_documents?.installation_site_image_r2_url},
                            {key: 'consumer_signature_image', type: 'kyc_signature', label: 'Consumer Sign', url: projectDetailModal.media?.kyc_documents?.consumer_signature_image_r2_url},
                            {key: 'state_subsidy_security_cheque', type: 'kyc_state_security_cheque', label: 'State Security Cheque', url: projectDetailModal.media?.kyc_documents?.state_subsidy_security_cheque_r2_url || projectDetailModal.media?.security_cheques?.state_subsidy_security_cheque?.photo_r2_url, chequeObj: projectDetailModal.media?.security_cheques?.state_subsidy_security_cheque},
                            {key: 'central_subsidy_security_cheque', type: 'kyc_central_security_cheque', label: 'Central Security Cheque', url: projectDetailModal.media?.kyc_documents?.central_subsidy_security_cheque_r2_url || projectDetailModal.media?.security_cheques?.central_subsidy_security_cheque?.photo_r2_url, chequeObj: projectDetailModal.media?.security_cheques?.central_subsidy_security_cheque}
                        ].filter(i => Boolean(i.url))" :key="item.key">
                            <div class="rounded-xl border border-slate-200 p-1.5 bg-slate-50 space-y-1">
                                <a :href="item.chequeObj ? securityChequeMediaUrl(item.chequeObj, item.type) : (projectDetailModal.media?.kyc_documents?.id ? portalMediaUrl(item.type, projectDetailModal.media.kyc_documents.id) : resolveMediaUrl(item.url))" :download="cleanDocFilename(item.type, {refNo: projectDetailModal.project?.lead?.reference_no, projectCode: projectDetailModal.project?.project_code, consumerName: projectDetailModal.project?.lead?.consumer_name, url: item.url})" target="_blank" class="block hover:opacity-90 transition">
                                    <img :src="item.chequeObj ? securityChequeMediaUrl(item.chequeObj, item.type) : (projectDetailModal.media?.kyc_documents?.id ? portalMediaUrl(item.type, projectDetailModal.media.kyc_documents.id) : resolveMediaUrl(item.url))" :alt="item.label" loading="lazy" decoding="async" class="w-full h-24 object-cover rounded-lg bg-slate-200">
                                </a>
                                <div class="text-[10px] font-semibold text-slate-700 truncate" x-text="item.label"></div>
                                <template x-if="projectDetailModal.media?.kyc_documents?.artifact_locations_json?.[item.key]?.location_map_url || projectDetailModal.media?.kyc_documents?.location_map_url">
                                    <a :href="projectDetailModal.media.kyc_documents.artifact_locations_json?.[item.key]?.location_map_url || projectDetailModal.media.kyc_documents.location_map_url" target="_blank" rel="noopener noreferrer" class="inline-block text-[10px] px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
            <div class="rounded-xl border border-slate-200 p-3 bg-slate-50 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="font-bold text-slate-800">Equipment Serials &amp; Installation (<span x-text="(projectDetailModal.media?.equipment_serials || []).length"></span>)</div>
                </div>
                <template x-if="(projectDetailModal.media?.equipment_serials || []).length === 0">
                    <div class="text-slate-400">No equipment serials scanned yet.</div>
                </template>
                <template x-if="(projectDetailModal.media?.equipment_serials || []).length > 0">
                    <div class="space-y-3">
                        <template x-for="group in groupProjectSerials(projectDetailModal.media?.equipment_serials || [])" :key="group.key">
                            <div class="space-y-1.5">
                                <div class="font-bold text-slate-700" x-text="group.label + ' (' + group.items.length + ')'"></div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <template x-for="sr in group.items" :key="sr.id">
                                        <div class="rounded-xl border border-slate-200 p-2 bg-white space-y-1">
                                            <template x-if="sr.equipment_photo_r2_url">
                                                <a :href="portalMediaUrl('equipment_serial', sr.id)" :download="cleanDocFilename('equipment_serial', {equipmentType: sr.equipment_type, projectCode: projectDetailModal.project?.project_code, url: sr.equipment_photo_r2_url})" target="_blank" class="block hover:opacity-90 transition">
                                                    <img :src="portalMediaUrl('equipment_serial', sr.id)" :alt="sr.serial_number" loading="lazy" decoding="async" class="w-full h-24 object-cover rounded-lg bg-slate-200">
                                                </a>
                                            </template>
                                            <div class="flex items-center justify-between gap-1">
                                                <div class="text-xs font-mono font-bold text-slate-900 truncate" x-text="sr.serial_number"></div>
                                                <button type="button" @click="copyText(sr.serial_number, 'Serial copied')" class="px-2 py-0.5 rounded border border-slate-300 text-[10px] font-semibold text-slate-700 hover:bg-slate-100">Copy</button>
                                            </div>
                                            <div class="text-[11px] text-slate-600" x-text="[sr.panel_capacity_wp ? sr.panel_capacity_wp + ' Wp' : null, sr.make_and_type || null, 'Qty: ' + (sr.quantity_used || 1), sr.inventory_item?.sku ? 'SKU: ' + sr.inventory_item.sku : null].filter(Boolean).join(' • ')"></div>
                                            <div class="flex flex-wrap gap-2 pt-1" x-show="projectDetailModal.perms?.equipment_serials">
                                                <button @click="startEdit('serial:' + sr.id, '/api/projects/' + projectDetailModal.project.id + '/equipment-serials/' + sr.id, serialEditFields(), sr, () => openAdminProject(projectDetailModal.project.id), 'PUT', 'Edit Serial (' + sr.serial_number + ')')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                                                <button @click="confirmDeleteSerial(projectDetailModal.project.id, sr)" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-red-300 text-red-700 text-xs font-semibold hover:bg-red-50">Delete</button>
                                            </div>
                                            <template x-if="sr.location_map_url">
                                                <a :href="sr.location_map_url" target="_blank" rel="noopener noreferrer" class="inline-block text-[10px] px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
                <div x-show="editState.kind && String(editState.kind).startsWith('serial:')" x-cloak>
                    @include('portal.partials.edit_form', ['kindExpr' => "editState.kind && String(editState.kind).startsWith('serial:') ? editState.kind : '__none__'"])
                </div>
            </div>

            {{-- Subsidy & Collection Financials --}}
            <template x-if="projectDetailModal.project?.subsidy_and_collection || (projectDetailModal.perms?.subsidy_fields || []).length > 0">
                <div class="rounded-xl border border-slate-200 p-3 bg-slate-50 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-slate-800">Subsidy &amp; Collection Tracker</div>
                        <button x-show="(projectDetailModal.perms?.subsidy_fields || []).length > 0" @click="startEdit('projSubsidy', '/api/projects/' + projectDetailModal.project.id + '/subsidy-details', subsidyEditFields(projectDetailModal.perms.subsidy_fields), projectDetailModal.project.subsidy_and_collection || {}, () => Promise.all([openAdminProject(projectDetailModal.project.id), loadAdminProjects()]), 'PUT', 'Edit Subsidy & Collection Details')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                    </div>
                    <div x-show="!isEditing('projSubsidy')" class="grid sm:grid-cols-2 gap-1.5 text-slate-700">
                        <div><strong>Central:</strong> <span x-text="(projectDetailModal.project.subsidy_and_collection?.central_app_no || '-') + ' • ' + (projectDetailModal.project.subsidy_and_collection?.central_subsidy_status || 'not_processed')"></span></div>
                        <div><strong>Central Amt (Exp/Rec/Pend):</strong> <span x-text="'Rs. ' + (projectDetailModal.project.subsidy_and_collection?.central_expected_amount || 0) + ' / ' + (projectDetailModal.project.subsidy_and_collection?.central_received_amount || 0) + ' / ' + (projectDetailModal.project.subsidy_and_collection?.central_pending_amount || 0)"></span></div>
                        <div><strong>State:</strong> <span x-text="(projectDetailModal.project.subsidy_and_collection?.state_app_no || '-') + ' • ' + (projectDetailModal.project.subsidy_and_collection?.state_subsidy_status || 'not_processed')"></span></div>
                        <div><strong>State Amt (Exp/Rec/Pend):</strong> <span x-text="'Rs. ' + (projectDetailModal.project.subsidy_and_collection?.state_expected_amount || 0) + ' / ' + (projectDetailModal.project.subsidy_and_collection?.state_received_amount || 0) + ' / ' + (projectDetailModal.project.subsidy_and_collection?.state_pending_amount || 0)"></span></div>
                        <div class="sm:col-span-2"><strong>Remarks:</strong> <span x-text="projectDetailModal.project.subsidy_and_collection?.collection_remarks || '-'"></span></div>
                    </div>
                    @include('portal.partials.edit_form', ['kindExpr' => "'projSubsidy'"])
                </div>
            </template>
            {{-- 60-Second Wiring Connection Video Proof --}}
            <template x-if="projectDetailModal.media?.wiring_video_r2_url">
                <div class="rounded-xl border border-amber-300 p-3 bg-amber-50/40 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="font-bold text-slate-900">Wiring Connection Video (60s Max)</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="projectDetailModal.media?.wiring_video_location_map_url">
                                <a :href="projectDetailModal.media.wiring_video_location_map_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center min-h-[40px] px-2.5 py-1 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                            </template>
                            <a :href="portalMediaUrl('wiring_video', projectDetailModal.project.id, false)" :download="projectDetailModal.media?.wiring_video_download_filename || cleanDocFilename('wiring_video', {projectCode: projectDetailModal.project?.project_code, url: projectDetailModal.media?.wiring_video_r2_url})" target="_blank" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1 rounded bg-slate-900 text-white font-bold hover:bg-slate-800">Download Video</a>
                        </div>
                    </div>
                    <video controls playsinline preload="metadata" class="w-full max-h-64 rounded-xl bg-black border border-slate-300" :src="portalMediaUrl('wiring_video', projectDetailModal.project.id)"></video>
                    <div class="text-[11px] text-slate-600" x-show="projectDetailModal.media?.wiring_video_captured_at">
                        Captured At: <strong x-text="formatDate(projectDetailModal.media.wiring_video_captured_at)"></strong>
                        <span x-show="projectDetailModal.media?.wiring_video_lat !== null && projectDetailModal.media?.wiring_video_lng !== null"
                              x-text="' • GPS: ' + projectDetailModal.media.wiring_video_lat + ', ' + projectDetailModal.media.wiring_video_lng"></span>
                    </div>
                </div>
            </template>

            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div class="font-bold text-slate-700">Installer Geo-Tagged Proofs &amp; 60s Video (5 Stages • <span x-text="(projectDetailModal.media?.installer_proofs || []).length"></span>/19 Photos)</div>
                    <template x-if="projectDetailModal.project?.installer_checklist?.verified">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-100 border border-emerald-300 text-emerald-900 text-[11px] font-bold">
                            <span>&#10003;</span>
                            <span x-text="(projectDetailModal.project.installer_checklist.checked_count || 13) + '/' + (projectDetailModal.project.installer_checklist.total_count || 13) + ' Final QA Checklist Verified'"></span>
                            <span x-show="projectDetailModal.project.installer_checklist.verified_by_name" class="font-normal" x-text="'• ' + projectDetailModal.project.installer_checklist.verified_by_name"></span>
                        </span>
                    </template>
                </div>
                <div class="space-y-2.5">
                    <template x-for="stg in installerProofStageGroups(projectDetailModal.media?.installer_proofs || [], projectDetailModal.media || {})" :key="stg.key">
                        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
                            <button type="button"
                                    @click="toggleProofStage(stg.key)"
                                    :aria-expanded="isProofStageExpanded(stg.key).toString()"
                                    class="w-full px-3.5 py-2.5 flex items-center justify-between gap-2 text-left bg-slate-50 hover:bg-slate-100 transition">
                                <span class="font-bold text-slate-800 text-xs" x-text="stg.title"></span>
                                <span class="inline-flex items-center gap-2 shrink-0">
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                                          :class="stg.done >= stg.total ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'"
                                          x-text="stg.done + '/' + stg.total + ' Done'"></span>
                                    <svg class="w-4 h-4 text-slate-500 icon-blur-crossfade" :class="isProofStageExpanded(stg.key) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </span>
                            </button>
                            <div class="in-place-morph" :class="isProofStageExpanded(stg.key) ? 'is-open' : ''">
                                <div class="in-place-morph-inner">
                                    <div class="p-3 space-y-2.5">
                                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                            <template x-for="pr in stg.items" :key="pr.id">
                                                <div class="rounded-xl border border-slate-200 p-1.5 bg-slate-50 space-y-1">
                                                    <a :href="portalMediaUrl('proof', pr.id)" :download="cleanDocFilename('proof', {proofCode: pr.proof_code, projectCode: projectDetailModal.project?.project_code, url: pr.photo_r2_url})" target="_blank" class="block hover:opacity-90 transition">
                                                        <img :src="portalMediaUrl('proof', pr.id)" :alt="pr.proof_code" loading="lazy" decoding="async" class="w-full h-24 object-cover rounded-lg bg-slate-200">
                                                    </a>
                                                    <div class="text-[10px] font-mono font-semibold text-slate-700 truncate" x-text="pr.proof_code"></div>
                                                    <template x-if="pr.location_map_url">
                                                        <a :href="pr.location_map_url" target="_blank" rel="noopener noreferrer" class="inline-block text-[10px] px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-semibold hover:bg-blue-100">Open Location Link</a>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                        <div x-show="stg.items.length === 0 && !(stg.includeVideo && stg.hasVideo)" class="text-[11px] text-slate-400">No proofs uploaded in this stage yet.</div>
                                        <div x-show="stg.includeVideo" class="text-[11px] font-semibold" :class="stg.hasVideo ? 'text-emerald-700' : 'text-amber-700'" x-text="stg.hasVideo ? '✓ 60s Wiring Video Uploaded (shown above)' : 'Pending 60s Wiring Video'"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>
@endpush
