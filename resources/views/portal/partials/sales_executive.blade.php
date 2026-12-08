{{-- Sales Executive Site Visits List --}}
<section x-show="tab === 'sales_visits' && !seVisitPage.active" x-cloak class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Assigned Site Visits (Grouped by Pincode)</h2>
            <div class="flex flex-wrap gap-2 mt-2">
                <button @click="switchTab('sales_visits')"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl bg-slate-900 text-white text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Assigned Visits</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-amber-500 text-slate-950" x-text="seCounts.assigned"></span>
                </button>
                <button @click="switchTab('sales_followups')"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Follow-Ups</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-blue-50 text-blue-700" x-text="seCounts.follow_up"></span>
                </button>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="seFilters.pincode" @input.debounce.350ms="loadSalesVisits(1)" placeholder="Pincode" class="min-h-[40px] border rounded-lg px-2.5 py-1.5 text-xs bg-white w-24">
            <input type="date" x-model="seFilters.date" @change="loadSalesVisits(1)" class="min-h-[40px] border rounded-lg px-2.5 py-1.5 text-xs bg-white">
            <button @click="loadSalesVisits(pagination.seVisits.current_page)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
        </div>
    </div>

    <div x-show="isSectionLoading('seVisits') && seVisitsGrouped.length === 0" class="grid gap-4">
        <template x-for="i in 3" :key="i">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="h-4 w-44 ztrack-skeleton rounded"></div>
                <div class="h-3 w-64 ztrack-skeleton rounded"></div>
            </div>
        </template>
    </div>

    <div x-show="!isSectionLoading('seVisits') && seVisitsGrouped.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No pending assigned site visits right now.
    </div>

    <template x-for="group in seVisitsGrouped" :key="group.pincode">
        <div class="space-y-3">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full bg-slate-900 text-white text-xs font-bold font-mono" x-text="'PIN ' + group.pincode"></span>
                <span class="text-xs text-slate-500" x-text="group.count + ' visit(s)'"></span>
            </div>

            <div class="grid gap-4">
                <template x-for="v in group.visits" :key="v.id">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 shadow-sm focus-staged-card"
                         :class="[
                             pulsedKey === ('se_' + v.id) || pulsedKey === ('followup_' + v.id) ? 'confirm-pulse' : '',
                             isFocusedCard(['seFollow_' + v.id, 'seAssign_' + v.id]) ? 'focus-staged-active' : (hasActiveInlineFocus() ? 'focus-staged-dim' : '')
                         ]">
                        <div class="flex flex-wrap justify-between items-center gap-4">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-amber-700" x-text="v.reference_no"></span>
                                    <h3 class="font-bold text-slate-900" x-text="v.consumer_name"></h3>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800" x-text="v.capacity_kw + ' kW'"></span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700" x-text="'PIN ' + (v.pincode || group.pincode)"></span>
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold"
                                          :class="v.has_vendor_agreement ? 'bg-emerald-100 text-emerald-800' : (v.has_site_assessment ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800')"
                                          x-text="v.has_vendor_agreement ? 'Step 2: Agreement Done' : (v.has_site_assessment ? 'Step 2: Agreement Unlocked' : 'Step 1: Assessment Pending')"></span>
                                    <span x-show="v.scheduled_visit_date || v.scheduled_visit_time"
                                          class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-800 border border-blue-200"
                                          x-text="'Visit: ' + formatVisitSchedule(v)"></span>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <button type="button"
                                        @click="toggleCardExpand('seVisit_' + v.id)"
                                        :aria-expanded="isCardExpanded('seVisit_' + v.id).toString()"
                                        class="min-h-[40px] px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 inline-flex items-center gap-1.5">
                                    <span x-text="isCardExpanded('seVisit_' + v.id) ? 'Hide Details' : 'Details'"></span>
                                    <svg class="w-3.5 h-3.5 icon-blur-crossfade" :class="isCardExpanded('seVisit_' + v.id) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                                <button x-show="canAssignDepartmentMembers()" type="button" @click="toggleInlineAssign('seAssign_' + v.id)" class="min-h-[40px] px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-semibold hover:bg-indigo-100" x-text="v.sales_executive_id ? 'Reassign Exec' : 'Assign Exec'"></button>
                                <button @click="openSelfieModal(v)" class="min-h-[40px] px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-semibold">1. GPS Selfie</button>
                                <button @click="openQuoteModal(v)" class="min-h-[40px] px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold">2. Generate Quote</button>
                                <button @click="openInlineFollowUp('seFollow_' + v.id, v, true)" class="min-h-[40px] px-3 py-2 rounded-xl bg-red-50 text-red-700 border border-red-200 text-xs font-semibold">Follow-Up / Postpone</button>
                                <button @click="openSeVisitPage(v.id)" class="btn-fitts-primary min-h-[40px] px-3.5 py-2 rounded-xl text-white text-xs font-bold"
                                        :class="v.has_vendor_agreement ? 'bg-slate-800' : (v.has_site_assessment ? 'bg-blue-600' : 'bg-emerald-600')"
                                        x-text="v.has_vendor_agreement ? 'Completed ✓' : (v.has_site_assessment ? 'Step 2: Vendor Agreement →' : '3. Site Assessment →')"></button>
                            </div>
                        </div>

                        {{-- Progressive Disclosure: Secondary Visit Metadata --}}
                        <div class="in-place-morph" :class="isCardExpanded('seVisit_' + v.id) ? 'is-open' : ''">
                            <div class="in-place-morph-inner">
                                <div class="pt-3 border-t border-slate-100 space-y-2 text-xs">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span x-show="!v.sales_executive_id" class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-orange-100 text-orange-800">Pending Assignment</span>
                                        <span x-show="v.sales_executive?.name" class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-100 text-indigo-800"
                                              x-text="'Exec: ' + (v.sales_executive?.name || '') + (formatVisitSchedule(v) ? ' (' + formatVisitSchedule(v) + ')' : '')"></span>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="v.has_valid_site_selfie ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'"
                                              x-text="v.has_valid_site_selfie ? 'GPS Selfie Verified' : 'Selfie Required'"></span>
                                        <template x-if="v.executive_selfie_r2_url">
                                            <span class="inline-flex items-center gap-1.5">
                                                <a :href="v.site_visit_id ? portalMediaUrl('visit_selfie', v.site_visit_id) : resolveMediaUrl(v.executive_selfie_r2_url)"
                                                   :download="cleanDocFilename('visit_selfie', {refNo: v.reference_no, projectCode: v.project?.project_code, url: v.executive_selfie_r2_url})"
                                                   target="_blank" class="inline-flex items-center gap-1 text-[11px] text-amber-700 underline font-semibold">
                                                    <img :src="v.site_visit_id ? portalMediaUrl('visit_selfie', v.site_visit_id) : resolveMediaUrl(v.executive_selfie_r2_url)" alt="Selfie" loading="lazy" decoding="async" class="w-6 h-6 rounded object-cover border border-amber-300">
                                                    <span>View Selfie</span>
                                                </a>
                                                <template x-if="v.location_map_url || v.executive_selfie_map_url">
                                                    <a :href="v.location_map_url || v.executive_selfie_map_url" target="_blank" rel="noopener noreferrer" class="btn-fitts-primary inline-flex items-center px-2.5 py-1 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold">Open Location Link</a>
                                                </template>
                                            </span>
                                        </template>
                                    </div>
                                    <p class="text-slate-600" x-text="v.phone + ' | ' + v.capacity_kw + ' kW (' + v.payment_mode + ') | ' + v.address"></p>
                                    <template x-if="canViewConsumerLocationLink() && v.whatsapp_location_link">
                                        <div class="pt-0.5">
                                            <a :href="resolveLocationUrl(v.whatsapp_location_link)" target="_blank" rel="noopener noreferrer" class="btn-fitts-primary inline-flex items-center px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-blue-100">Open Location Link</a>
                                        </div>
                                    </template>
                                    <div class="flex flex-wrap gap-2 pt-1" x-show="(v.quotations || []).length > 0">
                                        <template x-for="q in (v.quotations || [])" :key="q.id">
                                            <a :href="portalMediaUrl('quotation', q.id, false)"
                                               :download="q.download_filename || cleanDocFilename('quotation', {refNo: v.reference_no, quoteNumber: q.quote_number, consumerName: v.consumer_name})"
                                               target="_blank" class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-lg"
                                               x-text="q.quote_number + ' (R2 PDF)'"></a>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- In-Place Morphing: Assign Sales Executive --}}
                        <div class="in-place-morph" :class="inlineAssignKey === ('seAssign_' + v.id) ? 'is-open' : ''">
                            <div class="in-place-morph-inner">
                                <div x-show="canAssignDepartmentMembers()" class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 flex flex-wrap items-center gap-3 text-xs">
                                    <select x-model="supervisorAssignSelections['se_' + v.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white flex-1 min-w-[180px]">
                                        <option value="" x-text="v.sales_executive_id ? 'Reassign Exec...' : 'Select Sales Exec...'"></option>
                                        <template x-for="m in supervisorMembers" :key="m.id">
                                            <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                                        </template>
                                    </select>
                                    <input type="date" x-model="supervisorVisitDates['se_' + v.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white" title="Visit Date">
                                    <input type="time" x-model="supervisorVisitTimes['se_' + v.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white" title="Visit Time">
                                    <button type="button" @click="toggleInlineAssign('seAssign_' + v.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                                    <button type="button" @click="supervisorAssignLead(v.id, null, 'se_' + v.id, supervisorVisitDates['se_' + v.id], 'sales_executive', supervisorVisitTimes['se_' + v.id]); inlineAssignKey = ''" :disabled="supervisorAssigningKey === ('se_' + v.id)" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-bold" x-text="v.sales_executive_id ? 'Reassign' : 'Assign'"></button>
                                </div>
                            </div>
                        </div>

                        {{-- In-Place Morphing: Follow-Up / Postpone --}}
                        <div class="in-place-morph" :class="inlineFollowUp.key === ('seFollow_' + v.id) ? 'is-open' : ''">
                            <div class="in-place-morph-inner">
                                <form @submit.prevent="submitInlineFollowUp()" class="p-4 rounded-xl bg-red-50/60 border border-red-200 space-y-3 text-xs">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-red-900 text-sm">Postpone &amp; Tag Tele-Sales Follow-Up</span>
                                        <button type="button" @click="cancelInlineFollowUp()" class="text-slate-500 hover:text-slate-800 font-bold text-base px-2">&times;</button>
                                    </div>
                                    <div class="grid sm:grid-cols-2 gap-3">
                                        <div><label class="font-semibold block mb-1">Callback Date</label><input type="date" x-model="inlineFollowUp.callback_date" required class="w-full min-h-[42px] border rounded-xl px-3 py-2 bg-white"></div>
                                        <div><label class="font-semibold block mb-1">Reason</label>
                                            <select x-model="inlineFollowUp.reason" class="w-full min-h-[42px] border rounded-xl px-3 py-2 bg-white">
                                                <option value="need_time">Need Time</option>
                                                <option value="price_concern">Price Concern</option>
                                                <option value="not_reachable">Not Reachable</option>
                                                <option value="site_issue">Site Issue</option>
                                                <option value="other">Other</option>
                                            </select>
                                        </div>
                                        <div class="sm:col-span-2"><label class="font-semibold block mb-1">Remarks</label><textarea x-model="inlineFollowUp.remarks" rows="2" placeholder="Postponement reason..." class="w-full border rounded-xl px-3 py-2 bg-white"></textarea></div>
                                    </div>
                                    <div class="flex flex-wrap justify-end gap-3">
                                        <button type="button" @click="cancelInlineFollowUp()" class="min-h-[40px] px-3.5 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                                        <button type="submit" :disabled="inlineFollowUp.saving" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold" x-text="inlineFollowUp.saving ? 'Saving...' : 'Confirm Follow-Up'"></button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>
    @include('portal.partials.pagination', ['key' => 'seVisits', 'loader' => 'loadSalesVisits'])
</section>

{{-- Sales Executive Follow-Up History Tab --}}
<section x-show="tab === 'sales_followups'" x-cloak class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">My Follow-Up History (Reverted to Tele-Sales)</h2>
            <div class="flex flex-wrap gap-2 mt-2">
                <button @click="switchTab('sales_visits')"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Assigned Visits</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-700" x-text="seCounts.assigned"></span>
                </button>
                <button @click="switchTab('sales_followups')"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl bg-blue-600 text-white text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Follow-Ups</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-white text-blue-700" x-text="seCounts.follow_up"></span>
                </button>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="seFilters.pincode" @input.debounce.350ms="loadSalesFollowUps(1)" placeholder="Pincode" class="min-h-[40px] border rounded-lg px-2.5 py-1.5 text-xs bg-white w-24">
            <button @click="loadSalesFollowUps(pagination.seFollowUps.current_page)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
        </div>
    </div>

    <div x-show="seFollowUpLeads.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No postponed follow-up prospects in your history yet.
    </div>

    <div class="grid gap-4">
        <template x-for="f in seFollowUpLeads" :key="f.id">
            <div class="bg-white rounded-2xl border border-blue-200 p-5 flex flex-wrap justify-between items-center gap-4">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="f.reference_no"></span>
                        <h3 class="font-bold text-slate-900" x-text="f.consumer_name"></h3>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800" x-text="f.current_stage"></span>
                        <span x-show="f.next_follow_up_at" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900" x-text="'Callback: ' + formatDate(f.next_follow_up_at)"></span>
                    </div>
                    <p class="text-xs text-slate-600" x-text="f.phone + ' | PIN ' + f.pincode + ' | ' + f.capacity_kw + ' kW | ' + f.address"></p>
                    <p class="text-xs text-slate-500">
                        <span x-show="f.latest_follow_up?.reason">Reason: <strong x-text="f.latest_follow_up?.reason"></strong> | </span>
                        <span x-text="f.follow_up_remarks || f.latest_follow_up?.remarks || 'Pushed to Tele-Sales follow-up'"></span>
                    </p>
                </div>
                <span class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-semibold">With Tele-Sales</span>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'seFollowUps', 'loader' => 'loadSalesFollowUps'])
</section>

{{-- Sales Executive Visit Detail & Strict 2-Step Sequential Gate (/executive/visits/{id}) --}}
<section x-show="tab === 'sales_visits' && seVisitPage.active" x-cloak class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <button @click="closeSeVisitPage()" class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold hover:bg-slate-50">&larr; Back to Visits</button>
            <div>
                <span class="font-mono text-xs font-bold text-amber-700" x-text="seVisitPage.visit?.reference_no || ''"></span>
                <h2 class="text-xl font-bold text-slate-900" x-text="(seVisitPage.visit?.consumer_name || 'Site Visit') + ' — Field Survey &amp; Agreement Gate'"></h2>
            </div>
        </div>
        <div class="flex flex-wrap gap-2" x-show="seVisitPage.visit">
            <button @click="openSelfieModal(seVisitPage.visit)" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-semibold">1. GPS Selfie</button>
            <button @click="openQuoteModal(seVisitPage.visit)" class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold">Generate Quote</button>
            <button @click="openRevertModal(seVisitPage.visit)" class="px-3 py-2 rounded-xl bg-red-50 text-red-700 border border-red-200 text-xs font-semibold">Follow-Up / Postpone</button>
        </div>
    </div>

    <div x-show="seVisitPage.loading" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 animate-pulse">
        <div class="h-5 w-56 bg-slate-200 rounded"></div>
        <div class="grid sm:grid-cols-4 gap-3">
            <div class="h-14 bg-slate-100 rounded-xl"></div>
            <div class="h-14 bg-slate-100 rounded-xl"></div>
            <div class="h-14 bg-slate-100 rounded-xl"></div>
            <div class="h-14 bg-slate-100 rounded-xl"></div>
        </div>
        <div class="h-32 bg-slate-100 rounded-xl"></div>
    </div>

    <template x-if="!seVisitPage.loading && seVisitPage.visit">
        <div class="space-y-5">
            {{-- Consumer & Selfie Overview --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 grid sm:grid-cols-4 gap-3 text-xs">
                <div><div class="text-slate-500">Phone</div><div class="font-bold text-slate-900" x-text="seVisitPage.visit.phone"></div></div>
                <div><div class="text-slate-500">Capacity &amp; Gate</div><div class="font-bold text-slate-900" x-text="seVisitPage.visit.capacity_kw + ' kW (' + seVisitPage.visit.payment_mode + ')'"></div></div>
                <div><div class="text-slate-500">Visit Schedule</div><div class="font-bold text-blue-800" x-text="(seVisitPage.visit.scheduled_visit_date || seVisitPage.visit.scheduled_visit_time) ? ('Visit: ' + formatVisitSchedule(seVisitPage.visit)) : 'Not scheduled'"></div></div>
                <div><div class="text-slate-500">GPS Selfie</div>
                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold inline-block"
                              :class="seVisitPage.visit.has_valid_site_selfie ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'"
                              x-text="seVisitPage.visit.has_valid_site_selfie ? 'GPS Selfie Verified' : 'Selfie Required First'"></span>
                        <template x-if="seVisitPage.visit.executive_selfie_r2_url">
                            <a :href="seVisitPage.visit.site_visit_id ? portalMediaUrl('visit_selfie', seVisitPage.visit.site_visit_id) : resolveMediaUrl(seVisitPage.visit.executive_selfie_r2_url)"
                               :download="cleanDocFilename('visit_selfie', {refNo: seVisitPage.visit.reference_no, projectCode: seVisitPage.visit.project?.project_code, url: seVisitPage.visit.executive_selfie_r2_url})"
                               target="_blank" class="inline-flex items-center gap-1 text-[11px] text-amber-700 underline font-semibold">
                                <img :src="seVisitPage.visit.site_visit_id ? portalMediaUrl('visit_selfie', seVisitPage.visit.site_visit_id) : resolveMediaUrl(seVisitPage.visit.executive_selfie_r2_url)" alt="Selfie" loading="lazy" decoding="async" class="w-7 h-7 rounded object-cover border">
                                <span>Selfie</span>
                            </a>
                        </template>
                        <template x-if="seVisitPage.visit.location_map_url || seVisitPage.visit.executive_selfie_map_url">
                            <a :href="seVisitPage.visit.location_map_url || seVisitPage.visit.executive_selfie_map_url" target="_blank" rel="noopener noreferrer" class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold">Open Location Link</a>
                        </template>
                    </div>
                </div>
                <div>
                    <div class="text-slate-500">Address &amp; PIN</div>
                    <div class="font-semibold text-slate-800" x-text="seVisitPage.visit.address + ' (PIN ' + seVisitPage.visit.pincode + ')'"></div>
                    <template x-if="canViewConsumerLocationLink() && seVisitPage.visit.whatsapp_location_link">
                        <a :href="resolveLocationUrl(seVisitPage.visit.whatsapp_location_link)" target="_blank" rel="noopener noreferrer" class="inline-flex items-center mt-1 px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold hover:bg-blue-100">Open Location Link</a>
                    </template>
                </div>
            </div>

            {{-- Sales Executive Supervisor Assignment Control --}}
            <div x-show="canAssignDepartmentMembers()" class="bg-amber-50 border border-amber-300 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
                <div>
                    <div class="font-bold text-slate-900 text-sm">Supervisor — Assign Sales Executive &amp; Visit Date</div>
                    <div class="text-slate-600" x-text="seVisitPage.visit.sales_executive?.name ? ('Currently Assigned: ' + seVisitPage.visit.sales_executive.name + (formatVisitSchedule(seVisitPage.visit) ? ' (' + formatVisitSchedule(seVisitPage.visit) + ')' : '')) : 'Pending Assignment — regular Sales Executives cannot see this visit until assigned.'"></div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select x-model="supervisorAssignSelections['se_detail_' + seVisitPage.visit.id]" class="min-h-[40px] border rounded-xl px-2.5 py-2 text-xs bg-white">
                        <option value="">Select Sales Executive...</option>
                        <template x-for="m in supervisorMembers" :key="m.id">
                            <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active visits)'"></option>
                        </template>
                    </select>
                    <input type="date" x-model="supervisorVisitDates['se_detail_' + seVisitPage.visit.id]" class="min-h-[40px] border rounded-xl px-2.5 py-2 text-xs bg-white" title="Visit Date">
                    <input type="time" x-model="supervisorVisitTimes['se_detail_' + seVisitPage.visit.id]" class="min-h-[40px] border rounded-xl px-2.5 py-2 text-xs bg-white" title="Visit Time">
                    <button type="button"
                            @click="supervisorAssignLead(seVisitPage.visit.id, null, 'se_detail_' + seVisitPage.visit.id, supervisorVisitDates['se_detail_' + seVisitPage.visit.id], 'sales_executive', supervisorVisitTimes['se_detail_' + seVisitPage.visit.id])"
                            :disabled="supervisorAssigningKey === ('se_detail_' + seVisitPage.visit.id)"
                            class="min-h-[40px] px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs"
                            x-text="seVisitPage.visit.sales_executive_id ? 'Reassign Member' : 'Assign Member'"></button>
                </div>
            </div>

            {{-- Sequential Progress Indicator --}}
            <div class="grid sm:grid-cols-2 gap-3">
                <div class="rounded-2xl p-4 border flex items-center justify-between"
                     :class="seVisitPage.has_site_assessment ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-300'">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider"
                             :class="seVisitPage.has_site_assessment ? 'text-emerald-700' : 'text-amber-800'">Step 1 of 2</div>
                        <div class="font-bold text-sm text-slate-900">Site Analysis / Assessment Form</div>
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-bold"
                          :class="seVisitPage.has_site_assessment ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-slate-950'"
                          x-text="seVisitPage.has_site_assessment ? 'Completed' : 'Active'"></span>
                </div>
                <div class="rounded-2xl p-4 border flex items-center justify-between"
                     :class="seVisitPage.has_vendor_agreement ? 'bg-emerald-50 border-emerald-200' : (seVisitPage.has_site_assessment ? 'bg-blue-50 border-blue-300' : 'bg-slate-100 border-slate-200')">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider"
                             :class="seVisitPage.has_vendor_agreement ? 'text-emerald-700' : (seVisitPage.has_site_assessment ? 'text-blue-700' : 'text-slate-500')">Step 2 of 2</div>
                        <div class="font-bold text-sm" :class="seVisitPage.has_site_assessment ? 'text-slate-900' : 'text-slate-500'">Vendor-Customer Agreement &amp; KYC Upload</div>
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-bold"
                          :class="seVisitPage.has_vendor_agreement ? 'bg-emerald-600 text-white' : (seVisitPage.has_site_assessment ? 'bg-blue-600 text-white' : 'bg-slate-300 text-slate-700')"
                          x-text="seVisitPage.has_vendor_agreement ? 'Completed' : (seVisitPage.has_site_assessment ? 'Unlocked' : 'Locked')"></span>
                </div>
            </div>

            {{-- STEP 1 COMPLETED BANNER (Shown ONLY after Step 1 is saved in DB) --}}
            <template x-if="seVisitPage.has_site_assessment">
                <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-5 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-xs font-bold">Completed</span>
                                <h3 class="font-bold text-slate-900 text-sm">Step 1: Site Analysis / Assessment Form Saved</h3>
                            </div>
                            <p x-show="!isEditing('seAssessment')" class="text-xs text-emerald-900"
                               x-text="'Client: ' + (seVisitPage.visit.site_assessment?.client_name || seVisitPage.visit.consumer_name) + ' | CA No: ' + (seVisitPage.visit.site_assessment?.ca_number || seVisitPage.visit.ca_number || '-') + ' | Roof: ' + (seVisitPage.visit.site_assessment?.roof_type || '-') + ' | Capacity: ' + (seVisitPage.visit.site_assessment?.project_capacity || seVisitPage.visit.capacity_kw) + ' kW'"></p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="seVisitPage.visit.site_assessment?.assessment_pdf_r2_url">
                                <a :href="seVisitPage.visit.site_assessment?.id ? portalMediaUrl('site_assessment', seVisitPage.visit.site_assessment.id, false) : resolveMediaUrl(seVisitPage.visit.site_assessment.assessment_pdf_r2_url)"
                                   :download="cleanDocFilename('site_assessment', {refNo: seVisitPage.visit.reference_no, consumerName: seVisitPage.visit.consumer_name})"
                                   target="_blank"
                                   class="px-3.5 py-2 rounded-xl bg-white border border-emerald-300 text-emerald-800 text-xs font-bold hover:bg-emerald-100">
                                    View Assessment PDF (R2)
                                </a>
                            </template>
                            <button x-show="seVisitPage.perms?.site_assessment && seVisitPage.visit?.site_assessment?.id"
                                    @click="startEdit('seAssessment', '/api/site-assessments/' + seVisitPage.visit.site_assessment.id, assessmentEditFields(), flattenAssessmentRecord(seVisitPage.visit.site_assessment, seVisitPage.visit), () => openSeVisitPage(seVisitPage.visit.id, false), 'PUT', 'Edit Site Assessment Form')"
                                    class="px-3 py-1.5 rounded-lg border border-indigo-300 bg-white text-indigo-700 text-xs font-semibold hover:bg-indigo-50">
                                Edit Details
                            </button>
                        </div>
                    </div>
                    @include('portal.partials.edit_form', ['kindExpr' => "'seAssessment'"])
                </div>
            </template>

            {{-- STEP 1 FORM (ONLY Step 1 rendered when !has_site_assessment; Step 2 is completely hidden) --}}
            <template x-if="!seVisitPage.has_site_assessment">
                <form @submit.prevent="submitSiteAssessmentStep1($event)" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
                    <div class="flex justify-between items-center border-b pb-3">
                        <div>
                            <h3 class="font-bold text-lg text-slate-900">Step 1: Site Analysis / Assessment Form</h3>
                            <p class="text-xs text-slate-500">Complete and submit Step 1 to unlock Step 2 (Vendor-Customer Agreement &amp; KYC Upload).</p>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">Step 1 Required</span>
                    </div>

                    <input type="hidden" name="latitude" x-model="installModal.latitude">
                    <input type="hidden" name="longitude" x-model="installModal.longitude">

                    <div class="bg-slate-50 p-4 rounded-xl border space-y-2">
                        <div class="text-xs font-bold uppercase text-slate-600">On-Site Consumer Verification (Auto-checks Tele-Sales Discrepancy)</div>
                        <div class="grid sm:grid-cols-2 gap-3 text-xs">
                            <div><label class="font-semibold block mb-1">Verified Consumer Name</label><input type="text" name="site_consumer_name" x-model="installModal.site_consumer_name" class="w-full border rounded-xl px-3 py-2 bg-white"></div>
                            <div><label class="font-semibold block mb-1">Verified Phone</label><input type="text" name="site_phone" x-model="installModal.site_phone" class="w-full border rounded-xl px-3 py-2 bg-white"></div>
                            <div><label class="font-semibold block mb-1">Verified Address</label><input type="text" name="site_address" x-model="installModal.site_address" class="w-full border rounded-xl px-3 py-2 bg-white"></div>
                            <div><label class="font-semibold block mb-1">Verified Connection Type</label><select name="site_connection_type" x-model="installModal.site_connection_type" class="w-full border rounded-xl px-2 py-2 bg-white"><option value="residential">Residential</option><option value="commercial">Commercial</option><option value="rwa_society">RWA/Society</option></select></div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="text-xs font-bold uppercase text-slate-600">Ztrack Site Assessment Form Technical Fields (Saved to SQL &amp; Assessment PDF)</div>
                        <div class="grid sm:grid-cols-4 gap-3 text-xs">
                            <div><label class="font-semibold block mb-1">Date of Dev Done</label><input type="date" name="date_of_dev_done" x-model="installModal.date_of_dev_done" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Client Name</label><input type="text" name="client_name" x-model="installModal.client_name" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">CA Number (Consumer Account No.)</label><input type="text" name="ca_number" x-model="installModal.ca_number" placeholder="e.g., UP1234567890" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">State Name</label><input type="text" name="state_name" x-model="installModal.state_name" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Location</label><input type="text" name="location" x-model="installModal.location" class="w-full border rounded-xl px-3 py-2"></div>

                            <div><label class="font-semibold block mb-1">Roof Type *</label><input type="text" name="roof_type" x-model="installModal.roof_type" required class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Floors</label><input type="number" name="no_of_floors" x-model="installModal.no_of_floors" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Capacity (kW)</label><input type="number" step="0.5" name="project_capacity" x-model="installModal.project_capacity" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">No. of Modules</label><input type="number" name="no_of_modules" x-model="installModal.no_of_modules" class="w-full border rounded-xl px-3 py-2"></div>

                            <div><label class="font-semibold block mb-1">Module Wp</label><input type="number" name="module_wp" x-model="installModal.module_wp" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Module Make</label><input type="text" name="module_make" x-model="installModal.module_make" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Inverter Capacity</label><input type="text" name="inverter_capacity" x-model="installModal.inverter_capacity" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Inverter Make</label><input type="text" name="inverter_make" x-model="installModal.inverter_make" class="w-full border rounded-xl px-3 py-2"></div>

                            <div><label class="font-semibold block mb-1">AC Cable Length</label><input type="text" name="ac_cable_length" x-model="installModal.ac_cable_length" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">DC Cable Length</label><input type="text" name="dc_cable_length" x-model="installModal.dc_cable_length" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Conduit Length</label><input type="text" name="conduit_length" x-model="installModal.conduit_length" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Earthing Cable Length</label><input type="text" name="earthing_cable_length" x-model="installModal.earthing_cable_length" class="w-full border rounded-xl px-3 py-2"></div>

                            <div><label class="font-semibold block mb-1">LA Cable Length</label><input type="text" name="la_cable_length" x-model="installModal.la_cable_length" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">RCC Slab Thickness</label><input type="text" name="rcc_slab_thickness" x-model="installModal.rcc_slab_thickness" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Existing Battery/DG</label><input type="text" name="existing_battery_dg" x-model="installModal.existing_battery_dg" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Structure Type (RCC)</label><input type="text" name="structure_type_rcc" x-model="installModal.structure_type_rcc" class="w-full border rounded-xl px-3 py-2"></div>

                            <div><label class="font-semibold block mb-1">Metallic Shed Tilt</label><input type="text" name="metallic_shed_tilt" x-model="installModal.metallic_shed_tilt" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Shed Structure Type</label><input type="text" name="shed_structure_type" x-model="installModal.shed_structure_type" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Shed Tilt Direction</label><input type="text" name="shed_tilt_direction" x-model="installModal.shed_tilt_direction" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Structure Height</label><input type="text" name="structure_height" x-model="installModal.structure_height" class="w-full border rounded-xl px-3 py-2"></div>

                            <div><label class="font-semibold block mb-1">Overhang Possibility</label><input type="text" name="overhang_possibility" x-model="installModal.overhang_possibility" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Solar Consultant</label><input type="text" name="solar_consultant" x-model="installModal.solar_consultant" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Project Coordinator</label><input type="text" name="project_coordinator" x-model="installModal.project_coordinator" class="w-full border rounded-xl px-3 py-2"></div>
                            <div><label class="font-semibold block mb-1">Remarks</label><input type="text" name="remark_details" x-model="installModal.remark_details" class="w-full border rounded-xl px-3 py-2"></div>
                        </div>
                        <div class="text-xs pt-1">
                            <label class="font-semibold block mb-1">Dev Done By Sign (Optional Image)</label>
                            <input type="file" name="dev_done_by_sign" accept="image/*" class="w-full sm:w-1/2 border rounded-xl p-1.5">
                        </div>
                    </div>

                    <template x-if="assessmentFormDefs.length > 0">
                        <div class="space-y-2 bg-amber-50/50 p-3 rounded-xl border border-amber-200">
                            <div class="text-xs font-bold uppercase text-amber-800">Dynamic Custom Fields</div>
                            <div class="grid sm:grid-cols-2 gap-3 text-xs">
                                <template x-for="def in assessmentFormDefs" :key="def.id">
                                    <div>
                                        <label class="font-semibold block mb-1" x-text="def.field_label + (def.is_required ? ' *' : '')"></label>
                                        <input type="text" :required="def.is_required" x-model="installModal.custom_fields[def.field_key]" class="w-full border rounded-xl px-3 py-2 bg-white">
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div class="mobile-thumb-bar pt-2">
                        <button type="submit" :disabled="seVisitPage.submitting"
                                class="btn-fitts-primary w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-bold text-sm">
                            <span x-text="seVisitPage.submitting ? 'Saving Site Assessment...' : 'Submit Site Assessment (Step 1) & Unlock Agreement Form →'"></span>
                        </button>
                    </div>
                </form>
            </template>

            {{-- LOCKED NOTICE FOR STEP 2 (Visible only while Step 1 is incomplete) --}}
            <template x-if="!seVisitPage.has_site_assessment">
                <div class="bg-slate-100 border border-dashed border-slate-300 rounded-2xl p-5 flex items-center gap-3 text-xs text-slate-600">
                    <span class="px-2.5 py-1 rounded-lg bg-slate-200 text-slate-700 font-bold">LOCKED</span>
                    <span><strong>Step 2: Vendor-Customer Agreement Form &amp; KYC Upload</strong> is hidden and locked until Step 1 (Site Analysis / Assessment Form) is submitted and saved.</span>
                </div>
            </template>

            {{-- STEP 2 FORM (Revealed with Mask ONLY after Step 1 submission succeeds) --}}
            <template x-if="seVisitPage.has_site_assessment && !seVisitPage.has_vendor_agreement">
                <form @submit.prevent="submitVendorAgreementStep2($event)"
                      class="bg-white rounded-2xl border-2 border-blue-200 p-6 space-y-5 mask-reveal"
                      :class="pulsedKey === 'step2_unlock' ? 'confirm-pulse ring-2 ring-emerald-600/30' : ''">
                    <div class="flex justify-between items-center border-b pb-3">
                        <div>
                            <h3 class="font-bold text-lg text-slate-900">Step 2: Vendor-Customer Agreement Form &amp; KYC Upload</h3>
                            <p class="text-xs text-slate-500">Upload signed Vendor-Customer Agreement, mandatory KYC documents, and Consumer Digital Signature to create the Project and notify Installers.</p>
                        </div>
                        <span class="px-3 py-1 rounded-full bg-blue-100 text-blue-800 text-xs font-bold">Step 2 Unlocked</span>
                    </div>

                    <input type="hidden" name="latitude" x-model="installModal.latitude">
                    <input type="hidden" name="longitude" x-model="installModal.longitude">

                    <div class="space-y-2">
                        <div class="text-xs font-bold uppercase text-slate-600">Vendor-Customer Agreement &amp; Mandatory KYC Files (Uploaded to R2)</div>
                        <div class="grid sm:grid-cols-2 gap-3 text-xs">
                            <div><label class="font-semibold block mb-1">Vendor-Customer Agreement (PDF/Img) *</label><input type="file" name="vendor_customer_agreement_pdf" accept=".pdf,image/*" required class="w-full border rounded-xl p-1.5 bg-blue-50/40"></div>
                            <div><label class="font-semibold block mb-1">Electricity Bill (PDF/Img) *</label><input type="file" name="electricity_bill_pdf" accept=".pdf,image/*" required class="w-full border rounded-xl p-1.5"></div>
                            <div><label class="font-semibold block mb-1">Aadhaar Front (Image) *</label><input type="file" name="aadhaar_front" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                            <div><label class="font-semibold block mb-1">Aadhaar Back (Image) *</label><input type="file" name="aadhaar_back" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                            <div><label class="font-semibold block mb-1">PAN Front (Image) *</label><input type="file" name="pan_front" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                            <div><label class="font-semibold block mb-1">Cancelled Cheque (Image) *</label><input type="file" name="cancelled_cheque_image" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                            <div><label class="font-semibold block mb-1">Installation Site Image (Geo-Stamped) *</label><input type="file" name="installation_site_image" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                            <div><label class="font-semibold block mb-1">State Subsidy Security Cheque Photo (GPS Stamped)</label><input type="file" name="state_subsidy_security_cheque" accept="image/*" capture="environment" class="w-full border rounded-xl p-1.5 bg-amber-50/40"></div>
                            <div><label class="font-semibold block mb-1">Central Subsidy Security Cheque Photo (GPS Stamped)</label><input type="file" name="central_subsidy_security_cheque" accept="image/*" capture="environment" class="w-full border rounded-xl p-1.5 bg-amber-50/40"></div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-semibold">Consumer Digital Signature (Draw below OR upload image) *</label>
                            <button type="button" @click="clearSignaturePad()" class="text-xs text-red-600 font-semibold">Clear Signature</button>
                        </div>
                        <input type="file" name="consumer_signature_image" accept="image/*" class="w-full border rounded-xl p-1.5 text-xs">
                        <canvas x-ref="sigCanvas" width="560" height="120" class="w-full border-2 border-dashed border-slate-300 rounded-xl bg-white cursor-crosshair"></canvas>
                    </div>

                    <div class="mobile-thumb-bar pt-2">
                        <button type="submit" :disabled="seVisitPage.submitting"
                                class="btn-fitts-primary w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-bold text-sm">
                            <span x-text="seVisitPage.submitting ? 'Uploading Agreement &amp; KYC...' : 'Submit &amp; Forward to Manager →'"></span>
                        </button>
                    </div>
                </form>
            </template>

            {{-- STEP 2 COMPLETED BANNER --}}
            <template x-if="seVisitPage.has_site_assessment && seVisitPage.has_vendor_agreement">
                <div class="bg-emerald-50 border border-emerald-300 rounded-2xl p-6 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-xs font-bold">Completed</span>
                            <h3 class="font-bold text-slate-900">Step 2: Vendor-Customer Agreement &amp; KYC Submitted</h3>
                        </div>
                        <span class="font-mono text-xs font-bold text-emerald-800" x-show="seVisitPage.visit.project" x-text="'Project: ' + (seVisitPage.visit.project?.project_code || '') + ' (' + (seVisitPage.visit.project?.current_stage || '') + ')'"></span>
                    </div>
                    <p class="text-xs text-emerald-900">Both steps are completed and the project has been submitted for Manager review.</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <template x-if="seVisitPage.visit.kyc_documents?.vendor_customer_agreement_pdf_r2_url">
                            <a :href="seVisitPage.visit.kyc_documents?.id ? portalMediaUrl('kyc_agreement', seVisitPage.visit.kyc_documents.id, false) : resolveMediaUrl(seVisitPage.visit.kyc_documents.vendor_customer_agreement_pdf_r2_url)"
                               :download="cleanDocFilename('kyc_agreement', {refNo: seVisitPage.visit.reference_no, consumerName: seVisitPage.visit.consumer_name, url: seVisitPage.visit.kyc_documents.vendor_customer_agreement_pdf_r2_url})"
                               target="_blank"
                               class="px-3 py-1.5 rounded-xl bg-white border border-emerald-300 text-emerald-800 text-xs font-bold">View Vendor Agreement PDF (R2)</a>
                        </template>
                        <template x-if="seVisitPage.visit.kyc_documents?.location_map_url">
                            <a :href="seVisitPage.visit.kyc_documents.location_map_url" target="_blank" rel="noopener noreferrer"
                               class="px-3 py-1.5 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-xs font-bold">Open Location Link</a>
                        </template>
                        <button x-show="(seVisitPage.perms?.kyc_slots || []).length > 0 && seVisitPage.visit?.project?.id"
                                @click="startEdit('seDocs', '/api/projects/' + seVisitPage.visit.project.id + '/documents/update', documentEditFields(seVisitPage.perms.kyc_slots), {}, () => openSeVisitPage(seVisitPage.visit.id, false), 'POST', 'Replace KYC / Agreement Files')"
                                class="px-3 py-1.5 rounded-lg border border-indigo-300 bg-white text-indigo-700 text-xs font-semibold hover:bg-indigo-50">
                            Edit Details
                        </button>
                    </div>
                    @include('portal.partials.edit_form', ['kindExpr' => "'seDocs'"])
                </div>
            </template>

            {{-- ON-SITE / LEAD QUOTATIONS --}}
            <template x-if="(seVisitPage.visit?.quotations || []).length > 0">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                    <h3 class="font-bold text-sm text-slate-900">Saved Quotations</h3>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="q in (seVisitPage.visit.quotations || [])" :key="q.id">
                            <div class="inline-flex flex-wrap items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200">
                                <span class="font-semibold text-amber-950" x-text="q.quote_number + ' • Rs. ' + q.net_payable"></span>
                                <a :href="portalMediaUrl('quotation', q.id, false)"
                                   :download="q.download_filename || cleanDocFilename('quotation', {refNo: seVisitPage.visit.reference_no, quoteNumber: q.quote_number, consumerName: seVisitPage.visit.consumer_name})"
                                   target="_blank" rel="noopener noreferrer"
                                   class="px-2.5 py-1 rounded-lg bg-amber-500 text-slate-950 text-[11px] font-bold hover:bg-amber-600">
                                    Download PDF
                                </a>
                                <a x-show="q.whatsapp_share_url" :href="q.whatsapp_share_url" target="_blank" rel="noopener noreferrer"
                                   @click="markQuoteWhatsappShared(q.id)"
                                   class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-[11px] font-bold hover:bg-emerald-700">
                                    Share on WhatsApp
                                </a>
                                <button x-show="(seVisitPage.perms?.quotation_ids || []).includes(q.id)"
                                        @click="startEdit('seQuote:' + q.id, '/api/quotations/' + q.id, quotationEditFields(), normalizeQuoteRecord(q), () => openSeVisitPage(seVisitPage.visit.id, false), 'PUT', 'Edit Quotation (' + q.quote_number + ')')"
                                        class="px-2.5 py-1 rounded-lg border border-indigo-300 bg-white text-indigo-700 text-[11px] font-semibold hover:bg-indigo-50">
                                    Edit Details
                                </button>
                            </div>
                        </template>
                    </div>
                    <div x-show="editState.kind && String(editState.kind).startsWith('seQuote:')" x-cloak>
                        @include('portal.partials.edit_form', ['kindExpr' => "editState.kind && String(editState.kind).startsWith('seQuote:') ? editState.kind : '__none__'"])
                    </div>
                </div>
            </template>
        </div>
    </template>
</section>

@push('modals')
{{-- GPS Selfie Modal --}}
<div x-show="selfieModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="submitSelfie" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Mandatory On-Site GPS Selfie</h3>
            <button type="button" @click="selfieModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <input type="file" name="selfie" accept="image/*" capture="user" required class="w-full text-sm border rounded-xl p-2">
        <div class="grid grid-cols-2 gap-3 text-xs">
            <div><label class="font-semibold">Latitude</label><input type="text" name="latitude" x-model="selfieModal.latitude" required class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="font-semibold">Longitude</label><input type="text" name="longitude" x-model="selfieModal.longitude" required class="w-full border rounded-xl px-3 py-2"></div>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-slate-900 text-white font-bold text-sm">Upload &amp; Geo-Stamp Selfie</button>
    </form>
</div>

{{-- Postpone Follow-Up Modal --}}
<div x-show="revertModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center">
            <h3 class="font-bold text-lg">Postpone &amp; Tag Tele-Sales Follow-Up</h3>
            <button @click="revertModal.open=false" class="text-slate-400 font-bold">&times;</button>
        </div>
        <div class="space-y-3 text-sm">
            <div><label class="text-xs font-semibold">Callback Date</label><input type="date" x-model="revertModal.callback_date" class="w-full border rounded-xl px-3 py-2"></div>
            <div><label class="text-xs font-semibold">Reason</label>
                <select x-model="revertModal.reason" class="w-full border rounded-xl px-3 py-2">
                    <option value="need_time">Need Time</option>
                    <option value="price_concern">Price Concern</option>
                    <option value="not_reachable">Not Reachable</option>
                    <option value="site_issue">Site Issue</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div><label class="text-xs font-semibold">Remarks</label><textarea x-model="revertModal.remarks" rows="3" class="w-full border rounded-xl px-3 py-2"></textarea></div>
        </div>
        <button @click="submitRevert()" class="w-full py-2.5 rounded-xl bg-red-600 text-white font-bold text-sm">Confirm Follow-Up</button>
    </div>
</div>
@endpush
