@extends('layouts.public')

@section('title', 'Rooftop Solar & PM Surya Ghar FAQs — Ztrack Energy Private Limited')
@section('meta_description', 'Answers to common questions about PM Surya Ghar Muft Bijli Yojana subsidy, Pay After Connection up to 3 kW, DISCOM net-metering in UP & Delhi NCR, roof safety, and solar loans.')
@section('meta_keywords', 'rooftop solar FAQ India, PM Surya Ghar subsidy questions, net metering PVVNL BSES FAQ, Ztrack Energy FAQ')

@php
    $faqGroups = [
        [
            'category' => 'PM Surya Ghar Subsidy & Pricing',
            'items' => [
                [
                    'How much total subsidy can I receive in Delhi and Uttar Pradesh?',
                    'Under PM Surya Ghar Muft Bijli Yojana (Rs. 30,000/kW for the first 2 kW, Rs. 18,000 for the 3rd kW, max Rs. 78,000 Central) plus state incentives: Delhi residential consumers receive up to Rs. 1,56,000 (3 kW+) and Uttar Pradesh residential consumers receive up to Rs. 1,08,000 (3 kW+).',
                ],
                [
                    'How does the Pay After Connection plan work for up to 3 kW?',
                    'For eligible residential systems up to 3 kW, Ztrack Energy offers post-connection payment terms so homeowners enjoy complete peace of mind while our team completes installation, net-metering, and system commissioning.',
                ],
                [
                    'Can commercial factories, shops, or schools get residential subsidy?',
                    'No. PM Surya Ghar DBT applies exclusively to residential meters and registered RWAs/Group Housing Societies. However, commercial and industrial establishments claim 40% Accelerated Depreciation tax benefits and typically achieve payback in 3 to 3.5 years.',
                ],
                [
                    'Can I finance my rooftop solar system with a bank loan?',
                    'Yes. Our financing desk prepares your complete proforma quotation, feasibility documents, and JanSamarth / nationalized PSU bank solar loan application with minimal paperwork.',
                ],
            ],
        ],
        [
            'category' => 'Engineering, Roof Safety & Execution',
            'items' => [
                [
                    'How much roof space is required and will installation damage my terrace?',
                    'A 3 kW rooftop plant needs roughly 275 to 300 sq. ft. of shadow-free terrace. We use chemical anchor fasteners sealed with waterproof compounds, or build an 8-foot elevated HDGI pergola so your roof remains 100% usable.',
                ],
                [
                    'How long do installation and DISCOM net-metering take?',
                    'Physical rooftop installation is completed cleanly within 2 days. Our documentation desk then coordinates PVVNL / DVVNL / MVVNL or BSES / TPDDL technical inspection, bidirectional net-meter installation, and direct bank DBT subsidy release.',
                ],
                [
                    'Do I still get power during grid outages?',
                    'Standard On-Grid systems export surplus power to the grid and lower your bill via net-metering. If your area experiences daytime outages and you need backup without a diesel generator, choose our Smart Hybrid system with LFP lithium storage.',
                ],
                [
                    'How does Ztrack verify my panel and inverter warranties?',
                    'Our installation crew scans the exact module and inverter serial numbers directly into our operations platform alongside GPS-stamped proof photos, creating an immutable record for your 25-year performance warranty.',
                ],
            ],
        ],
    ];

    $faqEntities = [];
    foreach ($faqGroups as $grp) {
        foreach ($grp['items'] as [$q, $a]) {
            $faqEntities[] = [
                '@type' => 'Question',
                'name' => $q,
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
            ];
        }
    }
    $faqPageSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => $faqEntities,
    ];
@endphp

@push('structured_data')
<script type="application/ld+json">{!! json_encode($faqPageSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
    <section class="bg-[#FAF9F6] border-b border-[#E2E8F0] py-14 lg:py-16">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 text-center">
            <span class="inline-flex items-center px-3.5 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-xs font-bold text-[#065F46] uppercase tracking-wide">
                Knowledge Base
            </span>
            <h1 class="font-display text-3xl sm:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                Frequently Asked Questions
            </h1>
            <p class="text-sm sm:text-base text-[#475569]">
                Clear answers about PM Surya Ghar subsidies, Pay After Connection eligibility, net-metering approvals, and Ztrack EPC engineering standards.
            </p>
        </div>
    </section>

    <section class="bg-white py-14 lg:py-16" x-data="ztrackFaqAccordion()">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            @php $globalIdx = 0; @endphp
            @foreach ($faqGroups as $group)
                <div class="space-y-4">
                    <h2 class="font-display text-xl font-extrabold text-[#0F172A] pb-2 border-b border-[#E2E8F0]">
                        {{ $group['category'] }}
                    </h2>
                    <div class="space-y-3">
                        @foreach ($group['items'] as [$question, $answer])
                            @php $idx = $globalIdx++; @endphp
                            <div class="rounded-2xl border bg-[#FAF9F6] transition overflow-hidden"
                                 :class="openIndex === {{ $idx }} ? 'border-[#065F46] bg-white shadow-sm' : 'border-[#E2E8F0] hover:border-[#CBD5E1]'">
                                <button type="button"
                                        @click="toggle({{ $idx }})"
                                        :aria-expanded="(openIndex === {{ $idx }}).toString()"
                                        class="w-full px-5 sm:px-6 py-4 flex items-center justify-between gap-4 text-left">
                                    <span class="text-sm sm:text-base font-bold text-[#0F172A]">{{ $question }}</span>
                                    <span class="w-8 h-8 rounded-full flex items-center justify-center shrink-0 icon-blur-crossfade"
                                          :class="openIndex === {{ $idx }} ? 'bg-[#065F46] text-white rotate-180' : 'bg-white text-[#475569]'">
                                        @include('public.partials.icon', ['name' => 'chevron-down', 'class' => 'w-4 h-4'])
                                    </span>
                                </button>
                                <div class="in-place-morph" :class="openIndex === {{ $idx }} ? 'is-open' : ''">
                                    <div class="in-place-morph-inner">
                                        <div class="px-5 sm:px-6 pb-5 text-sm text-[#475569] leading-relaxed"
                                             :class="openIndex === {{ $idx }} ? 'mask-reveal' : ''">
                                            {{ $answer }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="rounded-3xl bg-[#0F172A] text-white p-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6">
                <div class="space-y-1">
                    <h3 class="font-display text-lg font-bold">Need project-specific advice?</h3>
                    <p class="text-sm text-[#CBD5E1]">Speak directly with our solar engineering desk at +91 9411226000 or schedule a site inspection.</p>
                </div>
                <a href="{{ route('public.contact') }}#quote-form" class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-[#F59E0B] hover:bg-[#D97706] text-[#0F172A] text-sm font-bold shrink-0 transition">
                    <span>Schedule Free Survey</span>
                    @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                </a>
            </div>
        </div>
    </section>
@endsection
