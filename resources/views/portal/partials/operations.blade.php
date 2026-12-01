<!-- Documentator Incoming Packets -->
<section x-show="tab === 'doc_incoming'" x-cloak class="space-y-5">
    <h2 class="text-xl font-bold text-slate-900">Documentator Desk — Compliance PDF Compilation</h2>
    <div class="grid gap-4">
        <template x-for="p in docProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <div>
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.consumer_details ? p.consumer_details.consumer_name : p.project_code"></h3>
                        <p class="text-xs text-slate-500">
                            Panels: <span x-text="(p.panel_serials||[]).length"></span> |
                            Inverters: <span x-text="(p.inverter_serials||[]).length"></span> |
                            Earthing: <span x-text="(p.earthing_pit_connection_photos||[]).length"></span> |
                            <span x-show="p.discrepancy?.has_mismatch" class="text-red-600 font-bold">Consumer Discrepancy PDF Ready</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button @click="openDocPacket(p.id)" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">Inspect All R2 Files</button>
                        <template x-if="p.discrepancy?.discrepancy_pdf_r2_url">
                            <a :href="resolveMediaUrl(p.discrepancy.discrepancy_pdf_r2_url)" target="_blank" class="px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-bold border border-red-200">Mismatch PDF</a>
                        </template>
                        <template x-if="p.documentator_files?.documentator_compiled_pdf_r2_url">
                            <a :href="resolveMediaUrl(p.documentator_files.documentator_compiled_pdf_r2_url)" target="_blank" class="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-200">Compiled R2 PDF</a>
                        </template>
                    </div>
                </div>
                <form @submit.prevent="submitCompiledPdf($event, p.id)" class="flex flex-wrap items-center gap-2 pt-2 border-t text-xs">
                    <label class="font-semibold">Compiled PDF:</label>
                    <input type="file" name="documentator_compiled_pdf" accept=".pdf" class="border rounded-xl p-1.5">
                    <label class="font-semibold">Notary:</label>
                    <input type="file" name="notary_document_pdf" accept=".pdf,image/*" class="border rounded-xl p-1.5">
                    <input type="text" name="remarks" placeholder="Compliance remarks (opt)" class="border rounded-xl px-3 py-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">Submit PDF &amp; Forward to Subsidy &rarr;</button>
                </form>
            </div>
        </template>
    </div>
</section>

<!-- Documentator R2 Media Packet Modal -->
<div x-show="docPacketModal.open" x-cloak class="fixed inset-0 bg-slate-950/70 flex items-center justify-center p-4 z-50 overflow-y-auto">
    <div class="bg-white rounded-2xl max-w-3xl w-full p-6 space-y-4 my-8 max-h-[90vh] overflow-y-auto" x-show="docPacketModal.project">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h3 class="font-bold text-lg">R2 Compliance Packet — <span x-text="docPacketModal.project?.project_code"></span></h3>
                <p class="text-xs text-slate-500" x-text="docPacketModal.project?.consumer_details?.consumer_name + ' | ' + docPacketModal.project?.consumer_details?.phone"></p>
            </div>
            <button @click="docPacketModal.open=false" class="text-slate-400 font-bold text-xl">&times;</button>
        </div>

        <div class="grid sm:grid-cols-2 gap-4 text-xs">
            <div class="p-3 rounded-xl bg-slate-50 border space-y-1">
                <div class="font-bold text-slate-800">Sales Executive KYC &amp; Assessment (R2)</div>
                <template x-if="docPacketModal.project?.sales_executive_files">
                    <div class="flex flex-wrap gap-2 pt-1">
                        <template x-if="docPacketModal.project.sales_executive_files.executive_selfie_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.executive_selfie_r2_url)" target="_blank" class="text-amber-700 underline">Site Selfie</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.aadhaar_front_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.aadhaar_front_r2_url)" target="_blank" class="text-amber-700 underline">Aadhaar F</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.aadhaar_back_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.aadhaar_back_r2_url)" target="_blank" class="text-amber-700 underline">Aadhaar B</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.pan_front_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.pan_front_r2_url)" target="_blank" class="text-amber-700 underline">PAN Front</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.cancelled_cheque_image_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.cancelled_cheque_image_r2_url)" target="_blank" class="text-amber-700 underline">Cancelled Cheque</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.electricity_bill_pdf_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.electricity_bill_pdf_r2_url)" target="_blank" class="text-amber-700 underline">Electricity Bill</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.vendor_customer_agreement_pdf_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.vendor_customer_agreement_pdf_r2_url)" target="_blank" class="text-amber-700 underline">Agreement PDF</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.installation_site_image_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.installation_site_image_r2_url)" target="_blank" class="text-amber-700 underline">Site Image</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.consumer_signature_image_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.consumer_signature_image_r2_url)" target="_blank" class="text-amber-700 underline">Consumer Sign</a></template>
                        <template x-if="docPacketModal.project.sales_executive_files.site_assessment_pdf_r2_url"><a :href="resolveMediaUrl(docPacketModal.project.sales_executive_files.site_assessment_pdf_r2_url)" target="_blank" class="text-amber-700 font-bold underline">Assessment PDF</a></template>
                    </div>
                </template>
            </div>

            <div class="p-3 rounded-xl bg-slate-50 border space-y-1">
                <div class="font-bold text-slate-800">Security Cheques &amp; Earthing Photos (R2)</div>
                <div class="flex flex-wrap gap-2 pt-1">
                    <template x-if="docPacketModal.project?.security_cheques?.state_subsidy_security_cheque?.photo_r2_url">
                        <a :href="resolveMediaUrl(docPacketModal.project.security_cheques.state_subsidy_security_cheque.photo_r2_url)" target="_blank" class="text-emerald-700 font-semibold underline">State Cheque R2</a>
                    </template>
                    <template x-if="docPacketModal.project?.security_cheques?.central_subsidy_security_cheque?.photo_r2_url">
                        <a :href="resolveMediaUrl(docPacketModal.project.security_cheques.central_subsidy_security_cheque.photo_r2_url)" target="_blank" class="text-emerald-700 font-semibold underline">Central Cheque R2</a>
                    </template>
                    <template x-for="ep in (docPacketModal.project?.earthing_pit_connection_photos || [])" :key="ep.id">
                        <a :href="resolveMediaUrl(ep.photo_r2_url)" target="_blank" class="text-blue-700 underline" x-text="ep.proof_code"></a>
                    </template>
                </div>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4 text-xs">
            <div class="p-3 rounded-xl bg-slate-50 border space-y-1">
                <div class="font-bold text-slate-800">Panel Serials</div>
                <template x-for="ps in (docPacketModal.project?.panel_serials || [])" :key="ps.id">
                    <div class="flex justify-between">
                        <span class="font-mono" x-text="ps.serial_number + ' (Qty ' + ps.quantity_used + ')'"></span>
                        <a :href="resolveMediaUrl(ps.equipment_photo_r2_url)" target="_blank" class="text-amber-700 underline">Photo</a>
                    </div>
                </template>
            </div>
            <div class="p-3 rounded-xl bg-slate-50 border space-y-1">
                <div class="font-bold text-slate-800">Inverter Serials</div>
                <template x-for="inv in (docPacketModal.project?.inverter_serials || [])" :key="inv.id">
                    <div class="flex justify-between">
                        <span class="font-mono" x-text="inv.serial_number + ' (' + (inv.make_and_type || '') + ')'"></span>
                        <a :href="resolveMediaUrl(inv.equipment_photo_r2_url)" target="_blank" class="text-amber-700 underline">Photo</a>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

<!-- Subsidy Acquisition Team Dual Tracker -->
<section x-show="tab === 'subsidy_queue'" x-cloak class="space-y-5">
    <h2 class="text-xl font-bold text-slate-900">Dual Subsidy Tracker (Central PM Surya Ghar &amp; State Portal)</h2>
    <div class="grid gap-4">
        <template x-for="p in subProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div class="flex justify-between items-center">
                    <div>
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.lead ? p.lead.consumer_name : p.project_code"></h3>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100" x-text="p.current_stage"></span>
                </div>
                <div class="flex flex-wrap gap-2 text-xs">
                    <template x-if="p.kyc_documents?.documentator_compiled_pdf_r2_url">
                        <a :href="resolveMediaUrl(p.kyc_documents.documentator_compiled_pdf_r2_url)" target="_blank" class="px-2.5 py-1 rounded bg-amber-50 text-amber-800 border border-amber-200 font-semibold">Compiled PDF (R2)</a>
                    </template>
                    <template x-for="pr in (p.installer_proofs || [])" :key="pr.id">
                        <a :href="resolveMediaUrl(pr.photo_r2_url)" target="_blank" class="px-2.5 py-1 rounded bg-slate-100 text-slate-800 font-semibold underline" x-text="pr.proof_code"></a>
                    </template>
                </div>
                <div class="grid sm:grid-cols-2 gap-4 text-xs" x-show="subEdits[p.id]">
                    <div class="p-3 rounded-xl bg-slate-50 border space-y-2">
                        <div class="font-bold">Central Subsidy (PM Surya Ghar): <span class="text-amber-700" x-text="p.subsidy_and_collection?.central_subsidy_status || 'not_processed'"></span></div>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" x-model="subEdits[p.id].central_app_no" placeholder="Central App No" class="border rounded-lg px-2 py-1 bg-white">
                            <select x-model="subEdits[p.id].central_subsidy_status" class="border rounded-lg px-2 py-1 bg-white">
                                <option value="not_processed">Not Processed</option>
                                <option value="pending">Pending</option>
                                <option value="received">Received</option>
                            </select>
                            <input type="number" step="0.01" x-model="subEdits[p.id].central_expected_amount" placeholder="Expected Rs." class="border rounded-lg px-2 py-1 bg-white">
                            <input type="number" step="0.01" x-model="subEdits[p.id].central_received_amount" placeholder="Received Rs." class="border rounded-lg px-2 py-1 bg-white">
                        </div>
                        <div class="flex gap-2">
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'pending', central_expected_amount: Number(subEdits[p.id].central_expected_amount || 78000)})" class="px-2 py-1 rounded bg-white border font-semibold">Mark Pending</button>
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'received', central_expected_amount: Number(subEdits[p.id].central_expected_amount || 78000), central_received_amount: Number(subEdits[p.id].central_received_amount || subEdits[p.id].central_expected_amount || 78000)})" class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold">Mark Received</button>
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border space-y-2">
                        <div class="font-bold">State Subsidy: <span class="text-amber-700" x-text="p.subsidy_and_collection?.state_subsidy_status || 'not_processed'"></span></div>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" x-model="subEdits[p.id].state_app_no" placeholder="State App No" class="border rounded-lg px-2 py-1 bg-white">
                            <select x-model="subEdits[p.id].state_subsidy_status" class="border rounded-lg px-2 py-1 bg-white">
                                <option value="not_processed">Not Processed</option>
                                <option value="pending">Pending</option>
                                <option value="received">Received</option>
                            </select>
                            <input type="number" step="0.01" x-model="subEdits[p.id].state_expected_amount" placeholder="Expected Rs." class="border rounded-lg px-2 py-1 bg-white">
                            <input type="number" step="0.01" x-model="subEdits[p.id].state_received_amount" placeholder="Received Rs." class="border rounded-lg px-2 py-1 bg-white">
                        </div>
                        <div class="flex gap-2">
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'pending', state_expected_amount: Number(subEdits[p.id].state_expected_amount || 30000)})" class="px-2 py-1 rounded bg-white border font-semibold">Mark Pending</button>
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'received', state_expected_amount: Number(subEdits[p.id].state_expected_amount || 30000), state_received_amount: Number(subEdits[p.id].state_received_amount || subEdits[p.id].state_expected_amount || 30000)})" class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold">Mark Received</button>
                        </div>
                    </div>
                    <div class="sm:col-span-2 flex justify-end">
                        <button @click="submitSubsidyForm(p.id)" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-bold text-xs hover:bg-slate-800">Update Central &amp; State Subsidies &rarr;</button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Collection Team Subsidy Reconciliation -->
<section x-show="tab === 'collection_queue'" x-cloak class="space-y-5">
    <h2 class="text-xl font-bold text-slate-900">Collection Team — Subsidy Reconciliation &amp; Closure</h2>
    <div class="grid gap-4">
        <template x-for="p in collectionProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-wrap justify-between items-center gap-4">
                <div>
                    <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                    <h3 class="font-bold text-slate-900" x-text="p.lead ? p.lead.consumer_name : p.project_code"></h3>
                    <p class="text-xs text-slate-600">
                        Central Pending: Rs. <strong x-text="p.subsidy_and_collection?.central_pending_amount || 0"></strong> |
                        State Pending: Rs. <strong x-text="p.subsidy_and_collection?.state_pending_amount || 0"></strong>
                    </p>
                </div>
                <div>
                    <button x-show="p.current_stage !== 'closed'" @click="reconcileCollection(p.id)" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Reconcile &amp; Close Project</button>
                    <span x-show="p.current_stage === 'closed'" class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">Closed &amp; Completed</span>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Installer Web Notice -->
<section x-show="tab === 'installer_notice'" x-cloak class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
    <h2 class="text-xl font-bold text-slate-900">Ztrack Field Installer Mobile App</h2>
    <p class="text-sm text-slate-600 max-w-lg mx-auto">Installers use the Ztrack Unified Mobile App (with bilingual Hindi / English UI, 4-digit PIN login, equipment barcode/manual serial logging with automatic inventory deduction, and 21-point GPS-stamped proof photos including State &amp; Central security cheques).</p>
</section>
