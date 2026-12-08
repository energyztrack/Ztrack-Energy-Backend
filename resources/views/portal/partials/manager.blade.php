{{-- Operations Manager Workspace --}}
<section x-show="tab === 'manager_projects'" x-cloak class="space-y-5">
    {{-- Queue View --}}
    <template x-if="!managerDetailPage.active">
        <div class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold text-slate-900">Operations Manager Queue</h2>
                    <p class="text-xs text-slate-500">Review site packets, issue warehouse inventory, and assign or reassign Installers across pending and ongoing installations.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <button @click="managerTab='pending'; loadManagerProjects(1)"
                            :class="managerTab==='pending' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                            class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                        Pending Material &amp; Installer (<span x-text="managerCounts.pending"></span>)
                    </button>
                    <button @click="managerTab='ongoing'; loadManagerProjects(1)"
                            :class="managerTab==='ongoing' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                            class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                        Ongoing Installations (<span x-text="managerCounts.ongoing || 0"></span>)
                    </button>
                    <button @click="managerTab='dispatched'; loadManagerProjects(1)"
                            :class="managerTab==='dispatched' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                            class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                        Dispatched (<span x-text="managerCounts.dispatched"></span>)
                    </button>
                    <button @click="managerTab='all'; loadManagerProjects(1)"
                            :class="managerTab==='all' ? 'bg-slate-900 text-white' : 'bg-white text-slate-700'"
                            class="min-h-[40px] px-3 py-1.5 rounded-lg border font-semibold">
                        All (<span x-text="managerCounts.all"></span>)
                    </button>
                    <input type="text" x-model="managerFilters.search" @input.debounce.350ms="loadManagerProjects(1)"
                           placeholder="Search consumer / code / CA..." class="min-h-[40px] border rounded-lg px-2.5 py-1.5 bg-white w-full sm:w-48">
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 overflow-x-auto">
                <table class="w-full min-w-[780px] text-sm text-left">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="p-3 whitespace-nowrap">Project</th>
                            <th class="p-3 whitespace-nowrap">Consumer &amp; CA No.</th>
                            <th class="p-3 whitespace-nowrap">Sales Exec</th>
                            <th class="p-3 whitespace-nowrap">Materials</th>
                            <th class="p-3 whitespace-nowrap">Stage &amp; Installer</th>
                            <th class="p-3 whitespace-nowrap">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <template x-if="isSectionLoading('managerProjects') && managerProjects.length === 0">
                            <tr><td colspan="6" class="p-4 space-y-2.5">
                                <div class="h-10 ztrack-skeleton rounded-lg"></div>
                                <div class="h-10 ztrack-skeleton rounded-lg"></div>
                                <div class="h-10 ztrack-skeleton rounded-lg"></div>
                            </td></tr>
                        </template>
                        <template x-for="p in managerProjects" :key="p.id">
                            <tr class="hover:bg-slate-50/80" :class="pulsedKey === ('mgr_' + p.id) ? 'confirm-pulse bg-emerald-50/50' : ''">
                                <td class="p-3">
                                    <div class="font-mono font-bold text-xs text-slate-900" x-text="p.project_code"></div>
                                    <div class="text-[11px] text-slate-500" x-text="(p.lead?.capacity_kw || '-') + ' kW • PIN ' + (p.lead?.pincode || '-')"></div>
                                    <template x-if="p.has_discrepancy">
                                        <span class="mt-1 inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700">Detail Mismatch</span>
                                    </template>
                                    <template x-if="p.returned_by_installer || p.installer_unavailable_reason">
                                        <div class="mt-1 inline-block px-2 py-1 rounded-lg text-[11px] font-semibold bg-orange-50 text-orange-900 border border-orange-200"
                                             x-text="p.installer_unavailable_reason ? ('Returned by Installer — Reason: ' + p.installer_unavailable_reason) : 'Returned by Installer'"></div>
                                    </template>
                                </td>
                                <td class="p-3">
                                    <div class="font-semibold text-slate-900" x-text="p.lead?.consumer_name || '-'"></div>
                                    <div class="text-xs text-slate-500" x-text="(p.lead?.phone || '-') + ' • CA: ' + (p.ca_number || p.lead?.ca_number || '-')"></div>
                                </td>
                                <td class="p-3 text-xs text-slate-700" x-text="p.sales_executive?.name || '-'"></td>
                                <td class="p-3 text-xs">
                                    <span class="px-2 py-0.5 rounded-full font-semibold"
                                          :class="Number(p.materials_count || 0) > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                          x-text="Number(p.materials_count || 0) > 0 ? (p.materials_count + ' SKU(s) • ' + (p.solar_panel_quantity_taken || 0) + ' Panels') : 'Pending Entry'"></span>
                                </td>
                                <td class="p-3 text-xs">
                                    <div class="font-semibold text-slate-800" x-text="p.current_stage"></div>
                                    <div class="text-slate-500" x-text="p.manager?.name ? 'Manager: ' + p.manager.name : 'Manager: Unassigned'"></div>
                                    <div class="text-slate-500" x-text="p.installer?.name ? 'Installer: ' + p.installer.name : 'No Installer Assigned'"></div>
                                </td>
                                <td class="p-3 space-y-1.5 whitespace-nowrap">
                                    <div x-show="['manager_review', 'installers_onsite'].includes(p.current_stage)" class="flex items-center gap-1.5">
                                        <select x-model="managerQuickInstallerSelections[p.id]" class="min-h-[40px] border rounded-lg px-2 py-1 text-xs bg-white max-w-[185px]">
                                            <option value="">Assign / Reassign Installer...</option>
                                            <template x-for="inst in managerAvailableInstallers" :key="inst.id">
                                                <option :value="String(inst.id)" :selected="String(inst.id) === String(managerQuickInstallerSelections[p.id] || '')" x-text="inst.name + ' (' + inst.active_projects_count + ' active)'"></option>
                                            </template>
                                        </select>
                                        <button type="button"
                                                @click="quickAssignManagerInstaller(p.id)"
                                                :disabled="managerQuickAssigningId === p.id"
                                                class="min-h-[40px] px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-bold hover:bg-slate-800 disabled:opacity-50 whitespace-nowrap"
                                                x-text="p.current_stage === 'installers_onsite' ? 'Reassign' : 'Assign'"></button>
                                    </div>
                                    <a :href="'/manager/projects/' + p.id" @click.prevent="openManagerProjectDetail(p.id)"
                                       class="btn-fitts-primary inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold whitespace-nowrap"
                                       x-text="p.current_stage === 'installers_onsite' ? 'Monitor / Reassign →' : 'Review & Dispatch →'">
                                    </a>
                                </td>
                            </tr>
                        </template>
                        <template x-if="!isSectionLoading('managerProjects') && managerProjects.length === 0">
                            <tr><td colspan="6" class="p-6 text-center text-xs text-slate-400">No projects in this Manager queue.</td></tr>
                        </template>
                    </tbody>
                </table>
            </div>
            @include('portal.partials.pagination', ['key' => 'managerProjects', 'loader' => 'loadManagerProjects'])
        </div>
    </template>

    {{-- Manager Detail Workspace (/manager/projects/{id}) --}}
    <template x-if="managerDetailPage.active">
        <div class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <button @click="closeManagerProjectDetail()"
                            class="px-3 py-1.5 rounded-xl bg-white border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        &larr; Back to Manager Queue
                    </button>
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">
                            <span x-text="managerDetailPage.data?.project?.project_code || 'Project'"></span>
                            <span class="text-slate-400 font-normal">&mdash;</span>
                            <span x-text="managerDetailPage.data?.consumer_details?.consumer_name || ''"></span>
                        </h2>
                        <p class="text-xs text-slate-500">
                            CA No: <strong class="font-mono text-slate-800" x-text="managerDetailPage.data?.consumer_details?.ca_number || '-'"></strong>
                            &bull; Stage: <strong x-text="managerDetailPage.data?.project?.current_stage || '-'"></strong>
                            &bull; Sales Exec: <strong x-text="managerDetailPage.data?.project?.sales_executive?.name || '-'"></strong>
                        </p>
                    </div>
                </div>
            </div>

            <template x-if="managerDetailPage.loading">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4 animate-pulse">
                    <div class="h-5 w-52 bg-slate-200 rounded"></div>
                    <div class="grid sm:grid-cols-3 gap-3">
                        <div class="h-16 bg-slate-100 rounded-xl"></div>
                        <div class="h-16 bg-slate-100 rounded-xl"></div>
                        <div class="h-16 bg-slate-100 rounded-xl"></div>
                    </div>
                    <div class="h-32 bg-slate-100 rounded-xl"></div>
                </div>
            </template>

            <template x-if="!managerDetailPage.loading && managerDetailPage.data">
                <div class="space-y-5">
                    {{-- Installer Returned / Unavailability Flag --}}
                    <template x-if="managerDetailPage.data.returned_by_installer || managerDetailPage.data.project?.returned_by_installer || managerDetailPage.data.installer_unavailable_reason || managerDetailPage.data.project?.installer_unavailable_reason">
                        <div class="bg-orange-50 border border-orange-300 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
                            <div class="space-y-1 text-xs text-orange-950">
                                <div class="font-bold text-sm"
                                     x-text="(managerDetailPage.data.installer_unavailable_reason || managerDetailPage.data.project?.installer_unavailable_reason) ? ('Returned by Installer — Reason: ' + (managerDetailPage.data.installer_unavailable_reason || managerDetailPage.data.project?.installer_unavailable_reason)) : 'Returned by Installer'"></div>
                                <div x-show="managerDetailPage.data.returned_by_installer_name || managerDetailPage.data.project?.returned_by_installer_name">
                                    Installer: <strong x-text="managerDetailPage.data.returned_by_installer_name || managerDetailPage.data.project?.returned_by_installer_name"></strong> &bull; Reassignment needed.
                                </div>
                            </div>
                        </div>
                    </template>

                    {{-- Mismatch Discrepancy Flag --}}
                    <template x-if="managerDetailPage.data.discrepancy?.has_mismatch">
                        <div class="bg-red-50 border border-red-300 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
                            <div class="space-y-1 text-xs text-red-900">
                                <div class="font-bold text-sm">Consumer Detail Mismatch Discrepancy Detected</div>
                                <div>Mismatched Fields: <strong x-text="(managerDetailPage.data.discrepancy.mismatched_fields || []).join(', ')"></strong></div>
                            </div>
                            <template x-if="managerDetailPage.data.discrepancy.download_url || managerDetailPage.data.discrepancy.discrepancy_pdf_r2_url">
                                <a :href="managerDetailPage.data.discrepancy.download_url || resolveMediaUrl(managerDetailPage.data.discrepancy.discrepancy_pdf_r2_url)"
                                   :download="managerDetailPage.data.discrepancy.download_filename || cleanDocFilename('discrepancy', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, consumerName: managerDetailPage.data.consumer_details?.consumer_name})"
                                   target="_blank" class="px-3 py-1.5 rounded-xl bg-red-600 text-white text-xs font-bold hover:bg-red-700">
                                    View Discrepancy PDF
                                </a>
                            </template>
                        </div>
                    </template>

                    {{-- Project Review Packet --}}
                    <div class="grid lg:grid-cols-2 gap-4">
                        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2 text-xs">
                            <h3 class="font-bold text-sm text-slate-900">Consumer &amp; Assessment Summary</h3>
                            <div class="grid sm:grid-cols-2 gap-1.5 text-slate-700">
                                <div><strong>Name:</strong> <span x-text="managerDetailPage.data.consumer_details?.consumer_name || '-'"></span></div>
                                <div><strong>Phone:</strong> <span x-text="managerDetailPage.data.consumer_details?.phone || '-'"></span></div>
                                <div><strong>CA Number:</strong> <span class="font-mono font-bold" x-text="managerDetailPage.data.consumer_details?.ca_number || '-'"></span></div>
                                <div><strong>System:</strong> <span x-text="(managerDetailPage.data.consumer_details?.capacity_kw || '-') + ' kW • ' + (managerDetailPage.data.consumer_details?.system_type || '-')"></span></div>
                                <div><strong>Connection:</strong> <span x-text="(managerDetailPage.data.consumer_details?.connection_type || '-') + ' (' + (managerDetailPage.data.consumer_details?.payment_mode || '-') + ')'"></span></div>
                                <div><strong>Pincode:</strong> <span x-text="managerDetailPage.data.consumer_details?.pincode || '-'"></span></div>
                                <div class="sm:col-span-2"><strong>Address:</strong> <span x-text="managerDetailPage.data.consumer_details?.address || '-'"></span></div>
                            </div>
                            <template x-if="managerDetailPage.data.site_assessment_form">
                                <div class="pt-2 border-t grid sm:grid-cols-2 gap-1.5 text-slate-700">
                                    <div><strong>Roof Type:</strong> <span x-text="managerDetailPage.data.site_assessment_form.roof_type || '-'"></span></div>
                                    <div><strong>Modules:</strong> <span x-text="(managerDetailPage.data.site_assessment_form.no_of_modules || '-') + ' x ' + (managerDetailPage.data.site_assessment_form.module_wp || '-') + ' Wp'"></span></div>
                                    <div><strong>Inverter / Module:</strong> <span x-text="(managerDetailPage.data.site_assessment_form.inverter_make || '-') + ' / ' + (managerDetailPage.data.site_assessment_form.module_make || '-')"></span></div>
                                    <div><strong>Cables (AC/DC):</strong> <span x-text="(managerDetailPage.data.site_assessment_form.ac_cable_length || '-') + ' / ' + (managerDetailPage.data.site_assessment_form.dc_cable_length || '-')"></span></div>
                                </div>
                            </template>
                        </div>

                        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                            <h3 class="font-bold text-sm text-slate-900">Quotations, Assessment &amp; KYC Vault</h3>
                            <div class="flex flex-wrap gap-2">
                                <template x-if="managerDetailPage.data.sales_executive_files?.site_assessment_pdf_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.site_assessment_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.site_assessment_pdf_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.site_assessment_filename || cleanDocFilename('site_assessment', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, consumerName: managerDetailPage.data.consumer_details?.consumer_name})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-amber-100 text-amber-950 font-bold">Site Assessment PDF</a>
                                </template>
                                <template x-if="managerDetailPage.data.sales_executive_files?.vendor_customer_agreement_pdf_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.agreement_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.vendor_customer_agreement_pdf_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.agreement_filename || cleanDocFilename('kyc_agreement', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, consumerName: managerDetailPage.data.consumer_details?.consumer_name, url: managerDetailPage.data.sales_executive_files.vendor_customer_agreement_pdf_r2_url})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-blue-100 text-blue-900 font-bold">Vendor Agreement PDF</a>
                                </template>
                                <template x-if="managerDetailPage.data.sales_executive_files?.electricity_bill_pdf_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.electricity_bill_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.electricity_bill_pdf_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.electricity_bill_filename || cleanDocFilename('kyc_electricity_bill', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, consumerName: managerDetailPage.data.consumer_details?.consumer_name, url: managerDetailPage.data.sales_executive_files.electricity_bill_pdf_r2_url})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-800 font-bold">Electricity Bill</a>
                                </template>
                                <template x-if="managerDetailPage.data.sales_executive_files?.aadhaar_front_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.aadhaar_front_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.aadhaar_front_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.aadhaar_front_filename || cleanDocFilename('kyc_aadhaar_front', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, url: managerDetailPage.data.sales_executive_files.aadhaar_front_r2_url})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-800 font-semibold">Aadhaar Front</a>
                                </template>
                                <template x-if="managerDetailPage.data.sales_executive_files?.aadhaar_back_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.aadhaar_back_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.aadhaar_back_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.aadhaar_back_filename || cleanDocFilename('kyc_aadhaar_back', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, url: managerDetailPage.data.sales_executive_files.aadhaar_back_r2_url})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-800 font-semibold">Aadhaar Back</a>
                                </template>
                                <template x-if="managerDetailPage.data.sales_executive_files?.pan_front_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.pan_front_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.pan_front_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.pan_front_filename || cleanDocFilename('kyc_pan_front', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, url: managerDetailPage.data.sales_executive_files.pan_front_r2_url})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-800 font-semibold">PAN Card</a>
                                </template>
                                <template x-if="managerDetailPage.data.sales_executive_files?.cancelled_cheque_image_r2_url">
                                    <a :href="managerDetailPage.data.sales_executive_files.cancelled_cheque_download_url || resolveMediaUrl(managerDetailPage.data.sales_executive_files.cancelled_cheque_image_r2_url)"
                                       :download="managerDetailPage.data.sales_executive_files.cancelled_cheque_filename || cleanDocFilename('kyc_cancelled_cheque', {refNo: managerDetailPage.data.consumer_details?.reference_no, projectCode: managerDetailPage.data.project?.project_code, url: managerDetailPage.data.sales_executive_files.cancelled_cheque_image_r2_url})"
                                       target="_blank" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-800 font-semibold">Cancelled Cheque</a>
                                </template>
                            </div>
                            <template x-if="(managerDetailPage.data.quotations || []).length > 0">
                                <div class="pt-2 border-t space-y-1.5">
                                    <div class="font-semibold text-slate-700">Quotations</div>
                                    <template x-for="q in (managerDetailPage.data.quotations || [])" :key="q.id">
                                        <div class="flex items-center justify-between bg-slate-50 border rounded-lg px-2.5 py-1.5">
                                            <span x-text="q.quote_number + ' • ' + q.capacity_kw + ' kW • Rs. ' + q.net_payable"></span>
                                            <a :href="portalMediaUrl('quotation', q.id, false)"
                                               :download="q.download_filename || cleanDocFilename('quotation', {refNo: managerDetailPage.data.consumer_details?.reference_no, quoteNumber: q.quote_number, consumerName: managerDetailPage.data.consumer_details?.consumer_name})"
                                               target="_blank" class="text-amber-800 font-bold underline">PDF</a>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Materials Taken from Inventory (Multi-Item Batch Entry + Edit/Restock) --}}
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="font-bold text-base text-slate-900">Materials Taken from Inventory</h3>
                                <p class="text-xs text-slate-500">Issue warehouse materials before dispatching to Installers. Solar Panel quantity issued controls the Installer serial scan target.</p>
                            </div>
                            <span class="px-3 py-1 rounded-full bg-amber-100 text-amber-900 text-xs font-bold"
                                  x-text="'Solar Panels Issued: ' + (managerDetailPage.data.solar_panel_quantity_taken || 0)"></span>
                        </div>

                        {{-- Already Issued Ledger Entries --}}
                        <template x-if="(managerDetailPage.data.inventory_issue_entries || []).length > 0">
                            <div class="border border-emerald-200 bg-emerald-50/50 rounded-xl p-3 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-xs font-bold text-emerald-900 uppercase">Issued Materials Ledger</div>
                                    <span class="px-2.5 py-0.5 rounded-full bg-white border border-emerald-300 font-mono text-[11px] font-bold text-slate-900" x-text="managerDetailPage.data?.project?.project_code || ''"></span>
                                </div>
                                <div class="divide-y divide-emerald-200/70">
                                    <template x-for="entry in (managerDetailPage.data.inventory_issue_entries || [])" :key="entry.transaction_id">
                                        <div class="py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div>
                                                <span class="font-bold text-slate-900" x-text="entry.item_name"></span>
                                                <span class="font-mono text-slate-500 ml-1" x-text="'(' + entry.sku + ')'"></span>
                                                <span class="ml-2 font-semibold text-emerald-800" x-text="entry.quantity_used + ' ' + entry.unit"></span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <input type="number" min="1" x-model.number="entry._editQty"
                                                       :placeholder="String(entry.quantity_used)"
                                                       class="w-20 min-h-[40px] border rounded-lg px-2 py-1 text-xs bg-white">
                                                <button type="button" @click="updateManagerInvTx(entry)"
                                                        class="min-h-[40px] px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-700">Update Qty</button>
                                                <button type="button" @click="deleteManagerInvTx(entry)"
                                                        class="min-h-[40px] px-3 py-1.5 rounded-lg bg-red-100 text-red-700 font-semibold hover:bg-red-200">Remove &amp; Restock</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        {{-- Add Multi-Item Issue Batch --}}
                        <form @submit.prevent="submitManagerInventoryBatch()" class="space-y-3 bg-slate-50 rounded-xl p-4 border border-slate-200">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-700 uppercase">Issue New Material Batch</span>
                                <button type="button" @click="addManagerInvRow()"
                                        class="px-3 py-1 rounded-lg bg-white border border-slate-300 text-xs font-bold text-slate-800 hover:bg-slate-100">
                                    + Add Item
                                </button>
                            </div>
                            <div class="space-y-2">
                                <template x-for="(row, idx) in managerInventoryRows" :key="idx">
                                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                                        <select x-model="row.inventory_item_id" required class="flex-1 min-w-[220px] border rounded-xl px-3 py-2 text-xs bg-white">
                                            <option value="">-- Select Warehouse SKU --</option>
                                            <template x-for="sku in (managerDetailPage.data.available_inventory_skus || [])" :key="sku.id">
                                                <option :value="String(sku.id)"
                                                        x-text="`${sku.item_name} (${sku.sku}) — Avail: ${sku.available_quantity} ${sku.unit || 'nos'}`"></option>
                                            </template>
                                        </select>
                                        <input type="number" min="1" x-model.number="row.quantity_used" required placeholder="Qty"
                                               class="w-28 border rounded-xl px-3 py-2 text-xs bg-white">
                                        <button type="button" x-show="managerInventoryRows.length > 1" @click="removeManagerInvRow(idx)"
                                                class="px-2.5 py-2 rounded-xl bg-red-50 text-red-700 border border-red-200 text-xs font-bold">&times;</button>
                                    </div>
                                </template>
                            </div>
                            <button type="submit" :disabled="managerDetailPage.issuing"
                                    class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white text-xs font-bold">
                                <span x-text="managerDetailPage.issuing ? 'Deducting Stock...' : 'Issue &amp; Deduct Materials'"></span>
                            </button>
                        </form>
                    </div>

                    {{-- Assign / Reassign Installer Team (with Hover Workload Tooltip Box) --}}
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="font-bold text-base text-slate-900"
                                    x-text="managerDetailPage.data.project?.current_stage === 'installers_onsite' ? 'Monitor / Reassign Installer Team' : 'Assign Installer Team'"></h3>
                                <p class="text-xs text-slate-500">Sorted by lowest active installation workload first. Hover over an installer to inspect their live site queue.</p>
                            </div>
                            <button type="button" @click="loadManagerAvailableInstallers(managerDetailPage.data?.consumer_details?.pincode)"
                                    class="px-2.5 py-1 rounded-lg bg-slate-100 border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-200">
                                &#8635; Refresh Availability
                            </button>
                        </div>

                        <template x-if="managerDetailPage.data.project?.installer">
                            <div class="rounded-xl border border-blue-200 bg-blue-50 px-3.5 py-2.5 text-xs text-blue-950 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    Currently Assigned Installer: <strong x-text="managerDetailPage.data.project.installer.name"></strong>
                                    <span x-show="managerDetailPage.data.project.installer.phone" x-text="' (' + managerDetailPage.data.project.installer.phone + ')'"></span>
                                </div>
                                <span class="px-2 py-0.5 rounded-full bg-white border border-blue-200 font-semibold"
                                      x-text="(managerDetailPage.data.project.current_stage || '') + ' • ' + (managerDetailPage.data.project.status || '')"></span>
                            </div>
                        </template>

                        <div class="grid sm:grid-cols-2 gap-3">
                            <template x-for="inst in managerAvailableInstallers" :key="inst.id">
                                <div class="relative" @mouseenter="hoveredInstallerId = inst.id" @mouseleave="hoveredInstallerId = null">
                                    <label class="flex items-start gap-2.5 p-3 rounded-xl border bg-white cursor-pointer transition"
                                           :class="String(managerSelectedInstallerId) === String(inst.id) ? 'border-amber-500 ring-2 ring-amber-200 bg-amber-50/40' : 'border-slate-200 hover:border-blue-400'">
                                        <input type="radio" name="manager_installer_id" :value="String(inst.id)"
                                               x-model="managerSelectedInstallerId" class="mt-1 text-amber-600">
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-bold text-xs text-slate-900 truncate" x-text="inst.name"></span>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                                      :class="inst.active_projects_count === 0 ? 'bg-emerald-100 text-emerald-800' : (inst.active_projects_count <= 2 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700')"
                                                      x-text="inst.active_projects_count === 0 ? 'Available' : (inst.active_projects_count + ' Active')"></span>
                                            </div>
                                            <div class="text-[11px] text-slate-500 mt-0.5" x-text="(inst.employee_code || 'NO-CODE') + (inst.phone ? ' • ' + inst.phone : '')"></div>
                                            <div class="text-[11px] font-medium text-slate-700 mt-1"
                                                 x-text="`${inst.active_projects_count} Active (${inst.upcoming_count} Upcoming, ${inst.undergoing_count} Undergoing)`"></div>
                                        </div>
                                    </label>

                                    {{-- Hover Workload Tooltip Box --}}
                                    <div x-show="hoveredInstallerId === inst.id" x-cloak
                                         class="absolute left-0 right-0 top-full mt-1.5 z-30 rounded-xl border border-slate-800 bg-slate-900 text-white p-3 shadow-xl text-[11px] space-y-1.5">
                                        <div class="font-bold text-amber-400" x-text="inst.name + ' — Live Workload'"></div>
                                        <div class="flex justify-between text-slate-200">
                                            <span>Upcoming: <strong x-text="inst.upcoming_count"></strong></span>
                                            <span>Undergoing: <strong x-text="inst.undergoing_count"></strong></span>
                                            <span>Total: <strong x-text="inst.active_projects_count"></strong></span>
                                        </div>
                                        <div class="text-slate-300" x-show="(inst.assigned_pincodes || []).length > 0">
                                            Pincodes: <span class="font-mono" x-text="(inst.assigned_pincodes || []).join(', ')"></span>
                                        </div>
                                        <template x-if="(inst.active_projects || []).length > 0">
                                            <div class="pt-1 border-t border-slate-700 space-y-0.5">
                                                <div class="text-[10px] uppercase text-slate-400">Active Sites:</div>
                                                <template x-for="ap in inst.active_projects" :key="ap.id">
                                                    <div class="text-slate-200" x-text="`${ap.project_code}: ${ap.consumer_name || '-'} (${ap.status})`"></div>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="(inst.active_projects || []).length === 0">
                                            <div class="text-emerald-300 font-semibold">Free now — ready for immediate dispatch.</div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="['manager_review', 'installers_onsite'].includes(managerDetailPage.data.project?.current_stage)" class="flex flex-wrap items-center gap-3 pt-2">
                            <input type="text" x-model="managerDispatchRemarks" placeholder="Optional dispatch / reassignment remarks for Installer..."
                                   class="flex-1 min-w-[220px] border rounded-xl px-3 py-2 text-xs">
                            <button type="button" @click="assignManagerInstaller()" :disabled="managerDetailPage.dispatching || !managerSelectedInstallerId"
                                    class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 disabled:opacity-50 text-slate-950 font-bold text-xs">
                                <span x-text="managerDetailPage.dispatching ? 'Saving...' : (managerDetailPage.data.project?.current_stage === 'installers_onsite' ? 'Reassign Installer Team' : 'Assign & Forward to Installers →')"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </template>
</section>
