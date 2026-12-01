<!-- Sales Executive Site Visits -->
<section x-show="tab === 'sales_visits'" x-cloak class="space-y-6">
    <div class="flex items-center justify-between">
        <h2 class="text-xl font-bold text-slate-900">Assigned Site Visits (Grouped by Pincode)</h2>
        <button @click="loadSalesVisits()" class="px-3 py-1.5 rounded-lg bg-white border text-xs font-semibold">Refresh</button>
    </div>

    <template x-for="group in seVisitsGrouped" :key="group.pincode">
        <div class="space-y-3">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full bg-slate-900 text-white text-xs font-bold font-mono" x-text="'PIN ' + group.pincode"></span>
                <span class="text-xs text-slate-500" x-text="group.count + ' visit(s)'"></span>
            </div>

            <div class="grid gap-4">
                <template x-for="v in group.visits" :key="v.id">
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 flex flex-wrap justify-between items-center gap-4">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs font-bold text-amber-700" x-text="v.reference_no"></span>
                                <h3 class="font-bold text-slate-900" x-text="v.consumer_name"></h3>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="v.has_valid_site_selfie ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'"
                                      x-text="v.has_valid_site_selfie ? 'GPS Selfie Verified' : 'Selfie Required'"></span>
                                <template x-if="v.executive_selfie_r2_url">
                                    <a :href="resolveMediaUrl(v.executive_selfie_r2_url)" target="_blank" class="text-[11px] text-amber-700 underline font-semibold">View Selfie</a>
                                </template>
                            </div>
                            <p class="text-xs text-slate-600" x-text="v.phone + ' | ' + v.capacity_kw + ' kW (' + v.payment_mode + ') | ' + v.address"></p>
                            <div class="flex flex-wrap gap-2 pt-1" x-show="(v.quotations || []).length > 0">
                                <template x-for="q in (v.quotations || [])" :key="q.id">
                                    <a :href="resolveMediaUrl(q.pdf_r2_url)" target="_blank" class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-lg"
                                       x-text="q.quote_number + ' (R2 PDF)'"></a>
                                </template>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a :href="'/executive/visits/' + v.id" class="px-3 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-xs font-semibold">View Visit</a>
                            <button @click="openSelfieModal(v)" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-semibold">1. GPS Selfie</button>
                            <button @click="openQuoteModal(v)" class="px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold">2. On-Site Quote</button>
                            <button @click="openRevertModal(v)" class="px-3 py-2 rounded-xl bg-red-50 text-red-700 border border-red-200 text-xs font-semibold">Postpone</button>
                            <button @click="openInstallModal(v)" class="px-3 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">3. Submit Assessment &rarr;</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>
</section>

<!-- Site Visit Detail Modal (/executive/visits/{id}) -->
<div x-show="seDetailModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-40">
    <div class="bg-white rounded-2xl max-w-2xl w-full p-6 space-y-4 max-h-[90vh] overflow-y-auto" x-show="seDetailModal.visit">
        <div class="flex justify-between items-start border-b pb-3">
            <div>
                <span class="font-mono text-xs font-bold text-amber-700" x-text="seDetailModal.visit?.reference_no"></span>
                <h3 class="font-bold text-lg text-slate-900" x-text="seDetailModal.visit?.consumer_name"></h3>
                <p class="text-xs text-slate-500" x-text="(seDetailModal.visit?.phone || '') + ' | PIN: ' + (seDetailModal.visit?.pincode || '') + ' | Slot: ' + (seDetailModal.visit?.visit_slot || '-')"></p>
            </div>
            <button @click="seDetailModal.open=false" class="text-slate-400 font-bold text-xl">&times;</button>
        </div>
        <div class="grid sm:grid-cols-2 gap-3 text-xs bg-slate-50 p-3 rounded-xl border">
            <div><strong>Capacity:</strong> <span x-text="seDetailModal.visit?.capacity_kw + ' kW'"></span></div>
            <div><strong>Selfie Status:</strong> <span x-text="seDetailModal.visit?.has_valid_site_selfie ? 'GPS Selfie Verified' : 'Selfie Required'"></span></div>
            <div class="sm:col-span-2"><strong>Address:</strong> <span x-text="seDetailModal.visit?.address"></span></div>
            <template x-if="seDetailModal.visit?.executive_selfie_r2_url">
                <div class="sm:col-span-2"><a :href="resolveMediaUrl(seDetailModal.visit.executive_selfie_r2_url)" target="_blank" class="text-amber-700 font-bold underline">View Geo-Tagged Selfie</a></div>
            </template>
        </div>
        <div class="flex flex-wrap gap-2 pt-2 border-t">
            <button @click="seDetailModal.open=false; openSelfieModal(seDetailModal.visit)" class="px-3 py-2 rounded-xl bg-slate-100 text-xs font-semibold">1. GPS Selfie</button>
            <button @click="seDetailModal.open=false; openQuoteModal(seDetailModal.visit)" class="px-3 py-2 rounded-xl bg-amber-500 text-slate-950 text-xs font-bold">2. On-Site Quote</button>
            <button @click="seDetailModal.open=false; openRevertModal(seDetailModal.visit)" class="px-3 py-2 rounded-xl bg-red-50 text-red-700 border border-red-200 text-xs font-semibold">Postpone</button>
            <button @click="seDetailModal.open=false; openInstallModal(seDetailModal.visit)" class="px-3 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">3. Submit Assessment &rarr;</button>
        </div>
    </div>
</div>

<!-- GPS Selfie Modal -->
<div x-show="selfieModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <form @submit.prevent="submitSelfie" class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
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

<!-- Postpone Follow-Up Modal -->
<div x-show="revertModal.open" x-cloak class="fixed inset-0 bg-slate-950/60 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4">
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

<!-- Submit Assessment & KYC Modal -->
<div x-show="installModal.open" x-cloak class="fixed inset-0 bg-slate-950/70 flex items-center justify-center p-4 z-50 overflow-y-auto">
    <form @submit.prevent="submitProceedToInstallation" class="bg-white rounded-2xl max-w-4xl w-full p-6 space-y-5 my-8 max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center border-b pb-3">
            <div>
                <h3 class="font-bold text-lg">Ztrack Site Assessment &amp; KYC Submission</h3>
                <p class="text-xs text-slate-500" x-text="installModal.lead?.reference_no + ' — ' + installModal.lead?.consumer_name"></p>
            </div>
            <button type="button" @click="installModal.open=false" class="text-slate-400 font-bold text-xl">&times;</button>
        </div>

        <input type="hidden" name="latitude" x-model="installModal.latitude">
        <input type="hidden" name="longitude" x-model="installModal.longitude">

        <div class="bg-slate-50 p-3 rounded-xl border space-y-2">
            <div class="text-xs font-bold uppercase text-slate-600">On-Site Consumer Verification (Auto-checks Tele-Sales Discrepancy)</div>
            <div class="grid sm:grid-cols-2 gap-3 text-xs">
                <div><label class="font-semibold block mb-1">Verified Consumer Name</label><input type="text" name="site_consumer_name" x-model="installModal.site_consumer_name" class="w-full border rounded-xl px-3 py-2 bg-white"></div>
                <div><label class="font-semibold block mb-1">Verified Phone</label><input type="text" name="site_phone" x-model="installModal.site_phone" class="w-full border rounded-xl px-3 py-2 bg-white"></div>
                <div><label class="font-semibold block mb-1">Verified Address</label><input type="text" name="site_address" x-model="installModal.site_address" class="w-full border rounded-xl px-3 py-2 bg-white"></div>
                <div><label class="font-semibold block mb-1">Verified Connection Type</label><select name="site_connection_type" x-model="installModal.site_connection_type" class="w-full border rounded-xl px-2 py-2 bg-white"><option value="domestic">Domestic</option><option value="commercial">Commercial</option><option value="single_phase">Single Phase</option><option value="three_phase">Three Phase</option></select></div>
            </div>
        </div>

        <div class="space-y-2">
            <div class="text-xs font-bold uppercase text-slate-600">Mandatory KYC &amp; Site Files (Uploaded directly to Cloudflare R2)</div>
            <div class="grid sm:grid-cols-2 gap-3 text-xs">
                <div><label class="font-semibold block mb-1">Aadhaar Front (Image) *</label><input type="file" name="aadhaar_front" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">Aadhaar Back (Image) *</label><input type="file" name="aadhaar_back" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">PAN Front (Image) *</label><input type="file" name="pan_front" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">Cancelled Cheque (Image) *</label><input type="file" name="cancelled_cheque_image" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">Electricity Bill (PDF/Img) *</label><input type="file" name="electricity_bill_pdf" accept=".pdf,image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">Vendor-Customer Agreement (PDF) *</label><input type="file" name="vendor_customer_agreement_pdf" accept=".pdf,image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">Installation Site Image (Geo-Stamped) *</label><input type="file" name="installation_site_image" accept="image/*" required class="w-full border rounded-xl p-1.5"></div>
                <div><label class="font-semibold block mb-1">Dev Done By Sign (Optional Image)</label><input type="file" name="dev_done_by_sign" accept="image/*" class="w-full border rounded-xl p-1.5"></div>
            </div>
        </div>

        <div class="space-y-2">
            <div class="text-xs font-bold uppercase text-slate-600">Ztrack Site Assessment Form Technical Fields (To SQL &amp; Assessment PDF)</div>
            <div class="grid sm:grid-cols-4 gap-3 text-xs">
                <div><label class="font-semibold block mb-1">Date of Dev Done</label><input type="date" name="date_of_dev_done" x-model="installModal.date_of_dev_done" class="w-full border rounded-xl px-3 py-2"></div>
                <div><label class="font-semibold block mb-1">Client Name</label><input type="text" name="client_name" x-model="installModal.client_name" class="w-full border rounded-xl px-3 py-2"></div>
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

        <div class="space-y-2">
            <div class="flex items-center justify-between">
                <label class="text-xs font-semibold">Consumer Digital Signature (Draw below OR upload image) *</label>
                <button type="button" @click="clearSignaturePad()" class="text-xs text-red-600 font-semibold">Clear Signature</button>
            </div>
            <input type="file" name="consumer_signature_image" accept="image/*" class="w-full border rounded-xl p-1.5 text-xs">
            <canvas x-ref="sigCanvas" width="560" height="120" class="w-full border-2 border-dashed border-slate-300 rounded-xl bg-white cursor-crosshair"></canvas>
        </div>

        <button type="submit" class="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm">
            Submit Assessment &amp; Push to Installers &rarr;
        </button>
    </form>
</div>
