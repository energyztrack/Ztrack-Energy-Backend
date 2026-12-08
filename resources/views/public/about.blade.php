@extends('layouts.public')

@section('title', 'About Ztrack Energy Private Limited — Sambhal & Moradabad Solar EPC')
@section('meta_description', 'About Ztrack Energy Private Limited (GSTIN: 09AACCZ6168K1ZN, PM Surya Ghar Vendor ID: SMB25052726). Headquartered in Sambhal, Moradabad with in-house engineers, ops & compliance teams.')
@section('meta_keywords', 'About Ztrack Energy Private Limited, SMB25052726, 09AACCZ6168K1ZN, Sambhal solar company, Moradabad solar EPC vendor')

@section('content')
    {{-- Page Hero --}}
    <section class="bg-[#FAF9F6] border-b border-[#E5E7EB] py-14 lg:py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-12 gap-10 items-center">
                <div class="lg:col-span-7 space-y-4">
                    <div class="inline-flex items-center px-3 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                        Corporate Profile
                    </div>
                    <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-[#111827]">
                        ZTRACK ENERGY PRIVATE LIMITED
                    </h1>
                    <p class="text-base text-[#4B5563] leading-relaxed">
                        Headquartered in Sambhal, Moradabad (Uttar Pradesh), Ztrack Energy Private Limited is an engineering-driven solar EPC company dedicated to making reliable, subsidy-backed rooftop solar accessible to households, farms, schools, and industries across Western UP.
                    </p>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Unlike unorganized aggregators, we execute every project through in-house Tele-Sales advisors, GPS-tracked Field Sales engineers, dedicated Operations inventory managers, certified installation teams, and compliance specialists—tracking every solar panel and inverter serial number in our internal operations platform.
                    </p>
                </div>

                <div class="lg:col-span-5">
                    <div class="rounded-3xl bg-white border border-[#E5E7EB] p-6 shadow-sm space-y-4">
                        <div class="flex items-center gap-3 pb-3 border-b border-[#E5E7EB]">
                            <div class="w-10 h-10 rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#064E3B] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'building-2', 'class' => 'w-5 h-5'])
                            </div>
                            <div>
                                <div class="text-xs font-bold uppercase tracking-wider text-[#4B5563]">Statutory Identity</div>
                                <div class="text-sm font-bold text-[#111827]">Registered Corporate Entity</div>
                            </div>
                        </div>

                        <dl class="space-y-3 text-sm">
                            <div>
                                <dt class="text-xs font-semibold text-[#4B5563]">Legal Entity</dt>
                                <dd class="font-bold text-[#111827] mt-0.5">ZTRACK ENERGY PRIVATE LIMITED</dd>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <dt class="text-xs font-semibold text-[#4B5563]">GSTIN</dt>
                                    <dd class="font-mono font-bold text-[#111827] tabular-nums mt-0.5">09AACCZ6168K1ZN</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold text-[#4B5563]">PM Surya Ghar Code</dt>
                                    <dd class="font-mono font-bold text-[#047857] tabular-nums mt-0.5">SMB25052726</dd>
                                </div>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-[#4B5563]">Registered Office</dt>
                                <dd class="text-[#111827] mt-0.5 leading-relaxed">
                                    H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad, Uttar Pradesh - 244302
                                </dd>
                            </div>
                            <div class="grid sm:grid-cols-2 gap-3 pt-2 border-t border-[#E5E7EB]">
                                <div>
                                    <dt class="text-xs font-semibold text-[#4B5563]">Hotline</dt>
                                    <dd class="mt-0.5"><a href="tel:+919411226000" class="font-semibold text-[#064E3B] hover:underline tabular-nums">+91 9411226000</a></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold text-[#4B5563]">Email</dt>
                                    <dd class="mt-0.5"><a href="mailto:admin@ztrackenergy.com" class="font-semibold text-[#111827] hover:text-[#047857]">admin@ztrackenergy.com</a></dd>
                                </div>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Quality & Safety Standards --}}
    <section class="bg-white py-16 lg:py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl mb-10">
                <div class="text-xs font-bold uppercase tracking-wider text-[#047857]">Quality &amp; Electrical Safety</div>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-[#111827] mt-1.5">
                    Zero-Compromise Engineering Standards
                </h2>
                <p class="text-sm sm:text-base text-[#4B5563] mt-2">
                    Solar plants are 25-year electrical assets. Every Ztrack installation adheres strictly to MNRE, CEA, and UPPCL DISCOM safety norms.
                </p>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <div class="rounded-2xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-3 shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-white border border-[#E5E7EB] text-[#D97706] flex items-center justify-center">
                        @include('public.partials.icon', ['name' => 'zap', 'class' => 'w-5 h-5'])
                    </div>
                    <h3 class="text-base font-bold text-[#111827]">3-Point Chemical Earthing</h3>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Dedicated separate earthing pits for DC module frames, AC inverter chassis, and the lightning arrestor using copper-bonded electrodes and backfill compound.
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-3 shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-white border border-[#E5E7EB] text-[#047857] flex items-center justify-center">
                        @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-5 h-5'])
                    </div>
                    <h3 class="text-base font-bold text-[#111827]">Lightning Arrestor (LA) Protection</h3>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Elevated multi-spike copper lightning arrestor installed above array apex height, bonded directly via insulated down-conductor to an independent earth pit.
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-3 shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-white border border-[#E5E7EB] text-[#064E3B] flex items-center justify-center">
                        @include('public.partials.icon', ['name' => 'cpu', 'class' => 'w-5 h-5'])
                    </div>
                    <h3 class="text-base font-bold text-[#111827]">IP65 ACDB &amp; DCDB Enclosures</h3>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Weatherproof polycarbonate AC and DC distribution boxes fitted with DC fuses, isolators, MCBs, and Type-II Surge Protection Devices (SPD).
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-3 shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-white border border-[#E5E7EB] text-[#D97706] flex items-center justify-center">
                        @include('public.partials.icon', ['name' => 'award', 'class' => 'w-5 h-5'])
                    </div>
                    <h3 class="text-base font-bold text-[#111827]">Strict DCR &amp; ALMM Compliance</h3>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Every residential subsidized installation uses genuine Indian-manufactured DCR cells &amp; modules with verifiable serial barcodes for seamless subsidy approval.
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-3 shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-white border border-[#E5E7EB] text-[#047857] flex items-center justify-center">
                        @include('public.partials.icon', ['name' => 'file-check', 'class' => 'w-5 h-5'])
                    </div>
                    <h3 class="text-base font-bold text-[#111827]">21-Point Photo &amp; Video Sign-Off</h3>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Before handover, installers capture 21 GPS-stamped site photographs, 60-second wiring continuity video, and a 13-point engineering checklist.
                    </p>
                </div>

                <div class="rounded-2xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-3 shadow-sm">
                    <div class="w-10 h-10 rounded-xl bg-white border border-[#E5E7EB] text-[#064E3B] flex items-center justify-center">
                        @include('public.partials.icon', ['name' => 'wrench', 'class' => 'w-5 h-5'])
                    </div>
                    <h3 class="text-base font-bold text-[#111827]">UV-Stabilized DC Cabling &amp; Conduits</h3>
                    <p class="text-sm text-[#4B5563] leading-relaxed">
                        Tinned-copper XLPE solar DC cables routed cleanly inside heavy-duty PVC/GI conduits with MC4 weatherproof crimping—zero loose hanging wires.
                    </p>
                </div>
            </div>

            <div class="mt-12 rounded-3xl border border-[#D1FAE5] bg-[#ECFDF5] p-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-6 shadow-sm">
                <div class="space-y-1.5">
                    <h3 class="text-xl font-bold text-[#111827]">Speak Directly with Our Sambhal Engineering Desk</h3>
                    <p class="text-sm text-[#4B5563]">
                        Visit us at H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad or schedule an engineer to your rooftop.
                    </p>
                </div>
                <div class="flex flex-wrap gap-3 shrink-0">
                    <a href="{{ route('public.contact') }}#quote-form"
                       class="px-6 py-3 rounded-full bg-[#064E3B] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition">
                        Book Free Site Survey
                    </a>
                    <a href="tel:+919411226000"
                       class="px-6 py-3 rounded-full bg-white hover:bg-[#FAF9F6] border border-[#E5E7EB] text-[#111827] text-sm font-semibold shadow-sm transition tabular-nums">
                        +91 9411226000
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
