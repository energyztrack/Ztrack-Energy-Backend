    <!-- Interactive Bill-to-Solar Savings Calculator -->
    <section id="calculator-section" class="bg-[#FAF9F6] py-16 sm:py-20 lg:py-24 border-b border-[#E2E8F0] scroll-mt-24" x-data="ztrackSubsidyCalculator()">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="rounded-3xl bg-white border border-[#E2E8F0] p-6 sm:p-10 lg:p-12 shadow-[0_18px_50px_-28px_rgba(15,23,42,0.16)] space-y-8">
                <!-- Header + Segment Toggle -->
                <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
                    <div class="max-w-2xl space-y-3">
                        <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E] text-xs font-bold tracking-wide uppercase">
                            @include('public.partials.icon', ['name' => 'sliders', 'class' => 'w-3.5 h-3.5 text-[#D97706]'])
                            <span>Interactive Bill-to-Solar Savings Calculator</span>
                        </span>
                        <h2 class="font-display text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                            Size Your Rooftop Plant From Your Monthly Bill
                        </h2>
                        <p class="text-sm sm:text-base text-[#475569] leading-relaxed">
                            Slide between <span class="font-semibold text-[#0F172A] tabular-nums">&#8377;1,500</span> and <span class="font-semibold text-[#0F172A] tabular-nums">&#8377;15,000+</span> monthly electricity spend to preview your recommended capacity, subsidy, and payment eligibility.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 self-start lg:self-auto">
                        <!-- State / Region Switcher -->
                        <div class="inline-flex p-1 rounded-full bg-[#FAF9F6] border border-[#E2E8F0]">
                            <button type="button"
                                    @click="region = 'delhi'"
                                    :class="region === 'delhi' ? 'bg-[#0F172A] text-white shadow-sm' : 'text-[#475569] hover:text-[#0F172A]'"
                                    class="px-3.5 py-2 rounded-full text-xs font-semibold transition tabular-nums">
                                Delhi (&#8377;1,56,000)
                            </button>
                            <button type="button"
                                    @click="region = 'up'"
                                    :class="region === 'up' ? 'bg-[#0F172A] text-white shadow-sm' : 'text-[#475569] hover:text-[#0F172A]'"
                                    class="px-3.5 py-2 rounded-full text-xs font-semibold transition tabular-nums">
                                UP (&#8377;1,08,000)
                            </button>
                        </div>

                        <!-- Segment Toggle -->
                        <div class="inline-flex p-1 rounded-full bg-[#FAF9F6] border border-[#E2E8F0]">
                            <button type="button"
                                    @click="segment = 'residential'"
                                    :class="segment === 'residential' ? 'bg-[#065F46] text-white shadow-sm' : 'text-[#475569] hover:text-[#0F172A]'"
                                    class="px-4 py-2 rounded-full text-xs font-semibold transition">
                                Residential (With Subsidy)
                            </button>
                            <button type="button"
                                    @click="segment = 'commercial'"
                                    :class="segment === 'commercial' ? 'bg-[#065F46] text-white shadow-sm' : 'text-[#475569] hover:text-[#0F172A]'"
                                    class="px-4 py-2 rounded-full text-xs font-semibold transition">
                                Commercial / Industrial
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Tactile Range Slider Container -->
                <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-5 sm:p-6 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <label for="calc_bill_slider" class="text-xs font-bold uppercase tracking-wider text-[#475569]">
                                Average Monthly Electricity Bill
                            </label>
                            <div class="text-xs text-[#475569] mt-1">
                                Offset benchmark calculated at &#8377;<span class="tabular-nums font-semibold text-[#0F172A]" x-text="tariffPerUnit"></span>/unit
                            </div>
                        </div>
                        <div class="inline-flex items-baseline gap-1.5 px-4 py-2 rounded-2xl bg-white border border-[#E2E8F0] shadow-sm self-start sm:self-auto">
                            <span class="font-display text-2xl sm:text-3xl font-extrabold text-[#065F46] tabular-nums">
                                &#8377;<span x-text="formatInr(monthlyBill)"></span><span x-show="Number(monthlyBill) >= 15000" x-cloak>+</span>
                            </span>
                            <span class="text-xs font-semibold text-[#047857]">/ month</span>
                        </div>
                    </div>

                    <input id="calc_bill_slider"
                           type="range"
                           min="1500"
                           max="15000"
                           step="500"
                           x-model.number="monthlyBill"
                           :style="`background: linear-gradient(to right, #065F46 ${sliderPercent}%, #D1FAE5 ${sliderPercent}%)`"
                           class="solar-slider">

                    <div class="flex justify-between w-full text-[11px] font-semibold text-[#475569] tabular-nums -mt-1">
                        <span>&#8377;1,500</span>
                        <span>&#8377;5,000</span>
                        <span>&#8377;10,000</span>
                        <span>&#8377;15,000+</span>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-[#E2E8F0]">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-[#475569]">Quick Bill Presets</span>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-for="preset in quickBillPresets" :key="preset">
                                <button type="button"
                                        @click="monthlyBill = preset"
                                        :class="Number(monthlyBill) === preset
                                            ? 'bg-[#065F46] text-white border-[#065F46]'
                                            : 'bg-white text-[#0F172A] border-[#E2E8F0] hover:border-[#065F46]'"
                                        class="px-3.5 py-1.5 rounded-full border text-xs font-semibold transition tabular-nums"
                                        x-text="preset === 15000 ? '₹15,000+' : '₹' + formatInr(preset)"></button>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- 4 Architectural Metric Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                    <!-- Metric 1: Recommended System Size -->
                    <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-5 flex flex-col justify-between space-y-3 transition hover:border-[#065F46]/40">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#475569]">Recommended System Size</span>
                            <span class="w-8 h-8 rounded-xl bg-[#FEF3C7] text-[#D97706] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'sun', 'class' => 'w-4 h-4'])
                            </span>
                        </div>
                        <div class="font-display text-3xl font-extrabold text-[#0F172A] tabular-nums">
                            <span x-text="recommendedKw"></span> <span class="text-lg font-bold text-[#065F46]">kW</span>
                        </div>
                        <div class="text-xs text-[#475569] tabular-nums">
                            <span x-text="monthlyUnits + ' kWh/mo'"></span> &bull; <span x-text="'~' + roofSpaceSqFt + ' sq. ft. roof'"></span>
                        </div>
                    </div>

                    <!-- Metric 2: Total Govt. Subsidy -->
                    <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-5 flex flex-col justify-between space-y-3 transition hover:border-[#065F46]/40">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#475569]">Total Govt. Subsidy</span>
                            <span class="w-8 h-8 rounded-xl bg-[#ECFDF5] text-[#065F46] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4'])
                            </span>
                        </div>
                        <div class="font-display text-3xl font-extrabold tabular-nums"
                             :class="totalSubsidy > 0 ? 'text-[#065F46]' : 'text-[#475569]'">
                            &#8377;<span x-text="formatInr(totalSubsidy)"></span>
                        </div>
                        <div class="text-xs text-[#475569] tabular-nums"
                             x-text="segment === 'residential'
                                ? (region === 'delhi'
                                    ? ('Central ₹' + formatInr(centralSubsidy) + ' + Delhi ₹' + formatInr(stateSubsidy))
                                    : ('Central ₹' + formatInr(centralSubsidy) + ' + UP ₹' + formatInr(stateSubsidy)))
                                : '40% Accelerated Depreciation eligible'"></div>
                    </div>

                    <!-- Metric 3: Estimated Monthly Savings -->
                    <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-5 flex flex-col justify-between space-y-3 transition hover:border-[#065F46]/40">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#475569]">Estimated Monthly Savings</span>
                            <span class="w-8 h-8 rounded-xl bg-[#ECFDF5] text-[#065F46] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'trending-up', 'class' => 'w-4 h-4'])
                            </span>
                        </div>
                        <div class="font-display text-3xl font-extrabold text-[#065F46] tabular-nums">
                            &#8377;<span x-text="formatInr(monthlySavings)"></span>
                        </div>
                        <div class="text-xs text-[#475569] tabular-nums">
                            ~&#8377;<span x-text="formatInr(annualSavings)"></span> annual electricity savings
                        </div>
                    </div>

                    <!-- Metric 4: Payment Plan Eligibility -->
                    <div class="rounded-2xl border p-5 flex flex-col justify-between space-y-3 transition"
                         :class="isPayAfterConnection
                             ? 'bg-[#ECFDF5]/70 border-[#A7F3D0]'
                             : 'bg-[#FFFBEB]/80 border-[#FDE68A]'">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#475569]">Payment Plan Eligibility</span>
                            <span class="w-8 h-8 rounded-xl flex items-center justify-center"
                                  :class="isPayAfterConnection ? 'bg-white text-[#065F46]' : 'bg-white text-[#D97706]'">
                                @include('public.partials.icon', ['name' => 'check-circle-2', 'class' => 'w-4 h-4'])
                            </span>
                        </div>
                        <div class="font-display text-lg sm:text-xl font-extrabold leading-snug"
                             :class="isPayAfterConnection ? 'text-[#065F46]' : 'text-[#92400E]'"
                             x-text="isPayAfterConnection
                                ? 'Pay After Connection'
                                : (segment === 'commercial' ? 'Commercial Finance' : 'Pre-Pay / Solar Loan')"></div>
                        <div class="text-xs text-[#475569] tabular-nums">
                            Net Est. &#8377;<span class="font-semibold text-[#0F172A]" x-text="formatInr(netEffectiveCost)"></span> &bull; ~<span x-text="paybackYears"></span> yr payback
                        </div>
                    </div>
                </div>

                <!-- Bottom Action Strip -->
                <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4 pt-2 border-t border-[#E2E8F0]">
                    <div class="inline-flex items-center gap-2.5 text-xs sm:text-sm font-medium text-[#475569]">
                        <span class="w-2 h-2 rounded-full shrink-0" :class="isPayAfterConnection ? 'bg-[#065F46]' : 'bg-[#F59E0B]'"></span>
                        <span x-text="isPayAfterConnection
                            ? 'Your ' + recommendedKw + ' kW residential configuration qualifies for Pay After Connection terms.'
                            : (segment === 'commercial' ? 'Commercial 3-phase engineering & 40% depreciation schedule included.' : 'Systems above 3 kW qualify for JanSamarth low-interest PSU solar financing.')"></span>
                    </div>

                    <button type="button"
                            @click="lockQuote()"
                            class="group inline-flex items-center justify-center gap-2.5 px-7 py-3.5 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-sm font-bold shadow-sm transition shrink-0">
                        <span>Continue With This System Size</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4 transition-transform duration-200 group-hover:translate-x-0.5'])
                    </button>
                </div>
            </div>
        </div>
    </section>
