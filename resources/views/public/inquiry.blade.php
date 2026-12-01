@extends('layouts.portal')

@section('title', 'Ztrack Energy — Solar Rooftop Inquiry')

@section('content')
<div class="min-h-screen bg-gradient-to-br from-slate-900 via-slate-800 to-amber-950 text-white" x-data="publicInquiryForm()">
    <!-- Top Nav -->
    <header class="border-b border-white/10 backdrop-blur-md bg-slate-900/60 sticky top-0 z-30">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-500 text-slate-950 flex items-center justify-center font-black text-xl shadow-lg shadow-amber-500/30">
                    Z
                </div>
                <div>
                    <h1 class="font-bold text-lg tracking-tight text-white">Ztrack Energy</h1>
                    <p class="text-xs text-amber-300/90">PM Surya Ghar &amp; Commercial Solar Partner</p>
                </div>
            </div>
            <a href="{{ route('login') }}" class="px-4 py-2 rounded-lg bg-white/10 hover:bg-white/20 text-sm font-medium transition border border-white/15">
                Staff Portal Login &rarr;
            </a>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-10 grid lg:grid-cols-12 gap-8 items-start">
        <!-- Left Hero -->
        <div class="lg:col-span-5 space-y-6 pt-2">
            <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-300 text-xs font-semibold uppercase tracking-wider">
                Zero-Hassle Solar EPC &amp; Subsidy
            </span>
            <h2 class="text-3xl sm:text-4xl font-extrabold leading-tight">
                Switch to Solar with <span class="text-amber-400">Up to &#8377;1,08,000</span> Combined Subsidy
            </h2>
            <p class="text-slate-300 text-sm sm:text-base leading-relaxed">
                Submit your rooftop details in 60 seconds. Our engineering team conducts a GPS-verified site assessment, handles DISCOM net-metering, installs with serialized warranty tracking, and tracks both Central &amp; State subsidies end-to-end.
            </p>

            <div class="grid sm:grid-cols-2 gap-4 pt-2">
                <div class="rounded-2xl bg-emerald-500/10 border border-emerald-400/30 p-4">
                    <div class="text-emerald-300 font-bold text-sm">Up to 3.00 kW</div>
                    <div class="text-white font-semibold mt-1">Pay After Connection</div>
                    <p class="text-xs text-slate-300 mt-1">Eligible residential rooftops (&le; 3 kW) qualify for post-connection payment terms.</p>
                </div>
                <div class="rounded-2xl bg-amber-500/10 border border-amber-400/30 p-4">
                    <div class="text-amber-300 font-bold text-sm">Above 3.00 kW</div>
                    <div class="text-white font-semibold mt-1">Pre-Payment Plan</div>
                    <p class="text-xs text-slate-300 mt-1">High-capacity residential, commercial &amp; RWA systems (&gt; 3 kW) with custom ROI quote.</p>
                </div>
            </div>
        </div>

        <!-- Inquiry Form Card -->
        <div class="lg:col-span-7 bg-white text-slate-900 rounded-3xl shadow-2xl p-6 sm:p-8">
            <template x-if="submittedLead">
                <div class="text-center py-8 space-y-4">
                    <div class="w-16 h-16 rounded-full bg-emerald-100 text-emerald-600 mx-auto flex items-center justify-center text-3xl font-bold">&#10003;</div>
                    <h3 class="text-2xl font-bold text-slate-900">Inquiry Registered!</h3>
                    <p class="text-slate-600 text-sm">Your Ztrack Reference ID is <span class="font-mono font-bold text-slate-900" x-text="submittedLead.reference_no || submittedLead.custom_id"></span></p>
                    <div class="inline-block px-4 py-2 rounded-xl text-sm font-semibold"
                         :class="submittedLead.payment_mode === 'post_connection' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                         x-text="submittedLead.payment_mode_label"></div>
                    <p class="text-xs text-slate-500">Our Tele-Sales solar advisor will call you shortly with a customized PDF quotation.</p>
                    <div class="pt-4">
                        <button @click="resetForm()" class="px-6 py-2.5 rounded-xl bg-slate-900 text-white font-semibold text-sm hover:bg-slate-800">
                            Submit Another Inquiry
                        </button>
                    </div>
                </div>
            </template>

            <form x-show="!submittedLead" @submit.prevent="submitInquiry" class="space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                    <div>
                        <h3 class="text-xl font-bold text-slate-900">Book Free Solar Site Survey</h3>
                        <p class="text-xs text-slate-500">Instant payment plan check based on your required capacity</p>
                    </div>
                    <span class="px-3 py-1.5 rounded-full text-xs font-bold transition"
                          :class="Number(form.capacity_kw) <= 3 ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-amber-100 text-amber-800 border border-amber-200'">
                        <span x-text="Number(form.capacity_kw) <= 3 ? 'Pay After Connection (<= 3 kW)' : 'Pre-Payment Required (> 3 kW)'"></span>
                    </span>
                </div>

                <div x-show="errorMsg" x-cloak class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm" x-text="errorMsg"></div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                        <input type="text" x-model="form.consumer_name" required placeholder="e.g. Rajesh Kumar"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Mobile Number (WhatsApp) *</label>
                        <input type="tel" x-model="form.phone" required pattern="[0-9]{10,15}" placeholder="10-digit mobile number"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none">
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Capacity (kW) *</label>
                        <input type="number" step="0.5" min="1" max="500" x-model="form.capacity_kw" required
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-semibold focus:ring-2 focus:ring-amber-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Panel Capacity (Wp)</label>
                        <input type="number" step="5" min="100" max="2000" x-model="form.panel_capacity_wp" placeholder="550"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Connection Type *</label>
                        <select x-model="form.connection_type" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                            <option value="domestic">Domestic</option>
                            <option value="commercial">Commercial</option>
                            <option value="single_phase">Single Phase</option>
                            <option value="three_phase">Three Phase</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Property Type *</label>
                        <select x-model="form.property_type" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                            <option value="RESIDENTIAL">Residential</option>
                            <option value="COMMERCIAL">Commercial</option>
                            <option value="RWA">RWA / Society</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">System Type *</label>
                        <select x-model="form.system_type" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                            <option value="On-Grid">On-Grid</option>
                            <option value="Hybrid">Hybrid</option>
                            <option value="Off-Grid">Off-Grid</option>
                        </select>
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">6-Digit Pincode *</label>
                        <input type="text" x-model="form.pincode" required pattern="[0-9]{6}" maxlength="6" placeholder="e.g. 201301"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">State *</label>
                        <select x-model="form.state" class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                            <option value="UP">Uttar Pradesh</option>
                            <option value="Delhi">Delhi NCR</option>
                            <option value="Haryana">Haryana</option>
                            <option value="Rajasthan">Rajasthan</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">City</label>
                        <input type="text" x-model="form.city" placeholder="e.g. Noida"
                               class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Installation Address *</label>
                    <textarea x-model="form.address" rows="2" required placeholder="House/Plot No, Sector/Colony, Landmark"
                              class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:ring-2 focus:ring-amber-500 outline-none"></textarea>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-semibold text-slate-700">WhatsApp Location / Google Maps Pin</label>
                        <button type="button" @click="detectLocation" class="text-xs font-semibold text-amber-600 hover:text-amber-700">
                            &#128205; Use Current GPS
                        </button>
                    </div>
                    <input type="url" x-model="form.whatsapp_location_link" placeholder="https://maps.google.com/?q=..."
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Monthly Electricity Bill / Notes (Optional)</label>
                    <input type="text" x-model="form.remarks" placeholder="e.g. Avg monthly bill Rs. 4,500, 3-phase meter"
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
                </div>

                <button type="submit" :disabled="submitting"
                        class="w-full py-3.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold text-sm shadow-lg shadow-amber-500/25 transition disabled:opacity-60">
                    <span x-show="!submitting">Request Free Site Assessment &amp; Quote &rarr;</span>
                    <span x-show="submitting">Submitting Inquiry...</span>
                </button>
            </form>
        </div>
    </main>
</div>

<script>
function publicInquiryForm() {
    return {
        submitting: false,
        errorMsg: '',
        submittedLead: null,
        form: {
            consumer_name: '',
            phone: '',
            address: '',
            city: '',
            state: 'UP',
            pincode: '',
            whatsapp_location_link: '',
            latitude: null,
            longitude: null,
            capacity_kw: 3,
            panel_capacity_wp: 550,
            connection_type: 'domestic',
            system_type: 'On-Grid',
            property_type: 'RESIDENTIAL',
            source: 'website_form',
            remarks: ''
        },
        detectLocation() {
            if (!navigator.geolocation) {
                this.errorMsg = 'Geolocation is not supported on this browser.';
                return;
            }
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.form.latitude = pos.coords.latitude.toFixed(6);
                    this.form.longitude = pos.coords.longitude.toFixed(6);
                    this.form.whatsapp_location_link = `https://maps.google.com/?q=${this.form.latitude},${this.form.longitude}`;
                },
                () => { this.errorMsg = 'Unable to fetch GPS location. You can paste your WhatsApp/Google Maps URL manually.'; }
            );
        },
        async submitInquiry() {
            this.submitting = true;
            this.errorMsg = '';
            try {
                const res = await fetch('/api/public/inquiry', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify(this.form)
                });
                const json = await res.json();
                if (!res.ok || json.status === false) {
                    const firstErr = json.errors ? Object.values(json.errors).flat()[0] : (json.message || 'Submission failed');
                    this.errorMsg = firstErr;
                    return;
                }
                const payload = json.data || json;
                this.submittedLead = payload.lead;
            } catch (e) {
                this.errorMsg = 'Network error. Please try again.';
            } finally {
                this.submitting = false;
            }
        },
        resetForm() {
            this.submittedLead = null;
            this.form.consumer_name = '';
            this.form.phone = '';
            this.form.address = '';
            this.form.pincode = '';
            this.form.remarks = '';
        }
    };
}
</script>
@endsection
