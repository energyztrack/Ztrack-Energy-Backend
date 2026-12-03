<!-- Tele-Sales Lead Queue -->
<section x-show="tab === 'telesales_leads'" x-cloak class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Tele-Sales Lead Queue</h2>
            <div class="flex flex-wrap gap-2 mt-2">
                <button @click="switchTsTab('current')"
                        :class="tsTab==='current' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Current / New</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" :class="tsTab==='current' ? 'bg-amber-500 text-slate-950' : 'bg-slate-100 text-slate-700'" x-text="tsCounts.current"></span>
                </button>
                <button @click="switchTsTab('follow_up')"
                        :class="tsTab==='follow_up' ? 'bg-blue-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Follow-Ups</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" :class="tsTab==='follow_up' ? 'bg-white text-blue-700' : 'bg-blue-50 text-blue-700'" x-text="tsCounts.follow_up"></span>
                </button>
                <button @click="switchTsTab('visit_assigned')"
                        :class="tsTab==='visit_assigned' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Visit Assigned</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" :class="tsTab==='visit_assigned' ? 'bg-white text-emerald-700' : 'bg-emerald-50 text-emerald-700'" x-text="tsCounts.visit_assigned"></span>
                </button>
                <button @click="switchTsTab('converted')"
                        :class="tsTab==='converted' ? 'bg-amber-500 text-slate-950' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Converted</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-700" x-text="tsCounts.converted"></span>
                </button>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="tsFilters.search" @input.debounce.400ms="loadTsLeads(1)" placeholder="Search name/phone..." class="border rounded-xl px-3 py-1.5 text-sm bg-white">
            <input type="text" x-model="tsFilters.pincode" @input.debounce.400ms="loadTsLeads(1)" placeholder="Pincode" class="border rounded-xl px-3 py-1.5 text-sm bg-white w-28">
            <select x-model="tsFilters.status" @change="loadTsLeads(1)" class="border rounded-xl px-2.5 py-1.5 text-sm bg-white">
                <option value="">All Statuses</option>
                <option value="new">New</option>
                <option value="follow_up">Follow-Up</option>
                <option value="visit_assigned">Visit Assigned</option>
                <option value="lost">Lost</option>
            </select>
            <button @click="openDirectLeadModal()" class="px-3.5 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">+ New Direct Lead</button>
        </div>
    </div>

    <div x-show="tsLeads.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No prospects in this queue right now.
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
                    <p x-show="l.next_follow_up_at || l.follow_up_remarks" class="text-xs text-blue-700 font-medium">
                        <span x-show="l.next_follow_up_at" x-text="'Next Follow-Up: ' + formatDate(l.next_follow_up_at)"></span>
                        <span x-show="l.follow_up_remarks" x-text="(l.next_follow_up_at ? ' • ' : '') + l.follow_up_remarks"></span>
                    </p>
                    <div class="flex flex-wrap gap-2 pt-1" x-show="(l.quotations || []).length > 0">
                        <template x-for="q in (l.quotations || [])" :key="q.id">
                            <a :href="resolveMediaUrl(q.pdf_r2_url)" target="_blank" class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-lg hover:bg-amber-100"
                               x-text="q.quote_number + ' (R2 PDF)'"></a>
                        </template>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a :href="'/telesales/leads/' + l.id" @click.prevent="openTsLeadDetail(l.id)" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-800 text-xs font-semibold hover:bg-slate-200">View Lead</a>
                    <button @click="openQuoteModal(l)" class="px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Generate Quote</button>
                    <button x-show="!['closed', 'lost'].includes(l.current_stage)" @click="openTsFollowUpModal(l)" class="px-3 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-blue-100">Log Follow-Up</button>
                    <template x-if="canAssignVisit(l)">
                        <button @click="openAssignModal(l)" class="px-3 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Assign Visit</button>
                    </template>
                    <template x-if="!canAssignVisit(l)">
                        <span class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold inline-flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            <span x-text="l.sales_executive?.name ? ('Assigned: ' + l.sales_executive.name + (l.scheduled_visit_date ? ' (' + formatDate(l.scheduled_visit_date) + ')' : '')) : ('Active Stage: ' + l.current_stage)"></span>
                        </span>
                    </template>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'tsLeads', 'loader' => 'loadTsLeads'])
</section>

<!-- Tele-Sales Follow-Ups (Sorted by next_follow_up_at ASC with Assign Visit re-enabled) -->
<section x-show="tab === 'telesales_followups'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Follow-Ups &amp; Reverted Queue</h2>
            <p class="text-xs text-slate-500">Sorted by next follow-up date (earliest first). Assign Visit is re-enabled on all follow-up leads.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="tsFilters.search" @input.debounce.400ms="loadTsFollowUps(1)" placeholder="Search name/phone..." class="border rounded-xl px-3 py-1.5 text-xs bg-white">
            <input type="text" x-model="tsFilters.pincode" @input.debounce.400ms="loadTsFollowUps(1)" placeholder="Pincode" class="border rounded-xl px-3 py-1.5 text-xs bg-white w-24">
            <button @click="loadTsFollowUps(pagination.tsFollowUps.current_page)" class="px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
        </div>
    </div>

    <div x-show="tsFollowUps.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No prospects in the Follow-Up queue right now.
    </div>

    <div class="grid gap-3">
        <template x-for="l in tsFollowUps" :key="l.id">
            <div class="bg-white rounded-2xl border border-blue-200 p-5 flex flex-wrap justify-between items-center gap-4 shadow-sm">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="l.reference_no"></span>
                        <h3 class="font-bold text-slate-900" x-text="l.consumer_name"></h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800" x-text="l.current_stage"></span>
                        <span x-show="l.next_follow_up_at" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900" x-text="'Follow-Up: ' + formatDate(l.next_follow_up_at)"></span>
                    </div>
                    <p class="text-xs text-slate-600" x-text="l.phone + ' | PIN ' + l.pincode + ' | ' + l.capacity_kw + ' kW | ' + l.address"></p>
                    <p class="text-xs text-slate-500">
                        <span x-show="l.latest_follow_up?.reason">Reason: <strong x-text="l.latest_follow_up?.reason"></strong> | </span>
                        <span x-text="l.follow_up_remarks || l.latest_follow_up?.remarks || 'Follow-up scheduled'"></span>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a :href="'/telesales/leads/' + l.id" @click.prevent="openTsLeadDetail(l.id)" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-800 text-xs font-semibold hover:bg-slate-200">View Lead</a>
                    <button @click="openQuoteModal(l)" class="px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Generate Quote</button>
                    <button @click="openTsFollowUpModal(l)" class="px-3 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-blue-100">Update Follow-Up</button>
                    <button x-show="canAssignVisit(l)" @click="openAssignModal(l)" class="px-3 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">Assign Visit</button>
                    <button @click="markLeadLost(l)" class="px-2.5 py-2 rounded-xl bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">Mark Lost</button>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'tsFollowUps', 'loader' => 'loadTsFollowUps'])
</section>

@push('modals')
<!-- Direct Call Lead Modal -->
<div x-show="directLeadModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="submitDirectLead()" class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Create Direct Call Lead</h3>
            <button type="button" @click="directLeadModal.open=false" class="text-slate-400 hover:text-slate-600 font-bold text-xl leading-none">&times;</button>
        </div>

        <div x-show="directLeadModal.error" x-cloak class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs space-y-1">
            <div class="font-bold" x-text="directLeadModal.error"></div>
            <template x-if="Object.keys(directLeadModal.errors || {}).length > 1">
                <ul class="list-disc list-inside space-y-0.5">
                    <template x-for="(msgs, field) in directLeadModal.errors" :key="field">
                        <li x-text="Array.isArray(msgs) ? msgs[0] : msgs"></li>
                    </template>
                </ul>
            </template>
        </div>

        <div class="grid grid-cols-2 gap-3 text-xs">
            <div>
                <label class="font-semibold block mb-1">Consumer Name *</label>
                <input type="text" x-model="directLeadModal.consumer_name" required class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.consumer_name ? 'border-red-400 bg-red-50/40' : ''">
                <p x-show="directLeadModal.errors?.consumer_name" x-text="directLeadModal.errors?.consumer_name?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">Phone *</label>
                <input type="tel" x-model="directLeadModal.phone" required pattern="[0-9]{10,15}" class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.phone ? 'border-red-400 bg-red-50/40' : ''">
                <p x-show="directLeadModal.errors?.phone" x-text="directLeadModal.errors?.phone?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">Pincode *</label>
                <input type="text" x-model="directLeadModal.pincode" required pattern="[0-9]{6}" maxlength="6" class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.pincode ? 'border-red-400 bg-red-50/40' : ''">
                <p x-show="directLeadModal.errors?.pincode" x-text="directLeadModal.errors?.pincode?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">Capacity (kW) *</label>
                <input type="number" step="0.5" min="0.5" x-model="directLeadModal.capacity_kw" required class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.capacity_kw ? 'border-red-400 bg-red-50/40' : ''">
                <p x-show="directLeadModal.errors?.capacity_kw" x-text="directLeadModal.errors?.capacity_kw?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">Panel Wp</label>
                <input type="number" x-model="directLeadModal.panel_capacity_wp" class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.panel_capacity_wp ? 'border-red-400 bg-red-50/40' : ''">
                <p x-show="directLeadModal.errors?.panel_capacity_wp" x-text="directLeadModal.errors?.panel_capacity_wp?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">Connection Type</label>
                <select x-model="directLeadModal.connection_type" class="w-full border rounded-xl px-2 py-2" :class="directLeadModal.errors?.connection_type ? 'border-red-400 bg-red-50/40' : ''">
                    <option value="domestic">Domestic</option>
                    <option value="commercial">Commercial</option>
                    <option value="single_phase">Single Phase</option>
                    <option value="three_phase">Three Phase</option>
                </select>
                <p x-show="directLeadModal.errors?.connection_type" x-text="directLeadModal.errors?.connection_type?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">State</label>
                <input type="text" x-model="directLeadModal.state" class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.state ? 'border-red-400 bg-red-50/40' : ''">
                <p x-show="directLeadModal.errors?.state" x-text="directLeadModal.errors?.state?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
            <div>
                <label class="font-semibold block mb-1">System Type</label>
                <select x-model="directLeadModal.system_type" class="w-full border rounded-xl px-2 py-2" :class="directLeadModal.errors?.system_type ? 'border-red-400 bg-red-50/40' : ''">
                    <option value="On-Grid">On-Grid</option>
                    <option value="Hybrid">Hybrid</option>
                    <option value="Off-Grid">Off-Grid</option>
                </select>
                <p x-show="directLeadModal.errors?.system_type" x-text="directLeadModal.errors?.system_type?.[0]" class="text-[11px] text-red-600 mt-1"></p>
            </div>
        </div>
        <div class="text-xs">
            <label class="font-semibold block mb-1">Address *</label>
            <input type="text" x-model="directLeadModal.address" required class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.address ? 'border-red-400 bg-red-50/40' : ''">
            <p x-show="directLeadModal.errors?.address" x-text="directLeadModal.errors?.address?.[0]" class="text-[11px] text-red-600 mt-1"></p>
        </div>
        <div class="text-xs">
            <label class="font-semibold block mb-1">WhatsApp Location URL</label>
            <input type="text" x-model="directLeadModal.whatsapp_location_link" placeholder="https://maps.google.com/?q=..." class="w-full border rounded-xl px-3 py-2" :class="directLeadModal.errors?.whatsapp_location_link ? 'border-red-400 bg-red-50/40' : ''">
            <p x-show="directLeadModal.errors?.whatsapp_location_link" x-text="directLeadModal.errors?.whatsapp_location_link?.[0]" class="text-[11px] text-red-600 mt-1"></p>
        </div>
        <button type="submit" :disabled="directLeadModal.submitting" class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-60 text-white font-bold text-sm">
            <span x-show="!directLeadModal.submitting">Save Lead</span>
            <span x-show="directLeadModal.submitting" x-cloak>Saving Lead...</span>
        </button>
    </form>
</div>

<!-- Lead Detail Modal (/telesales/leads/{id}) -->
<div x-show="tsDetailModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 my-auto max-h-[90vh] overflow-y-auto shadow-xl" x-show="tsDetailModal.lead">
        <div class="flex justify-between items-start border-b pb-3">
            <div>
                <span class="font-mono text-xs font-bold text-amber-700" x-text="tsDetailModal.lead?.reference_no"></span>
                <h3 class="font-bold text-lg text-slate-900" x-text="tsDetailModal.lead?.consumer_name"></h3>
                <p class="text-xs text-slate-500" x-text="(tsDetailModal.lead?.phone || '') + ' | Pincode: ' + (tsDetailModal.lead?.pincode || '') + ' | Stage: ' + (tsDetailModal.lead?.current_stage || '')"></p>
            </div>
            <div class="flex items-center gap-2">
                <button x-show="tsDetailModal.perms?.lead" @click="startEdit('tsLead', '/api/leads/' + tsDetailModal.lead.id, leadEditFields(), tsDetailModal.lead, () => Promise.all([openTsLeadDetail(tsDetailModal.lead.id), loadTsLeads()]), 'PUT', 'Edit Lead Details')" class="px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                <button @click="tsDetailModal.open=false; cancelEdit()" class="text-slate-400 font-bold text-xl">&times;</button>
            </div>
        </div>
        <div x-show="!isEditing('tsLead')" class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-3 rounded-xl border">
            <div><strong>Capacity:</strong> <span x-text="tsDetailModal.lead?.capacity_kw + ' kW (' + (tsDetailModal.lead?.panel_capacity_wp || 550) + ' Wp)'"></span></div>
            <div><strong>CA Number:</strong> <span class="font-mono font-bold text-amber-900" x-text="tsDetailModal.lead?.ca_number || tsDetailModal.lead?.site_assessment_form?.ca_number || '-'"></span></div>
            <div><strong>Payment Gate:</strong> <span x-text="tsDetailModal.lead?.payment_mode"></span></div>
            <div><strong>System / Connection:</strong> <span x-text="(tsDetailModal.lead?.system_type || '') + ' / ' + (tsDetailModal.lead?.connection_type || '')"></span></div>
            <div><strong>Assigned Exec &amp; Visit Date:</strong> <span x-text="tsDetailModal.lead?.sales_executive?.name ? (tsDetailModal.lead.sales_executive.name + (tsDetailModal.lead?.scheduled_visit_date ? ' (' + formatDate(tsDetailModal.lead.scheduled_visit_date) + ')' : '')) : 'Not assigned yet'"></span></div>
            <div class="sm:col-span-2"><strong>Address:</strong> <span x-text="tsDetailModal.lead?.address"></span></div>
        </div>
        @include('portal.partials.edit_form', ['kindExpr' => "'tsLead'"])
        <div class="space-y-2 text-xs" x-show="(tsDetailModal.lead?.quotations || []).length > 0">
            <div class="font-bold text-slate-700">Generated Quotations</div>
            <div class="flex flex-wrap gap-2">
                <template x-for="q in (tsDetailModal.lead?.quotations || [])" :key="q.id">
                    <div class="inline-flex items-center gap-1.5 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1">
                        <a :href="resolveMediaUrl(q.pdf_r2_url)" target="_blank" class="text-amber-800 font-semibold" x-text="q.quote_number + ' — Rs. ' + q.net_payable + ' (PDF)'"></a>
                        <button x-show="(tsDetailModal.perms?.quotation_ids || []).includes(q.id)" @click="startEdit('tsQuote:' + q.id, '/api/quotations/' + q.id, quotationEditFields(), normalizeQuoteRecord(q), () => Promise.all([openTsLeadDetail(tsDetailModal.lead.id), loadTsLeads()]), 'PUT', 'Edit Quotation (' + q.quote_number + ')')" class="px-2 py-0.5 rounded border border-indigo-300 bg-white text-indigo-700 text-[11px] font-semibold hover:bg-indigo-50">Edit Details</button>
                    </div>
                </template>
            </div>
            <div x-show="editState.kind && String(editState.kind).startsWith('tsQuote:')" x-cloak>
                @include('portal.partials.edit_form', ['kindExpr' => "editState.kind && String(editState.kind).startsWith('tsQuote:') ? editState.kind : '__none__'"])
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 pt-2 border-t">
            <button @click="tsDetailModal.open=false; openQuoteModal(tsDetailModal.lead)" class="px-4 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold">Generate Quote</button>
            <button x-show="tsDetailModal.lead && !['closed', 'lost'].includes(tsDetailModal.lead.current_stage)" @click="tsDetailModal.open=false; openTsFollowUpModal(tsDetailModal.lead)" class="px-4 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-bold">Log Follow-Up</button>
            <template x-if="canAssignVisit(tsDetailModal.lead)">
                <button @click="tsDetailModal.open=false; openAssignModal(tsDetailModal.lead)" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Assign Visit</button>
            </template>
            <template x-if="tsDetailModal.lead && !canAssignVisit(tsDetailModal.lead)">
                <span class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold inline-flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span x-text="tsDetailModal.lead?.sales_executive?.name ? ('Visit Assigned: ' + tsDetailModal.lead.sales_executive.name + (tsDetailModal.lead?.scheduled_visit_date ? ' • ' + formatDate(tsDetailModal.lead.scheduled_visit_date) : '')) : ('Stage: ' + (tsDetailModal.lead?.current_stage || ''))"></span>
                </span>
            </template>
        </div>
    </div>
</div>

<!-- Tele-Sales Log Follow-Up Modal -->
<div x-show="tsFollowUpModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="submitTsFollowUp()" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Log Tele-Sales Follow-Up</h3>
            <button type="button" @click="tsFollowUpModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <p class="text-xs text-slate-500" x-text="(tsFollowUpModal.lead?.reference_no || '') + ' — ' + (tsFollowUpModal.lead?.consumer_name || '')"></p>
        <div class="space-y-3 text-sm">
            <div><label class="text-xs font-semibold">Callback Date *</label><input type="date" x-model="tsFollowUpModal.callback_date" required class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Reason *</label>
                <select x-model="tsFollowUpModal.reason" class="w-full border rounded-xl px-3 py-2">
                    <option value="need_time">Need Time</option>
                    <option value="price_concern">Price Concern</option>
                    <option value="not_reachable">Not Reachable</option>
                    <option value="site_issue">Site Issue</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div><label class="text-xs font-semibold">Remarks *</label><textarea x-model="tsFollowUpModal.remarks" required rows="3" placeholder="Customer discussion notes..." class="w-full border rounded-xl px-3 py-2"></textarea></div>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm">Save Follow-Up &amp; Enable Re-Assignment</button>
    </form>
</div>

<!-- Assign Visit Modal -->
<div x-show="assignModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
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
@endpush
