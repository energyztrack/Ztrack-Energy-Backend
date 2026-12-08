{{-- Documentator Incoming Queue (Clickable Cards) --}}
<section x-show="tab === 'doc_incoming' && !docDetailPage.active" x-cloak class="space-y-5">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Documentator Desk — Compliance PDF Compilation</h2>
            <p class="text-xs text-slate-500">Click any project card below to inspect all R2 files and submit its compiled PDF.</p>
        </div>
        <button @click="loadDocProjects()" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
    </div>

    <div x-show="isSectionLoading('docProjects') && docProjects.length === 0" class="grid gap-4">
        <template x-for="i in 3" :key="i">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="h-4 w-48 ztrack-skeleton rounded"></div>
                <div class="h-3 w-72 ztrack-skeleton rounded"></div>
            </div>
        </template>
    </div>

    <div x-show="!isSectionLoading('docProjects') && docProjects.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No projects currently waiting in the Documentation Desk queue.
    </div>

    <div class="grid gap-4">
        <template x-for="p in docProjects" :key="p.id">
            <div @click="openDocProjectDetail(p.id)"
                 role="button"
                 tabindex="0"
                 @keydown.enter="openDocProjectDetail(p.id)"
                 class="bg-white rounded-2xl border border-slate-200 p-5 hover:border-amber-400 hover:shadow-md transition cursor-pointer space-y-3 focus-staged-card"
                 :class="[
                     pulsedKey === ('doc_' + p.id) ? 'confirm-pulse' : '',
                     isFocusedCard(['docAssign_' + p.id]) ? 'focus-staged-active' : (hasActiveInlineFocus() ? 'focus-staged-dim' : '')
                 ]">
                <div class="flex flex-wrap justify-between items-center gap-4">
                    <div class="space-y-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                            <h3 class="font-bold text-slate-900" x-text="p.consumer_details ? p.consumer_details.consumer_name : p.project_code"></h3>
                            <span x-show="p.consumer_details?.capacity_kw" class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800" x-text="(p.consumer_details?.capacity_kw || '-') + ' kW'"></span>
                            <span x-show="p.consumer_details?.pincode" class="px-2 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700" x-text="'PIN ' + (p.consumer_details?.pincode || '-')"></span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700" x-text="p.current_stage"></span>
                            <span x-show="p.documentator_files?.documentator_compiled_pdf_r2_url" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">Compiled PDF Uploaded</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3" @click.stop>
                        <button type="button"
                                @click="toggleCardExpand('docProj_' + p.id)"
                                :aria-expanded="isCardExpanded('docProj_' + p.id).toString()"
                                class="min-h-[40px] px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 inline-flex items-center gap-1.5">
                            <span x-text="isCardExpanded('docProj_' + p.id) ? 'Hide Details' : 'Details'"></span>
                            <svg class="w-3.5 h-3.5 icon-blur-crossfade" :class="isCardExpanded('docProj_' + p.id) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <button x-show="canAssignDepartmentMembers()" type="button" @click="toggleInlineAssign('docAssign_' + p.id)" class="min-h-[40px] px-3 py-2 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-semibold hover:bg-indigo-100">Assign Member</button>
                        <a :href="'/documentator/projects/' + p.id"
                           @click.prevent.stop="openDocProjectDetail(p.id)"
                           class="btn-fitts-primary inline-flex items-center justify-center min-h-[40px] px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold">
                            Open Project &amp; Upload PDF &rarr;
                        </a>
                    </div>
                </div>
                <div class="in-place-morph" :class="isCardExpanded('docProj_' + p.id) ? 'is-open' : ''" @click.stop>
                    <div class="in-place-morph-inner">
                        <div class="pt-3 border-t border-slate-100 space-y-2 text-xs">
                            <div class="flex flex-wrap gap-2">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                      :class="p.documentator_id ? 'bg-indigo-100 text-indigo-800' : 'bg-orange-100 text-orange-800'"
                                      x-text="p.documentator?.name ? ('Assigned: ' + p.documentator.name) : 'Pending Assignment'"></span>
                                <span x-show="p.discrepancy?.has_mismatch" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-700">Consumer Mismatch PDF</span>
                            </div>
                            <p class="text-slate-500">
                                <span x-text="p.consumer_details?.phone || '-'"></span> &bull;
                                <template x-if="p.ca_number || p.consumer_details?.ca_number">
                                    <span>CA: <strong class="font-mono text-amber-900" x-text="p.ca_number || p.consumer_details?.ca_number"></strong> &bull; </span>
                                </template>
                                Panels: <strong x-text="(p.panel_serials||[]).length"></strong> |
                                Inverters: <strong x-text="(p.inverter_serials||[]).length"></strong> |
                                Data Loggers: <strong x-text="(p.data_logger_serials||[]).length"></strong> |
                                Earthing: <strong x-text="(p.earthing_pit_connection_photos||[]).length"></strong>
                            </p>
                        </div>
                    </div>
                </div>
                <div class="in-place-morph" :class="inlineAssignKey === ('docAssign_' + p.id) ? 'is-open' : ''" @click.stop>
                    <div class="in-place-morph-inner">
                        <div x-show="canAssignDepartmentMembers()" class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 flex flex-wrap items-center gap-3 text-xs">
                            <select x-model="supervisorAssignSelections['doc_' + p.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white flex-1 min-w-[180px]">
                                <option value="">Assign Member...</option>
                                <template x-for="m in supervisorMembers" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                                </template>
                            </select>
                            <button type="button" @click="toggleInlineAssign('docAssign_' + p.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                            <button type="button" @click="supervisorAssignProject(p.id, null, 'doc_' + p.id, 'documentator'); inlineAssignKey = ''" :disabled="supervisorAssigningKey === ('doc_' + p.id)" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-bold hover:bg-amber-600">Save Assignment</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'docProjects', 'loader' => 'loadDocProjects'])
</section>

{{-- Documentator Dedicated Project Detail Page (/documentator/projects/{id}) --}}
<section x-show="tab === 'doc_incoming' && docDetailPage.active" x-cloak class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <button @click="closeDocProjectDetail()" class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold hover:bg-slate-50">&larr; Back to Queue</button>
            <div>
                <span class="font-mono text-xs font-bold text-amber-700" x-text="docDetailPage.project?.project_code || ''"></span>
                <h2 class="text-xl font-bold text-slate-900" x-text="(docDetailPage.project?.consumer_details?.consumer_name || 'Project') + ' — Compliance Packet'"></h2>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div x-show="canAssignDepartmentMembers() && docDetailPage.project" class="flex flex-wrap items-center gap-1.5">
                <select x-model="supervisorAssignSelections['doc_detail_' + docDetailPage.project?.id]" class="min-h-[40px] border rounded-lg px-2 py-1.5 text-xs bg-white">
                    <option value="">Assign Member...</option>
                    <template x-for="m in supervisorMembers" :key="m.id">
                        <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                    </template>
                </select>
                <button type="button" @click="supervisorAssignProject(docDetailPage.project.id, null, 'doc_detail_' + docDetailPage.project.id, 'documentator')" :disabled="supervisorAssigningKey === ('doc_detail_' + docDetailPage.project?.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-amber-500 text-slate-950 text-xs font-bold hover:bg-amber-600">Assign</button>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-slate-900 text-amber-300" x-text="docDetailPage.project?.current_stage || ''"></span>
        </div>
    </div>

    <div x-show="docDetailPage.loading" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 animate-pulse">
        <div class="h-5 w-56 bg-slate-200 rounded"></div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div class="h-24 bg-slate-100 rounded-xl"></div>
            <div class="h-24 bg-slate-100 rounded-xl"></div>
        </div>
        <div class="h-32 bg-slate-100 rounded-xl"></div>
    </div>

    <template x-if="!docDetailPage.loading && docDetailPage.project">
        <div class="space-y-5">
            {{-- Consumer Details + Mismatch Discrepancy --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div class="flex flex-wrap justify-between items-start gap-3 border-b pb-3">
                    <div>
                        <h3 class="font-bold text-slate-900">Consumer Details</h3>
                        <p class="text-xs text-slate-500" x-text="'Lead Ref: ' + (docDetailPage.project.consumer_details?.reference_no || '-') + ' | Payment Gate: ' + (docDetailPage.project.consumer_details?.payment_mode || '-')"></p>
                    </div>
                    <template x-if="docDetailPage.project.discrepancy?.has_mismatch && docDetailPage.project.discrepancy?.discrepancy_pdf_r2_url">
                        <a :href="docDetailPage.project.discrepancy.download_url || resolveMediaUrl(docDetailPage.project.discrepancy.discrepancy_pdf_r2_url)"
                           :download="docDetailPage.project.discrepancy.download_filename || cleanDocFilename('discrepancy', {refNo: docDetailPage.project.consumer_details?.reference_no, projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name})"
                           target="_blank"
                           class="px-3.5 py-2 rounded-xl bg-red-600 text-white text-xs font-bold hover:bg-red-700">
                            Download Mismatch Discrepancy PDF
                        </a>
                    </template>
                </div>

                <div class="grid sm:grid-cols-4 gap-3 text-xs">
                    <div><div class="text-slate-500">Consumer Name</div><div class="font-bold" x-text="docDetailPage.project.consumer_details?.consumer_name || '-'"></div></div>
                    <div><div class="text-slate-500">Phone</div><div class="font-bold" x-text="docDetailPage.project.consumer_details?.phone || '-'"></div></div>
                    <div>
                        <div class="text-slate-500">CA Number</div>
                        <div class="flex items-center gap-1.5">
                            <span class="font-mono font-bold text-amber-900" x-text="docDetailPage.project.ca_number || docDetailPage.project.consumer_details?.ca_number || '-'"></span>
                            <button type="button" x-show="docDetailPage.project.ca_number || docDetailPage.project.consumer_details?.ca_number" @click="copyText(docDetailPage.project.ca_number || docDetailPage.project.consumer_details?.ca_number, 'CA Number copied')" class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 text-[10px] font-bold">Copy</button>
                        </div>
                    </div>
                    <div><div class="text-slate-500">Capacity &amp; Conn</div><div class="font-bold" x-text="(docDetailPage.project.consumer_details?.capacity_kw || '-') + ' kW / ' + (docDetailPage.project.consumer_details?.connection_type || '-')"></div></div>
                    <div><div class="text-slate-500">Pincode &amp; State</div><div class="font-bold" x-text="(docDetailPage.project.consumer_details?.pincode || '-') + ' / ' + (docDetailPage.project.consumer_details?.state || '-')"></div></div>
                    <div class="sm:col-span-3"><div class="text-slate-500">Address</div><div class="font-semibold" x-text="docDetailPage.project.consumer_details?.address || '-'"></div></div>
                </div>

                <template x-if="docDetailPage.project.installer_checklist?.verified">
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-300 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2 font-bold text-emerald-900">
                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-emerald-600 text-white text-[11px]">&#10003;</span>
                            <span x-text="(docDetailPage.project.installer_checklist.checked_count || 13) + '/' + (docDetailPage.project.installer_checklist.total_count || 13) + ' Installer Final QA Checklist Verified'"></span>
                        </div>
                        <div class="text-emerald-800" x-text="(docDetailPage.project.installer_checklist.verified_by_name ? 'By ' + docDetailPage.project.installer_checklist.verified_by_name + ' • ' : '') + (docDetailPage.project.installer_checklist.verified_at || '')"></div>
                    </div>
                </template>

                <template x-if="docDetailPage.project.discrepancy?.has_mismatch">
                    <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 text-xs space-y-2">
                        <div class="font-bold text-red-800">
                            Consumer Detail Discrepancy Detected (<span x-text="(docDetailPage.project.discrepancy.mismatched_fields || []).join(', ')"></span>)
                        </div>
                        <div class="grid sm:grid-cols-2 gap-2 text-red-900">
                            <div><strong>Tele-Sales Baseline:</strong> <span x-text="JSON.stringify(docDetailPage.project.discrepancy.telesales_data)"></span></div>
                            <div><strong>On-Site Verified:</strong> <span x-text="JSON.stringify(docDetailPage.project.discrepancy.onsite_data)"></span></div>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Security Cheques + Earthing Pit Photos --}}
            <div class="grid sm:grid-cols-2 gap-5 text-xs">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                    <h3 class="font-bold text-sm text-slate-900">Security Cheque Images (State &amp; Central)</h3>
                    <div class="space-y-2">
                        <div class="p-2.5 rounded-xl bg-slate-50 border space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">State Subsidy Security Cheque</span>
                                <div class="flex items-center gap-1.5">
                                    <template x-if="docDetailPage.project.security_cheques?.state_subsidy_security_cheque?.photo_r2_url">
                                        <a :href="docDetailPage.project.security_cheques.state_subsidy_security_cheque.download_url || resolveMediaUrl(docDetailPage.project.security_cheques.state_subsidy_security_cheque.photo_r2_url)"
                                           :download="docDetailPage.project.security_cheques.state_subsidy_security_cheque.download_filename || cleanDocFilename('proof', {proofCode: 'state_subsidy_security_cheque', projectCode: docDetailPage.project.project_code})"
                                           target="_blank" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-bold">View / Download</a>
                                    </template>
                                </div>
                                <span x-show="!docDetailPage.project.security_cheques?.state_subsidy_security_cheque?.photo_r2_url" class="text-slate-400">Not uploaded</span>
                            </div>
                            <template x-if="docDetailPage.project.security_cheques?.state_subsidy_security_cheque?.photo_r2_url">
                                <img :src="securityChequeMediaUrl(docDetailPage.project.security_cheques.state_subsidy_security_cheque, 'kyc_state_security_cheque')" alt="State Security Cheque" loading="lazy" decoding="async" class="w-full h-28 object-cover rounded-lg border border-slate-200 bg-slate-200">
                            </template>
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 border space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">Central Subsidy Security Cheque</span>
                                <div class="flex items-center gap-1.5">
                                    <template x-if="docDetailPage.project.security_cheques?.central_subsidy_security_cheque?.photo_r2_url">
                                        <a :href="docDetailPage.project.security_cheques.central_subsidy_security_cheque.download_url || resolveMediaUrl(docDetailPage.project.security_cheques.central_subsidy_security_cheque.photo_r2_url)"
                                           :download="docDetailPage.project.security_cheques.central_subsidy_security_cheque.download_filename || cleanDocFilename('proof', {proofCode: 'central_subsidy_security_cheque', projectCode: docDetailPage.project.project_code})"
                                           target="_blank" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-bold">View / Download</a>
                                    </template>
                                </div>
                                <span x-show="!docDetailPage.project.security_cheques?.central_subsidy_security_cheque?.photo_r2_url" class="text-slate-400">Not uploaded</span>
                            </div>
                            <template x-if="docDetailPage.project.security_cheques?.central_subsidy_security_cheque?.photo_r2_url">
                                <img :src="securityChequeMediaUrl(docDetailPage.project.security_cheques.central_subsidy_security_cheque, 'kyc_central_security_cheque')" alt="Central Security Cheque" loading="lazy" decoding="async" class="w-full h-28 object-cover rounded-lg border border-slate-200 bg-slate-200">
                            </template>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                    <h3 class="font-bold text-sm text-slate-900">Earthing Pit Connection Photos (<span x-text="(docDetailPage.project.earthing_pit_connection_photos || []).length"></span>)</h3>
                    <div class="grid grid-cols-2 gap-2.5 max-h-64 overflow-y-auto">
                        <template x-for="ep in (docDetailPage.project.earthing_pit_connection_photos || [])" :key="ep.id">
                            <div class="p-1.5 rounded-xl bg-slate-50 border space-y-1">
                                <a :href="portalMediaUrl('proof', ep.id)"
                                   :download="ep.download_filename || cleanDocFilename('proof', {proofCode: ep.proof_code, projectCode: docDetailPage.project.project_code})"
                                   target="_blank" class="block hover:opacity-90 transition">
                                    <img :src="portalMediaUrl('proof', ep.id)" :alt="ep.proof_code" loading="lazy" decoding="async" class="w-full h-20 object-cover rounded-lg bg-slate-200">
                                </a>
                                <div class="font-mono font-semibold text-[10px] text-blue-700 truncate" x-text="ep.proof_code"></div>
                            </div>
                        </template>
                        <div x-show="(docDetailPage.project.earthing_pit_connection_photos || []).length === 0" class="col-span-2 text-slate-400">No earthing photos found.</div>
                    </div>
                </div>
                <template x-if="docDetailPage.project.wiring_video_r2_url">
                    <div class="bg-white rounded-2xl border border-amber-300 p-5 space-y-3 sm:col-span-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="font-bold text-sm text-slate-900">Wiring Connection Video (60s Max)</h3>
                                <p class="text-[11px] text-slate-500" x-show="docDetailPage.project.wiring_video_captured_at">
                                    Captured: <strong x-text="formatDate(docDetailPage.project.wiring_video_captured_at)"></strong>
                                    <span x-show="docDetailPage.project.wiring_video_lat !== null && docDetailPage.project.wiring_video_lng !== null"
                                          x-text="' • GPS: ' + docDetailPage.project.wiring_video_lat + ', ' + docDetailPage.project.wiring_video_lng"></span>
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a :href="portalMediaUrl('wiring_video', docDetailPage.project.id, false)"
                                   :download="docDetailPage.project.wiring_video_filename || cleanDocFilename('wiring_video', {projectCode: docDetailPage.project.project_code, url: docDetailPage.project.wiring_video_r2_url})"
                                   target="_blank" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-bold hover:bg-slate-800">Download Video</a>
                            </div>
                        </div>
                        <video controls playsinline preload="metadata" class="w-full max-h-72 rounded-xl bg-black border border-slate-200" :src="portalMediaUrl('wiring_video', docDetailPage.project.id)"></video>
                    </div>
                </template>
            </div>

            {{-- Scanned Equipment Serials (Solar Panels, Inverter, Data Logger) --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900">Scanned Equipment Serials</h3>
                        <p class="text-[11px] text-slate-500">Solar Panel Serials, Inverter Serial No., and Data Logger Serial No. ready for portal entry.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="copyDocSerials(docDetailPage.project)" class="px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 font-semibold hover:bg-indigo-50">Copy All Serials</button>
                        <button type="button" @click="downloadDocSerialsCsv(docDetailPage.project)" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-800">Download CSV</button>
                    </div>
                </div>
                <div class="grid md:grid-cols-3 gap-4">
                    <template x-for="group in [
                        { title: 'Solar Panel Serials', items: docDetailPage.project.panel_serials || [], empty: 'No solar panel serials logged.' },
                        { title: 'Inverter Serial No.', items: docDetailPage.project.inverter_serials || [], empty: 'No inverter serial logged.' },
                        { title: 'Data Logger Serial No.', items: docDetailPage.project.data_logger_serials || [], empty: 'No data logger serial logged.' }
                    ]" :key="group.title">
                        <div class="rounded-xl border border-slate-200 p-3.5 bg-slate-50 space-y-2.5">
                            <h4 class="font-bold text-slate-900"><span x-text="group.title"></span> (<span x-text="group.items.length"></span>)</h4>
                            <div class="space-y-2">
                                <template x-for="item in group.items" :key="item.id || item.serial_number">
                                    <div class="flex items-center justify-between gap-2 p-2 rounded-xl bg-white border">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <template x-if="item.equipment_photo_r2_url">
                                                <img :src="portalMediaUrl('equipment_serial', item.id)" :alt="item.serial_number" loading="lazy" decoding="async" class="w-10 h-10 object-cover rounded-lg border bg-slate-200 flex-shrink-0">
                                            </template>
                                            <div class="min-w-0">
                                                <div class="font-mono font-bold text-slate-900 truncate" x-text="item.serial_number"></div>
                                                <div class="text-slate-500 truncate" x-text="[item.panel_capacity_wp ? item.panel_capacity_wp + ' Wp' : null, item.make_and_type || null, item.quantity_used ? 'Qty ' + item.quantity_used : null].filter(Boolean).join(' | ')"></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1 flex-shrink-0">
                                            <button type="button" @click="copyText(item.serial_number, 'Serial copied')" class="px-2 py-1 rounded-lg border border-slate-300 text-slate-700 font-semibold hover:bg-slate-100">Copy</button>
                                            <template x-if="item.equipment_photo_r2_url">
                                                <a :href="portalMediaUrl('equipment_serial', item.id)"
                                                   :download="item.download_filename || cleanDocFilename('equipment_serial', {equipmentType: item.equipment_type, projectCode: docDetailPage.project.project_code, url: item.equipment_photo_r2_url})"
                                                   target="_blank" class="px-2 py-1 rounded-lg bg-amber-100 text-amber-900 font-bold">Photo</a>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <div x-show="group.items.length === 0" class="text-slate-400" x-text="group.empty"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Sales Executive KYC & Site Assessment Files --}}
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold text-sm text-slate-900">Sales Executive KYC &amp; Site Assessment Files</h3>
                </div>
                <template x-if="docDetailPage.project.sales_executive_files">
                    <div class="space-y-3">
                        <div class="flex flex-wrap gap-2">
                            <template x-if="docDetailPage.project.sales_executive_files.site_assessment_pdf_r2_url"><a :href="docDetailPage.project.sales_executive_files.site_assessment_download_url || resolveMediaUrl(docDetailPage.project.sales_executive_files.site_assessment_pdf_r2_url)" :download="cleanDocFilename('site_assessment', {refNo: docDetailPage.project.consumer_details?.reference_no, projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name})" target="_blank" class="px-3 py-1.5 rounded-xl bg-amber-100 text-amber-900 font-bold">Site Assessment PDF</a></template>
                            <template x-if="docDetailPage.project.sales_executive_files.vendor_customer_agreement_pdf_r2_url"><a :href="docDetailPage.project.sales_executive_files.agreement_download_url || resolveMediaUrl(docDetailPage.project.sales_executive_files.vendor_customer_agreement_pdf_r2_url)" :download="cleanDocFilename('kyc_agreement', {refNo: docDetailPage.project.consumer_details?.reference_no, projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name, url: docDetailPage.project.sales_executive_files.vendor_customer_agreement_pdf_r2_url})" target="_blank" class="px-3 py-1.5 rounded-xl bg-blue-100 text-blue-900 font-bold">Vendor Agreement PDF</a></template>
                            <template x-if="docDetailPage.project.sales_executive_files.electricity_bill_pdf_r2_url"><a :href="docDetailPage.project.sales_executive_files.electricity_bill_download_url || resolveMediaUrl(docDetailPage.project.sales_executive_files.electricity_bill_pdf_r2_url)" :download="cleanDocFilename('kyc_electricity_bill', {refNo: docDetailPage.project.consumer_details?.reference_no, projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name, url: docDetailPage.project.sales_executive_files.electricity_bill_pdf_r2_url})" target="_blank" class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-800 font-semibold">Electricity Bill</a></template>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                            <template x-for="seImg in [
                                {k:'af', type:'kyc_aadhaar_front', recId: docDetailPage.project.sales_executive_files.kyc_document_id, label:'Aadhaar Front', url: docDetailPage.project.sales_executive_files.aadhaar_front_r2_url, dl: docDetailPage.project.sales_executive_files.aadhaar_front_download_url},
                                {k:'ab', type:'kyc_aadhaar_back', recId: docDetailPage.project.sales_executive_files.kyc_document_id, label:'Aadhaar Back', url: docDetailPage.project.sales_executive_files.aadhaar_back_r2_url, dl: docDetailPage.project.sales_executive_files.aadhaar_back_download_url},
                                {k:'pf', type:'kyc_pan_front', recId: docDetailPage.project.sales_executive_files.kyc_document_id, label:'PAN Front', url: docDetailPage.project.sales_executive_files.pan_front_r2_url, dl: docDetailPage.project.sales_executive_files.pan_front_download_url},
                                {k:'cc', type:'kyc_cancelled_cheque', recId: docDetailPage.project.sales_executive_files.kyc_document_id, label:'Cancelled Cheque', url: docDetailPage.project.sales_executive_files.cancelled_cheque_image_r2_url, dl: docDetailPage.project.sales_executive_files.cancelled_cheque_download_url},
                                {k:'site', type:'kyc_site_image', recId: docDetailPage.project.sales_executive_files.kyc_document_id, label:'Site Image', url: docDetailPage.project.sales_executive_files.installation_site_image_r2_url, dl: docDetailPage.project.sales_executive_files.installation_site_download_url},
                                {k:'csig', type:'kyc_signature', recId: docDetailPage.project.sales_executive_files.kyc_document_id, label:'Consumer Signature', url: docDetailPage.project.sales_executive_files.consumer_signature_image_r2_url, dl: docDetailPage.project.sales_executive_files.consumer_signature_download_url},
                                {k:'selfie', type:'visit_selfie', recId: docDetailPage.project.sales_executive_files.site_visit_id, label:'Executive Selfie', url: docDetailPage.project.sales_executive_files.executive_selfie_r2_url, dl: docDetailPage.project.sales_executive_files.executive_selfie_download_url},
                                {k:'dsig', type:'assessment_dev_sign', recId: docDetailPage.project.sales_executive_files.site_assessment_id, label:'Dev Done By Sign', url: docDetailPage.project.sales_executive_files.dev_done_by_sign_r2_url, dl: docDetailPage.project.sales_executive_files.dev_done_by_sign_download_url}
                            ].filter(x => Boolean(x.url))" :key="seImg.k">
                                <div class="p-1.5 rounded-xl bg-slate-50 border space-y-1">
                                    <a :href="seImg.recId ? portalMediaUrl(seImg.type, seImg.recId) : (seImg.dl || resolveMediaUrl(seImg.url))"
                                       :download="cleanDocFilename(seImg.type, {refNo: docDetailPage.project.consumer_details?.reference_no, projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name, url: seImg.url})"
                                       target="_blank" class="block hover:opacity-90">
                                        <img :src="seImg.recId ? portalMediaUrl(seImg.type, seImg.recId) : (seImg.dl || resolveMediaUrl(seImg.url))" :alt="seImg.label" loading="lazy" decoding="async" class="w-full h-20 object-cover rounded-lg bg-slate-200">
                                    </a>
                                    <div class="font-semibold text-slate-700 truncate" x-text="seImg.label"></div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Dedicated Project PDF Upload + Gated Forward Card --}}
            <div class="bg-white rounded-2xl border-2 border-emerald-200 p-6 space-y-5">
                <div class="flex flex-wrap justify-between items-center gap-2 border-b pb-3">
                    <div>
                        <h3 class="font-bold text-base text-slate-900">Dedicated Project Compliance PDF Upload &amp; Handover Gate</h3>
                        <p class="text-xs text-slate-500" x-text="'Uploading for [' + docDetailPage.project.project_code + '] ' + (docDetailPage.project.consumer_details?.consumer_name || '')"></p>
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-bold"
                          :class="docDetailPage.project.documentator_files?.documentator_compiled_pdf_r2_url ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'"
                          x-text="docDetailPage.project.documentator_files?.documentator_compiled_pdf_r2_url ? 'PDF Saved • Ready to Forward' : 'PDF Upload Required'"></span>
                </div>

                {{-- Uploaded PDF Preview / Filename Badge --}}
                <template x-if="docDetailPage.project.documentator_files?.documentator_compiled_pdf_r2_url">
                    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-3">
                        <div class="space-y-0.5">
                            <div class="text-xs font-bold text-emerald-900">Uploaded Compliance PDF Ready</div>
                            <div class="font-mono text-xs text-emerald-800" x-text="docDetailPage.project.documentator_files.documentator_compiled_pdf_filename || 'compliance.pdf'"></div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a :href="docDetailPage.project.documentator_files.compiled_download_url || resolveMediaUrl(docDetailPage.project.documentator_files.documentator_compiled_pdf_r2_url)"
                               :download="docDetailPage.project.documentator_files.documentator_compiled_pdf_filename || cleanDocFilename('documentator_compiled', {projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name})"
                               target="_blank"
                               class="px-3 py-1.5 rounded-xl bg-white border border-emerald-300 text-emerald-800 text-xs font-bold hover:bg-emerald-100">
                                Preview / Download PDF
                            </a>
                            <template x-if="docDetailPage.project.documentator_files?.notary_document_pdf_r2_url">
                                <a :href="docDetailPage.project.documentator_files.notary_download_url || resolveMediaUrl(docDetailPage.project.documentator_files.notary_document_pdf_r2_url)"
                                   :download="docDetailPage.project.documentator_files.notary_document_pdf_filename || cleanDocFilename('notary', {projectCode: docDetailPage.project.project_code, consumerName: docDetailPage.project.consumer_details?.consumer_name, url: docDetailPage.project.documentator_files.notary_document_pdf_r2_url})"
                                   target="_blank"
                                   class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-800 text-xs font-bold">
                                    View Notary PDF
                                </a>
                            </template>
                            <button x-show="(docDetailPage.perms?.kyc_slots || []).length > 0"
                                    @click="startEdit('docDocs', '/api/projects/' + docDetailPage.project.id + '/documents/update', documentEditFields(docDetailPage.perms.kyc_slots), {}, () => openDocProjectDetail(docDetailPage.project.id, false), 'POST', 'Replace Project Documents')"
                                    class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 bg-white text-indigo-700 text-xs font-semibold hover:bg-indigo-50">
                                Edit Details
                            </button>
                        </div>
                    </div>
                </template>
                @include('portal.partials.edit_form', ['kindExpr' => "'docDocs'"])

                {{-- Step 1: Upload & Save PDF Form --}}
                <form @submit.prevent="uploadDocumentatorPdf($event, docDetailPage.project.id)" class="space-y-4">
                    <label class="block border-2 border-dashed border-emerald-300 hover:border-emerald-500 bg-emerald-50/40 rounded-2xl p-6 text-center cursor-pointer transition">
                        <input type="file"
                               name="documentator_compiled_pdf"
                               accept="application/pdf"
                               required
                               @change="handleDocPdfSelect($event)"
                               class="sr-only">
                        <div class="text-sm font-bold text-slate-800">
                            <span x-show="!docDetailPage.compiledFileName" x-text="docDetailPage.project.documentator_files?.documentator_compiled_pdf_r2_url ? 'Click to Replace Compiled Compliance PDF (PDF Only)' : 'Click to Select Compiled Compliance PDF (PDF Only) *'"></span>
                            <span x-show="docDetailPage.compiledFileName" class="text-emerald-700" x-text="'Selected: ' + docDetailPage.compiledFileName + ' (' + docDetailPage.compiledFileSize + ')'"></span>
                        </div>
                        <div class="text-xs text-slate-500 mt-1">Max 20 MB &bull; Will be tagged with <span class="font-mono font-semibold" x-text="docDetailPage.project.project_code"></span> for Subsidy Team</div>
                    </label>

                    <div class="grid sm:grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="font-semibold block mb-1">Notary Document (Optional PDF/Image)</label>
                            <input type="file" name="notary_document_pdf" accept=".pdf,image/*" class="w-full border rounded-xl p-1.5 bg-white">
                        </div>
                        <div>
                            <label class="font-semibold block mb-1">Compliance Remarks (Optional)</label>
                            <input type="text" name="remarks" placeholder="e.g., All 19 proofs, wiring video, serials &amp; notary verified" class="w-full border rounded-xl px-3 py-2 bg-white">
                        </div>
                    </div>

                    <button type="submit"
                            :disabled="docDetailPage.uploading"
                            class="w-full py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white font-bold text-sm">
                        <span x-text="docDetailPage.uploading ? 'Uploading & Saving PDF...' : 'Upload & Save Compliance PDF'"></span>
                    </button>
                </form>

                {{-- Step 2: Strict Gate Forward Button (Hidden until PDF is uploaded and saved) --}}
                <template x-if="!docDetailPage.project.documentator_files?.documentator_compiled_pdf_r2_url">
                    <div class="p-3.5 rounded-xl bg-amber-50 border border-dashed border-amber-300 text-xs text-amber-900 font-medium">
                        Upload and save the compliance PDF above to unlock the <strong>Submit &amp; Forward to Subsidy Team</strong> button.
                    </div>
                </template>

                <template x-if="Boolean(docDetailPage.project.documentator_files?.documentator_compiled_pdf_r2_url)">
                    <div class="mobile-thumb-bar pt-2 mask-reveal">
                        <button type="button"
                                @click="forwardDocumentatorToSubsidy(docDetailPage.project.id)"
                                :disabled="docDetailPage.forwarding"
                                class="btn-fitts-primary w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-bold text-sm shadow-sm">
                            <span x-text="docDetailPage.forwarding ? 'Forwarding to Subsidy Team...' : 'Submit & Forward to Subsidy Team'"></span>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </template>
</section>

{{-- Subsidy Acquisition Team Dual Tracker --}}
<section x-show="tab === 'subsidy_queue'" x-cloak class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl font-bold text-slate-900">Dual Subsidy Tracker (Central PM Surya Ghar &amp; State Portal)</h2>
        <button @click="loadSubProjects()" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
    </div>

    <div x-show="isSectionLoading('subProjects') && subProjects.length === 0" class="grid gap-4">
        <template x-for="i in 3" :key="i">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="h-4 w-56 ztrack-skeleton rounded"></div>
                <div class="h-16 ztrack-skeleton rounded-xl"></div>
            </div>
        </template>
    </div>

    <div class="grid gap-4">
        <template x-for="p in subProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 focus-staged-card"
                 :class="[
                     pulsedKey === ('sub_' + p.id) || pulsedKey === ('edit_subRow:' + p.id) ? 'confirm-pulse' : '',
                     isFocusedCard(['subRow:' + p.id, 'subAssign_' + p.id]) ? 'focus-staged-active' : (hasActiveInlineFocus() ? 'focus-staged-dim' : '')
                 ]">
                <div class="flex flex-wrap justify-between items-center gap-3">
                    <div class="space-y-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                            <h3 class="font-bold text-slate-900" x-text="p.lead ? p.lead.consumer_name : p.project_code"></h3>
                            <span x-show="p.lead?.capacity_kw" class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800" x-text="(p.lead?.capacity_kw || '-') + ' kW'"></span>
                            <span x-show="p.lead?.pincode" class="px-2 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700" x-text="'PIN ' + (p.lead?.pincode || '-')"></span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                  :class="p.current_stage === 'subsidy_collection' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'"
                                  x-text="p.current_stage"></span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button"
                                @click="toggleCardExpand('subProj_' + p.id)"
                                :aria-expanded="isCardExpanded('subProj_' + p.id).toString()"
                                class="min-h-[40px] px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-100 inline-flex items-center gap-1.5">
                            <span x-text="isCardExpanded('subProj_' + p.id) ? 'Hide Metadata' : 'Metadata &amp; Proofs'"></span>
                            <svg class="w-3.5 h-3.5 icon-blur-crossfade" :class="isCardExpanded('subProj_' + p.id) ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <button x-show="canAssignDepartmentMembers()" type="button" @click="toggleInlineAssign('subAssign_' + p.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-xs font-bold hover:bg-amber-100">Assign Member</button>
                        <button x-show="(p.edit_permissions?.subsidy_fields || []).length > 0"
                                @click="startEdit('subRow:' + p.id, '/api/projects/' + p.id + '/subsidy-details', subsidyEditFields(p.edit_permissions.subsidy_fields), p.subsidy_and_collection || {}, () => loadSubProjects(pagination.subProjects.current_page), 'PUT', 'Edit Subsidy Details (' + p.project_code + ')')"
                                class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-indigo-300 text-indigo-700 text-xs font-semibold hover:bg-indigo-50">
                            Edit Details
                        </button>
                    </div>
                </div>
                <div class="in-place-morph" :class="isCardExpanded('subProj_' + p.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <div class="pt-2 border-t border-slate-100 space-y-2 text-xs">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-slate-500" x-show="p.lead" x-text="'Phone: ' + (p.lead?.phone || '-')"></span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold"
                                      :class="p.subsidy_team_id ? 'bg-indigo-100 text-indigo-800' : 'bg-orange-100 text-orange-800'"
                                      x-text="p.subsidy_team?.name ? ('Assigned: ' + p.subsidy_team.name) : 'Pending Assignment'"></span>
                                <div x-show="p.ca_number || p.lead?.ca_number" class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-[11px] font-mono font-bold text-amber-900">
                                    <span x-text="'CA No: ' + (p.ca_number || p.lead?.ca_number)"></span>
                                    <button type="button" @click="copyText(p.ca_number || p.lead?.ca_number, 'CA Number copied')" class="text-amber-700 underline text-[10px]">Copy</button>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <template x-if="p.tagged_compliance_pdf?.url || p.kyc_documents?.documentator_compiled_pdf_r2_url">
                                    <a :href="p.kyc_documents?.id ? portalMediaUrl('documentator_compiled', p.kyc_documents.id, false) : (p.tagged_compliance_pdf?.download_url || resolveMediaUrl(p.tagged_compliance_pdf?.url || p.kyc_documents?.documentator_compiled_pdf_r2_url))"
                                       :download="p.tagged_compliance_pdf?.download_filename || cleanDocFilename('documentator_compiled', {projectCode: p.project_code, consumerName: p.lead?.consumer_name})"
                                       target="_blank"
                                       class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-amber-50 text-amber-900 border border-amber-300 font-bold hover:bg-amber-100">
                                        <span x-text="p.tagged_compliance_pdf?.label || ('[' + p.project_code + '] ' + (p.lead?.consumer_name || 'Consumer') + ' — Compliance Document.pdf')"></span>
                                        <span class="px-2 py-0.5 rounded bg-amber-500 text-slate-950 text-[10px] font-bold">View / Download</span>
                                    </a>
                                </template>
                                <template x-for="pr in (p.installer_proofs || [])" :key="pr.id">
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-slate-100 text-slate-800 font-semibold">
                                        <a :href="portalMediaUrl('proof', pr.id, false)"
                                           :download="cleanDocFilename('proof', {proofCode: pr.proof_code, projectCode: p.project_code})"
                                           target="_blank" class="underline" x-text="pr.proof_code"></a>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="in-place-morph" :class="inlineAssignKey === ('subAssign_' + p.id) ? 'is-open' : ''">
                    <div class="in-place-morph-inner">
                        <div x-show="canAssignDepartmentMembers()" class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 flex flex-wrap items-center gap-3 text-xs">
                            <select x-model="supervisorAssignSelections['sub_' + p.id]" class="min-h-[42px] border rounded-lg px-2.5 py-1.5 text-xs bg-white flex-1 min-w-[180px]">
                                <option value="">Assign Member...</option>
                                <template x-for="m in supervisorMembers" :key="m.id">
                                    <option :value="String(m.id)" x-text="m.name + ' (' + m.active_projects_count + ' active)'"></option>
                                </template>
                            </select>
                            <button type="button" @click="toggleInlineAssign('subAssign_' + p.id)" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-slate-700 font-semibold">Cancel</button>
                            <button type="button" @click="supervisorAssignProject(p.id, null, 'sub_' + p.id, 'subsidy_team'); inlineAssignKey = ''" :disabled="supervisorAssigningKey === ('sub_' + p.id)" class="btn-fitts-primary min-h-[40px] px-4 py-1.5 rounded-lg bg-amber-500 text-slate-950 font-bold hover:bg-amber-600">Save Assignment</button>
                        </div>
                    </div>
                </div>
                @include('portal.partials.edit_form', ['kindExpr' => "'subRow:' + p.id"])

                <div class="grid sm:grid-cols-2 gap-4 text-xs" x-show="subEdits[p.id] && !isEditing('subRow:' + p.id)">
                    <div class="p-3.5 rounded-xl bg-slate-50 border space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="font-bold">Central Subsidy (PM Surya Ghar)</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                  :class="subsidyStatusBadgeClass(p.subsidy_and_collection?.central_subsidy_status)"
                                  x-text="subsidyStatusLabel(p.subsidy_and_collection?.central_subsidy_status)"></span>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" x-model="subEdits[p.id].central_app_no" placeholder="Central App No" class="border rounded-lg px-2 py-1.5 bg-white">
                            <select x-model="subEdits[p.id].central_subsidy_status" class="border rounded-lg px-2 py-1.5 bg-white font-semibold">
                                <option value="not_processed">Not Processed</option>
                                <option value="pending">Pending</option>
                                <option value="in_progress">In Progress</option>
                                <option value="disbursed">Subsidy Disbursed</option>
                                <option value="subsidy_reimbursed">Subsidy Reimbursed</option>
                                <option value="received" x-show="subEdits[p.id].central_subsidy_status === 'received'">Received</option>
                            </select>
                            <input type="number" step="0.01" x-model="subEdits[p.id].central_expected_amount" placeholder="Expected Rs." class="border rounded-lg px-2 py-1.5 bg-white">
                            <input type="number" step="0.01" x-model="subEdits[p.id].central_disbursed_amount" placeholder="Reimbursed Rs." class="border rounded-lg px-2 py-1.5 bg-white">
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'pending', central_expected_amount: Number(subEdits[p.id].central_expected_amount || defaultCentralSubsidyFor(p))})" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border font-semibold">Pending</button>
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'in_progress', central_expected_amount: Number(subEdits[p.id].central_expected_amount || defaultCentralSubsidyFor(p))})" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-blue-50 text-blue-800 border border-blue-200 font-semibold">In Progress</button>
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'subsidy_reimbursed', central_expected_amount: Number(subEdits[p.id].central_expected_amount || defaultCentralSubsidyFor(p)), central_disbursed_amount: Number(subEdits[p.id].central_disbursed_amount || subEdits[p.id].central_expected_amount || defaultCentralSubsidyFor(p))})" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold">Subsidy Reimbursed</button>
                        </div>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="font-bold">State Subsidy</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                  :class="subsidyStatusBadgeClass(p.subsidy_and_collection?.state_subsidy_status)"
                                  x-text="subsidyStatusLabel(p.subsidy_and_collection?.state_subsidy_status)"></span>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" x-model="subEdits[p.id].state_app_no" placeholder="State App No" class="border rounded-lg px-2 py-1.5 bg-white">
                            <select x-model="subEdits[p.id].state_subsidy_status" class="border rounded-lg px-2 py-1.5 bg-white font-semibold">
                                <option value="not_processed">Not Processed</option>
                                <option value="pending">Pending</option>
                                <option value="in_progress">In Progress</option>
                                <option value="disbursed">Subsidy Disbursed</option>
                                <option value="subsidy_reimbursed">Subsidy Reimbursed</option>
                                <option value="received" x-show="subEdits[p.id].state_subsidy_status === 'received'">Received</option>
                            </select>
                            <input type="number" step="0.01" x-model="subEdits[p.id].state_expected_amount" placeholder="Expected Rs." class="border rounded-lg px-2 py-1.5 bg-white">
                            <input type="number" step="0.01" x-model="subEdits[p.id].state_disbursed_amount" placeholder="Reimbursed Rs." class="border rounded-lg px-2 py-1.5 bg-white">
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'pending', state_expected_amount: Number(subEdits[p.id].state_expected_amount || defaultStateSubsidyFor(p))})" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border font-semibold">Pending</button>
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'in_progress', state_expected_amount: Number(subEdits[p.id].state_expected_amount || defaultStateSubsidyFor(p))})" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-blue-50 text-blue-800 border border-blue-200 font-semibold">In Progress</button>
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'subsidy_reimbursed', state_expected_amount: Number(subEdits[p.id].state_expected_amount || defaultStateSubsidyFor(p)), state_disbursed_amount: Number(subEdits[p.id].state_disbursed_amount || subEdits[p.id].state_expected_amount || defaultStateSubsidyFor(p))})" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold">Subsidy Reimbursed</button>
                        </div>
                    </div>

                    <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] text-slate-500">Note: Collection Team is alerted automatically ONLY when Central or State is marked <strong>Subsidy Reimbursed</strong> / <strong>Subsidy Disbursed</strong>.</span>
                        <button @click="submitSubsidyForm(p.id)" class="min-h-[40px] px-4 py-2 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800">Save Subsidy Statuses &rarr;</button>
                    </div>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'subProjects', 'loader' => 'loadSubProjects'])
</section>

@if (!isset($effectiveRole) || in_array($effectiveRole, ['super_admin', 'admin'], true) || (isset($user) && in_array($user->role, ['super_admin', 'admin'], true)))
{{-- Collection Team Subsidy Reconciliation --}}
<section x-show="tab === 'collection_queue'" x-cloak class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-xl font-bold text-slate-900">Collection Team — Subsidy Disbursed Alerts &amp; Reconciliation</h2>
        <button @click="loadCollectionProjects()" class="min-h-[40px] px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
    </div>

    <div x-show="isSectionLoading('collectionProjects') && collectionProjects.length === 0" class="grid gap-4">
        <template x-for="i in 3" :key="i">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                <div class="h-4 w-52 ztrack-skeleton rounded"></div>
                <div class="h-12 ztrack-skeleton rounded-xl"></div>
            </div>
        </template>
    </div>

    <div x-show="!isSectionLoading('collectionProjects') && collectionProjects.length === 0" class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-sm text-slate-500">
        No subsidy disbursed alerts waiting for collection yet.
    </div>

    <div class="grid gap-4">
        <template x-for="p in collectionProjects" :key="p.id">
            <div class="bg-white rounded-2xl border p-5 space-y-3 focus-staged-card"
                 :class="[
                     p.current_stage === 'closed' ? 'border-slate-200' : 'border-emerald-300 shadow-sm',
                     pulsedKey === ('col_' + p.id) ? 'confirm-pulse' : ''
                 ]">
                <div class="flex flex-wrap justify-between items-start gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                            <h3 class="font-bold text-slate-900 text-base" x-text="p.collection_alert_summary?.consumer_name || p.lead?.consumer_name || p.project_code"></h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                  :class="p.current_stage === 'closed' ? 'bg-slate-100 text-slate-700' : 'bg-emerald-100 text-emerald-800'"
                                  x-text="p.current_stage === 'closed' ? 'CLOSED' : 'SUBSIDY DISBURSED ALERT'"></span>
                        </div>
                        <div class="text-xs text-slate-700 space-y-0.5">
                            <div><strong>Phone:</strong> <a :href="'tel:' + (p.collection_alert_summary?.phone || p.lead?.phone || '')" class="text-blue-700 font-semibold underline" x-text="p.collection_alert_summary?.phone || p.lead?.phone || '-'"></a> &bull; <strong>Capacity:</strong> <span x-text="(p.lead?.capacity_kw || '-') + ' kW'"></span></div>
                            <div><strong>Address:</strong> <span x-text="p.collection_alert_summary?.address || p.lead?.address || '-'"></span></div>
                            <template x-if="canViewConsumerLocationLink() && (p.collection_alert_summary?.whatsapp_location_link || p.lead?.whatsapp_location_link)">
                                <div class="pt-1">
                                    <a :href="resolveLocationUrl(p.collection_alert_summary?.whatsapp_location_link || p.lead?.whatsapp_location_link)"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="inline-flex items-center px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-semibold hover:bg-blue-100">
                                        Open Location Link
                                    </a>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="text-right bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
                        <div class="text-[10px] font-bold uppercase text-emerald-700">Disbursed Subsidy Amount</div>
                        <div class="text-lg font-black text-emerald-900" x-text="'Rs. ' + (p.collection_alert_summary?.total_disbursed_amount || 0)"></div>
                        <div class="text-[11px] text-emerald-800">
                            Central: Rs. <span x-text="p.collection_alert_summary?.central_disbursed_amount || 0"></span> |
                            State: Rs. <span x-text="p.collection_alert_summary?.state_disbursed_amount || 0"></span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t text-xs">
                    <div class="text-slate-600">
                        Central Pending: <strong>Rs. <span x-text="p.subsidy_and_collection?.central_pending_amount || 0"></span></strong> |
                        State Pending: <strong>Rs. <span x-text="p.subsidy_and_collection?.state_pending_amount || 0"></span></strong>
                    </div>
                    <div>
                        <button x-show="p.current_stage !== 'closed'" @click="reconcileCollection(p.id, {central_received_amount: Number(p.collection_alert_summary?.central_disbursed_amount || p.subsidy_and_collection?.central_expected_amount || 0), state_received_amount: Number(p.collection_alert_summary?.state_disbursed_amount || p.subsidy_and_collection?.state_expected_amount || 0)})" class="btn-fitts-primary min-h-[40px] px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">Mark Collection Received &amp; Close Project</button>
                        <span x-show="p.current_stage === 'closed'" class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">Closed &amp; Completed</span>
                    </div>
                </div>
            </div>
        </template>
    </div>
    @include('portal.partials.pagination', ['key' => 'collectionProjects', 'loader' => 'loadCollectionProjects'])
</section>
@endif

{{-- Installer Web Notice --}}
<section x-show="tab === 'installer_notice'" x-cloak class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
    <h2 class="text-xl font-bold text-slate-900">Ztrack Field Installer Mobile App</h2>
    <p class="text-sm text-slate-600 max-w-lg mx-auto">Installers use the Ztrack Unified Mobile App (with bilingual Hindi / English UI, 4-digit PIN login, equipment barcode/manual serial logging with automatic inventory deduction, and 19-point GPS-stamped proof photos + mandatory 60s wiring video + 13-point checklist).</p>
</section>
