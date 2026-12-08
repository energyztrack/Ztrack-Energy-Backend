@extends('layouts.public')

@section('title', 'Solar EPC Services — Ztrack Energy Private Limited')
@section('meta_description', 'Turnkey residential, commercial & RWA rooftop solar EPC services by Ztrack Energy (SMB25052726): MNRE DCR bifacial modules, ACDB/DCDB protection, DISCOM net metering, and PM Surya Ghar DBT subsidy handling.')
@section('meta_keywords', 'solar EPC services, on-grid rooftop solar, hybrid solar system, DISCOM net metering UP, BSES net metering Delhi, RWA society solar installation')

@section('content')
    {{-- Page Hero --}}
    <section class="bg-[#FAF9F6] border-b border-[#E5E7EB] py-14 lg:py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-3xl space-y-4">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                    @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4 text-[#D97706]'])
                    <span>PM Surya Ghar Vendor <span class="font-mono tabular-nums">SMB25052726</span></span>
                </div>
                <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-[#111827]">
                    Complete Solar EPC, Financing &amp; Net-Metering Services
                </h1>
                <p class="text-base text-[#4B5563] leading-relaxed">
                    Ztrack Energy Private Limited delivers precision-engineered rooftop solar installations with standardized electrical protection, DISCOM coordination, and transparent post-sales care.
                </p>
                <div class="flex flex-wrap gap-3 pt-2">
                    <a href="{{ route('public.contact') }}#quote-form"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-[#064E3B] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition">
                        <span>Request Consultation</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                    </a>
                    <a href="tel:+919411226000"
                       class="inline-flex items-center gap-2 px-5 py-3 rounded-full bg-white hover:bg-[#ECFDF5] border border-[#E5E7EB] text-[#111827] text-sm font-semibold shadow-sm transition tabular-nums">
                        @include('public.partials.icon', ['name' => 'phone', 'class' => 'w-4 h-4 text-[#047857]'])
                        <span>+91 9411226000</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- Detailed Service Breakdown --}}
    <section class="bg-white py-16 lg:py-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            @php
                $servicesDetail = [
                    [
                        'id' => 'residential',
                        'icon' => 'home',
                        'badge' => 'PM Surya Ghar Eligible',
                        'title' => 'Residential On-Grid Rooftop Solar (1 kW – 10 kW)',
                        'summary' => 'Designed for independent homes, villas, and residential floors seeking dramatic bill reduction with Central + State subsidies up to Rs. 1,56,000 in Delhi (Rs. 56k for 1 kW, Rs. 1,12,000 for 2 kW, Rs. 1,56,000 for 3–10 kW) and up to Rs. 1,08,000 in UP (Rs. 45k / Rs. 90k / Rs. 1,08,000).',
                        'image' => 'images/solar/residential-rooftop.jpg',
                        'alt' => 'Residential rooftop solar panels by Ztrack Energy',
                        'kw' => 3,
                        'system' => 'On-Grid',
                        'connection' => 'residential',
                        'specs' => [
                            ['System Capacity', '1 kW to 10 kW (Pay After Connection up to 3 kW)'],
                            ['PV Modules', '540 Wp / 550 Wp / 580 Wp ALMM & DCR Bifacial'],
                            ['Mounting Structure', 'Hot-Dip Galvanized Iron (HDGI) Standard or Elevated'],
                            ['Safety Suite', 'ACDB, DCDB, Type-II SPD & 3-Point Chemical Earthing'],
                        ],
                    ],
                    [
                        'id' => 'commercial',
                        'icon' => 'factory',
                        'badge' => '3-Phase High Yield',
                        'title' => 'Commercial & Industrial Solar Plants (10 kW – 500+ kW)',
                        'summary' => 'Turnkey industrial rooftop power plants for factories, cold storages, educational campuses, and hospitals across Western Uttar Pradesh.',
                        'image' => 'images/solar/commercial-industrial.jpg',
                        'alt' => 'Commercial industrial rooftop solar plant by Ztrack Energy',
                        'kw' => 25,
                        'system' => 'On-Grid',
                        'connection' => 'commercial',
                        'specs' => [
                            ['System Capacity', '10 kW to 500+ kW (Pre-Payment / Project Finance)'],
                            ['Inverter Architecture', 'Multi-MPPT 3-Phase Industrial String Inverters'],
                            ['Financial Benefit', '3.5–4.2 Year Payback + 40% Accelerated Depreciation'],
                            ['Compliance', 'CEIG / DISCOM Parallel Synchronization & LT/HT Tie-in'],
                        ],
                    ],
                    [
                        'id' => 'hybrid',
                        'icon' => 'battery-charging',
                        'badge' => 'Uninterrupted Power',
                        'title' => 'Smart Hybrid & Battery Backup Systems',
                        'summary' => 'Combine grid net-metering savings with intelligent lithium (LFP) or tubular battery storage for seamless backup in semi-urban and feeder-outage zones.',
                        'image' => 'images/solar/hybrid-inverter.jpg',
                        'alt' => 'Hybrid solar inverter and lithium battery storage wall unit',
                        'kw' => 5,
                        'system' => 'Hybrid',
                        'connection' => 'residential',
                        'specs' => [
                            ['Backup Switching', 'Under 10 ms automatic UPS-grade changeover'],
                            ['Battery Compatibility', 'Lithium Iron Phosphate (LFP) & Deep-Cycle Tubular'],
                            ['Smart Prioritization', 'Configurable Solar -> Battery -> Grid export logic'],
                            ['Remote Telemetry', 'Real-time State of Charge (SoC) & Load Mobile App'],
                        ],
                    ],
                    [
                        'id' => 'financing',
                        'icon' => 'landmark',
                        'badge' => 'Bank Loan Assistance',
                        'title' => 'Solar Loan & Bank Financing Assistance',
                        'summary' => 'Dedicated documentation desk assisting residential and MSME buyers with JanSamarth portal applications and nationalized bank solar loans.',
                        'image' => null,
                        'alt' => '',
                        'kw' => 5,
                        'system' => 'On-Grid',
                        'connection' => 'residential',
                        'specs' => [
                            ['Loan Coverage', 'Up to 80%–90% of project value through PSU & Scheduled Banks'],
                            ['Paperwork Support', 'Proforma invoice, KYC vault compilation & feasibility report'],
                            ['Subsidy Offset', 'Direct DBT subsidy reimbursement reduces principal burden'],
                            ['EMI Advantage', 'Monthly EMI often lower than existing monthly electricity bill'],
                        ],
                    ],
                    [
                        'id' => 'net-metering',
                        'icon' => 'file-check',
                        'badge' => 'DISCOM & Subsidy Desk',
                        'title' => 'DISCOM Net-Metering & Dual Subsidy Processing',
                        'summary' => 'Zero-headache regulatory execution across BSES Rajdhani/Yamuna, TPDDL, PVVNL, DVVNL, MVVNL, PuVVNL, and NPCL until bidirectional metering and subsidy release.',
                        'image' => null,
                        'alt' => '',
                        'kw' => 3,
                        'system' => 'On-Grid',
                        'connection' => 'residential',
                        'specs' => [
                            ['Portal Filing', 'PM Surya Ghar National Portal, Delhi State & UPNEDA registration'],
                            ['Feasibility & Meter', 'Sanctioned load check & bidirectional net meter installation'],
                            ['Document Audit', 'Notarized vendor-consumer agreement & DCR certificate upload'],
                            ['Direct Tracking', 'Status tracked stage-by-stage until bank credit'],
                        ],
                    ],
                    [
                        'id' => 'maintenance',
                        'icon' => 'wrench',
                        'badge' => 'O&M & Diagnostics',
                        'title' => 'Preventive Maintenance & After-Sales Support',
                        'summary' => 'Long-term performance assurance with scheduled technical inspections, earthing resistance tests, and remote inverter monitoring.',
                        'image' => 'images/solar/engineering-inspection.jpg',
                        'alt' => 'Ztrack solar engineers conducting preventive inspection',
                        'kw' => 3,
                        'system' => 'On-Grid',
                        'connection' => 'residential',
                        'specs' => [
                            ['Performance Audit', 'String voltage, irradiance & inverter efficiency verification'],
                            ['Safety Checks', 'ACDB/DCDB torque check, SPD health & chemical earthing audit'],
                            ['Asset Traceability', 'Serialized panel & inverter warranty tracking in Ztrack CRM'],
                            ['Service Hotline', 'Direct engineering dispatch from Sambhal / Moradabad hub'],
                        ],
                    ],
                ];
            @endphp

            @foreach ($servicesDetail as $item)
                <div id="{{ $item['id'] }}" class="rounded-3xl border border-[#E5E7EB] bg-white overflow-hidden shadow-sm scroll-mt-24">
                    <div class="grid lg:grid-cols-12">
                        <div class="{{ $item['image'] ? 'lg:col-span-7' : 'lg:col-span-12' }} p-6 sm:p-8 flex flex-col justify-between space-y-6">
                            <div class="space-y-4">
                                <div class="flex flex-wrap items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#064E3B] flex items-center justify-center">
                                        @include('public.partials.icon', ['name' => $item['icon'], 'class' => 'w-5 h-5'])
                                    </div>
                                    <span class="px-3 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-[#92400E] text-xs font-bold">
                                        {{ $item['badge'] }}
                                    </span>
                                </div>
                                <h2 class="text-xl sm:text-2xl font-extrabold text-[#111827]">{{ $item['title'] }}</h2>
                                <p class="text-sm text-[#4B5563] leading-relaxed">{{ $item['summary'] }}</p>

                                <div class="grid sm:grid-cols-2 gap-3 pt-2">
                                    @foreach ($item['specs'] as [$label, $value])
                                        <div class="rounded-2xl bg-[#FAF9F6] border border-[#E5E7EB] p-3.5">
                                            <div class="text-[11px] font-bold uppercase tracking-wider text-[#4B5563]">{{ $label }}</div>
                                            <div class="text-xs sm:text-sm font-semibold text-[#111827] mt-1">{{ $value }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="pt-2">
                                <a href="{{ route('public.contact', ['kw' => $item['kw'], 'system' => $item['system'], 'connection' => $item['connection']]) }}#quote-form"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#064E3B] hover:bg-[#047857] text-white text-xs sm:text-sm font-semibold shadow-sm transition">
                                    <span>Request Consultation</span>
                                    @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                                </a>
                            </div>
                        </div>

                        @if ($item['image'])
                            <div class="lg:col-span-5 bg-[#FAF9F6] border-t lg:border-t-0 lg:border-l border-[#E5E7EB]">
                                @include('public.partials.picture', [
                                    'src' => $item['image'],
                                    'alt' => $item['alt'],
                                    'width' => 1280,
                                    'height' => 720,
                                    'loading' => 'lazy',
                                    'decoding' => 'async',
                                    'pictureClass' => 'block w-full h-full',
                                    'class' => 'w-full h-64 lg:h-full object-cover',
                                ])
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- 4-Step Execution Workflow --}}
    <section class="bg-[#FAF9F6] border-t border-[#E5E7EB] py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl mb-10">
                <div class="text-xs font-bold uppercase tracking-wider text-[#047857]">Standardized Delivery</div>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-[#111827] mt-1.5">How Ztrack Delivers Every Rooftop Plant</h2>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
                @php
                    $steps = [
                        ['01', 'GPS Site Survey', 'Field engineer visits your rooftop to capture shade analysis, roof dimensions, and sanctioned load details.'],
                        ['02', 'Custom Quotation', 'Receive a transparent bill-of-materials, generation forecast, and exact Central + UP subsidy breakdown.'],
                        ['03', 'Verified Installation', 'HDGI structure, DCR panels, ACDB/DCDB safety, and 21-point + 60s wiring video verification.'],
                        ['04', 'Net-Meter & Subsidy', 'DISCOM bidirectional meter commissioning followed by compliance filing and direct subsidy disbursal.'],
                    ];
                @endphp
                @foreach ($steps as [$num, $title, $desc])
                    <div class="rounded-2xl bg-white border border-[#E5E7EB] p-6 shadow-sm space-y-3">
                        <div class="w-10 h-10 rounded-full bg-[#064E3B] text-white font-mono text-sm font-extrabold flex items-center justify-center tabular-nums">{{ $num }}</div>
                        <h3 class="text-base font-bold text-[#111827]">{{ $title }}</h3>
                        <p class="text-sm text-[#4B5563] leading-relaxed">{{ $desc }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
