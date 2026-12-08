{{-- Tele-Sales: Data from Website (Strictly Tele-Sales Supervisor & Admin Only) --}}
@if ($isAdminLevel || $user->isSupervisor())
<section x-show="(isSupervisor || isPortalAdmin()) && tab === 'telesales_website_data'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Data from Website</h2>
            <p class="text-xs text-slate-500">Live public inquiry pool. Click <strong>Select / Claim Lead</strong> to atomically lock a consumer before calling so two agents never call the same lead.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="tsTab='current'; switchTab('telesales_leads')" class="min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">
                Go to Current / My Leads (<span x-text="tsCounts.current"></span>)
            </button>
            <button type="button" @click="loadTsWebsiteData(pagination.tsWebsiteData.current_page || 1)" class="min-h-[40px] px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-semibold hover:bg-slate-50">
                Refresh
            </button>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 bg-white rounded-2xl border border-slate-200 p-4">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <button type="button" @click="tsWebsiteFilters.occupancy='all'; loadTsWebsiteData(1)"
                    :class="tsWebsiteFilters.occupancy==='all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                    class="min-h-[40px] px-3 py-1.5 rounded-xl font-bold">
                All (<span x-text="tsWebsiteCounts.total"></span>)
            </button>
            <button type="button" @click="tsWebsiteFilters.occupancy='unclaimed'; loadTsWebsiteData(1)"
                    :class="tsWebsiteFilters.occupancy==='unclaimed' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100'"
                    class="min-h-[40px] px-3 py-1.5 rounded-xl font-bold">
                Unclaimed / Available (<span x-text="tsWebsiteCounts.unclaimed"></span>)
            </button>
            <button type="button" @click="tsWebsiteFilters.occupancy='occupied'; loadTsWebsiteData(1)"
                    :class="tsWebsiteFilters.occupancy==='occupied' ? 'bg-amber-500 text-slate-950' : 'bg-amber-50 text-amber-900 border border-amber-200 hover:bg-amber-100'"
                    class="min-h-[40px] px-3 py-1.5 rounded-xl font-bold">
                Occupied (<span x-text="tsWebsiteCounts.occupied"></span>)
            </button>
            <button type="button" @click="tsWebsiteFilters.occupancy='mine'; loadTsWebsiteData(1)"
                    :class="tsWebsiteFilters.occupancy==='mine' ? 'bg-indigo-600 text-white' : 'bg-indigo-50 text-indigo-800 border border-indigo-200 hover:bg-indigo-100'"
                    class="min-h-[40px] px-3 py-1.5 rounded-xl font-bold">
                Claimed by Me (<span x-text="tsWebsiteCounts.my_claimed"></span>)
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <input type="text" x-model="tsWebsiteFilters.search" @input.debounce.350ms="loadTsWebsiteData(1)" placeholder="Search name, phone, remark..." class="min-h-[40px] border rounded-xl px-3 py-1.5 text-xs bg-white min-w-[200px] flex-1 sm:flex-initial">
            <input type="text" x-model="tsWebsiteFilters.pincode" @input.debounce.350ms="loadTsWebsiteData(1)" placeholder="Pincode" maxlength="6" class="min-h-[40px] border rounded-xl px-3 py-1.5 text-xs bg-white w-28">
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto shadow-sm">
        <table class="w-full min-w-[960px] text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b">
                <tr>
                    <th class="p-3 whitespace-nowrap">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer select-none" title="Select All Visible">
                            <input type="checkbox"
                                   :checked="isAllVisibleTsWebsiteSelected()"
                                   :indeterminate.prop="isSomeVisibleTsWebsiteSelected()"
                                   @change="toggleSelectAllVisibleTsWebsite($event.target.checked)"
                                   :disabled="tsWebsiteLeads.length === 0"
                                   aria-label="Select All Visible"
                                   class="w-4 h-4 rounded border-slate-300 text-amber-500 focus:ring-amber-500 cursor-pointer">
                            <span class="text-[10px] font-bold text-slate-600 normal-case">Select All Visible</span>
                        </label>
                    </th>
                    <th class="p-3 whitespace-nowrap">Serial #</th>
                    <th class="p-3 whitespace-nowrap">Consumer</th>
                    <th class="p-3 whitespace-nowrap">Phone</th>
                    <th class="p-3 whitespace-nowrap">Address &amp; Pincode</th>
                    <th class="p-3 whitespace-nowrap">Capacity &amp; Plan</th>
                    <th class="p-3 whitespace-nowrap">Remark</th>
                    <th class="p-3 whitespace-nowrap">Submitted Date</th>
                    <th class="p-3 whitespace-nowrap">Occupancy Status</th>
                    <th class="p-3 text-right whitespace-nowrap">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <template x-if="isSectionLoading('tsWebsiteData') && tsWebsiteLeads.length === 0">
                    <tr><td colspan="10" class="p-4 space-y-2.5">
                        <div class="h-10 ztrack-skeleton rounded-lg"></div>
                        <div class="h-10 ztrack-skeleton rounded-lg"></div>
                        <div class="h-10 ztrack-skeleton rounded-lg"></div>
                    </td></tr>
                </template>
                <template x-if="!isSectionLoading('tsWebsiteData') && tsWebsiteLeads.length === 0">
                    <tr>
                        <td colspan="10" class="p-8 text-center text-sm text-slate-500">No website inquiries match this filter.</td>
                    </tr>
                </template>
                <template x-for="l in tsWebsiteLeads" :key="l.id">
                    <tr :class="[isTsWebsiteLeadSelected(l.id) ? 'bg-amber-50/70' : (l.is_occupied ? 'bg-slate-50/70' : 'hover:bg-amber-50/30'), (pulsedKey === ('claim_' + l.id) || pulsedKey === ('bulk_' + l.id)) ? 'confirm-pulse bg-emerald-50/60' : '']">
                        <td class="p-3">
                            <input type="checkbox"
                                   :checked="isTsWebsiteLeadSelected(l.id)"
                                   @change="toggleTsWebsiteLeadSelection(l.id)"
                                   :aria-label="'Select lead ' + (l.reference_no || l.id)"
                                   class="w-4 h-4 rounded border-slate-300 text-amber-500 focus:ring-amber-500 cursor-pointer">
                        </td>
                        <td class="p-3 font-mono text-xs font-bold text-slate-700" x-text="'#' + l.serial_no"></td>
                        <td class="p-3">
                            <div class="font-bold text-slate-900" x-text="l.consumer_name"></div>
                            <div class="font-mono text-[11px] text-amber-700" x-text="l.reference_no"></div>
                        </td>
                        <td class="p-3 text-xs font-mono">
                            <a :href="'tel:' + l.phone" class="text-blue-700 font-semibold hover:underline" x-text="l.phone"></a>
                        </td>
                        <td class="p-3 text-xs max-w-[240px]">
                            <div class="text-slate-700" x-text="l.address"></div>
                            <div class="font-mono text-[11px] text-slate-500 mt-0.5" x-text="'PIN: ' + l.pincode"></div>
                        </td>
                        <td class="p-3 text-xs">
                            <div class="font-bold text-slate-900" x-text="l.capacity_kw + ' kW'"></div>
                            <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold"
                                  :class="l.payment_mode === 'post_connection' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                  x-text="l.payment_mode === 'post_connection' ? 'Pay After Conn.' : 'Pre-Payment'"></span>
                        </td>
                        <td class="p-3 text-xs text-slate-700 max-w-[220px]" x-text="l.remark || '-'"></td>
                        <td class="p-3 text-xs font-mono text-slate-600" x-text="formatDateTime(l.submitted_at || l.created_at)"></td>
                        <td class="p-3 text-xs">
                            <template x-if="!l.is_occupied">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                                    Available
                                </span>
                            </template>
                            <template x-if="l.is_occupied">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold"
                                      :class="l.is_claimed_by_me ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-900'"
                                      x-text="(l.just_assigned ? 'Assigned to: ' : 'Occupied by: ') + (l.occupied_by_name || l.tele_sales?.name || 'Employee')"></span>
                            </template>
                        </td>
                        <td class="p-3 text-right whitespace-nowrap">
                            <template x-if="!l.is_occupied">
                                <button type="button"
                                        @click="claimTsWebsiteLead(l)"
                                        :disabled="claimingWebsiteLeadId === l.id"
                                        class="btn-fitts-primary inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold shadow-sm disabled:opacity-50 whitespace-nowrap">
                                    <span x-text="claimingWebsiteLeadId === l.id ? 'Claiming...' : 'Select / Claim Lead'"></span>
                                </button>
                            </template>
                            <template x-if="l.is_occupied && l.is_claimed_by_me">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                            @click="openTsLeadDetail(l.id)"
                                            class="inline-flex items-center justify-center min-h-[40px] px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold whitespace-nowrap">
                                        Open Lead
                                    </button>
                                </div>
                            </template>
                            <template x-if="l.is_occupied && !l.is_claimed_by_me">
                                <button type="button" disabled class="inline-flex items-center justify-center min-h-[40px] px-3 py-2 rounded-xl bg-slate-200 text-slate-500 text-xs font-semibold cursor-not-allowed whitespace-nowrap">
                                    Locked
                                </button>
                            </template>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    @include('portal.partials.pagination', ['key' => 'tsWebsiteData', 'loader' => 'loadTsWebsiteData'])

    {{-- Sticky Floating Bulk Assignment Action Bar (Tele-Sales Supervisor / Admin Only) --}}
    <div x-show="(isSupervisor || isPortalAdmin()) && tab === 'telesales_website_data' && selectedTsWebsiteLeadIds.length > 0"
         x-cloak
         x-transition.opacity.duration.150ms
         class="sticky bottom-3 z-30">
        <div class="bg-slate-900 text-white rounded-2xl shadow-2xl border border-slate-700/80 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="inline-flex items-center justify-center px-3 py-1 rounded-full bg-amber-500 text-slate-950 text-xs font-extrabold"
                      x-text="selectedTsWebsiteLeadIds.length + (selectedTsWebsiteLeadIds.length === 1 ? ' Lead Selected' : ' Leads Selected')"></span>
                <button type="button"
                        @click="clearTsWebsiteSelection()"
                        class="text-xs text-slate-300 hover:text-white underline">
                    Clear
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 flex-1 sm:flex-initial justify-end">
                <div class="flex items-center gap-1.5 min-w-[220px] flex-1 sm:flex-initial">
                    <select x-model="tsWebsiteBulkMemberId"
                            :title="selectedBulkMemberTooltip()"
                            aria-label="Tele-Sales Team Member"
                            class="w-full min-h-[40px] rounded-xl bg-white text-slate-900 border border-slate-300 px-3 py-1.5 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-amber-500">
                        <option value="">Select Tele-Sales Team Member...</option>
                        <template x-for="m in supervisorMembers" :key="m.id">
                            <option :value="String(m.id)"
                                    :title="m.name + ' — ' + m.active_projects_count + ' active leads'"
                                    x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                        </template>
                    </select>
                    <button type="button"
                            x-show="tsWebsiteBulkMemberId"
                            @click="showBulkMemberWorkloadToast()"
                            :title="selectedBulkMemberTooltip()"
                            aria-label="View selected member active lead count"
                            class="min-h-[40px] px-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-amber-300 text-[11px] font-bold whitespace-nowrap border border-slate-700"
                            x-text="selectedBulkMemberActiveCount() + ' active'">
                    </button>
                </div>
                <button type="button"
                        @click="bulkAssignTsWebsiteLeads()"
                        :disabled="tsWebsiteBulkAssigning || !tsWebsiteBulkMemberId"
                        class="btn-fitts-primary min-h-[40px] px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 text-xs font-extrabold shadow-sm whitespace-nowrap">
                    <span x-text="tsWebsiteBulkAssigning ? 'Assigning...' : ('Assign Selected (' + selectedTsWebsiteLeadIds.length + ')')"></span>
                </button>
            </div>
        </div>
    </div>
</section>
@endif

{{-- Tele-Sales Lead Queue --}}
<section x-show="tab === 'telesales_leads'" x-cloak class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Tele-Sales Lead Queue</h2>
            <div class="flex flex-wrap gap-2 mt-2">
                <button @click="switchTsTab('current')"
                        :class="tsTab==='current' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Current / My Leads</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" :class="tsTab==='current' ? 'bg-amber-500 text-slate-950' : 'bg-slate-100 text-slate-700'" x-text="tsCounts.current"></span>
                </button>
                @if ($isAdminLevel || $user->isSupervisor())
                <button x-show="isSupervisor || isPortalAdmin()"
                        @click="switchTab('telesales_website_data')"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 bg-sky-50 border border-sky-200 text-sky-900 hover:bg-sky-100">
                    <span>Data from Website</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-sky-600 text-white" x-text="tsWebsiteCounts.unclaimed"></span>
                </button>
                @endif
                <button @click="switchTsTab('follow_up')"
                        :class="tsTab==='follow_up' ? 'bg-blue-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Follow-Ups</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" :class="tsTab==='follow_up' ? 'bg-white text-blue-700' : 'bg-blue-50 text-blue-700'" x-text="tsCounts.follow_up"></span>
                </button>
                <button @click="switchTsTab('visit_assigned')"
                        :class="tsTab==='visit_assigned' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Visit Assigned</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px]" :class="tsTab==='visit_assigned' ? 'bg-white text-emerald-700' : 'bg-emerald-50 text-emerald-700'" x-text="tsCounts.visit_assigned"></span>
                </button>
                <button @click="switchTsTab('converted')"
                        :class="tsTab==='converted' ? 'bg-amber-500 text-slate-950' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50'"
                        class="min-h-[40px] px-3.5 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5">
                    <span>Converted</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-700" x-text="tsCounts.converted"></span>
                </button>
            </div>
        </div>
        <div class="flex flex-wrap gap-2 w-full sm:w-auto">
            <input type="text" x-model="tsFilters.search" @input.debounce.350ms="loadTsLeads(1)" placeholder="Search name/phone..." class="min-h-[40px] border rounded-xl px-3 py-1.5 text-sm bg-white w-full sm:w-auto">
            <input type="text" x-model="tsFilters.pincode" @input.debounce.350ms="loadTsLeads(1)" placeholder="Pincode" class="min-h-[40px] border rounded-xl px-3 py-1.5 text-sm bg-white w-28">
            <select x-model="tsFilters.status" @change="loadTsLeads(1)" class="min-h-[40px] border rounded-xl px-2.5 py-1.5 text-sm bg-white">
                <option value="">All Statuses</option>
                <option value="new">New</option>
                <option value="follow_up">Follow-Up</option>
                <option value="visit_assigned">Visit Assigned</option>
                <option value="lost">Lost</option>
            </select>
            <button x-show="isSupervisor || isPortalAdmin()" type="button" @click="openExcelImportModal()" class="min-h-[40px] px-3.5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">Upload Excel Sheet</button>
            <button @click="openDirectLeadModal()" class="min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800">+ New Direct Lead</button>
        </div>
    </div>

    <div x-show="isSectionLoading('tsLeads') && tsLeads.length === 0" class="grid gap-4">
        <template x-for="i in 3" :key="i">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="h-4 w-48 ztrack-skeleton rounded"></div>
                <div class="h-3 w-72 ztrack-skeleton rounded"></div>
            </div>
        </template>
    </div>

    <div x-show="!isSectionLoading('tsLeads') && tsLeads.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No prospects in this queue right now.
    </div>

    <div class="grid gap-4">
        <template x-for="l in tsLeads" :key="l.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 shadow-sm focus-staged-card"
                 :class="[
                     pulsedKey === ('ts_' + l.id) || pulsedKey === ('followup_' + l.id) ? 'confirm-pulse' : '',
                     isFocusedCard(['tsFollow_' + l.id, 'tsAssign_' + l.id]) ? 'focus-staged-active' : (hasActiveInlineFocus() ? 'focus-staged-dim' : '')
                 ]">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="space-y-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-amber-700" x-text="l.reference_no"></span>
                            <h3 class="font-bold text-slate-900" x-text="l.consumer_name"></h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                  :class="l.payment_mode === 'post_connection' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                  x-text="l.capacity_kw + ' kW'"></span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700" x-text="'PIN ' + l.pincode"></span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700" x-text="l.current_stage"></span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button"
                                @click="toggleCardExpand('tsLead_' + l.id)"
                                :aria-expanded="isCardExpanded('tsLead_' + l.id).toString()"
                                class="min-h-[40px] px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 inline-flex items-center gap-1.5">
                            <span x-text="isCardExpanded('tsLead_' + l.id) ? 'Hide Details' : 'Details'"></span>
                            <svg class="w-3.5 h-3.5 icon-blur-crossfade" :class="isCardExpanded('tsLead_' + l.id) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <a :href="'/telesales/leads/' + l.id" @click.prevent="openTsLeadDetail(l.id)" class="inline-flex items-center justify-center min-h-[40px] px-3 py-2 rounded-xl bg-slate-100 text-slate-800 text-xs font-semibold hover:bg-slate-200">View Lead</a>
                        <button @click="openQuoteModal(l)" class="btn-fitts-primary min-h-[40px] px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Generate Quote</button>
                        <button x-show="!['closed', 'lost'].includes(l.current_stage)" @click="openInlineFollowUp('tsFollow_' + l.id, l, false)" class="min-h-[40px] px-3 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-blue-100">Log Follow-Up</button>
                        <button x-show="canAssignDepartmentMembers()" type="button" @click="toggleInlineAssign('tsAssign_' + l.id)" class="min-h-[40px] px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-semibold hover:bg-indigo-100">Assign Member</button>
                        <template x-if="canAssignVisit(l)">
                            <button @click="forwardLeadToSales(l)" :disabled="forwardingLeadId === l.id" class="btn-fitts-primary min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 disabled:opacity-50" x-text="forwardingLeadId === l.id ? 'Forwarding...' : 'Forward to Sales Executive Team'"></button>
                        </template>
                        <template x-if="!canAssignVisit(l)">
                            <span class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold inline-flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                <span x-text="l.sales_executive?.name ? ('Assigned: ' + l.sales_executive.name + (l.scheduled_visit_date ? ' (' + formatDate(l.scheduled_visit_date) + ')' : '')) : (l.current_stage === 'visit_assigned' ? 'Forwarded to Sales Exec Team (Pending Assignment)' : ('Active Stage: ' + l.current_stage))"></span>
                            </span>
                        </template>
                    </div>
                </div>

                {{-- Progressive Disclosure: Secondary Metadata --}}
                <div class="in-place-morph" :class="isCardExpanded('tsLead_' + l.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <div class="pt-3 border-t border-slate-100 space-y-2 text-xs">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                      :class="l.source === 'website_form' ? 'bg-sky-100 text-sky-800' : 'bg-purple-100 text-purple-800'"
                                      x-text="l.source === 'website_form' ? 'Website Inquiry' : 'Direct Call'"></span>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700"
                                      x-text="l.payment_mode === 'post_connection' ? 'Pay After Conn.' : 'Pre-Payment'"></span>
                                <span x-show="canAssignDepartmentMembers()" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                      :class="l.tele_sales_id ? 'bg-indigo-100 text-indigo-800' : 'bg-orange-100 text-orange-800'"
                                      x-text="l.tele_sales?.name ? ('Member: ' + l.tele_sales.name) : 'Unassigned (Supervisor)'"></span>
                            </div>
                            <p class="text-slate-600" x-text="l.phone + ' | Conn: ' + (l.connection_type || 'residential') + ' | ' + l.address"></p>
                            <p x-show="l.remark" class="text-amber-800 bg-amber-50/70 border border-amber-200/80 rounded-lg px-2.5 py-1 inline-block">
                                <strong>Website Remark:</strong> <span x-text="l.remark"></span>
                            </p>
                            <p x-show="l.next_follow_up_at || l.follow_up_remarks" class="text-blue-700 font-medium">
                                <span x-show="l.next_follow_up_at" x-text="'Next Follow-Up: ' + formatDate(l.next_follow_up_at)"></span>
                                <span x-show="l.follow_up_remarks" x-text="(l.next_follow_up_at ? ' • ' : '') + l.follow_up_remarks"></span>
                            </p>
                            <div class="flex flex-wrap gap-2 pt-1" x-show="(l.quotations || []).length > 0">
                                <template x-for="q in (l.quotations || [])" :key="q.id">
                                    <a :href="portalMediaUrl('quotation', q.id, false)"
                                       :download="cleanDocFilename('quotation', {refNo: l.reference_no, quoteNumber: q.quote_number, consumerName: l.consumer_name})"
                                       target="_blank" class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-lg hover:bg-amber-100"
                                       x-text="q.quote_number + ' (R2 PDF)'"></a>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- In-Place Morphing: Assign Team Member --}}
                <div class="in-place-morph" :class="inlineAssignKey === ('tsAssign_' + l.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <div x-show="canAssignDepartmentMembers()" class="mt-1 p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 flex flex-wrap items-center gap-3 text-xs">
                            <span class="font-bold text-slate-800">Assign Tele-Sales Member:</span>
                            <select x-model="supervisorAssignSelections['ts_' + l.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white flex-1 min-w-[180px]">
                                <option value="">Assign Member...</option>
                                <template x-for="m in supervisorMembers" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                                </template>
                            </select>
                            <button type="button" @click="toggleInlineAssign('tsAssign_' + l.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                            <button type="button" @click="supervisorAssignLead(l.id, null, 'ts_' + l.id, null, 'tele_sales'); inlineAssignKey = ''" :disabled="supervisorAssigningKey === ('ts_' + l.id)" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-bold">Save Assignment</button>
                        </div>
                    </div>
                </div>

                {{-- In-Place Morphing: Add Follow-Up Note --}}
                <div class="in-place-morph" :class="inlineFollowUp.key === ('tsFollow_' + l.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <form @submit.prevent="submitInlineFollowUp()" class="mt-1 p-4 rounded-xl bg-blue-50/70 border border-blue-200 space-y-3 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-blue-950 text-sm">Log Follow-Up Note</span>
                                <button type="button" @click="cancelInlineFollowUp()" class="text-slate-500 hover:text-slate-800 font-bold text-base px-2">&times;</button>
                            </div>
                            <div class="grid sm:grid-cols-2 gap-3">
                                <div><label class="font-semibold block mb-1">Callback Date *</label><input type="date" x-model="inlineFollowUp.callback_date" required class="w-full min-h-[42px] border rounded-xl px-3 py-2 bg-white"></div>
                                <div><label class="font-semibold block mb-1">Reason *</label>
                                    <select x-model="inlineFollowUp.reason" class="w-full min-h-[42px] border rounded-xl px-3 py-2 bg-white">
                                        <option value="need_time">Need Time</option>
                                        <option value="price_concern">Price Concern</option>
                                        <option value="not_reachable">Not Reachable</option>
                                        <option value="site_issue">Site Issue</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-2"><label class="font-semibold block mb-1">Remarks *</label><textarea x-model="inlineFollowUp.remarks" required rows="2" placeholder="Customer discussion notes..." class="w-full border rounded-xl px-3 py-2 bg-white"></textarea></div>
                            </div>
                            <div class="flex flex-wrap justify-end gap-3">
                                <button type="button" @click="cancelInlineFollowUp()" class="min-h-[40px] px-3.5 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                                <button type="submit" :disabled="inlineFollowUp.saving" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold" x-text="inlineFollowUp.saving ? 'Saving...' : 'Save Follow-Up'"></button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'tsLeads', 'loader' => 'loadTsLeads'])
</section>

{{-- Tele-Sales Follow-Ups (Sorted by next_follow_up_at ASC with Assign Visit re-enabled) --}}
<section x-show="tab === 'telesales_followups'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Follow-Ups &amp; Reverted Queue</h2>
            <p class="text-xs text-slate-500">Sorted by next follow-up date (earliest first). Forward to Sales Executive Team is re-enabled on all follow-up leads.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <input type="text" x-model="tsFilters.search" @input.debounce.350ms="loadTsFollowUps(1)" placeholder="Search name/phone..." class="min-h-[40px] border rounded-xl px-3 py-1.5 text-xs bg-white">
            <input type="text" x-model="tsFilters.pincode" @input.debounce.350ms="loadTsFollowUps(1)" placeholder="Pincode" class="min-h-[40px] border rounded-xl px-3 py-1.5 text-xs bg-white w-24">
            <button @click="loadTsFollowUps(pagination.tsFollowUps.current_page)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
        </div>
    </div>

    <div x-show="isSectionLoading('tsFollowUps') && tsFollowUps.length === 0" class="grid gap-3">
        <template x-for="i in 3" :key="i">
            <div class="bg-white rounded-2xl border border-blue-200 p-5 space-y-2.5">
                <div class="h-4 w-44 ztrack-skeleton rounded"></div>
                <div class="h-3 w-64 ztrack-skeleton rounded"></div>
            </div>
        </template>
    </div>

    <div x-show="!isSectionLoading('tsFollowUps') && tsFollowUps.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No prospects in the Follow-Up queue right now.
    </div>

    <div class="grid gap-3">
        <template x-for="l in tsFollowUps" :key="l.id">
            <div class="bg-white rounded-2xl border border-blue-200 p-5 space-y-3 shadow-sm focus-staged-card"
                 :class="[
                     pulsedKey === ('ts_' + l.id) || pulsedKey === ('followup_' + l.id) ? 'confirm-pulse' : '',
                     isFocusedCard(['tsFollowUpTab_' + l.id, 'tsAssignFu_' + l.id]) ? 'focus-staged-active' : (hasActiveInlineFocus() ? 'focus-staged-dim' : '')
                 ]">
                <div class="flex flex-wrap justify-between items-center gap-4">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-amber-700" x-text="l.reference_no"></span>
                            <h3 class="font-bold text-slate-900" x-text="l.consumer_name"></h3>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800" x-text="l.capacity_kw + ' kW'"></span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700" x-text="'PIN ' + l.pincode"></span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800" x-text="l.current_stage"></span>
                            <span x-show="l.next_follow_up_at" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900" x-text="'Follow-Up: ' + formatDate(l.next_follow_up_at)"></span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button"
                                @click="toggleCardExpand('tsFu_' + l.id)"
                                :aria-expanded="isCardExpanded('tsFu_' + l.id).toString()"
                                class="min-h-[40px] px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 inline-flex items-center gap-1.5">
                            <span x-text="isCardExpanded('tsFu_' + l.id) ? 'Hide Details' : 'Details'"></span>
                            <svg class="w-3.5 h-3.5 icon-blur-crossfade" :class="isCardExpanded('tsFu_' + l.id) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <a :href="'/telesales/leads/' + l.id" @click.prevent="openTsLeadDetail(l.id)" class="inline-flex items-center justify-center min-h-[40px] px-3 py-2 rounded-xl bg-slate-100 text-slate-800 text-xs font-semibold hover:bg-slate-200">View Lead</a>
                        <button @click="openQuoteModal(l)" class="btn-fitts-primary min-h-[40px] px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Generate Quote</button>
                        <button @click="openInlineFollowUp('tsFollowUpTab_' + l.id, l, false)" class="min-h-[40px] px-3 py-2 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold hover:bg-blue-100">Update Follow-Up</button>
                        <button x-show="canAssignDepartmentMembers()" type="button" @click="toggleInlineAssign('tsAssignFu_' + l.id)" class="min-h-[40px] px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-semibold hover:bg-indigo-100">Assign Member</button>
                        <button x-show="canAssignVisit(l)" @click="forwardLeadToSales(l)" :disabled="forwardingLeadId === l.id" class="btn-fitts-primary min-h-[40px] px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold hover:bg-slate-800 disabled:opacity-50" x-text="forwardingLeadId === l.id ? 'Forwarding...' : 'Forward to Sales Executive Team'"></button>
                        <button @click="markLeadLost(l)" class="min-h-[40px] px-3 py-2 rounded-xl bg-red-50 text-red-700 text-xs font-semibold hover:bg-red-100">Mark Lost</button>
                    </div>
                </div>

                {{-- Progressive Disclosure --}}
                <div class="in-place-morph" :class="isCardExpanded('tsFu_' + l.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <div class="pt-3 border-t border-slate-100 space-y-1.5 text-xs">
                            <p class="text-slate-600" x-text="l.phone + ' | ' + l.address"></p>
                            <p class="text-slate-500">
                                <span x-show="l.latest_follow_up?.reason">Reason: <strong x-text="l.latest_follow_up?.reason"></strong> | </span>
                                <span x-text="l.follow_up_remarks || l.latest_follow_up?.remarks || 'Follow-up scheduled'"></span>
                            </p>
                        </div>
                    </div>
                </div>

                {{-- In-Place Morphing Assign Member --}}
                <div class="in-place-morph" :class="inlineAssignKey === ('tsAssignFu_' + l.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <div x-show="canAssignDepartmentMembers()" class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 flex flex-wrap items-center gap-3 text-xs">
                            <span class="font-bold text-slate-800">Assign Member:</span>
                            <select x-model="supervisorAssignSelections['ts_' + l.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white flex-1 min-w-[180px]">
                                <option value="">Assign Member...</option>
                                <template x-for="m in supervisorMembers" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                                </template>
                            </select>
                            <button type="button" @click="toggleInlineAssign('tsAssignFu_' + l.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                            <button type="button" @click="supervisorAssignLead(l.id, null, 'ts_' + l.id, null, 'tele_sales'); inlineAssignKey = ''" :disabled="supervisorAssigningKey === ('ts_' + l.id)" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-bold">Save Assignment</button>
                        </div>
                    </div>
                </div>

                {{-- In-Place Morphing Follow-Up --}}
                <div class="in-place-morph" :class="inlineFollowUp.key === ('tsFollowUpTab_' + l.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <form @submit.prevent="submitInlineFollowUp()" class="p-4 rounded-xl bg-blue-50/70 border border-blue-200 space-y-3 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-blue-950 text-sm">Update Follow-Up Note</span>
                                <button type="button" @click="cancelInlineFollowUp()" class="text-slate-500 hover:text-slate-800 font-bold text-base px-2">&times;</button>
                            </div>
                            <div class="grid sm:grid-cols-2 gap-3">
                                <div><label class="font-semibold block mb-1">Callback Date *</label><input type="date" x-model="inlineFollowUp.callback_date" required class="w-full min-h-[42px] border rounded-xl px-3 py-2 bg-white"></div>
                                <div><label class="font-semibold block mb-1">Reason *</label>
                                    <select x-model="inlineFollowUp.reason" class="w-full min-h-[42px] border rounded-xl px-3 py-2 bg-white">
                                        <option value="need_time">Need Time</option>
                                        <option value="price_concern">Price Concern</option>
                                        <option value="not_reachable">Not Reachable</option>
                                        <option value="site_issue">Site Issue</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div class="sm:col-span-2"><label class="font-semibold block mb-1">Remarks *</label><textarea x-model="inlineFollowUp.remarks" required rows="2" placeholder="Customer discussion notes..." class="w-full border rounded-xl px-3 py-2 bg-white"></textarea></div>
                            </div>
                            <div class="flex flex-wrap justify-end gap-3">
                                <button type="button" @click="cancelInlineFollowUp()" class="min-h-[40px] px-3.5 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                                <button type="submit" :disabled="inlineFollowUp.saving" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold" x-text="inlineFollowUp.saving ? 'Saving...' : 'Save Follow-Up'"></button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'tsFollowUps', 'loader' => 'loadTsFollowUps'])
</section>

@push('modals')
{{-- Direct Call Lead Modal --}}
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
                    <option value="residential">Residential</option>
                    <option value="commercial">Commercial</option>
                    <option value="rwa_society">RWA/Society</option>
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

{{-- Lead Detail Modal (/telesales/leads/{id}) --}}
<div x-show="tsDetailModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <div x-show="tsDetailModal.loading" class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 my-auto shadow-xl animate-pulse">
        <div class="h-5 w-44 bg-slate-200 rounded"></div>
        <div class="h-24 bg-slate-100 rounded-xl"></div>
        <div class="h-20 bg-slate-100 rounded-xl"></div>
    </div>
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 my-auto max-h-[90vh] overflow-y-auto shadow-xl" x-show="!tsDetailModal.loading && tsDetailModal.lead">
        <div class="flex justify-between items-start border-b pb-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-bold text-amber-700" x-text="tsDetailModal.lead?.reference_no"></span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                          :class="tsDetailModal.lead?.source === 'website_form' ? 'bg-sky-100 text-sky-800' : 'bg-purple-100 text-purple-800'"
                          x-text="tsDetailModal.lead?.source === 'website_form' ? 'Website Inquiry' : 'Direct Call'"></span>
                </div>
                <h3 class="font-bold text-lg text-slate-900" x-text="tsDetailModal.lead?.consumer_name"></h3>
                <p class="text-xs text-slate-500" x-text="(tsDetailModal.lead?.phone || '') + ' | Pincode: ' + (tsDetailModal.lead?.pincode || '') + ' | Stage: ' + (tsDetailModal.lead?.current_stage || '')"></p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button x-show="tsDetailModal.perms?.lead" @click="startEdit('tsLead', '/api/leads/' + tsDetailModal.lead.id, leadEditFields(), tsDetailModal.lead, () => Promise.all([openTsLeadDetail(tsDetailModal.lead.id), loadTsLeads()]), 'PUT', 'Edit Lead Details')" class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">Edit Details</button>
                <button @click="tsDetailModal.open=false; cancelEdit()" class="inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-lg text-slate-500 hover:bg-slate-100 font-bold text-xl">&times;</button>
            </div>
        </div>
        <div x-show="!isEditing('tsLead')" class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-3 rounded-xl border">
            <div><strong>Capacity:</strong> <span x-text="tsDetailModal.lead?.capacity_kw + ' kW (' + (tsDetailModal.lead?.panel_capacity_wp || 550) + ' Wp)'"></span></div>
            <div><strong>CA Number:</strong> <span class="font-mono font-bold text-amber-900" x-text="tsDetailModal.lead?.ca_number || tsDetailModal.lead?.site_assessment_form?.ca_number || '-'"></span></div>
            <div><strong>Payment Gate:</strong> <span x-text="tsDetailModal.lead?.payment_mode"></span></div>
            <div><strong>System / Connection:</strong> <span x-text="(tsDetailModal.lead?.system_type || '') + ' / ' + (tsDetailModal.lead?.connection_type || '')"></span></div>
            <div><strong>Assigned Exec &amp; Visit Date:</strong> <span x-text="tsDetailModal.lead?.sales_executive?.name ? (tsDetailModal.lead.sales_executive.name + (tsDetailModal.lead?.scheduled_visit_date ? ' (' + formatDate(tsDetailModal.lead.scheduled_visit_date) + (tsDetailModal.lead?.scheduled_visit_time ? ' • ' + tsDetailModal.lead.scheduled_visit_time : '') + ')' : '')) : 'Not assigned yet'"></span></div>
            <div class="sm:col-span-2"><strong>Address:</strong> <span x-text="tsDetailModal.lead?.address"></span></div>
            <div class="sm:col-span-2" x-show="tsDetailModal.lead?.remark"><strong>Website Remark:</strong> <span x-text="tsDetailModal.lead?.remark"></span></div>
        </div>
        @include('portal.partials.edit_form', ['kindExpr' => "'tsLead'"])
        <div class="space-y-2 text-xs" x-show="(tsDetailModal.lead?.quotations || []).length > 0">
            <div class="font-bold text-slate-700">Generated Quotations</div>
            <div class="flex flex-wrap gap-2">
                <template x-for="q in (tsDetailModal.lead?.quotations || [])" :key="q.id">
                    <div class="inline-flex items-center gap-1.5 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1">
                        <a :href="portalMediaUrl('quotation', q.id, false)"
                           :download="cleanDocFilename('quotation', {refNo: tsDetailModal.lead?.reference_no, quoteNumber: q.quote_number, consumerName: tsDetailModal.lead?.consumer_name})"
                           target="_blank" class="text-amber-800 font-semibold" x-text="q.quote_number + ' — Rs. ' + q.net_payable + ' (PDF)'"></a>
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
                <button @click="forwardLeadToSales(tsDetailModal.lead)" :disabled="forwardingLeadId === tsDetailModal.lead?.id" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold disabled:opacity-50" x-text="forwardingLeadId === tsDetailModal.lead?.id ? 'Forwarding...' : 'Forward to Sales Executive Team'"></button>
            </template>
            <template x-if="tsDetailModal.lead && !canAssignVisit(tsDetailModal.lead)">
                <span class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold inline-flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span x-text="tsDetailModal.lead?.sales_executive?.name ? ('Visit Assigned: ' + tsDetailModal.lead.sales_executive.name + (tsDetailModal.lead?.scheduled_visit_date ? ' • ' + formatDate(tsDetailModal.lead.scheduled_visit_date) : '')) : (tsDetailModal.lead?.current_stage === 'visit_assigned' ? 'Forwarded to Sales Exec Team (Pending Assignment)' : ('Stage: ' + (tsDetailModal.lead?.current_stage || '')))"></span>
                </span>
            </template>
        </div>
    </div>
</div>

{{-- Tele-Sales Forward to Sales Executive Team (Mandatory Visit Date & Time Modal) --}}
<div x-show="tsForwardModal.open" x-cloak class="fixed inset-0 z-[60] bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="submitForwardToSales()" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h3 class="font-bold text-lg text-slate-900">Forward to Sales Executive Team</h3>
                <p class="text-xs text-slate-500" x-text="(tsForwardModal.lead?.reference_no || '') + ' — ' + (tsForwardModal.lead?.consumer_name || '')"></p>
            </div>
            <button type="button" @click="closeForwardModal()" :disabled="tsForwardModal.submitting" class="text-slate-400 hover:text-slate-700 font-bold text-xl leading-none">&times;</button>
        </div>
        <div class="space-y-3 text-sm">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Consumer-Requested Visit Date *</label>
                <input type="date" name="scheduled_visit_date" x-model="tsForwardModal.scheduled_visit_date" required class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm bg-white">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Consumer-Requested Visit Time *</label>
                <input type="time" name="scheduled_visit_time" x-model="tsForwardModal.scheduled_visit_time" required class="w-full border border-slate-300 rounded-xl px-3 py-2 text-sm bg-white">
            </div>
            <template x-if="tsForwardModal.error">
                <div class="rounded-xl bg-red-50 border border-red-200 px-3 py-2 text-xs text-red-700 font-medium" x-text="tsForwardModal.error"></div>
            </template>
        </div>
        <div class="flex items-center justify-end gap-2 pt-2 border-t">
            <button type="button" @click="closeForwardModal()" :disabled="tsForwardModal.submitting" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700">Cancel</button>
            <button type="submit" :disabled="tsForwardModal.submitting" class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white font-bold text-xs" x-text="tsForwardModal.submitting ? 'Forwarding...' : 'Confirm & Forward'"></button>
        </div>
    </form>
</div>

{{-- Tele-Sales Log Follow-Up Modal --}}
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
        <button type="submit" class="w-full py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm">Save Follow-Up &amp; Enable Re-Forwarding</button>
    </form>
</div>

{{-- Tele-Sales Supervisor Excel Bulk Import Modal --}}
<div x-show="tsExcelModal.open" x-cloak class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto">
    <form @submit.prevent="submitExcelImport($event)" class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 my-auto shadow-xl">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h3 class="font-bold text-lg text-slate-900">Bulk Upload Leads (Excel / CSV)</h3>
                <p class="text-xs text-slate-500">Tele-Sales Supervisor only. Supports .xlsx, .xls, and .csv up to 10 MB.</p>
            </div>
            <button type="button" @click="tsExcelModal.open=false" class="text-slate-400 font-bold text-lg">&times;</button>
        </div>

        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-semibold text-slate-700">Need the exact column format?</span>
                <button type="button" @click="downloadExcelTemplate()" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-xs">
                    Download Sample Template
                </button>
            </div>
            <div class="text-[11px] text-slate-500">
                Headers: <span class="font-mono">consumer_name, phone, address, pincode, capacity_kw, panel_capacity_wp, connection_type, whatsapp_location_link, remark</span>
            </div>
        </div>

        <div>
            <label class="text-xs font-semibold block mb-1.5 text-slate-700">Select Spreadsheet File (.xlsx, .xls, .csv) *</label>
            <input type="file" x-ref="excelImportInput" name="file" accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
                   @change="tsExcelModal.fileName = $event.target.files?.[0]?.name || ''"
                   required class="w-full text-xs border border-slate-300 rounded-xl p-2 bg-white">
        </div>

        <template x-if="tsExcelModal.error">
            <div class="rounded-xl bg-red-50 border border-red-200 p-3 text-xs text-red-800 font-medium" x-text="tsExcelModal.error"></div>
        </template>

        <template x-if="tsExcelModal.result">
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-xs space-y-2">
                <div class="flex items-center gap-3 font-bold text-emerald-900">
                    <span x-text="'Imported: ' + (tsExcelModal.result.imported_count || 0)"></span>
                    <span class="text-amber-800" x-text="'Skipped: ' + (tsExcelModal.result.skipped_count || 0)"></span>
                </div>
                <template x-if="(tsExcelModal.result.skipped_reasons || []).length > 0">
                    <ul class="list-disc pl-4 max-h-32 overflow-y-auto text-[11px] text-amber-900 space-y-0.5">
                        <template x-for="(reason, idx) in tsExcelModal.result.skipped_reasons" :key="idx">
                            <li x-text="reason"></li>
                        </template>
                    </ul>
                </template>
            </div>
        </template>

        <div class="flex items-center justify-end gap-2 pt-2 border-t">
            <button type="button" @click="tsExcelModal.open=false" class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-semibold text-slate-700">Close</button>
            <button type="submit" :disabled="tsExcelModal.uploading" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold">
                <span x-text="tsExcelModal.uploading ? 'Importing Leads...' : 'Upload &amp; Import Leads'"></span>
            </button>
        </div>
    </form>
</div>
@endpush
