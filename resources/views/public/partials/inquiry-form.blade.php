@php
    $normalizedPrefillConnection = match ($prefillConnection ?? old('connection_type', 'residential')) {
        'commercial' => 'commercial',
        'rwa_society' => 'rwa_society',
        default => 'residential',
    };
    $initialConfig = [
        'initialError' => $errors->first() ?: '',
        'submittedLead' => session('submitted_lead'),
        'consumer_name' => old('consumer_name', ''),
        'phone' => old('phone', ''),
        'address' => old('address', ''),
        'city' => old('city', ''),
        'state' => old('state', 'Delhi'),
        'pincode' => old('pincode', ''),
        'whatsapp_location_link' => old('whatsapp_location_link', ''),
        'capacity_kw' => (float) ($prefillKw ?? old('capacity_kw', 3)),
        'panel_capacity_wp' => (int) old('panel_capacity_wp', 550),
        'connection_type' => $normalizedPrefillConnection,
        'system_type' => $prefillSystem ?? old('system_type', 'On-Grid'),
        'property_type' => old('property_type', match ($normalizedPrefillConnection) {
            'commercial' => 'COMMERCIAL',
            'rwa_society' => 'RWA',
            default => 'RESIDENTIAL',
        }),
        'remark' => old('remark', old('remarks', '')),
        'dpdp_consent' => (bool) old('dpdp_consent', false),
    ];
@endphp

<div id="quote-form"
     class="bg-white rounded-3xl border border-[#E2E8F0] shadow-[0_20px_60px_-28px_rgba(15,23,42,0.16)] p-6 sm:p-8 scroll-mt-24"
     x-data='ztrackInquiryForm(@json($initialConfig))'>

    {{-- Confirmation Card --}}
    <template x-if="submittedLead">
        <div class="py-2 space-y-5" role="status" aria-live="polite">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 rounded-2xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center shrink-0">
                    @include('public.partials.icon', ['name' => 'check-circle-2', 'class' => 'w-6 h-6'])
                </div>
                <div>
                    <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]">
                        Inquiry Registered in Live Queue
                    </span>
                    <h3 class="font-display text-xl font-bold text-[#0F172A] mt-2">Thank You, <span x-text="submittedLead.consumer_name"></span></h3>
                    <p class="text-sm text-[#475569] mt-1 leading-relaxed">
                        Your rooftop solar inquiry has been routed directly to our Tele-Sales desk for site survey scheduling.
                    </p>
                </div>
            </div>

            <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#475569]">Lead Reference Number</span>
                    <span class="font-mono text-base font-bold text-[#065F46] tabular-nums px-3 py-1 rounded-xl bg-white border border-[#E2E8F0]"
                          x-text="submittedLead.reference_no || submittedLead.custom_id"></span>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span class="text-[#475569]">Requested Capacity</span>
                    <span class="font-bold text-[#0F172A] tabular-nums" x-text="submittedLead.capacity_kw + ' kW'"></span>
                </div>
                <div class="pt-2 border-t border-[#E2E8F0]">
                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-semibold border"
                          :class="submittedLead.payment_mode === 'post_connection'
                              ? 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]'
                              : 'bg-[#FEF3C7] text-[#92400E] border-[#FDE68A]'">
                        @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4'])
                        <span x-text="submittedLead.payment_mode === 'post_connection'
                            ? 'Eligible for Pay After Connection Plan (Up to 3 kW)'
                            : 'Pre-Payment / Bank Loan Plan Applicable (Above 3 kW)'"></span>
                    </span>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-3 pt-1">
                <a :href="whatsappQuickChatUrl"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-3.5 rounded-xl bg-[#065F46] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition">
                    @include('public.partials.icon', ['name' => 'message-circle', 'class' => 'w-4 h-4'])
                    <span>Chat on WhatsApp</span>
                </a>
                <button type="button"
                        @click="resetForm()"
                        class="px-4 py-3.5 rounded-xl bg-[#FAF9F6] hover:bg-[#F3F4F6] border border-[#E2E8F0] text-[#0F172A] text-sm font-semibold transition">
                    Submit Another Quote
                </button>
            </div>
        </div>
    </template>

    {{-- Spacious Direct Inquiry Form --}}
    <form method="POST"
          action="{{ route('public.inquiry.submit') }}"
          x-show="!submittedLead"
          @submit.prevent="submitInquiry"
          class="space-y-5">
        @csrf
        <input type="hidden" name="source" value="website_form">
        <input type="hidden" name="dpdp_consent_required" value="1">

        {{-- Card Header + Live Payment Callout Pill --}}
        <div class="border-b border-[#E2E8F0] pb-4 space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-xl font-bold tracking-tight text-[#0F172A]">{{ $formTitle ?? 'Book Free Solar Site Survey' }}</h2>
                    <p class="text-xs text-[#475569] mt-0.5">Instant quote &amp; PM Surya Ghar subsidy verification by Ztrack Engineering</p>
                </div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-[11px] font-bold transition"
                      :class="isPayAfterConnection
                          ? 'bg-[#ECFDF5] border-[#A7F3D0] text-[#065F46]'
                          : 'bg-[#FEF3C7] border-[#FDE68A] text-[#92400E]'">
                    @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-3.5 h-3.5 shrink-0'])
                    <span x-text="isPayAfterConnection ? 'Pay After Connection Eligible' : 'Pre-Pay / Bank Loan Plan'"></span>
                </span>
            </div>
        </div>

        <div x-show="quoteLockedNotice" x-cloak class="p-3 rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-semibold flex items-center gap-2">
            @include('public.partials.icon', ['name' => 'check-circle-2', 'class' => 'w-4 h-4 shrink-0'])
            <span>System size pre-filled from the Bill-to-Solar Calculator. Enter your contact &amp; site details below.</span>
        </div>

        <div x-show="errorMsg" x-cloak class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium" role="alert" x-text="errorMsg"></div>

        {{-- System Size Pills & Hardware Selection --}}
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <label for="capacity_kw" class="block text-xs font-bold uppercase tracking-wider text-[#0F172A]">System Size (kW) *</label>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E] text-[11px] font-bold tabular-nums"
                      x-text="(numericCapacity || 0) + ' kW Selected'"></span>
            </div>

            <div class="flex flex-wrap gap-2">
                <template x-for="kw in quickCapacities" :key="kw">
                    <button type="button"
                            @click="selectCapacity(kw)"
                            :class="Number(form.capacity_kw) === kw
                                ? 'bg-[#065F46] text-white border-[#065F46] shadow-sm'
                                : 'bg-[#FAF9F6] text-[#0F172A] border-[#E2E8F0] hover:border-[#065F46] hover:bg-[#ECFDF5]/60'"
                            class="flex-1 min-w-[68px] py-2.5 px-3 rounded-xl border text-xs font-bold transition tabular-nums whitespace-nowrap"
                            x-text="kw === 3 ? '3 kW (FREE in Delhi)' : (kw + ' kW')"></button>
                </template>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label for="capacity_kw" class="block text-[11px] font-medium text-[#475569] mb-1">Custom kW *</label>
                    <input id="capacity_kw"
                           type="number"
                           name="capacity_kw"
                           x-model="form.capacity_kw"
                           step="any"
                           min="0.5"
                           max="1000"
                           required
                           class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3 py-2 text-sm font-semibold text-[#0F172A] tabular-nums focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                </div>
                <div>
                    <label for="panel_capacity_wp" class="block text-[11px] font-medium text-[#475569] mb-1">Panel Module (Wp)</label>
                    <div class="flex rounded-xl border border-[#E2E8F0] bg-white focus-within:border-[#065F46] focus-within:ring-2 focus-within:ring-[#065F46]/15 overflow-hidden transition">
                        <input id="panel_capacity_wp"
                               type="number"
                               name="panel_capacity_wp"
                               list="panel_wp_presets"
                               x-model.number="form.panel_capacity_wp"
                               min="100"
                               max="2000"
                               step="1"
                               inputmode="numeric"
                               placeholder="550"
                               class="w-full px-3 py-2 text-sm font-semibold text-[#0F172A] tabular-nums placeholder:text-[#64748B] outline-none">
                        <span class="inline-flex items-center px-2.5 bg-[#FAF9F6] border-l border-[#E2E8F0] text-[11px] font-semibold text-[#475569]">Wp</span>
                    </div>
                    <datalist id="panel_wp_presets">
                        <option value="540">540 Wp DCR</option>
                        <option value="550">550 Wp Bifacial</option>
                        <option value="580">580 Wp TOPCon</option>
                        <option value="600">600 Wp TOPCon</option>
                    </datalist>
                </div>
                <div>
                    <label for="connection_type" class="block text-[11px] font-medium text-[#475569] mb-1">Connection Type *</label>
                    <select id="connection_type"
                            name="connection_type"
                            x-model="form.connection_type"
                            required
                            class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3 py-2 text-sm text-[#0F172A] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                        <option value="residential">Residential</option>
                        <option value="commercial">Commercial</option>
                        <option value="rwa_society">RWA/Society</option>
                    </select>
                </div>
                <div>
                    <label for="system_type" class="block text-[11px] font-medium text-[#475569] mb-1">Architecture</label>
                    <select id="system_type"
                            name="system_type"
                            x-model="form.system_type"
                            class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3 py-2 text-sm text-[#0F172A] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                        <option value="On-Grid">On-Grid</option>
                        <option value="Hybrid">Hybrid</option>
                        <option value="Off-Grid">Off-Grid</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- Full Name & Phone --}}
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="consumer_name" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Full Name *</label>
                <input id="consumer_name"
                       x-ref="consumerNameInput"
                       type="text"
                       name="consumer_name"
                       autocomplete="name"
                       x-model.trim="form.consumer_name"
                       required
                       placeholder="e.g. Rajesh Kumar Sharma"
                       class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
            </div>
            <div>
                <label for="phone" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Phone *</label>
                <div class="flex rounded-xl border border-[#E2E8F0] bg-white focus-within:border-[#065F46] focus-within:ring-2 focus-within:ring-[#065F46]/15 overflow-hidden transition">
                    <span class="inline-flex items-center px-3 bg-[#FAF9F6] border-r border-[#E2E8F0] text-xs font-semibold text-[#475569] tabular-nums">+91</span>
                    <input id="phone"
                           type="tel"
                           name="phone"
                           autocomplete="tel-national"
                           x-model.trim="form.phone"
                           required
                           inputmode="numeric"
                           maxlength="15"
                           placeholder="98XXXXXXXX"
                           class="w-full px-3 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] outline-none tabular-nums">
                </div>
            </div>
        </div>

        {{-- Pincode, State & Address --}}
        <div class="grid sm:grid-cols-12 gap-4">
            <div class="sm:col-span-3">
                <label for="pincode" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Pincode *</label>
                <input id="pincode"
                       x-ref="pincodeInput"
                       type="text"
                       name="pincode"
                       autocomplete="postal-code"
                       x-model.trim="form.pincode"
                       required
                       inputmode="numeric"
                       pattern="[0-9]{6}"
                       maxlength="6"
                       placeholder="e.g. 110001"
                       class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] tabular-nums placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
            </div>
            <div class="sm:col-span-3">
                <label for="state" class="block text-xs font-semibold text-[#0F172A] mb-1.5">State *</label>
                <select id="state"
                        name="state"
                        x-model="form.state"
                        class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3 py-2.5 text-sm text-[#0F172A] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                    <option value="Delhi">Delhi</option>
                    <option value="UP">Uttar Pradesh</option>
                </select>
            </div>
            <div class="sm:col-span-6">
                <label for="address" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Address *</label>
                <input id="address"
                       type="text"
                       name="address"
                       autocomplete="street-address"
                       x-model.trim="form.address"
                       required
                       placeholder="House No, Mohalla/Colony, District (e.g. Delhi / Sambhal)"
                       class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
            </div>
        </div>

        {{-- Delhi / NCR DISCOM Selector Pills --}}
        <div class="space-y-2">
            <div class="flex items-center justify-between gap-2">
                <span class="block text-xs font-bold uppercase tracking-wider text-[#0F172A]">Select Your Electricity Provider (DISCOM) *</span>
                <span class="text-[11px] font-semibold text-[#065F46]" x-text="selectedDiscom"></span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach (['BSES Rajdhani (BRPL)', 'BSES Yamuna (BYPL)', 'Tata Power-DDL (TPDDL)', 'NDMC / UP DISCOM / Other'] as $discomOption)
                    <button type="button"
                            @click="selectDiscom('{{ $discomOption }}')"
                            :aria-pressed="(selectedDiscom === '{{ $discomOption }}').toString()"
                            :class="selectedDiscom === '{{ $discomOption }}'
                                ? 'bg-[#065F46] text-white border-[#065F46] shadow-sm'
                                : 'bg-[#FAF9F6] text-[#0F172A] border-[#E2E8F0] hover:border-[#065F46] hover:bg-[#ECFDF5]/60'"
                            class="px-3.5 py-2.5 rounded-xl border text-xs font-bold text-left transition flex items-center justify-between gap-2">
                        <span>{{ $discomOption }}</span>
                        <span class="w-2 h-2 rounded-full shrink-0"
                              :class="selectedDiscom === '{{ $discomOption }}' ? 'bg-[#FBBF24]' : 'bg-[#CBD5E1]'"></span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Pin GPS Location --}}
        <div>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                <label for="whatsapp_location_link" class="block text-xs font-semibold text-[#0F172A]">Site Location Link (Google Maps / WhatsApp)</label>
                <button type="button"
                        @click="detectLocation"
                        :disabled="locating"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-xs font-semibold text-[#065F46] hover:bg-[#D1FAE5] disabled:opacity-60 transition">
                    @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-3.5 h-3.5 text-[#065F46]'])
                    <span x-text="locating ? 'Locating GPS...' : 'Pin GPS Location'"></span>
                </button>
            </div>
            <input id="whatsapp_location_link"
                   type="url"
                   name="whatsapp_location_link"
                   x-model.trim="form.whatsapp_location_link"
                   placeholder="https://maps.google.com/?q=..."
                   class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
            <p x-show="locationStatus" x-cloak class="text-[11px] font-medium text-[#065F46] mt-1 tabular-nums" x-text="locationStatus"></p>
        </div>

        {{-- Remark --}}
        <div>
            <label for="remark" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Remark / Additional Notes (Optional)</label>
            <textarea id="remark"
                      name="remark"
                      x-model.trim="form.remark"
                      rows="2"
                      maxlength="2000"
                      placeholder="e.g. Monthly electricity bill Rs. 4,500, RCC flat terrace, preferred call timing"
                      class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition"></textarea>
        </div>

        {{-- Data Collection Notice & Mandatory DPDP Consent Checkbox --}}
        <div class="rounded-xl bg-[#FAF9F6] border border-[#E2E8F0] p-3.5 space-y-2.5">
            <p class="text-[11px] text-[#334155] leading-relaxed">
                <strong class="text-[#0F172A]">Data Collection Notice:</strong> We collect your name, phone, address, pincode, optional GPS pin, and system requirement solely to prepare your solar quote and schedule a free site survey.
            </p>
            <label for="dpdp_consent" class="flex items-start gap-2.5 cursor-pointer select-none pt-1 border-t border-[#E2E8F0]">
                <input id="dpdp_consent"
                       x-ref="dpdpConsentInput"
                       type="checkbox"
                       name="dpdp_consent"
                       value="1"
                       x-model="form.dpdp_consent"
                       required
                       class="mt-0.5 h-4 w-4 rounded border-[#64748B] text-[#065F46] focus:ring-[#065F46]">
                <span class="text-xs text-[#0F172A] leading-relaxed">
                    I agree to the <a href="{{ route('public.terms') }}" class="underline font-semibold text-[#065F46] hover:text-[#047857]">Terms &amp; Conditions</a> and consent to Ztrack Energy collecting and processing my details under the <a href="{{ route('public.privacy') }}" class="underline font-semibold text-[#065F46] hover:text-[#047857]">Privacy Policy</a>.
                </span>
            </label>
        </div>

        <button type="submit"
                :disabled="submitting"
                class="group w-full inline-flex items-center justify-center gap-2 py-3.5 px-6 rounded-xl bg-[#065F46] hover:bg-[#047857] text-white font-bold text-sm shadow-sm transition disabled:opacity-60">
            <span x-show="!submitting">Request Free Site Assessment &amp; Quote</span>
            <span x-show="submitting" x-cloak>Registering Inquiry...</span>
            @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4 transition-transform group-hover:translate-x-0.5'])
        </button>

        <p class="text-[11px] text-[#475569] text-center">
            No spam. Your inquiry routes directly to our Tele-Sales &amp; engineering desk at <span class="font-semibold text-[#0F172A]">Ztrack Energy Private Limited</span>.
        </p>
    </form>
</div>
