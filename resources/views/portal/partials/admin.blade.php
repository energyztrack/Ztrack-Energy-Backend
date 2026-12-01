<!-- Admin KPIs & Daily Occupancy -->
<section x-show="tab === 'admin_kpis'" x-cloak class="space-y-6">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-bold text-slate-900">Master Operations Overview (Redis 60s Cached)</h2>
        <button @click="loadAdminKpis()" class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-xs font-semibold hover:bg-slate-50">Refresh KPIs</button>
    </div>

    <template x-if="kpis">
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
            <table class="w-full text-sm text-left">
                <thead class="text-xs uppercase text-slate-500 border-b">
                    <tr>
                        <th class="py-2">Executive</th>
                        <th class="py-2">Pincodes</th>
                        <th class="py-2">Today / Max</th>
                        <th class="py-2">Total Assigned</th>
                        <th class="py-2">Capacity kW</th>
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

<!-- Employees -->
<section x-show="tab === 'admin_employees'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">Employee &amp; Role Management</h2>
    <form @submit.prevent="createEmployee" class="bg-white rounded-2xl border border-slate-200 p-5 grid sm:grid-cols-4 gap-3">
        <input type="text" x-model="empForm.name" placeholder="Full Name" required class="border rounded-xl px-3 py-2 text-sm">
        <input type="email" x-model="empForm.email" placeholder="Work Email" class="border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="empForm.phone" placeholder="10-digit Phone" required class="border rounded-xl px-3 py-2 text-sm">
        <select x-model="empForm.sub_role" class="border rounded-xl px-3 py-2 text-sm">
            <option value="tele_sales">Tele-Sales</option>
            <option value="sales_executive">Sales Executive</option>
            <option value="installer">Installer</option>
            <option value="documentator">Documentator</option>
            <option value="subsidy_team">Subsidy Team</option>
            <option value="collection_team">Collection Team</option>
        </select>
        <input type="text" x-model="empForm.pincodes_csv" placeholder="Pincodes CSV (201301,110001)" class="border rounded-xl px-3 py-2 text-sm">
        <input type="number" x-model="empForm.max_daily_visits" placeholder="Max Daily Visits" class="border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="empForm.pin_code" maxlength="4" placeholder="4-digit Installer PIN (opt)" class="border rounded-xl px-3 py-2 text-sm">
        <button type="submit" class="bg-slate-900 text-white rounded-xl px-4 py-2 text-sm font-semibold hover:bg-slate-800">+ Add Employee</button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="p-3">ID / Code</th><th class="p-3">Name</th><th class="p-3">Team Role</th><th class="p-3">Phone</th><th class="p-3">Pincodes</th><th class="p-3">Visits Assigned</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="emp in employees" :key="emp.id">
                    <tr>
                        <td class="p-3 font-mono text-xs" x-text="(emp.employee_profile?.employee_code || emp.custom_id)"></td>
                        <td class="p-3 font-medium" x-text="emp.name"></td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs bg-slate-100 font-semibold" x-text="emp.sub_role || emp.role"></span></td>
                        <td class="p-3 text-xs" x-text="emp.phone"></td>
                        <td class="p-3 text-xs font-mono" x-text="(emp.assigned_pincodes||[]).join(', ')"></td>
                        <td class="p-3 text-xs font-bold" x-text="emp.total_visits_assigned ?? 0"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Inventory & Resupply -->
<section x-show="tab === 'admin_inventory'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">Warehouse Inventory &amp; Resupply Ledger</h2>
    <form @submit.prevent="createInventory" class="bg-white rounded-2xl border border-slate-200 p-5 grid sm:grid-cols-6 gap-3">
        <input type="text" x-model="invForm.sku" placeholder="SKU *" required class="border rounded-xl px-3 py-2 text-sm uppercase">
        <input type="text" x-model="invForm.item_name" placeholder="Item Name *" required class="border rounded-xl px-3 py-2 text-sm">
        <select x-model="invForm.category" class="border rounded-xl px-3 py-2 text-sm">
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
        <input type="number" x-model="invForm.panel_capacity_wp" placeholder="Wp (opt)" class="border rounded-xl px-3 py-2 text-sm">
        <input type="number" x-model="invForm.available_quantity" placeholder="Initial Qty" class="border rounded-xl px-3 py-2 text-sm">
        <button type="submit" class="bg-amber-500 text-slate-950 rounded-xl px-4 py-2 text-sm font-bold">+ Add SKU</button>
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
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">SKU</th><th class="p-3">Item</th><th class="p-3">Category</th><th class="p-3">Available Qty</th><th class="p-3">Threshold</th><th class="p-3">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="item in inventory" :key="item.id">
                    <tr>
                        <td class="p-3 font-mono font-bold text-xs" x-text="item.sku"></td>
                        <td class="p-3 text-xs font-semibold" x-text="item.item_name"></td>
                        <td class="p-3 text-xs" x-text="item.category"></td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs font-bold" :class="item.is_low_stock ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-800'" x-text="item.available_quantity + ' ' + item.unit"></span></td>
                        <td class="p-3 text-xs" x-text="item.low_stock_threshold"></td>
                        <td class="p-3"><button @click="openResupplyModal(item)" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white text-xs font-semibold">+ Resupply</button></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
            <h3 class="font-bold text-sm text-slate-900">Inventory Transactions Ledger</h3>
            <span class="text-xs text-slate-500" x-text="invTransactions.length + ' recent entries'"></span>
        </div>
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Time</th><th class="p-3">SKU &amp; Item</th><th class="p-3">Type</th><th class="p-3">Change</th><th class="p-3">Balance</th><th class="p-3">Project / Invoice</th><th class="p-3">Actor &amp; Remarks</th></tr>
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
</section>

<!-- Resupply Modal -->
<div x-show="resupplyModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Resupply <span x-text="resupplyModal.item?.sku"></span></h3>
            <button @click="resupplyModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <div class="space-y-3 text-sm">
            <div><label class="text-xs font-semibold">Resupply Quantity *</label><input type="number" min="1" x-model="resupplyModal.resupply_quantity" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Supplier Invoice No</label><input type="text" x-model="resupplyModal.supplier_invoice_no" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Remarks</label><input type="text" x-model="resupplyModal.remarks" class="w-full border rounded-xl px-3 py-2"></div>
        </div>
        <button @click="submitResupply()" class="w-full py-2.5 rounded-xl bg-amber-500 text-slate-950 font-bold text-sm">Confirm Resupply</button>
    </div>
</div>

<!-- Admin Leads -->
<section x-show="tab === 'admin_leads'" x-cloak class="space-y-4">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-bold text-slate-900">Lead Pipeline</h2>
        <div class="flex gap-2 text-xs">
            <button @click="leadBucket='current'; loadAdminLeads()" :class="leadBucket==='current' ? 'bg-slate-900 text-white' : 'bg-white'" class="px-3 py-1.5 rounded-lg border font-semibold">Current</button>
            <button @click="leadBucket='converted'; loadAdminLeads()" :class="leadBucket==='converted' ? 'bg-slate-900 text-white' : 'bg-white'" class="px-3 py-1.5 rounded-lg border font-semibold">Converted</button>
            <button @click="leadBucket='past'; loadAdminLeads()" :class="leadBucket==='past' ? 'bg-slate-900 text-white' : 'bg-white'" class="px-3 py-1.5 rounded-lg border font-semibold">Past</button>
        </div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Ref</th><th class="p-3">Consumer</th><th class="p-3">Pincode</th><th class="p-3">kW &amp; Gate</th><th class="p-3">Stage / Team</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="l in adminLeads" :key="l.id">
                    <tr>
                        <td class="p-3 font-mono text-xs" x-text="l.reference_no"></td>
                        <td class="p-3"><div class="font-semibold" x-text="l.consumer_name"></div><div class="text-xs text-slate-500" x-text="l.phone"></div></td>
                        <td class="p-3 font-mono text-xs" x-text="l.pincode"></td>
                        <td class="p-3 text-xs"><span class="font-bold" x-text="l.capacity_kw + ' kW'"></span> &bull; <span x-text="l.payment_mode"></span></td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-800 font-semibold" x-text="l.current_stage + ' (' + l.active_team + ')'"></span></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Admin Projects -->
<section x-show="tab === 'admin_projects'" x-cloak class="space-y-4">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-bold text-slate-900">Solar Projects Lifecycle</h2>
        <div class="flex gap-2 text-xs">
            <button @click="projectBucket='upcoming'; loadAdminProjects()" :class="projectBucket==='upcoming' ? 'bg-slate-900 text-white' : 'bg-white'" class="px-3 py-1.5 rounded-lg border font-semibold">Upcoming</button>
            <button @click="projectBucket='undergoing'; loadAdminProjects()" :class="projectBucket==='undergoing' ? 'bg-slate-900 text-white' : 'bg-white'" class="px-3 py-1.5 rounded-lg border font-semibold">Undergoing</button>
            <button @click="projectBucket='completed'; loadAdminProjects()" :class="projectBucket==='completed' ? 'bg-slate-900 text-white' : 'bg-white'" class="px-3 py-1.5 rounded-lg border font-semibold">Completed</button>
        </div>
    </div>
    <div class="grid md:grid-cols-2 gap-4">
        <template x-for="p in adminProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                <div class="flex justify-between items-start gap-2">
                    <div>
                        <span class="text-xs font-mono text-amber-700 font-bold" x-text="p.project_code"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.lead ? p.lead.consumer_name + ' (' + p.lead.capacity_kw + ' kW)' : p.project_code"></h3>
                        <p class="text-xs text-slate-500" x-text="(p.lead?.phone || '') + ' | PIN: ' + (p.lead?.pincode || '')"></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100" x-text="p.current_stage + ' / ' + p.active_team"></span>
                        <button @click="openAssignProjectModal(p)" class="px-2.5 py-1 rounded-lg bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Assign / Reassign</button>
                        <button @click="openAdminProject(p.id)" class="px-2.5 py-1 rounded-lg bg-slate-900 text-white text-xs font-semibold">Media</button>
                    </div>
                </div>
                <div class="text-[11px] text-slate-600 grid sm:grid-cols-2 gap-1 pt-1">
                    <div>Tele-Sales: <strong x-text="p.tele_sales?.name || 'Unassigned'"></strong></div>
                    <div>Sales Exec: <strong x-text="p.sales_executive?.name || 'Unassigned'"></strong></div>
                    <div>Installer: <strong x-text="p.installer?.name || 'Unassigned'"></strong></div>
                    <div>Documentator: <strong x-text="p.documentator?.name || 'Unassigned'"></strong></div>
                    <div>Subsidy: <strong x-text="p.subsidy_team?.name || 'Unassigned'"></strong></div>
                    <div>Collection: <strong x-text="p.collection_team?.name || 'Unassigned'"></strong></div>
                </div>
                <div class="flex justify-between text-xs text-slate-600 pt-2 border-t">
                    <span>Status: <strong x-text="p.status"></strong></span>
                    <span>Central: <strong x-text="p.subsidy_and_collection?.central_subsidy_status || 'not_processed'"></strong> | State: <strong x-text="p.subsidy_and_collection?.state_subsidy_status || 'not_processed'"></strong></span>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Admin Project Team Assignment / Reassignment Modal -->
<div x-show="assignProjectModal.open" x-cloak class="fixed inset-0 bg-slate-950/70 flex items-center justify-center p-4 z-50">
    <form @submit.prevent="saveProjectAssignments()" class="bg-white rounded-2xl max-w-xl w-full p-6 space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h3 class="font-bold text-lg">Assign / Reassign Team — <span x-text="assignProjectModal.project?.project_code"></span></h3>
                <p class="text-xs text-slate-500" x-text="assignProjectModal.project?.lead?.consumer_name || ''"></p>
            </div>
            <button type="button" @click="assignProjectModal.open=false" class="text-slate-400 font-bold text-xl">&times;</button>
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
        <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm hover:bg-slate-800">Save Team Assignments</button>
    </form>
</div>

<!-- Admin Project Media Modal -->
<div x-show="projectDetailModal.open" x-cloak class="fixed inset-0 bg-slate-950/70 flex items-center justify-center p-4 z-50 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 my-8 max-h-[85vh] overflow-y-auto" x-show="projectDetailModal.project">
        <div class="flex justify-between items-center border-b pb-3">
            <h3 class="font-bold text-lg" x-text="projectDetailModal.project?.project_code + ' — R2 Media Vault'"></h3>
            <button @click="projectDetailModal.open=false" class="text-slate-400 font-bold text-xl">&times;</button>
        </div>
        <div class="space-y-3 text-xs">
            <div class="flex flex-wrap gap-2">
                <template x-if="projectDetailModal.media?.site_assessment_pdf_r2_url">
                    <a :href="resolveMediaUrl(projectDetailModal.media.site_assessment_pdf_r2_url)" target="_blank" class="px-2.5 py-1 rounded bg-amber-100 text-amber-900 font-bold">Site Assessment PDF</a>
                </template>
                <template x-for="(dUrl, idx) in (projectDetailModal.media?.discrepancy_pdfs || [])" :key="idx">
                    <a :href="resolveMediaUrl(dUrl)" target="_blank" class="px-2.5 py-1 rounded bg-red-100 text-red-800 font-bold">Discrepancy PDF</a>
                </template>
                <template x-if="projectDetailModal.media?.kyc_documents?.documentator_compiled_pdf_r2_url">
                    <a :href="resolveMediaUrl(projectDetailModal.media.kyc_documents.documentator_compiled_pdf_r2_url)" target="_blank" class="px-2.5 py-1 rounded bg-emerald-100 text-emerald-800 font-bold">Compiled Compliance PDF</a>
                </template>
            </div>
            <div>
                <div class="font-bold text-slate-700 mb-1">Installer Geo-Tagged Proofs (<span x-text="(projectDetailModal.media?.installer_proofs || []).length"></span>)</div>
                <div class="flex flex-wrap gap-2">
                    <template x-for="pr in (projectDetailModal.media?.installer_proofs || [])" :key="pr.id">
                        <a :href="resolveMediaUrl(pr.photo_r2_url)" target="_blank" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 underline" x-text="pr.proof_code"></a>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Admin Quotations -->
<section x-show="tab === 'admin_quotations'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Quotations Browser</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Quote No</th><th class="p-3">Consumer</th><th class="p-3">Stage</th><th class="p-3">Capacity</th><th class="p-3">Net Payable</th><th class="p-3">R2 PDF</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="q in quotations" :key="q.id">
                    <tr>
                        <td class="p-3 font-mono text-xs" x-text="q.quote_number"></td>
                        <td class="p-3" x-text="q.lead ? q.lead.consumer_name + ' (' + q.lead.phone + ')' : '-'"></td>
                        <td class="p-3 text-xs" x-text="q.generated_stage"></td>
                        <td class="p-3 text-xs font-bold" x-text="q.capacity_kw + ' kW'"></td>
                        <td class="p-3 font-semibold" x-text="'Rs. ' + q.net_payable"></td>
                        <td class="p-3"><a :href="resolveMediaUrl(q.pdf_r2_url)" target="_blank" class="text-xs text-amber-600 underline">Download PDF</a></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Admin KYC Vault -->
<section x-show="tab === 'admin_kyc'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">KYC Document Vault</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Project</th><th class="p-3">Status</th><th class="p-3">R2 Links</th><th class="p-3">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="doc in kycVault" :key="doc.id">
                    <tr>
                        <td class="p-3 text-xs font-mono" x-text="doc.project ? doc.project.project_code + ' - ' + (doc.lead?.consumer_name || '') : '-'"></td>
                        <td class="p-3 text-xs" x-text="doc.verification_status"></td>
                        <td class="p-3 text-xs space-x-2">
                            <template x-if="doc.aadhaar_front_r2_url"><a :href="resolveMediaUrl(doc.aadhaar_front_r2_url)" target="_blank" class="text-amber-600 underline">Aadhaar F</a></template>
                            <template x-if="doc.aadhaar_back_r2_url"><a :href="resolveMediaUrl(doc.aadhaar_back_r2_url)" target="_blank" class="text-amber-600 underline">Aadhaar B</a></template>
                            <template x-if="doc.pan_front_r2_url"><a :href="resolveMediaUrl(doc.pan_front_r2_url)" target="_blank" class="text-amber-600 underline">PAN</a></template>
                            <template x-if="doc.cancelled_cheque_image_r2_url"><a :href="resolveMediaUrl(doc.cancelled_cheque_image_r2_url)" target="_blank" class="text-amber-600 underline">Cheque</a></template>
                            <template x-if="doc.electricity_bill_pdf_r2_url"><a :href="resolveMediaUrl(doc.electricity_bill_pdf_r2_url)" target="_blank" class="text-amber-600 underline">Bill</a></template>
                            <template x-if="doc.vendor_customer_agreement_pdf_r2_url"><a :href="resolveMediaUrl(doc.vendor_customer_agreement_pdf_r2_url)" target="_blank" class="text-amber-600 underline">Agreement</a></template>
                            <template x-if="doc.installation_site_image_r2_url"><a :href="resolveMediaUrl(doc.installation_site_image_r2_url)" target="_blank" class="text-amber-600 underline">Site</a></template>
                            <template x-if="doc.consumer_signature_image_r2_url"><a :href="resolveMediaUrl(doc.consumer_signature_image_r2_url)" target="_blank" class="text-amber-600 underline">Sign</a></template>
                            <template x-if="doc.documentator_compiled_pdf_r2_url"><a :href="resolveMediaUrl(doc.documentator_compiled_pdf_r2_url)" target="_blank" class="text-emerald-700 font-bold underline">Compiled PDF</a></template>
                        </td>
                        <td class="p-3 flex gap-2">
                            <button @click="verifyKyc(doc.id, 'verified')" class="px-2 py-1 rounded bg-emerald-100 text-emerald-800 text-xs font-semibold">Verify</button>
                            <button @click="verifyKyc(doc.id, 'rejected')" class="px-2 py-1 rounded bg-red-100 text-red-800 text-xs font-semibold">Reject</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Admin Subsidies -->
<section x-show="tab === 'admin_subsidies'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Dual Subsidy Status Overview</h2>
    <div class="grid md:grid-cols-2 gap-4">
        <template x-for="sp in subsidyProjects" :key="sp.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2">
                <div class="flex justify-between">
                    <div class="font-bold text-slate-900" x-text="sp.project_code + ' — ' + (sp.lead?.consumer_name || '')"></div>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100" x-text="sp.current_stage"></span>
                </div>
                <div class="text-xs text-slate-600">
                    Central: <strong x-text="sp.subsidy_and_collection?.central_subsidy_status"></strong> |
                    State: <strong x-text="sp.subsidy_and_collection?.state_subsidy_status"></strong>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Super Admin Audit Logs -->
<section x-show="tab === 'admin_audit'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">System Audit Logs (Super Admin)</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Time</th><th class="p-3">Actor</th><th class="p-3">Action</th><th class="p-3">Target</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="log in auditLogs" :key="log.id">
                    <tr>
                        <td class="p-3 text-xs font-mono" x-text="log.created_at"></td>
                        <td class="p-3 text-xs" x-text="(log.user?.name || 'System') + ' (' + log.role + ')'"></td>
                        <td class="p-3 text-xs font-bold" x-text="log.action"></td>
                        <td class="p-3 text-xs font-mono" x-text="log.target_table + '#' + log.target_id"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Super Admin Dynamic Form Definitions -->
<section x-show="tab === 'admin_forms'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Dynamic Form Definitions (Self-Adjustable Schema)</h2>
    <form @submit.prevent="createFormDefinition" class="bg-white rounded-2xl border border-slate-200 p-5 grid sm:grid-cols-6 gap-3 items-center">
        <select x-model="newFormDef.form_name" class="border rounded-xl px-3 py-2 text-sm">
            <option value="site_assessment_form">Site Assessment Form</option>
            <option value="lead_form">Lead Form</option>
        </select>
        <input type="text" x-model="newFormDef.field_key" placeholder="field_key *" required class="border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="newFormDef.field_label" placeholder="Field Label *" required class="border rounded-xl px-3 py-2 text-sm">
        <select x-model="newFormDef.field_type" class="border rounded-xl px-3 py-2 text-sm">
            <option value="text">Text</option>
            <option value="number">Number</option>
            <option value="select">Select</option>
            <option value="boolean">Boolean</option>
            <option value="date">Date</option>
        </select>
        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
            <input type="checkbox" x-model="newFormDef.is_required" class="rounded"> Required
        </label>
        <button type="submit" class="bg-slate-900 text-white rounded-xl px-4 py-2 text-sm font-semibold">+ Add Field</button>
    </form>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Form</th><th class="p-3">Key</th><th class="p-3">Label</th><th class="p-3">Type</th><th class="p-3">Required</th><th class="p-3">Active</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="def in formDefinitions" :key="def.id">
                    <tr>
                        <td class="p-3 text-xs font-mono" x-text="def.form_name"></td>
                        <td class="p-3 text-xs font-mono font-bold" x-text="def.field_key"></td>
                        <td class="p-3 text-xs" x-text="def.field_label"></td>
                        <td class="p-3 text-xs" x-text="def.field_type"></td>
                        <td class="p-3 text-xs"><button @click="toggleFormDef(def, 'is_required')" class="px-2 py-0.5 rounded bg-slate-100 font-semibold" x-text="def.is_required ? 'Yes' : 'No'"></button></td>
                        <td class="p-3 text-xs"><button @click="toggleFormDef(def, 'is_active')" class="px-2 py-0.5 rounded font-semibold" :class="def.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-500'" x-text="def.is_active ? 'Active' : 'Inactive'"></button></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>
