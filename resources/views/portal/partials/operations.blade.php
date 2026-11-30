<!-- Documentator Incoming Packets -->
<section x-show="tab === 'doc_incoming'" x-cloak class="space-y-5">
    <h2 class="text-xl font-bold text-slate-900">Documentator Desk — Agreement &amp; Notary Uploads</h2>
    <div class="grid gap-4">
        <template x-for="p in docProjects" :key="p.id">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                <div class="flex justify-between items-center">
                    <div>
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="p.custom_id"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.name"></h3>
                        <p class="text-xs text-slate-500" x-text="'Security Cheque: ' + (p.security_cheque ? p.security_cheque.cheque_number : 'N/A')"></p>
                    </div>
                    <button @click="forwardToSubsidy(p.id)" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">Forward to Subsidy Team &rarr;</button>
                </div>
                <form @submit.prevent="submitDocUpload($event, p.id)" class="flex flex-wrap items-center gap-2 pt-2 border-t text-xs">
                    <select name="doc_type" class="border rounded-xl px-3 py-2">
                        <option value="agreement">Agreement PDF</option>
                        <option value="notary">Notary PDF</option>
                        <option value="compliance">Compliance PDF</option>
                    </select>
                    <input type="file" name="file" accept=".pdf,image/*" required class="border rounded-xl p-1.5">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-slate-900 text-white font-semibold">Upload Document</button>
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
                        <span class="font-mono text-xs font-bold text-amber-700" x-text="p.custom_id"></span>
                        <h3 class="font-bold text-slate-900" x-text="p.name"></h3>
                    </div>
                    <button x-show="p.status !== 'completed'" @click="closeSubsidyProject(p.id)" class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold">Close Project</button>
                </div>
                <div class="grid sm:grid-cols-2 gap-4 text-xs">
                    <div class="p-3 rounded-xl bg-slate-50 border space-y-2">
                        <div class="font-bold">Central Portal (PM Surya Ghar): <span class="text-amber-700" x-text="p.central_subsidy_status"></span></div>
                        <div class="flex gap-2">
                            <button @click="updateSubsidy(p.id, 'central', 'application_submitted', 'PMSG-'+p.id)" class="px-2 py-1 rounded bg-white border font-semibold">Applied</button>
                            <button @click="updateSubsidy(p.id, 'central', 'inspection_approved', 'PMSG-'+p.id)" class="px-2 py-1 rounded bg-white border font-semibold">Approved</button>
                            <button @click="updateSubsidy(p.id, 'central', 'disbursed', 'PMSG-'+p.id)" class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold">Disbursed</button>
                        </div>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 border space-y-2">
                        <div class="font-bold">State Portal (UPNEDA/Delhi): <span class="text-amber-700" x-text="p.state_subsidy_status"></span></div>
                        <div class="flex gap-2">
                            <button @click="updateSubsidy(p.id, 'state', 'application_submitted', 'ST-'+p.id)" class="px-2 py-1 rounded bg-white border font-semibold">Applied</button>
                            <button @click="updateSubsidy(p.id, 'state', 'inspection_approved', 'ST-'+p.id)" class="px-2 py-1 rounded bg-white border font-semibold">Approved</button>
                            <button @click="updateSubsidy(p.id, 'state', 'disbursed', 'ST-'+p.id)" class="px-2 py-1 rounded bg-emerald-600 text-white font-semibold">Disbursed</button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Installer Web Notice -->
<section x-show="tab === 'installer_notice'" x-cloak class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
    <h2 class="text-xl font-bold text-slate-900">Ztrack Field Installer Mobile App</h2>
    <p class="text-sm text-slate-600 max-w-lg mx-auto">Installers use the Ztrack Unified Mobile App (with bilingual Hindi / English UI, 4-digit PIN login, barcode scanning, geo-tagged stage photos, voice notes, and security cheque capture).</p>
</section>
