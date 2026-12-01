<!-- Tele-Sales Lead Queue -->
<section x-show="tab === 'telesales_leads'" x-cloak class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-bold text-slate-900">Tele-Sales Lead Queue</h2>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="tsFilters.search" @input.debounce.400ms="loadTsLeads()" placeholder="Search name/phone..." class="border rounded-xl px-3 py-1.5 text-sm bg-white">
            <input type="text" x-model="tsFilters.pincode" @input.debounce.400ms="loadTsLeads()" placeholder="Pincode" class="border rounded-xl px-3 py-1.5 text-sm bg-white w-28">
            <select x-model="tsFilters.current_stage" @change="loadTsLeads()" class="border rounded-xl px-3 py-1.5 text-sm bg-white">
                <option value="">All Stages</option>
                <option value="lead">New Lead</option>
                <option value="follow_up">Follow Up</option>
                <option value="visit_assigned">Visit Assigned</option>
                <option value="installers_onsite">Converted</option>
            </select>
            <button @click="openDirectLeadModal()" class="px-3.5 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">+ New Direct Lead</button>
        </div>
    </div>

    <div class="grid gap-4">
        <template x-for="l in tsLeads" :key="l.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="l.reference_no"></span>
                        <h3 class="font-bold text-slate-900" x-text="l.consumer_name"></h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                              :class="l.payment_mode === 'post_connection' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                              x-text="l.capacity_kw + ' kW (' + (l.payment_mode==='post_connection' ? 'Pay After Conn.' : 'Pre-Payment') + ')'"></span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700" x-text="l.current_stage"></span>
                    </div>
                    <p class="text-xs text-slate-600" x-text="l.phone + ' | Pincode: ' + l.pincode + ' | Conn: ' + (l.connection_type || 'domestic') + ' | ' + l.address"></p>
                    <div class="flex flex-wrap gap-2 pt-1" x-show="(l.quotations || []).length > 0">
                        <template x-for="q in (l.quotations || [])" :key="q.id">
                            <a :href="resolveMediaUrl(q.pdf_r2_url)" target="_blank" class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-lg hover:bg-amber-100"
                               x-text="q.quote_number + ' (R2 PDF)'"></a>
                        </template>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a :href="'/telesales/leads/' + l.id" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-800 text-xs font-semibold hover:bg-slate-200">View Lead</a>
                    <button @click="openQuoteModal(l)" class="px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Generate Quote</button>
                    <button @click="openAssignModal(l)" class="px-3 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Assign Visit</button>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Tele-Sales Follow-Ups -->
<section x-show="tab === 'telesales_followups'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Follow-Ups &amp; Reverted Queue</h2>
    <div class="grid gap-3">
        <template x-for="f in tsFollowUps" :key="f.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="font-bold text-slate-900" x-text="f.lead ? f.lead.reference_no + ' - ' + f.lead.consumer_name : 'Lead #' + f.lead_id"></div>
                    <div class="text-xs text-slate-600">Reason: <strong x-text="f.reason"></strong> | Callback: <strong x-text="f.callback_date"></strong></div>
                    <div class="text-xs text-slate-500 mt-1" x-text="f.remarks"></div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800" x-text="f.status"></span>
                    <button x-show="f.status === 'pending'" @click="updateFollowUpStatus(f.id, 'contacted')" class="px-2.5 py-1 rounded-lg bg-slate-100 text-xs font-semibold hover:bg-slate-200">Mark Contacted</button>
                    <button x-show="f.status !== 'resolved'" @click="updateFollowUpStatus(f.id, 'lost')" class="px-2.5 py-1 rounded-lg bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">Mark Lost</button>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Direct Call Lead Modal -->
<div x-show="directLeadModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <form @submit.prevent="submitDirectLead()" class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Create Direct Call Lead</h3>
            <button type="button" @click="directLeadModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <div class="grid grid-cols-2 gap-3 text-xs">
            <div><label class="font-semibold block mb-1">Consumer Name *</label><input type="text" x-model="directLeadModal.consumer_name" required class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold block mb-1">Phone *</label><input type="tel" x-model="directLeadModal.phone" required pattern="[0-9]{10,15}" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold block mb-1">Pincode *</label><input type="text" x-model="directLeadModal.pincode" required pattern="[0-9]{6}" maxlength="6" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold block mb-1">Capacity (kW) *</label><input type="number" step="0.5" min="0.5" x-model="directLeadModal.capacity_kw" required class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold block mb-1">Panel Wp</label><input type="number" x-model="directLeadModal.panel_capacity_wp" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold block mb-1">Connection Type</label><select x-model="directLeadModal.connection_type" class="w-full border rounded-xl px-2 py-2"><option value="domestic">Domestic</option><option value="commercial">Commercial</option><option value="single_phase">Single Phase</option><option value="three_phase">Three Phase</option></select></div>
            <div><label class="font-semibold block mb-1">State</label><input type="text" x-model="directLeadModal.state" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold block mb-1">System Type</label><select x-model="directLeadModal.system_type" class="w-full border rounded-xl px-2 py-2"><option>On-Grid</option><option>Hybrid</option><option>Off-Grid</option></select></div>
        </div>
        <div class="text-xs">
            <label class="font-semibold block mb-1">Address *</label>
            <input type="text" x-model="directLeadModal.address" required class="w-full border rounded-xl px-3 py-2">
        </div>
        <div class="text-xs">
            <label class="font-semibold block mb-1">WhatsApp Location URL</label>
            <input type="url" x-model="directLeadModal.whatsapp_location_link" placeholder="https://maps.google.com/?q=..." class="w-full border rounded-xl px-3 py-2">
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm">Save Lead</button>
    </form>
</div>

<!-- Quotation Modal -->
<div x-show="quoteModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Generate Solar Quotation</h3>
            <button @click="quoteModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <div class="grid grid-cols-2 gap-3 text-sm">
            <div><label class="text-xs font-semibold">Capacity (kW)</label><input type="number" step="0.5" x-model="quoteModal.capacity" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Panel Wp</label><input type="number" x-model="quoteModal.panel_capacity_wp" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Rate / kW (Rs.)</label><input type="number" x-model="quoteModal.rate" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Tata Kit</label><select x-model="quoteModal.tataKit" class="w-full border rounded-xl px-3 py-2"><option>No</option><option>Yes</option></select></div>
            <div><label class="text-xs font-semibold">Central Subsidy</label><select x-model="quoteModal.centralsubsidy" class="w-full border rounded-xl px-3 py-2"><option>Yes</option><option>No</option></select></div>
            <div><label class="text-xs font-semibold">State Subsidy</label><select x-model="quoteModal.statesubsidy" class="w-full border rounded-xl px-3 py-2"><option>Yes</option><option>No</option></select></div>
        </div>
        <template x-if="quoteModal.result">
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs space-y-2">
                <div>Quote: <strong x-text="quoteModal.result.quote_number"></strong> | Net Payable: <strong x-text="'Rs. ' + quoteModal.result.calculations.net_payable"></strong></div>
                <div class="flex gap-3">
                    <a :href="resolveMediaUrl(quoteModal.result.pdf_r2_url)" target="_blank" class="text-amber-700 font-bold underline">Download R2 PDF</a>
                    <a :href="quoteModal.result.whatsapp_share_url" target="_blank" class="text-emerald-700 font-bold underline">Share on WhatsApp</a>
                </div>
            </div>
        </template>
        <button @click="submitQuoteModal(tab === 'sales_visits')" class="w-full py-2.5 rounded-xl bg-amber-500 text-slate-950 font-bold text-sm">Generate PDF Quotation</button>
    </div>
</div>

<!-- Lead Detail Modal (/telesales/leads/{id}) -->
<div x-show="tsDetailModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-40">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 max-h-[90vh] overflow-y-auto" x-show="tsDetailModal.lead">
        <div class="flex justify-between items-start border-b pb-3">
            <div>
                <span class="font-mono text-xs font-bold text-amber-700" x-text="tsDetailModal.lead?.reference_no"></span>
                <h3 class="font-bold text-lg text-slate-900" x-text="tsDetailModal.lead?.consumer_name"></h3>
                <p class="text-xs text-slate-500" x-text="(tsDetailModal.lead?.phone || '') + ' | Pincode: ' + (tsDetailModal.lead?.pincode || '') + ' | Stage: ' + (tsDetailModal.lead?.current_stage || '')"></p>
            </div>
            <button @click="tsDetailModal.open=false" class="text-slate-400 font-bold text-xl">&times;</button>
        </div>
        <div class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-3 rounded-xl border">
            <div><strong>Capacity:</strong> <span x-text="tsDetailModal.lead?.capacity_kw + ' kW (' + (tsDetailModal.lead?.panel_capacity_wp || 550) + ' Wp)'"></span></div>
            <div><strong>Payment Gate:</strong> <span x-text="tsDetailModal.lead?.payment_mode"></span></div>
            <div><strong>System / Connection:</strong> <span x-text="(tsDetailModal.lead?.system_type || '') + ' / ' + (tsDetailModal.lead?.connection_type || '')"></span></div>
            <div><strong>Assigned Exec:</strong> <span x-text="tsDetailModal.lead?.sales_executive?.name || 'Not assigned yet'"></span></div>
            <div class="sm:col-span-2"><strong>Address:</strong> <span x-text="tsDetailModal.lead?.address"></span></div>
        </div>
        <div class="space-y-1 text-xs" x-show="(tsDetailModal.lead?.quotations || []).length > 0">
            <div class="font-bold text-slate-700">Generated Quotations</div>
            <div class="flex flex-wrap gap-2">
                <template x-for="q in (tsDetailModal.lead?.quotations || [])" :key="q.id">
                    <a :href="resolveMediaUrl(q.pdf_r2_url)" target="_blank" class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-semibold" x-text="q.quote_number + ' — Rs. ' + q.net_payable + ' (PDF)'"></a>
                </template>
            </div>
        </div>
        <div class="flex flex-wrap gap-2 pt-2 border-t">
            <button @click="tsDetailModal.open=false; openQuoteModal(tsDetailModal.lead)" class="px-4 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold">Generate Quote</button>
            <button @click="tsDetailModal.open=false; openAssignModal(tsDetailModal.lead)" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Assign Visit</button>
        </div>
    </div>
</div>

<!-- Assign Visit Modal -->
<div x-show="assignModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Assign Visit (Pincode <span x-text="assignModal.lead?.pincode"></span>)</h3>
            <button @click="assignModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <div class="space-y-3 text-sm">
            <div>
                <label class="text-xs font-semibold">Available Sales Executives</label>
                <select x-model="assignModal.sales_executive_id" class="w-full border rounded-xl px-3 py-2 mt-1">
                    <template x-for="se in assignModal.executives" :key="se.id">
                        <option :value="se.id" x-text="`${se.name} (${se.remaining_slots}/${se.max_daily_visits} slots left)`"></option>
                    </template>
                </select>
                <p x-show="(assignModal.executives || []).length === 0" class="text-xs text-red-600 mt-1">No active Sales Executive is assigned to pincode <span x-text="assignModal.lead?.pincode"></span>.</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-xs font-semibold">Visit Date</label><input type="date" x-model="assignModal.scheduled_visit_date" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">Time Slot</label><input type="text" x-model="assignModal.visit_slot" class="w-full border rounded-xl px-3 py-2"></div>
            </div>
        </div>
        <button @click="submitAssignVisit()" :disabled="!assignModal.sales_executive_id" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm disabled:opacity-50">Confirm Visit &amp; Send Push</button>
    </div>
</div>
