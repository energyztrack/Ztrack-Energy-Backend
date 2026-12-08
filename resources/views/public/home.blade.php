@extends('layouts.public')

@section('title', 'Ztrack Energy')
@section('meta_description', 'Get FREE 3kW Rooftop Solar Installation in Delhi under PM Surya Ghar & Delhi Solar Policy. Claim Central + Delhi State Govt. subsidy with Pay After Connection.')
@section('meta_keywords', 'FREE 3kW Solar Installation in Delhi, New Delhi, South Delhi, Dwarka, Rohini, Janakpuri, East Delhi, Ghaziabad, Noida, Delhi NCR, BSES Rajdhani, BSES Yamuna, Tata Power-DDL, Central + Delhi State Solar Subsidy, PM Surya Ghar Muft Bijli Yojana, Ztrack Energy')
@section('canonical_url', url('/'))

@php
    $faqs = [
        [
            'How is 3 kW solar installation free in Delhi?',
            'Under the combined PM Surya Ghar Muft Bijli Yojana and Delhi Solar Policy, residential consumers in Delhi receive ₹78,000 in Central Govt. DBT subsidy plus ₹78,000 in Delhi State Govt. capital subsidy (₹26,000/kW up to 3 kW)—a total combined subsidy of ₹1,56,000 that makes 3 kW DCR rooftop solar installation in Delhi FREE with Pay After Connection terms.',
        ],
        [
            'How much Central and Delhi State subsidy do I get for 3 kW?',
            'For a residential rooftop solar system in Delhi, Central Govt. PM Surya Ghar provides ₹30,000 for 1 kW, ₹60,000 for 2 kW, and ₹78,000 (fixed cap) for 3 kW & above. Over this, Delhi State Govt. provides ₹26,000/kW up to 3 kW (₹26,000 for 1 kW, ₹52,000 for 2 kW, and ₹78,000 fixed cap for 3 kW & above)—bringing the total combined Delhi subsidy to ₹1,56,000 (₹78,000 Central + ₹78,000 State), making 3 kW solar installation in Delhi FREE. UP UPNEDA consumers receive up to ₹1,08,000 (₹78,000 Central + ₹30,000 State).',
        ],
        [
            'Does Ztrack handle BSES and Tata Power-DDL net metering?',
            'Yes. Ztrack Energy manages end-to-end PM Surya Ghar National Portal registration, Delhi DISCOM technical feasibility, and bidirectional net-metering across BSES Rajdhani (BRPL), BSES Yamuna (BYPL), Tata Power-DDL (TPDDL), and NDMC—plus PVVNL / DVVNL / MVVNL in Noida, Ghaziabad, Sambhal, and Moradabad.',
        ],
        [
            'How does the Pay After Connection plan work for up to 3 kW?',
            'For eligible residential systems up to 3 kW across New Delhi, South Delhi, Dwarka, Rohini, Janakpuri, East Delhi, and Delhi NCR, Ztrack Energy offers Pay After Connection terms with zero upfront risk while our engineers complete installation, DISCOM net-metering, and system commissioning.',
        ],
        [
            'How much roof space is required and will installation damage my terrace?',
            'A 3 kW rooftop plant needs roughly 275 to 300 sq. ft. of shadow-free terrace. We use chemical anchor fasteners sealed with waterproof compounds, or build an 8-foot elevated HDGI pergola so your roof remains 100% usable.',
        ],
        [
            'How long do installation and DISCOM net-metering take?',
            'Physical rooftop installation is completed cleanly within 2 days. Our documentation desk then coordinates BSES Rajdhani, BSES Yamuna, Tata Power-DDL, or UP DISCOM technical inspection, bidirectional net-meter installation, and direct bank DBT subsidy release.',
        ],
        [
            'Do I still get power during grid outages, or can I finance with a solar loan?',
            'Standard On-Grid systems export surplus power to the grid and lower your bill to zero via net-metering. For areas needing backup, choose our Smart Hybrid LFP system. Our financing desk also arranges JanSamarth / PSU bank solar loans with minimal paperwork.',
        ],
    ];

    $homeFaqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(
            fn ($item) => [
                '@type' => 'Question',
                'name' => $item[0],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item[1],
                ],
            ],
            $faqs
        ),
    ];
@endphp

@push('structured_data')
<script type="application/ld+json">{!! json_encode($homeFaqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
    {{-- 1. Full-Bleed Architectural Solar Hero (Form-Free Above the Fold) --}}
    <section class="relative min-h-[580px] lg:min-h-[calc(100vh-72px)] lg:max-h-[780px] flex flex-col justify-between overflow-hidden bg-[#0F172A] border-b border-[#E2E8F0]">
        {{-- Full-Bleed Sunlit Rooftop Solar Photography --}}
        @include('public.partials.picture', [
            'src' => 'images/solar/residential-rooftop.jpg',
            'alt' => 'Architectural rooftop bifacial solar installation engineered by Ztrack Energy',
            'width' => 1920,
            'height' => 1080,
            'fetchpriority' => 'high',
            'decoding' => 'async',
            'class' => 'absolute inset-0 w-full h-full object-cover object-center',
        ])

        {{-- Calibrated Warm Slate + Sunlit Glass Lighting Scrim --}}
        <div class="absolute inset-0 pointer-events-none"
             style="background: linear-gradient(96deg, rgba(15, 23, 42, 0.92) 0%, rgba(15, 23, 42, 0.80) 48%, rgba(15, 23, 42, 0.42) 78%, rgba(15, 23, 42, 0.24) 100%), linear-gradient(180deg, rgba(15, 23, 42, 0.42) 0%, rgba(15, 23, 42, 0.14) 45%, rgba(15, 23, 42, 0.78) 100%), radial-gradient(circle at 84% 18%, rgba(245, 158, 11, 0.20), transparent 46%);"
             aria-hidden="true"></div>

        {{-- Crisp 1px Architectural Perimeter Framing --}}
        <div class="pointer-events-none absolute inset-3 sm:inset-5 rounded-2xl border border-[#FAF9F6]/20" aria-hidden="true"></div>

        {{-- Hero Editorial Composition --}}
        <div class="relative z-10 max-w-7xl mx-auto w-full px-6 sm:px-8 lg:px-10 pt-10 sm:pt-12 lg:pt-14 pb-6 sm:pb-8 flex-1 flex flex-col justify-between gap-6 lg:gap-8">
            {{-- Top Editorial Copy & Actions --}}
            <div class="max-w-4xl space-y-5 sm:space-y-6 my-auto ztrack-reveal">
                {{-- Refined Eyebrow Pill --}}
                <div class="inline-flex items-center gap-2.5 px-4 py-2 rounded-full bg-[#FAF9F6]/95 backdrop-blur-md border border-[#F59E0B]/40 text-[11px] sm:text-xs font-bold tracking-[0.12em] uppercase text-[#0F172A] shadow-sm">
                    @include('public.partials.icon', ['name' => 'sun', 'class' => 'w-4 h-4 text-[#F59E0B]'])
                    <span>PM SURYA GHAR + DELHI SOLAR POLICY APPROVED VENDOR</span>
                </div>

                {{-- Monumental Display Headline --}}
                <div class="space-y-4">
                    <h1 class="font-display text-3xl sm:text-5xl lg:text-[50px] font-extrabold tracking-[-0.03em] text-[#FAF9F6] leading-[1.08]">
                        Get <span class="text-[#FBBF24]">FREE 3 kW Rooftop Solar Installation in Delhi</span> with Central &amp; Delhi State Govt. Subsidy.
                    </h1>

                    <p class="text-base sm:text-lg text-[#FAF9F6]/95 leading-relaxed max-w-2xl font-normal">
                        Install a <strong class="font-semibold text-white">3 kW DCR Rooftop Solar System</strong> in Delhi <strong class="font-semibold text-[#FBBF24]">FREE</strong>&mdash;combining <strong class="font-semibold text-white tabular-nums">&#8377;1,56,000</strong> Total Govt. Subsidy (&#8377;78,000 Central PM Surya Ghar + &#8377;78,000 Delhi State Govt.) and Pay After Connection.
                    </p>
                </div>

                {{-- Two Clean Smooth-Scroll Action Buttons --}}
                <div class="flex flex-wrap items-center gap-3.5 sm:gap-4 pt-1 ztrack-reveal ztrack-reveal-delay-1">
                    <a href="#quote-section"
                       class="group inline-flex items-center gap-2.5 px-7 py-3.5 sm:py-4 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-sm sm:text-base font-bold border border-[#34D399]/40 shadow-[0_14px_34px_-12px_rgba(6,95,70,0.75)] transition-all duration-200 hover:-translate-y-0.5">
                        <span>Get FREE 3 kW Delhi Quote</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4 transition-transform duration-200 group-hover:translate-x-0.5'])
                    </a>

                    <a href="#calculator-section"
                       class="inline-flex items-center gap-2.5 px-7 py-3.5 sm:py-4 rounded-full bg-[#0F172A]/45 hover:bg-[#0F172A]/65 backdrop-blur-md border border-[#FAF9F6]/50 text-[#FAF9F6] text-sm sm:text-base font-semibold transition-all duration-200 hover:-translate-y-0.5">
                        @include('public.partials.icon', ['name' => 'sliders', 'class' => 'w-4 h-4 text-[#FBBF24]'])
                        <span>Calculate Dual Subsidy</span>
                    </a>
                </div>
            </div>

            {{-- Floating Bottom Architectural Stat Bar (3 Clean Glass/Ivory Cards) --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 sm:gap-4 pt-1 ztrack-reveal ztrack-reveal-delay-2">
                <div class="rounded-2xl bg-[#FAF9F6]/95 backdrop-blur-md border border-[#E2E8F0] p-4 shadow-[0_18px_45px_-20px_rgba(15,23,42,0.45)] flex items-center gap-3.5">
                    <span class="w-10 h-10 rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center shrink-0">
                        @include('public.partials.icon', ['name' => 'sun', 'class' => 'w-5 h-5'])
                    </span>
                    <div>
                        <div class="font-display text-sm sm:text-base font-extrabold tracking-tight text-[#0F172A] tabular-nums">
                            FREE 3 kW INSTALLATION
                        </div>
                        <div class="text-xs sm:text-sm text-[#475569] mt-0.5 tabular-nums">
                            &#8377;0 Net Cost in Delhi via Central + State Subsidy
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl bg-[#FAF9F6]/95 backdrop-blur-md border border-[#E2E8F0] p-4 shadow-[0_18px_45px_-20px_rgba(15,23,42,0.45)] flex items-center gap-3.5">
                    <span class="w-10 h-10 rounded-xl bg-[#FEF3C7] border border-[#FDE68A] text-[#D97706] flex items-center justify-center shrink-0">
                        @include('public.partials.icon', ['name' => 'award', 'class' => 'w-5 h-5'])
                    </span>
                    <div>
                        <div class="font-display text-sm sm:text-base font-extrabold tracking-tight text-[#0F172A]">
                            DUAL GOVT. SUBSIDY
                        </div>
                        <div class="text-xs sm:text-sm text-[#475569] mt-0.5 tabular-nums">
                            &#8377;78,000 Central + &#8377;78,000 Delhi State = &#8377;1,56,000
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl bg-[#FAF9F6]/95 backdrop-blur-md border border-[#E2E8F0] p-4 shadow-[0_18px_45px_-20px_rgba(15,23,42,0.45)] flex items-center gap-3.5">
                    <span class="w-10 h-10 rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center shrink-0">
                        @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-5 h-5'])
                    </span>
                    <div>
                        <div class="font-display text-sm sm:text-base font-extrabold tracking-tight text-[#0F172A]">
                            PAY AFTER CONNECTION
                        </div>
                        <div class="text-xs sm:text-sm text-[#475569] mt-0.5 tabular-nums">
                            Zero Upfront Risk on Systems Up to 3 kW
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 1B. Dedicated "How FREE 3 kW Solar Works in Delhi" 3-Step Visual Band --}}
    <section id="delhi-free-3kw" class="bg-white py-14 sm:py-16 lg:py-20 border-b border-[#E2E8F0]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                <div class="max-w-2xl space-y-2.5">
                    <span class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-bold uppercase tracking-wide">
                        @include('public.partials.icon', ['name' => 'zap', 'class' => 'w-3.5 h-3.5'])
                        <span>Delhi Solar Policy + PM Surya Ghar</span>
                    </span>
                    <h2 class="font-display text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                        How FREE 3 kW Solar Works in Delhi
                    </h2>
                    <p class="text-sm sm:text-base text-[#475569] leading-relaxed">
                        Combine <strong class="text-[#0F172A] tabular-nums">&#8377;78,000</strong> Central PM Surya Ghar DBT and <strong class="text-[#0F172A] tabular-nums">&#8377;78,000</strong> Delhi State Govt. capital subsidy (<strong class="text-[#065F46] tabular-nums">&#8377;1,56,000 total</strong>) to make your 3 kW rooftop solar installation in Delhi FREE.
                    </p>
                </div>
                <a href="#quote-section"
                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-xs sm:text-sm font-bold shadow-sm transition self-start md:self-auto shrink-0">
                    <span>Claim 3 kW Delhi Subsidy</span>
                    @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                </a>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <article class="rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 sm:p-7 flex flex-col justify-between space-y-5 transition hover:border-[#065F46]/40 hover:shadow-md">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#065F46] text-white font-mono text-xs font-bold">STEP 01</span>
                            <span class="px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-extrabold tabular-nums">
                                &#8377;78,000 DBT
                            </span>
                        </div>
                        <h3 class="font-display text-lg sm:text-xl font-bold text-[#0F172A]">
                            Central Govt. Subsidy (MNRE / PM Surya Ghar)
                        </h3>
                        <p class="text-sm text-[#475569] leading-relaxed">
                            Receive <strong class="text-[#0F172A] tabular-nums">&#8377;78,000</strong> direct DBT bank transfer for a 3 kW residential system (<span class="tabular-nums">&#8377;30,000</span> for 1 kW, <span class="tabular-nums">&#8377;60,000</span> for 2 kW, <span class="tabular-nums">&#8377;78,000</span> for 3 kW &amp; above).
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E2E8F0] flex items-center gap-2 text-xs font-semibold text-[#065F46]">
                        @include('public.partials.icon', ['name' => 'landmark', 'class' => 'w-4 h-4 shrink-0'])
                        <span>Direct MNRE Portal Vendor ID: SMB25052726</span>
                    </div>
                </article>

                <article class="rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 sm:p-7 flex flex-col justify-between space-y-5 transition hover:border-[#065F46]/40 hover:shadow-md">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#D97706] text-white font-mono text-xs font-bold">STEP 02</span>
                            <span class="px-3 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E] text-xs font-extrabold tabular-nums">
                                &#8377;78,000 State Subsidy
                            </span>
                        </div>
                        <h3 class="font-display text-lg sm:text-xl font-bold text-[#0F172A]">
                            Delhi State Govt. Subsidy (Delhi Solar Policy)
                        </h3>
                        <p class="text-sm text-[#475569] leading-relaxed">
                            Receive <strong class="text-[#0F172A] tabular-nums">&#8377;78,000</strong> Delhi State Govt. capital subsidy at <span class="tabular-nums font-semibold text-[#0F172A]">&#8377;26,000/kW</span> up to 3 kW (<span class="tabular-nums">&#8377;26,000</span> for 1 kW, <span class="tabular-nums">&#8377;52,000</span> for 2 kW, <span class="tabular-nums">&#8377;78,000</span> fixed cap for 3 kW &amp; above).
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#E2E8F0] flex items-center gap-2 text-xs font-semibold text-[#92400E]">
                        @include('public.partials.icon', ['name' => 'trending-up', 'class' => 'w-4 h-4 shrink-0'])
                        <span>Combined &#8377;1,56,000 Subsidy &mdash; FREE 3 kW in Delhi</span>
                    </div>
                </article>

                <article class="rounded-3xl bg-[#ECFDF5]/60 border border-[#A7F3D0] p-6 sm:p-7 flex flex-col justify-between space-y-5 transition hover:border-[#065F46] hover:shadow-md">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#0F172A] text-white font-mono text-xs font-bold">STEP 03</span>
                            <span class="px-3 py-1 rounded-full bg-white border border-[#A7F3D0] text-[#065F46] text-xs font-extrabold">
                                Pay After Connection
                            </span>
                        </div>
                        <h3 class="font-display text-lg sm:text-xl font-bold text-[#0F172A]">
                            Ztrack Turnkey Execution (Pay After Connection)
                        </h3>
                        <p class="text-sm text-[#475569] leading-relaxed">
                            Free Delhi home roof survey, DISCOM net-metering (<strong class="text-[#0F172A]">BSES Rajdhani</strong>, <strong class="text-[#0F172A]">BSES Yamuna</strong>, <strong class="text-[#0F172A]">Tata Power-DDL</strong>), ALMM DCR Bifacial panels, and neat 2-day installation.
                        </p>
                    </div>
                    <div class="pt-3 border-t border-[#A7F3D0] flex items-center gap-2 text-xs font-semibold text-[#065F46]">
                        @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4 shrink-0'])
                        <span>Zero upfront risk across New Delhi &amp; Delhi NCR</span>
                    </div>
                </article>
            </div>
        </div>
    </section>

@include('public.partials.calculator')

    {{-- 3. Section 2 — Why Homeowners & Societies Choose Ztrack (Asymmetric Bento Grid) --}}
    <section id="subsidy-guide" class="bg-white py-16 sm:py-20 lg:py-24 border-b border-[#E2E8F0] scroll-mt-24">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-12">
                <div class="max-w-2xl space-y-2.5">
                    <span class="inline-flex items-center px-3.5 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E] text-xs font-bold uppercase tracking-wide">
                        Engineering &amp; Subsidy Advantage
                    </span>
                    <h2 class="font-display text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                        Why Homeowners &amp; Societies Choose Ztrack
                    </h2>
                    <p class="text-sm sm:text-base text-[#475569] leading-relaxed">
                        Built for 25 years of Delhi NCR &amp; Uttar Pradesh heat, monsoon, and grid conditions with complete hardware traceability.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4 shrink-0">
                    <a href="{{ route('public.projects') }}"
                       class="inline-flex items-center gap-2 text-sm font-semibold text-[#475569] hover:text-[#0F172A] transition">
                        <span>View Projects</span>
                    </a>
                    <a href="{{ route('public.services') }}"
                       class="inline-flex items-center gap-2 text-sm font-bold text-[#065F46] hover:text-[#047857] transition">
                        <span>Explore All EPC Services</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                    </a>
                </div>
            </div>

            {{-- Asymmetric 12-Column Editorial Bento Grid --}}
            <div class="grid grid-cols-1 md:grid-cols-12 gap-6">
                {{-- Bento 1 (7 Cols): DCR Bifacial Solar Modules --}}
                <article class="md:col-span-7 rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] overflow-hidden flex flex-col justify-between transition duration-300 hover:border-[#065F46]/40 hover:shadow-md">
                    <div class="p-6 sm:p-8 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-[#FEF3C7] border border-[#FDE68A] text-[#D97706] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'award', 'class' => 'w-5 h-5'])
                            </div>
                            <span class="px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-[#92400E] text-xs font-bold tabular-nums">
                                540 Wp – 580 Wp ALMM Certified
                            </span>
                        </div>
                        <h3 class="font-display text-xl sm:text-2xl font-bold text-[#0F172A]">DCR Bifacial Solar Modules</h3>
                        <p class="text-sm sm:text-base text-[#475569] leading-relaxed">
                            100% MNRE &amp; ALMM Domestic Content Requirement bifacial modules that harvest sunlight from both front and terrace-reflected rear surfaces, backed by barcode serial tracking and a 25-year performance warranty.
                        </p>
                    </div>
                    <div class="px-6 sm:px-8 pb-6 sm:pb-8">
                        <div class="rounded-2xl overflow-hidden border border-[#E2E8F0] bg-white">
                            @include('public.partials.picture', [
                                'src' => 'images/solar/engineering-inspection.jpg',
                                'alt' => 'Ztrack Energy engineers inspecting DCR bifacial rooftop solar array',
                                'width' => 1280,
                                'height' => 720,
                                'loading' => 'lazy',
                                'decoding' => 'async',
                                'class' => 'w-full h-56 object-cover',
                            ])
                        </div>
                    </div>
                </article>

                {{-- Bento 2 (5 Cols): Complete DISCOM Net-Metering & Subsidy Disbursal --}}
                <article class="md:col-span-5 rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 sm:p-8 flex flex-col justify-between space-y-6 transition duration-300 hover:border-[#065F46]/40 hover:shadow-md">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'file-check', 'class' => 'w-5 h-5'])
                            </div>
                            <span class="px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-[#065F46] text-xs font-bold">
                                BSES / TPDDL / PVVNL / DVVNL
                            </span>
                        </div>
                        <h3 class="font-display text-xl sm:text-2xl font-bold text-[#0F172A]">Complete DISCOM Net-Metering &amp; Subsidy Disbursal</h3>
                        <p class="text-sm text-[#475569] leading-relaxed">
                            Our compliance team manages PM Surya Ghar National Portal registration, Delhi State &amp; UPNEDA subsidy filing, technical feasibility, bidirectional net-meter installation, and direct bank DBT release.
                        </p>
                    </div>

                    {{-- Mini Delhi & UP Subsidy Guide Ledger --}}
                    <div class="rounded-2xl bg-white border border-[#E2E8F0] p-5 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-[#065F46]">Delhi &amp; UP Subsidy Schedule (DBT)</span>
                            <span class="text-[10px] font-semibold text-[#475569] tabular-nums">Central + State</span>
                        </div>
                        <div class="space-y-2 text-xs">
                            <div class="grid grid-cols-3 gap-2 pb-1.5 border-b border-[#E2E8F0] text-[10px] font-bold uppercase tracking-wider text-[#475569]">
                                <span>Capacity</span>
                                <span class="text-right text-[#065F46]">Delhi Total</span>
                                <span class="text-right">UP Total</span>
                            </div>
                            <div class="grid grid-cols-3 gap-2 py-1 border-b border-[#E2E8F0] tabular-nums items-center">
                                <span class="font-medium text-[#0F172A]">1 kW</span>
                                <div class="text-right"><strong class="text-[#065F46]">&#8377;56,000</strong> <span class="block text-[10px] text-[#475569]">(&#8377;30k + &#8377;26k)</span></div>
                                <div class="text-right"><strong class="text-[#0F172A]">&#8377;45,000</strong> <span class="block text-[10px] text-[#475569]">(&#8377;30k + &#8377;15k)</span></div>
                            </div>
                            <div class="grid grid-cols-3 gap-2 py-1 border-b border-[#E2E8F0] tabular-nums items-center">
                                <span class="font-medium text-[#0F172A]">2 kW</span>
                                <div class="text-right"><strong class="text-[#065F46]">&#8377;1,12,000</strong> <span class="block text-[10px] text-[#475569]">(&#8377;60k + &#8377;52k)</span></div>
                                <div class="text-right"><strong class="text-[#0F172A]">&#8377;90,000</strong> <span class="block text-[10px] text-[#475569]">(&#8377;60k + &#8377;30k)</span></div>
                            </div>
                            <div class="grid grid-cols-3 gap-2 pt-1 tabular-nums items-center">
                                <span class="font-semibold text-[#0F172A]">3 – 10 kW</span>
                                <div class="text-right"><strong class="text-[#065F46]">&#8377;1,56,000</strong> <span class="block text-[10px] text-[#475569]">(&#8377;78k + &#8377;78k)</span></div>
                                <div class="text-right"><strong class="text-[#0F172A]">&#8377;1,08,000</strong> <span class="block text-[10px] text-[#475569]">(&#8377;78k + &#8377;30k)</span></div>
                            </div>
                        </div>
                    </div>
                </article>

                {{-- Bento 3 (5 Cols): Heavy-Duty Wind-Rated GI Structure --}}
                <article class="md:col-span-5 rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] overflow-hidden flex flex-col justify-between transition duration-300 hover:border-[#065F46]/40 hover:shadow-md">
                    <div class="p-6 sm:p-8 space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'wind', 'class' => 'w-5 h-5'])
                            </div>
                            <span class="px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-[#475569] text-xs font-semibold">
                                Hot-Dip Galvanized
                            </span>
                        </div>
                        <h3 class="font-display text-xl font-bold text-[#0F172A]">Heavy-Duty Wind-Rated GI Structure</h3>
                        <p class="text-sm text-[#475569] leading-relaxed">
                            Rust-proof Hot-Dip Galvanized Iron (HDGI) frames anchored with chemical fasteners and waterproof base sealing. Optional 8-foot elevated pergola keeps your terrace walkable.
                        </p>
                    </div>
                    <div class="px-6 sm:px-8 pb-6 sm:pb-8 space-y-4">
                        <div class="rounded-2xl overflow-hidden border border-[#E2E8F0] bg-white">
                            @include('public.partials.picture', [
                                'src' => 'images/solar/elevated-pergola-solar.jpg',
                                'alt' => 'Elevated heavy-duty wind-rated GI solar pergola structure',
                                'width' => 1280,
                                'height' => 720,
                                'loading' => 'lazy',
                                'decoding' => 'async',
                                'class' => 'w-full h-40 object-cover',
                            ])
                        </div>
                        <div class="flex items-center gap-2 text-xs font-semibold text-[#065F46]">
                            @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4'])
                            <span>High-wind structural bracing &amp; SS-304 fasteners</span>
                        </div>
                    </div>
                </article>

                {{-- Bento 4 (7 Cols): Neat 2-Day Rooftop Installation --}}
                <article class="md:col-span-7 rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 sm:p-8 flex flex-col justify-between space-y-6 transition duration-300 hover:border-[#065F46]/40 hover:shadow-md">
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="w-11 h-11 rounded-2xl bg-[#FEF3C7] border border-[#FDE68A] text-[#D97706] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'clock', 'class' => 'w-5 h-5'])
                            </div>
                            <span class="px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-[#065F46] text-xs font-bold">
                                21-Point Photo &amp; 60s Video Audit
                            </span>
                        </div>
                        <h3 class="font-display text-xl sm:text-2xl font-bold text-[#0F172A]">Neat 2-Day Rooftop Installation</h3>
                        <p class="text-sm sm:text-base text-[#475569] leading-relaxed">
                            In-house certified installation teams complete rooftop mounting, UV-stabilized conduit cabling, IP65 ACDB/DCDB surge protection, and 3-point chemical earthing in just 2 days—verified by a 60-second wiring continuity video before sign-off.
                        </p>
                    </div>

                    <div class="grid sm:grid-cols-3 gap-4">
                        <div class="rounded-2xl bg-white border border-[#E2E8F0] p-4">
                            <div class="text-xs font-bold text-[#065F46]">IP65 Protection</div>
                            <div class="text-xs text-[#475569] mt-1.5 leading-relaxed">ACDB, DCDB &amp; Type-II SPD surge arrestors</div>
                        </div>
                        <div class="rounded-2xl bg-white border border-[#E2E8F0] p-4">
                            <div class="text-xs font-bold text-[#065F46]">3-Point Earthing</div>
                            <div class="text-xs text-[#475569] mt-1.5 leading-relaxed">Dedicated DC, AC &amp; lightning arrestor pits</div>
                        </div>
                        <div class="rounded-2xl bg-white border border-[#E2E8F0] p-4">
                            <div class="text-xs font-bold text-[#065F46]">App Telemetry</div>
                            <div class="text-xs text-[#475569] mt-1.5 leading-relaxed">Live Wi-Fi kWh generation on your phone</div>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </section>

    {{-- 4. Section 3 — 4-Step Turnkey Solar Journey (01 -> 04) --}}
    <section id="how-it-works" class="bg-[#FAF9F6] py-16 sm:py-20 lg:py-24 border-b border-[#E2E8F0] scroll-mt-24">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-12">
                <div class="max-w-2xl space-y-2.5">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#065F46]">4-Step Turnkey Solar Journey</span>
                    <h2 class="font-display text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                        From Free Site Assessment to Net-Metered Power
                    </h2>
                </div>
                <div class="text-xs font-semibold text-[#475569]">
                    Transparent milestone tracking from survey to subsidy credit
                </div>
            </div>

            <div class="relative">
                {{-- Horizontal Progression Rail on Desktop --}}
                <div class="hidden lg:block absolute top-11 left-12 right-12 h-px bg-[#CBD5E1]" aria-hidden="true"></div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 relative">
                    @php
                        $timelineSteps = [
                            ['01', 'Free Site Assessment', 'Field engineer visits your rooftop to inspect shade-free area, roof structure, and sanctioned DISCOM load.'],
                            ['02', 'Custom Quote & Approval', 'Receive a transparent bill-of-materials, generation forecast, JanSamarth loan help, and Central + State subsidy lock.'],
                            ['03', 'Certified Installation', 'HDGI structure, DCR bifacial modules, ACDB/DCDB safety, and 21-point + 60s wiring video verification.'],
                            ['04', 'Net Meter & Subsidy Disbursal', 'DISCOM bidirectional meter commissioning followed by portal compliance and direct DBT subsidy disbursal.'],
                        ];
                    @endphp

                    @foreach ($timelineSteps as [$num, $title, $desc])
                        <div class="rounded-2xl bg-white border border-[#E2E8F0] p-6 flex flex-col justify-between space-y-5 transition duration-200 hover:border-[#065F46]/40 hover:shadow-sm">
                            <div class="flex items-center justify-between">
                                <span class="w-11 h-11 rounded-full bg-[#065F46] text-white font-mono text-sm font-extrabold flex items-center justify-center shadow-sm tabular-nums relative z-10">
                                    {{ $num }}
                                </span>
                                @if (! $loop->last)
                                    <span class="hidden lg:inline-flex text-[#065F46]/60">
                                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                                    </span>
                                @endif
                            </div>
                            <div class="space-y-2">
                                <h3 class="font-display text-base font-bold text-[#0F172A]">{{ $title }}</h3>
                                <p class="text-sm text-[#475569] leading-relaxed">{{ $desc }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 5. Section 4 — Dedicated "Request Your Free Solar Quote" Two-Column Section --}}
    <section id="quote-section" class="bg-white py-16 sm:py-20 lg:py-24 border-b border-[#E2E8F0] scroll-mt-24">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-start">
                {{-- Left Side: Editorial Lead & Direct Ztrack Energy Contact Card --}}
                <div class="lg:col-span-5 space-y-6">
                    <div class="space-y-3">
                        <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-bold uppercase tracking-wide">
                            @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-3.5 h-3.5 text-[#065F46]'])
                            <span>Free Engineering Assessment</span>
                        </span>
                        <h2 class="font-display text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                            Request Your Free Solar Quote
                        </h2>
                        <p class="text-sm sm:text-base text-[#475569] leading-relaxed">
                            Power Your Home &amp; Business with MNRE-approved DCR Bifacial Solar Panels engineered by <strong class="font-semibold text-[#0F172A]">Ztrack Energy Private Limited</strong> across Delhi NCR, Ghaziabad, Noida, Sambhal, Moradabad &amp; Uttar Pradesh.
                        </p>
                        <div class="flex flex-wrap gap-1.5 pt-1">
                            @foreach (['New Delhi', 'South Delhi', 'Dwarka', 'Rohini', 'Janakpuri', 'East Delhi', 'Ghaziabad', 'Noida'] as $zone)
                                <span class="px-2.5 py-1 rounded-full bg-[#FAF9F6] border border-[#E2E8F0] text-[11px] font-semibold text-[#475569]">{{ $zone }}</span>
                            @endforeach
                        </div>
                    </div>

                    {{-- Direct Ztrack Energy Contact & Statutory Card --}}
                    <div class="rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 sm:p-8 space-y-6">
                        <div class="flex items-center justify-between gap-3 pb-4 border-b border-[#E2E8F0]">
                            <div>
                                <div class="text-[11px] font-bold uppercase tracking-wider text-[#065F46]">Direct EPC Desk</div>
                                <div class="font-display text-base font-extrabold text-[#0F172A] mt-0.5">ZTRACK ENERGY PRIVATE LIMITED</div>
                            </div>
                            <span class="w-10 h-10 rounded-xl bg-white border border-[#E2E8F0] text-[#065F46] flex items-center justify-center shrink-0">
                                @include('public.partials.icon', ['name' => 'building-2', 'class' => 'w-5 h-5'])
                            </span>
                        </div>

                        <div class="space-y-4 text-sm">
                            <div class="flex items-start gap-3">
                                <span class="w-9 h-9 rounded-xl bg-white border border-[#E2E8F0] text-[#065F46] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-4 h-4'])
                                </span>
                                <div>
                                    <div class="text-xs font-semibold text-[#475569]">Sambhal / Moradabad Headquarters</div>
                                    <p class="text-[#0F172A] mt-0.5 leading-relaxed">
                                        H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad, Uttar Pradesh - 244302
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <span class="w-9 h-9 rounded-xl bg-white border border-[#E2E8F0] text-[#065F46] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'phone', 'class' => 'w-4 h-4'])
                                </span>
                                <div>
                                    <div class="text-xs font-semibold text-[#475569]">Direct Solar Hotline</div>
                                    <a href="tel:+919411226000" class="text-base font-extrabold text-[#065F46] hover:text-[#047857] transition tabular-nums">
                                        +91 9411226000
                                    </a>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <span class="w-9 h-9 rounded-xl bg-white border border-[#E2E8F0] text-[#065F46] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'mail', 'class' => 'w-4 h-4'])
                                </span>
                                <div>
                                    <div class="text-xs font-semibold text-[#475569]">Corporate Email</div>
                                    <a href="mailto:admin@ztrackenergy.com" class="font-semibold text-[#0F172A] hover:text-[#065F46] transition">
                                        admin@ztrackenergy.com
                                    </a>
                                </div>
                            </div>
                        </div>

                        {{-- Statutory Credentials --}}
                        <div class="pt-4 border-t border-[#E2E8F0] grid grid-cols-2 gap-3 text-xs">
                            <div class="p-3.5 rounded-2xl bg-white border border-[#E2E8F0]">
                                <div class="text-[#475569] font-medium">GSTIN</div>
                                <div class="font-mono font-bold text-[#0F172A] tabular-nums mt-0.5">09AACCZ6168K1ZN</div>
                            </div>
                            <div class="p-3.5 rounded-2xl bg-white border border-[#E2E8F0]">
                                <div class="text-[#475569] font-medium">Vendor Code</div>
                                <div class="font-mono font-bold text-[#065F46] tabular-nums mt-0.5">SMB25052726</div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <a href="https://wa.me/919411226000?text={{ urlencode('Hello Ztrack Energy, I would like a free rooftop solar quote.') }}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-[#0F172A] hover:bg-[#1E293B] text-white text-xs font-semibold transition">
                                @include('public.partials.icon', ['name' => 'message-circle', 'class' => 'w-3.5 h-3.5 text-[#F59E0B]'])
                                <span>WhatsApp Engineering Desk</span>
                            </a>
                            <span class="text-xs text-[#475569]">Mon – Sat &bull; 9:30 AM – 6:30 PM</span>
                        </div>
                    </div>
                </div>

                {{-- Right Side: Clean Consumer Solar Inquiry Form --}}
                <div class="lg:col-span-7">
                    @include('public.partials.inquiry-form')
                </div>
            </div>
        </div>
    </section>

    {{-- 6. Section 5 (Part 1) — Clean Single-Open FAQ Accordion --}}
    <section id="faq" class="bg-[#FAF9F6] py-16 sm:py-20 lg:py-24 scroll-mt-24" x-data="ztrackFaqAccordion()">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-2xl mx-auto mb-12 space-y-2.5">
                <span class="inline-flex items-center px-3.5 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-bold uppercase tracking-wide">
                    Common Questions
                </span>
                <h2 class="font-display text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                    Frequently Asked Questions
                </h2>
                <p class="text-sm sm:text-base text-[#475569]">
                    Clear answers about FREE 3 kW Solar Installation in Delhi, Central + Delhi State Govt. subsidies, BSES &amp; Tata Power-DDL net-metering, and Pay After Connection terms.
                </p>
            </div>

            <div class="space-y-3.5">
                @foreach ($faqs as $idx => [$question, $answer])
                    <div class="rounded-2xl border bg-white transition overflow-hidden"
                         :class="openIndex === {{ $idx }} ? 'border-[#065F46] shadow-sm' : 'border-[#E2E8F0] hover:border-[#CBD5E1]'">
                        <button type="button"
                                @click="toggle({{ $idx }})"
                                :aria-expanded="(openIndex === {{ $idx }}).toString()"
                                class="w-full px-5 sm:px-6 py-4 sm:py-5 flex items-center justify-between gap-4 text-left">
                            <span class="text-sm sm:text-base font-bold text-[#0F172A]">{{ $question }}</span>
                            <span class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 transition"
                                  :class="openIndex === {{ $idx }} ? 'bg-[#065F46] text-white rotate-180' : 'bg-[#FAF9F6] text-[#475569]'">
                                @include('public.partials.icon', ['name' => 'chevron-down', 'class' => 'w-4 h-4'])
                            </span>
                        </button>
                        <div x-show="openIndex === {{ $idx }}" x-cloak class="px-5 sm:px-6 pb-5 text-sm text-[#475569] leading-relaxed">
                            {{ $answer }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
