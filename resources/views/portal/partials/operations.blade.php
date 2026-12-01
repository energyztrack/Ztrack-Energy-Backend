<!-- Documentator Incoming Packets -->
<section x-show="tab === 'doc_incoming'" x-cloak class="space-y-5">
    <h2 class="text-xl font-bold text-slate-900">Documentator Desk — Compliance PDF Compilation</h2>
    <div class="grid gap-4">
        <template x-for="p in docProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div class="flex justify-between items-center">
                    <div>
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="p.project_code"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.consumer_details ? p.consumer_details.consumer_name : p.project_code"></h3>
                        <p class="text-xs text-slate-500">
                            Panels: <span x-text="(p.panel_serials||[]).length"></span> |
                            Inverters: <span x-text="(p.inverter_serials||[]).length"></span> |
                            <span x-show="p.discrepancy?.has_mismatch" class="text-red-600 font-bold">Consumer Discrepancy PDF Ready</span>
                        </p>
                    </div>
                    <template x-if="p.discrepancy?.discrepancy_pdf_r2_url">
                        <a :href="p.discrepancy.discrepancy_pdf_r2_url" target="_blank" class="px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-bold border border-red-200">Download Mismatch PDF</a>
                    </template>
                </div>
                <form @submit.prevent="submitCompiledPdf($event, p.id)" class="flex flex-wrap items-center gap-2 pt-2 border-t text-xs">
                    <input type="file" name="compiled_pdf" accept=".pdf" class="border rounded-xl p-1.5">
                    <input type="file" name="notary_pdf" accept=".pdf,image/*" class="border rounded-xl p-1.5">
                    <input type="text" name="remarks" placeholder="Compliance remarks (opt)" class="border rounded-xl px-3 py-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">Submit PDF &amp; Forward to Subsidy &rarr;</button>
                </form>
            </div>
        </template>
    </div>
</section>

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
                <div class="grid sm:grid-cols-2 gap-4 text-xs">
                    <div class="p-3 rounded-xl bg-slate-50 border space-y-2">
                        <div class="font-bold">Central Subsidy: <span class="text-amber-700" x-text="p.subsidy_and_collection?.central_subsidy_status || 'not_processed'"></span></div>
                        <div class="flex gap-2">
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'pending', central_expected_amount: 78000})" class="px-2 py-1 rounded bg-white border font-semibold">Mark Pending</button>
                            <button @click="updateSubsidyStatus(p.id, {central_subsidy_status: 'received', central_expected_amount: 78000, central_received_amount: 78000})" class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold">Mark Received</button>
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border space-y-2">
                        <div class="font-bold">State Subsidy: <span class="text-amber-700" x-text="p.subsidy_and_collection?.state_subsidy_status || 'not_processed'"></span></div>
                        <div class="flex gap-2">
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'pending', state_expected_amount: 30000})" class="px-2 py-1 rounded bg-white border font-semibold">Mark Pending</button>
                            <button @click="updateSubsidyStatus(p.id, {state_subsidy_status: 'received', state_expected_amount: 30000, state_received_amount: 30000})" class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold">Mark Received</button>
                        </div>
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
