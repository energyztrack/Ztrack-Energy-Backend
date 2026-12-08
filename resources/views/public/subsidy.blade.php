@extends('layouts.public')

@section('title', 'PM Surya Ghar Muft Bijli Yojana Subsidy Guide 2026 — Delhi & UP | Ztrack Energy')
@section('meta_description', 'Complete PM Surya Ghar rooftop solar subsidy slabs for Delhi (up to ₹1,56,000) and Uttar Pradesh (up to ₹1,08,000), eligibility rules, DBT timeline, and DISCOM net-metering by Ztrack Energy (Vendor ID: SMB25052726).')
@section('meta_keywords', 'PM Surya Ghar subsidy 2026, UP solar subsidy UPNEDA 108000, Delhi solar subsidy 156000, PM Surya Ghar vendor SMB25052726, rooftop solar DBT')

@push('structured_data')
@php
    $subsidyFaqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => [
            [
                '@type' => 'Question',
                'name' => 'What is the maximum PM Surya Ghar solar subsidy in Uttar Pradesh and Delhi?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Residential homeowners receive up to ₹78,000 in Central PM Surya Ghar subsidy (₹30,000/kW for the first 2 kW and ₹18,000 for the 3rd kW). Combined with state incentives, total subsidy reaches up to ₹1,08,000 in Uttar Pradesh (Central ₹78,000 + UPNEDA ₹30,000) and up to ₹1,56,000 in Delhi (Central ₹78,000 + Delhi State ₹78,000).',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'Which solar modules are mandatory for PM Surya Ghar DBT subsidy?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Only MNRE ALMM-approved DCR (Domestic Content Requirement) solar modules made in India with Indian solar cells qualify for PM Surya Ghar Muft Bijli Yojana subsidies. Ztrack Energy scans and logs every module and inverter serial number into the national portal.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'How many days does DBT subsidy disbursement take after net-metering?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Once the DISCOM installs the bidirectional net meter and approves the commissioning inspection report on the national portal, Central and State DBT subsidy transfers typically clear to the consumer bank account within 15 to 30 working days.',
                ],
            ],
        ],
    ];
@endphp
<script type="application/ld+json">{!! json_encode($subsidyFaqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
    {{-- Hero --}}
    <section class="bg-[#FAF9F6] border-b border-[#E2E8F0] py-14 lg:py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-3xl space-y-4">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                    @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4 text-[#D97706]'])
                    <span>MNRE Empaneled Vendor <span class="font-mono tabular-nums">SMB25052726</span></span>
                </div>
                <h1 class="font-display text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-[#0F172A]">
                    PM Surya Ghar Muft Bijli Yojana Subsidy Guide
                </h1>
                <p class="text-base text-[#475569] leading-relaxed">
                    Claim Central MNRE DBT support alongside Delhi and Uttar Pradesh state subsidies when installing MNRE DCR bifacial rooftop solar with <strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong>.
                </p>
                <div class="flex flex-wrap gap-3 pt-2">
                    <a href="{{ route('public.calculator') }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition">
                        <span>Calculate Your Exact Subsidy</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                    </a>
                    <a href="{{ route('public.contact') }}#quote-form"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-white hover:bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] text-sm font-semibold transition">
                        <span>Book Free Feasibility Survey</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- Subsidy Comparison Table --}}
    <section class="bg-white py-14 lg:py-16 border-b border-[#E2E8F0]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            <div class="max-w-2xl space-y-2">
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-xs font-bold text-[#065F46] uppercase tracking-wide">
                    Subsidy Slab Matrix
                </span>
                <h2 class="font-display text-2xl sm:text-3xl font-extrabold text-[#0F172A]">
                    Central + State Subsidy Breakdown (Delhi NCR &amp; Uttar Pradesh)
                </h2>
                <p class="text-sm text-[#475569]">
                    Direct Benefit Transfer (DBT) amounts apply to grid-connected residential rooftop solar plants using Indian-cell DCR modules.
                </p>
            </div>

            <div class="overflow-x-auto rounded-3xl border border-[#E2E8F0] bg-white shadow-sm">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-[#0F172A] text-white">
                            <th class="py-4 px-5 font-semibold">System Size</th>
                            <th class="py-4 px-5 font-semibold">Central PM Surya Ghar</th>
                            <th class="py-4 px-5 font-semibold">UP State (UPNEDA)</th>
                            <th class="py-4 px-5 font-semibold">Total in Uttar Pradesh</th>
                            <th class="py-4 px-5 font-semibold">Delhi State Top-Up</th>
                            <th class="py-4 px-5 font-semibold">Total in Delhi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0] tabular-nums">
                        <tr class="hover:bg-[#FAF9F6]">
                            <td class="py-4 px-5 font-bold text-[#0F172A]">1 kW System</td>
                            <td class="py-4 px-5 text-[#475569]">&#8377;30,000</td>
                            <td class="py-4 px-5 text-[#475569]">&#8377;15,000</td>
                            <td class="py-4 px-5 font-bold text-[#065F46]">&#8377;45,000</td>
                            <td class="py-4 px-5 text-[#475569]">&#8377;26,000</td>
                            <td class="py-4 px-5 font-bold text-[#065F46]">&#8377;56,000</td>
                        </tr>
                        <tr class="hover:bg-[#FAF9F6]">
                            <td class="py-4 px-5 font-bold text-[#0F172A]">2 kW System</td>
                            <td class="py-4 px-5 text-[#475569]">&#8377;60,000</td>
                            <td class="py-4 px-5 text-[#475569]">&#8377;30,000</td>
                            <td class="py-4 px-5 font-bold text-[#065F46]">&#8377;90,000</td>
                            <td class="py-4 px-5 text-[#475569]">&#8377;52,000</td>
                            <td class="py-4 px-5 font-bold text-[#065F46]">&#8377;1,12,000</td>
                        </tr>
                        <tr class="bg-[#ECFDF5]/40">
                            <td class="py-4 px-5 font-bold text-[#0F172A]">3 kW to 10 kW <span class="ml-1.5 px-2 py-0.5 rounded-full bg-[#FEF3C7] text-[#92400E] text-[10px] font-bold uppercase">Popular</span></td>
                            <td class="py-4 px-5 font-semibold text-[#0F172A]">&#8377;78,000 (Max Cap)</td>
                            <td class="py-4 px-5 font-semibold text-[#0F172A]">&#8377;30,000 (Max Cap)</td>
                            <td class="py-4 px-5 font-extrabold text-[#065F46]">&#8377;1,08,000</td>
                            <td class="py-4 px-5 font-semibold text-[#0F172A]">&#8377;78,000 (Max Cap)</td>
                            <td class="py-4 px-5 font-extrabold text-[#065F46]">&#8377;1,56,000</td>
                        </tr>
                        <tr class="hover:bg-[#FAF9F6]">
                            <td class="py-4 px-5 font-bold text-[#0F172A]">RWA / Group Housing</td>
                            <td class="py-4 px-5 text-[#475569]" colspan="5">&#8377;18,000 per kW for common facilities (up to 500 kW @ 3 kW per house ceiling under PM Surya Ghar norms).</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- 4-Step DBT Process --}}
            <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-5 pt-4">
                @foreach ([
                    ['01', 'National Portal Registration', 'Ztrack submits your DISCOM consumer account, electricity bill, and feasibility approval on pmsuryaghar.gov.in under Vendor SMB25052726.'],
                    ['02', 'DCR Bifacial Installation', '2-day installation with HDGI structure, ACDB/DCDB protection, copper/chemical earthing, and lightning arrestor.'],
                    ['03', 'Net-Meter & Commissioning', 'We coordinate PVVNL, DVVNL, MVVNL, or BSES/TPDDL technical inspection and bidirectional meter synchronization.'],
                    ['04', 'Direct Bank DBT Credit', 'DCR certificate + serialized hardware photos trigger Central and State subsidy transfer straight into your bank account.'],
                ] as [$step, $heading, $detail])
                    <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-2.5">
                        <span class="inline-block text-xs font-mono font-bold text-[#92400E] bg-[#FEF3C7] px-2.5 py-1 rounded-full">STEP {{ $step }}</span>
                        <h3 class="font-display text-base font-bold text-[#0F172A]">{{ $heading }}</h3>
                        <p class="text-xs sm:text-sm text-[#475569] leading-relaxed">{{ $detail }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Required Documents & Regional Links --}}
    <section class="bg-[#FAF9F6] py-14 lg:py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-12 gap-8 items-start">
            <div class="lg:col-span-6 rounded-3xl bg-white border border-[#E2E8F0] p-7 space-y-4">
                <h2 class="font-display text-xl font-extrabold text-[#0F172A]">Documents Needed for Fast KYC &amp; Subsidy Filing</h2>
                <ul class="space-y-3 text-sm text-[#475569]">
                    @foreach ([
                        'Latest Electricity Bill matching the homeowner name & sanctioned load',
                        'Aadhaar Card (front & back) + PAN Card of the property owner',
                        'Cancelled cheque or first-page bank passbook for DBT transfer',
                        'Notarized vendor-consumer agreement (prepared by our Documentator desk)',
                    ] as $doc)
                        <li class="flex items-start gap-2.5">
                            @include('public.partials.icon', ['name' => 'check-circle-2', 'class' => 'w-4 h-4 text-[#065F46] shrink-0 mt-0.5'])
                            <span>{{ $doc }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="lg:col-span-6 rounded-3xl bg-[#0F172A] text-white p-7 space-y-5">
                <h2 class="font-display text-xl font-extrabold">Regional EPC Coverage</h2>
                <p class="text-sm text-[#CBD5E1] leading-relaxed">
                    See localized DISCOM timelines, Pay After Connection terms, and past installations in your district:
                </p>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('public.location.sambhal') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-[#065F46] hover:bg-[#047857] text-xs font-semibold text-white transition">
                        <span>Solar EPC in Sambhal &amp; Moradabad</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-3.5 h-3.5'])
                    </a>
                    <a href="{{ route('public.location.delhi') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-white/10 hover:bg-white/20 text-xs font-semibold text-white transition">
                        <span>Solar EPC in Delhi NCR</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-3.5 h-3.5'])
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
