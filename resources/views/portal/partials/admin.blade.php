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
                <div class="text-xs text-emerald-600 mt-2"><span x-text="kpis.leads.converted"></span> Converted &bull; <span x-text="kpis.leads.reverted"></span> Reverted</div>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Projects Pipeline</div>
                <div class="text-3xl font-black text-slate-900 mt-1" x-text="kpis.projects.total"></div>
                <div class="text-xs text-slate-600 mt-2">
                    <span x-text="kpis.projects.upcoming"></span> Upcoming &bull;
                    <span x-text="kpis.projects.undergoing"></span> Undergoing &bull;
                    <span x-text="kpis.projects.completed"></span> Done
                </div>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Total Solar Capacity</div>
                <div class="text-3xl font-black text-amber-600 mt-1"><span x-text="kpis.projects.total_capacity_kw"></span> kW</div>
                <div class="text-xs text-slate-500 mt-2">Post-Conn: <span x-text="kpis.leads.post_connection_count"></span> | Pre-Pay: <span x-text="kpis.leads.pre_payment_count"></span></div>
            </div>
            <div class="bg-white rounded-2xl p-5 border border-slate-200 shadow-sm">
                <div class="text-xs font-semibold text-slate-500 uppercase">Inventory &amp; Subsidies</div>
                <div class="text-3xl font-black text-slate-900 mt-1" x-text="kpis.inventory.in_stock + ' In Stock'"></div>
                <div class="text-xs text-slate-500 mt-2">Central Disbursed: <span x-text="kpis.subsidies.central_disbursed"></span> | State: <span x-text="kpis.subsidies.state_disbursed"></span></div>
            </div>
        </div>
    </template>

    <!-- Daily Occupancy -->
    <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-3">Sales Executive Daily Visit Occupancy (<span x-text="occupancy.date"></span>)</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="text-xs uppercase text-slate-500 border-b">
                    <tr>
                        <th class="py-2">Executive</th>
                        <th class="py-2">Pincodes</th>
                        <th class="py-2">Booked / Max</th>
                        <th class="py-2">Capacity kW</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <template x-for="se in occupancy.sales_executives" :key="se.employee_id">
                        <tr>
                            <td class="py-2.5 font-medium" x-text="se.name"></td>
                            <td class="py-2.5 text-xs font-mono" x-text="(se.assigned_pincodes||[]).join(', ')"></td>
                            <td class="py-2.5"><span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800" x-text="se.booked_visits + ' / ' + se.max_daily_visits"></span></td>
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
        <input type="email" x-model="empForm.email" placeholder="Work Email" required class="border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="empForm.phone" placeholder="10-digit Phone" required class="border rounded-xl px-3 py-2 text-sm">
        <select x-model="empForm.sub_role" class="border rounded-xl px-3 py-2 text-sm">
            <option value="tele_sales">Tele-Sales</option>
            <option value="sales_executive">Sales Executive</option>
            <option value="installer">Installer</option>
            <option value="documentator">Documentator</option>
            <option value="subsidy_team">Subsidy Team</option>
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
                    <th class="p-3">ID</th><th class="p-3">Name</th><th class="p-3">Team Role</th><th class="p-3">Phone</th><th class="p-3">Pincodes</th><th class="p-3">Lang</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="emp in employees" :key="emp.id">
                    <tr>
                        <td class="p-3 font-mono text-xs" x-text="emp.custom_id"></td>
                        <td class="p-3 font-medium" x-text="emp.name"></td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs bg-slate-100 font-semibold" x-text="emp.sub_role || emp.role"></span></td>
                        <td class="p-3 text-xs" x-text="emp.phone"></td>
                        <td class="p-3 text-xs font-mono" x-text="(emp.assigned_pincodes||[]).join(', ')"></td>
                        <td class="p-3 text-xs uppercase" x-text="emp.preferred_language"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Inventory -->
<section x-show="tab === 'admin_inventory'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">Inventory &amp; Serialized Barcode Registry</h2>
    <form @submit.prevent="createInventory" class="bg-white rounded-2xl border border-slate-200 p-5 grid sm:grid-cols-5 gap-3">
        <input type="text" x-model="invForm.barcode_serial" placeholder="Barcode Serial *" required class="border rounded-xl px-3 py-2 text-sm uppercase">
        <select x-model="invForm.equipment_type" class="border rounded-xl px-3 py-2 text-sm">
            <option value="solar_panel">Solar Panel</option>
            <option value="solar_inverter">Solar Inverter</option>
            <option value="acdb_box">ACDB Box</option>
            <option value="dcdb_box">DCDB Box</option>
            <option value="earthing_kit">Earthing Kit</option>
            <option value="la_arrester">LA Arrester</option>
        </select>
        <input type="text" x-model="invForm.brand" placeholder="Brand" class="border rounded-xl px-3 py-2 text-sm">
        <input type="text" x-model="invForm.capacity_spec" placeholder="Spec (550Wp)" class="border rounded-xl px-3 py-2 text-sm">
        <button type="submit" class="bg-amber-500 text-slate-950 rounded-xl px-4 py-2 text-sm font-bold">+ Register Serial</button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Barcode Serial</th><th class="p-3">Equipment</th><th class="p-3">Brand</th><th class="p-3">Status</th><th class="p-3">Project</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="item in inventory" :key="item.id">
                    <tr>
                        <td class="p-3 font-mono font-bold text-xs" x-text="item.barcode_serial"></td>
                        <td class="p-3 text-xs" x-text="item.equipment_type"></td>
                        <td class="p-3 text-xs" x-text="item.brand || '-'"></td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800" x-text="item.status"></span></td>
                        <td class="p-3 text-xs font-mono" x-text="item.assigned_project ? item.assigned_project.custom_id : '-'"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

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
                <tr><th class="p-3">ID</th><th class="p-3">Consumer</th><th class="p-3">Pincode</th><th class="p-3">kW &amp; Gate</th><th class="p-3">Status</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="l in adminLeads" :key="l.id">
                    <tr>
                        <td class="p-3 font-mono text-xs" x-text="l.custom_id"></td>
                        <td class="p-3"><div class="font-semibold" x-text="l.consumer_name"></div><div class="text-xs text-slate-500" x-text="l.consumer_phone"></div></td>
                        <td class="p-3 font-mono text-xs" x-text="l.pincode"></td>
                        <td class="p-3 text-xs"><span class="font-bold" x-text="l.capacity_kw + ' kW'"></span> &bull; <span x-text="l.payment_mode"></span></td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-800 font-semibold" x-text="l.status"></span></td>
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
                <div class="flex justify-between items-start">
                    <div>
                        <span class="text-xs font-mono text-amber-700 font-bold" x-text="p.custom_id"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.name"></h3>
                        <p class="text-xs text-slate-500" x-text="p.consumer_phone + ' | Pincode: ' + p.pincode"></p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100" x-text="p.status"></span>
                </div>
                <div class="w-full bg-slate-100 rounded-full h-2">
                    <div class="bg-emerald-500 h-2 rounded-full" :style="`width: ${p.progress}%`"></div>
                </div>
                <div class="flex justify-between text-xs text-slate-600">
                    <span>Progress: <strong x-text="p.progress + '%'"></strong></span>
                    <span>Central: <strong x-text="p.central_subsidy_status"></strong> | State: <strong x-text="p.state_subsidy_status"></strong></span>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Admin Quotations -->
<section x-show="tab === 'admin_quotations'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Quotations Browser</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Quote No</th><th class="p-3">Consumer</th><th class="p-3">Type</th><th class="p-3">Capacity</th><th class="p-3">Effective Cost</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="q in quotations" :key="q.id">
                    <tr>
                        <td class="p-3 font-mono text-xs" x-text="q.quotation_number"></td>
                        <td class="p-3" x-text="q.customer_name + ' (' + q.customer_mobile + ')'"></td>
                        <td class="p-3 text-xs" x-text="q.quotation_type"></td>
                        <td class="p-3 text-xs font-bold" x-text="q.capacity + ' kW'"></td>
                        <td class="p-3 font-semibold" x-text="'Rs. ' + q.effective_cost"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>

<!-- Admin KYC Vault & Cheques -->
<section x-show="tab === 'admin_kyc'" x-cloak class="space-y-6">
    <h2 class="text-xl font-bold text-slate-900">KYC Document Vault &amp; Security Cheque Register</h2>
    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Project</th><th class="p-3">Document Type</th><th class="p-3">Status</th><th class="p-3">File</th><th class="p-3">Action</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="doc in kycVault" :key="doc.id">
                    <tr>
                        <td class="p-3 text-xs font-mono" x-text="doc.project ? doc.project.custom_id + ' - ' + doc.project.consumer_name : '-'"></td>
                        <td class="p-3 text-xs font-semibold" x-text="doc.doc_type"></td>
                        <td class="p-3 text-xs" x-text="doc.verification_status"></td>
                        <td class="p-3"><a :href="doc.file_url" target="_blank" class="text-xs text-amber-600 underline">View</a></td>
                        <td class="p-3 flex gap-2">
                            <button @click="verifyKyc(doc.id, 'verified')" class="px-2 py-1 rounded bg-emerald-100 text-emerald-800 text-xs font-semibold">Verify</button>
                            <button @click="verifyKyc(doc.id, 'rejected')" class="px-2 py-1 rounded bg-red-100 text-red-800 text-xs font-semibold">Reject</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
        <h3 class="font-bold p-4 border-b">Security Cheques</h3>
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr><th class="p-3">Project</th><th class="p-3">Cheque No</th><th class="p-3">Status</th><th class="p-3">Photo</th></tr>
            </thead>
            <tbody class="divide-y">
                <template x-for="chq in securityCheques" :key="chq.id">
                    <tr>
                        <td class="p-3 text-xs font-mono" x-text="chq.project ? chq.project.custom_id : '-'"></td>
                        <td class="p-3 font-mono font-bold text-xs" x-text="chq.cheque_number"></td>
                        <td class="p-3 text-xs" x-text="chq.status"></td>
                        <td class="p-3"><a :href="chq.photo_url" target="_blank" class="text-xs text-amber-600 underline">View Photo</a></td>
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
                    <div class="font-bold text-slate-900" x-text="sp.custom_id + ' — ' + sp.consumer_name"></div>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100" x-text="sp.status"></span>
                </div>
                <div class="text-xs text-slate-600">
                    Central (PM Surya Ghar): <strong x-text="sp.central_subsidy_status"></strong> |
                    State Portal: <strong x-text="sp.state_subsidy_status"></strong>
                </div>
            </div>
        </template>
    </div>
</section>
