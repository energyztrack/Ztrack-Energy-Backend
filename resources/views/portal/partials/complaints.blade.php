{{-- Shared Customer Complaints Workspace (Operations Manager + Admin / Super Admin) --}}
<section x-show="tab === 'manager_complaints' || tab === 'admin_complaints'" x-cloak class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Customer Complaints &amp; Service Dispatch</h2>
            <p class="text-xs text-slate-500">Review public solar support tickets, dial customers, inspect attachments, and optionally dispatch a Field Installer for on-site repair.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <button @click="complaintFilters.status=''; loadComplaints(1)"
                    :class="complaintFilters.status==='' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                    class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                All (<span x-text="complaintCounts.all || 0"></span>)
            </button>
            <button @click="complaintFilters.status='open'; loadComplaints(1)"
                    :class="complaintFilters.status==='open' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                    class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                Open (<span x-text="complaintCounts.open || 0"></span>)
            </button>
            <button @click="complaintFilters.status='in_progress'; loadComplaints(1)"
                    :class="complaintFilters.status==='in_progress' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                    class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                In Progress (<span x-text="complaintCounts.in_progress || 0"></span>)
            </button>
            <button @click="complaintFilters.status='installer_assigned'; loadComplaints(1)"
                    :class="complaintFilters.status==='installer_assigned' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                    class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                Installer Assigned (<span x-text="complaintCounts.installer_assigned || 0"></span>)
            </button>
            <button @click="complaintFilters.status='resolved'; loadComplaints(1)"
                    :class="complaintFilters.status==='resolved' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                    class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                Resolved (<span x-text="complaintCounts.resolved || 0"></span>)
            </button>
            <input type="text" x-model="complaintFilters.search" @input.debounce.350ms="loadComplaints(1)"
                   placeholder="Search ticket, phone, CA..." class="min-h-[40px] border rounded-lg px-2.5 py-1.5 bg-white w-full sm:w-48">
        </div>
    </div>

    <template x-if="isSectionLoading('complaints') && complaints.length === 0">
        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <div class="h-14 ztrack-skeleton rounded-xl"></div>
            <div class="h-14 ztrack-skeleton rounded-xl"></div>
        </div>
    </template>

    <template x-if="!isSectionLoading('complaints') && complaints.length === 0">
        <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">
            No customer complaints match this filter.
        </div>
    </template>

    <div class="space-y-4">
        <template x-for="c in complaints" :key="c.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 space-y-4 shadow-sm"
                 :class="pulsedKey === ('complaint_' + c.id) ? 'confirm-pulse bg-emerald-50/40' : ''">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-sm text-amber-800" x-text="c.complaint_code"></span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                  :class="{
                                      'bg-amber-100 text-amber-900': c.status === 'open',
                                      'bg-blue-100 text-blue-900': c.status === 'in_progress',
                                      'bg-indigo-100 text-indigo-900': c.status === 'installer_assigned',
                                      'bg-emerald-100 text-emerald-900': c.status === 'resolved'
                                  }"
                                  x-text="c.status_label || c.status"></span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700"
                                  x-text="c.category_label || c.category"></span>
                            <template x-if="c.project_code">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono font-bold bg-emerald-50 text-emerald-800 border border-emerald-200"
                                      x-text="'Project: ' + c.project_code"></span>
                            </template>
                        </div>
                        <h3 class="font-bold text-base text-slate-900" x-text="c.consumer_name"></h3>
                        <p class="text-xs text-slate-600">
                            <span x-text="c.address"></span> &bull; PIN <strong x-text="c.pincode"></strong>
                            <span x-show="c.ca_number"> &bull; CA: <strong class="font-mono" x-text="c.ca_number"></strong></span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a :href="'tel:' + c.phone"
                           class="inline-flex items-center gap-1.5 min-h-[40px] px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold hover:bg-emerald-100">
                            <span>Call:</span>
                            <span class="tabular-nums" x-text="c.phone"></span>
                        </a>
                        <template x-if="c.attachment_r2_url">
                            <a :href="portalMediaUrl('complaint_attachment', c.id, true)"
                               target="_blank"
                               class="inline-flex items-center gap-1 min-h-[40px] px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-800 text-xs font-semibold hover:bg-slate-200"
                               x-text="c.attachment_is_pdf ? 'View Attachment PDF' : 'View Attachment'"></a>
                        </template>
                        <template x-if="c.repair_proof_r2_url">
                            <a :href="portalMediaUrl('complaint_repair_proof', c.id, true)"
                               target="_blank"
                               class="inline-flex items-center gap-1 min-h-[40px] px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700">
                                View Repair Proof
                            </a>
                        </template>
                    </div>
                </div>

                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3 text-xs text-slate-800 leading-relaxed" x-text="c.description"></div>

                <div class="grid lg:grid-cols-2 gap-4 pt-1">
                    {{-- Assign Field Installer --}}
                    <div class="rounded-xl border border-slate-200 p-3.5 space-y-2.5 bg-slate-50/70">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-slate-900">On-Site Repair Dispatch (Field Installer)</span>
                            <span x-show="c.assigned_installer" class="text-indigo-700 font-semibold"
                                  x-text="'Assigned: ' + (c.assigned_installer?.name || '')"></span>
                        </div>
                        <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                            <select x-model="complaintInstallerSelections[c.id]" class="flex-1 min-h-[40px] border rounded-xl px-3 py-1.5 text-xs bg-white">
                                <option value="">-- Select Field Installer --</option>
                                <template x-for="inst in managerAvailableInstallers" :key="inst.id">
                                    <option :value="String(inst.id)"
                                            :selected="String(inst.id) === String(complaintInstallerSelections[c.id] || '')"
                                            x-text="`${inst.name} (${inst.active_projects_count || 0} installs, ${inst.active_repair_tickets_count || 0} repairs)`"></option>
                                </template>
                            </select>
                            <button type="button"
                                    @click="assignComplaintInstaller(c.id)"
                                    :disabled="complaintBusyId === ('assign_' + c.id)"
                                    class="min-h-[40px] px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold disabled:opacity-50 whitespace-nowrap">
                                <span x-text="complaintBusyId === ('assign_' + c.id) ? 'Assigning...' : 'Assign Installer'"></span>
                            </button>
                        </div>
                    </div>

                    {{-- Update Ticket Status & Remarks --}}
                    <div class="rounded-xl border border-slate-200 p-3.5 space-y-2.5 bg-slate-50/70">
                        <div class="text-xs font-bold text-slate-900">Update Status &amp; Resolution Remarks</div>
                        <div class="grid sm:grid-cols-3 gap-2">
                            <select x-model="complaintEdits[c.id].status" class="min-h-[40px] border rounded-xl px-2.5 py-1.5 text-xs bg-white">
                                <option value="open">Open</option>
                                <option value="in_progress">In Progress</option>
                                <option value="installer_assigned">Installer Assigned</option>
                                <option value="resolved">Resolved</option>
                            </select>
                            <input type="text" x-model="complaintEdits[c.id].resolution_notes" placeholder="Resolution remarks..."
                                   class="sm:col-span-2 min-h-[40px] border rounded-xl px-3 py-1.5 text-xs bg-white">
                        </div>
                        <div class="flex justify-end">
                            <button type="button"
                                    @click="updateComplaintTicket(c.id)"
                                    :disabled="complaintBusyId === ('update_' + c.id)"
                                    class="min-h-[40px] px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold disabled:opacity-50">
                                <span x-text="complaintBusyId === ('update_' + c.id) ? 'Saving...' : 'Save Status & Notes'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    @include('portal.partials.pagination', ['key' => 'complaints', 'loader' => 'loadComplaints'])
</section>
