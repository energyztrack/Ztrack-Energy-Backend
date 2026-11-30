<!-- Tele-Sales Lead Queue -->
<section x-show="tab === 'telesales_leads'" x-cloak class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-bold text-slate-900">Tele-Sales Lead Queue</h2>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="tsFilters.search" @input.debounce.400ms="loadTsLeads()" placeholder="Search name/phone..." class="border rounded-xl px-3 py-1.5 text-sm bg-white">
            <input type="text" x-model="tsFilters.pincode" @input.debounce.400ms="loadTsLeads()" placeholder="Pincode" class="border rounded-xl px-3 py-1.5 text-sm bg-white w-28">
            <select x-model="tsFilters.status" @change="loadTsLeads()" class="border rounded-xl px-3 py-1.5 text-sm bg-white">
                <option value="">All Statuses</option>
                <option value="new">New</option>
                <option value="contacted">Contacted</option>
                <option value="quotation_sent">Quotation Sent</option>
                <option value="visit_assigned">Visit Assigned</option>
                <option value="reverted">Reverted</option>
                <option value="converted">Converted</option>
            </select>
        </div>
    </div>

    <div class="grid gap-4">
        <template x-for="l in tsLeads" :key="l.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-wrap items-center justify-between gap-4 shadow-sm">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="l.custom_id"></span>
                        <h3 class="font-bold text-slate-900" x-text="l.consumer_name"></h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                              :class="l.payment_mode === 'post_connection' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                              x-text="l.capacity_kw + ' kW (' + (l.payment_mode==='post_connection' ? 'Pay After Conn.' : 'Pre-Payment') + ')'"></span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700" x-text="l.status"></span>
                    </div>
                    <p class="text-xs text-slate-600" x-text="l.consumer_phone + ' | Pincode: ' + l.pincode + ' | ' + l.consumer_address"></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button @click="openQuoteModal(l)" class="px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Generate Quote</button>
                    <button @click="openAssignModal(l)" class="px-3 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Assign Visit</button>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Tele-Sales Reverted Follow-Ups -->
<section x-show="tab === 'telesales_followups'" x-cloak class="space-y-4">
    <h2 class="text-xl font-bold text-slate-900">Reverted Follow-Ups Queue</h2>
    <div class="grid gap-3">
        <template x-for="f in tsFollowUps" :key="f.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 flex flex-wrap justify-between items-center gap-4">
                <div>
                    <div class="font-bold text-slate-900" x-text="f.lead ? f.lead.custom_id + ' - ' + f.lead.consumer_name : 'Lead #' + f.lead_id"></div>
                    <div class="text-xs text-slate-600">Reason: <strong x-text="f.reason"></strong> | Callback: <strong x-text="f.callback_date"></strong></div>
                    <div class="text-xs text-slate-500 mt-1" x-text="f.remarks"></div>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800" x-text="f.status"></span>
            </div>
        </template>
    </div>
</section>

<!-- Quotation Modal (Shared Tele-Sales & Sales Exec) -->
<div x-show="quoteModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Generate Solar Quotation</h3>
            <button @click="quoteModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <div class="grid grid-cols-2 gap-3 text-sm">
            <div><label class="text-xs font-semibold">Rate / kW (Rs.)</label><input type="number" x-model="quoteModal.rate" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Tata Kit</label><select x-model="quoteModal.tataKit" class="w-full border rounded-xl px-3 py-2"><option>No</option><option>Yes</option></select></div>
            <div><label class="text-xs font-semibold">Central Subsidy</label><select x-model="quoteModal.centralsubsidy" class="w-full border rounded-xl px-3 py-2"><option>Yes</option><option>No</option></select></div>
            <div><label class="text-xs font-semibold">State Subsidy</label><select x-model="quoteModal.statesubsidy" class="w-full border rounded-xl px-3 py-2"><option>Yes</option><option>No</option></select></div>
        </div>
        <template x-if="quoteModal.result">
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs space-y-2">
                <div>Effective Cost: <strong x-text="'Rs. ' + quoteModal.result.calculations.effective_cost"></strong></div>
                <div class="flex gap-3">
                    <a :href="quoteModal.result.pdf_url" target="_blank" class="text-amber-700 font-bold underline">Download PDF</a>
                    <a :href="quoteModal.result.whatsapp_share_url" target="_blank" class="text-emerald-700 font-bold underline">Share on WhatsApp</a>
                </div>
            </div>
        </template>
        <button @click="submitQuoteModal(tab === 'sales_visits')" class="w-full py-2.5 rounded-xl bg-amber-500 text-slate-950 font-bold text-sm">Generate PDF Quotation</button>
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
                <label class="text-xs font-semibold">Available Sales Executives (Filtered by Pincode &amp; Occupancy)</label>
                <select x-model="assignModal.sales_executive_id" class="w-full border rounded-xl px-3 py-2 mt-1">
                    <template x-for="se in assignModal.executives" :key="se.id">
                        <option :value="se.id" x-text="`${se.name} (${se.remaining_slots}/${se.max_daily_visits} slots left)`"></option>
                    </template>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="text-xs font-semibold">Visit Date</label><input type="date" x-model="assignModal.visit_scheduled_date" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="text-xs font-semibold">Time Slot</label><input type="text" x-model="assignModal.visit_slot" class="w-full border rounded-xl px-3 py-2"></div>
            </div>
        </div>
        <button @click="submitAssignVisit()" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm">Confirm Visit &amp; Send Push</button>
    </div>
</div>
