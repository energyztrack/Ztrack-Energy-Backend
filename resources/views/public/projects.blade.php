@extends('layouts.public')

@section('title', 'Solar Projects & Case Studies — Ztrack Energy Private Limited')
@section('meta_description', 'Explore commissioned residential, commercial, industrial, and RWA rooftop solar installations engineered by Ztrack Energy across Moradabad, Sambhal, Noida, Ghaziabad, Amroha, and Delhi NCR.')
@section('meta_keywords', 'Ztrack Energy solar projects, rooftop solar case studies Western UP, Sambhal solar installation, Moradabad commercial solar, Delhi NCR solar portfolio')

@section('content')
    <div x-data="ztrackProjectsFilter()">
        {{-- Page Hero --}}
        <section class="bg-[#FAF9F6] border-b border-[#E5E7EB] py-14 lg:py-16">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
                    <div class="max-w-3xl space-y-3">
                        <div class="inline-flex items-center px-3 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                            Project Portfolio
                        </div>
                        <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-[#111827]">
                            Commissioned Solar Installations Across Western UP
                        </h1>
                        <p class="text-base text-[#4B5563] leading-relaxed">
                            Verified residential, commercial, industrial, and hybrid solar systems engineered across Moradabad, Sambhal, Ghaziabad, Noida, Amroha, and Rampur.
                        </p>
                    </div>

                    {{-- Filter Tabs --}}
                    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Filter solar projects by category">
                        <template x-for="cat in categories" :key="cat.id">
                            <button type="button"
                                    @click="activeCategory = cat.id"
                                    :class="activeCategory === cat.id
                                        ? 'bg-[#064E3B] text-white border-[#064E3B] shadow-sm'
                                        : 'bg-white text-[#4B5563] border-[#E5E7EB] hover:border-[#047857] hover:text-[#064E3B]'"
                                    class="px-4 py-2 rounded-full border text-xs sm:text-sm font-semibold transition"
                                    x-text="cat.label"></button>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        {{-- Case Studies Grid --}}
        <section class="bg-white py-16 lg:py-20">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                @php
                    $projects = [
                        [
                            'category' => 'residential',
                            'categoryLabel' => 'Residential Rooftop',
                            'title' => '3 kW On-Grid Rooftop — Civil Lines, Moradabad',
                            'location' => 'Moradabad, Uttar Pradesh',
                            'capacity' => '3.0 kW',
                            'generation' => '4,320 kWh / yr',
                            'outcome' => 'Rs. 1,08,000 Subsidy Disbursed',
                            'hardware' => '6x 540 Wp DCR Bifacial + Single-Phase On-Grid Inverter',
                            'summary' => 'Commissioned under the Pay After Connection plan with PVVNL bidirectional net-metering; monthly domestic electricity bills reduced by over 85%.',
                            'image' => 'images/solar/residential-rooftop.jpg',
                        ],
                        [
                            'category' => 'commercial',
                            'categoryLabel' => 'Commercial & Industrial',
                            'title' => '50 kW Cold Storage & Agro Plant — Sambhal–Chandausi Road',
                            'location' => 'Sambhal, Uttar Pradesh',
                            'capacity' => '50.0 kW',
                            'generation' => '72,000 kWh / yr',
                            'outcome' => 'Rs. 6,48,000 / yr Tariff Offset',
                            'hardware' => '88x 580 Wp TOPCon Modules + 3-Phase String Inverter',
                            'summary' => 'Designed for heavy daytime compressor loads with non-penetrating tin-shed anodized rail mounting, ACDB/DCDB SPD protection, and online monitoring.',
                            'image' => 'images/solar/commercial-industrial.jpg',
                        ],
                        [
                            'category' => 'hybrid',
                            'categoryLabel' => 'Hybrid Systems',
                            'title' => '5 kW Smart Hybrid Lithium System — Indirapuram, Ghaziabad',
                            'location' => 'Ghaziabad, Uttar Pradesh',
                            'capacity' => '5.0 kW',
                            'generation' => '7,200 kWh / yr',
                            'outcome' => '10 kWh LFP Backup + Net Export',
                            'hardware' => '550 Wp DCR Modules + Hybrid Inverter + Wall-Mount LFP Bank',
                            'summary' => 'Eliminated diesel generator usage for a multi-floor residence while exporting surplus afternoon solar power back to the grid.',
                            'image' => 'images/solar/hybrid-inverter.jpg',
                        ],
                        [
                            'category' => 'residential',
                            'categoryLabel' => 'Residential Rooftop',
                            'title' => '6 kW Elevated GI Pergola Rooftop — Sector 62, Noida',
                            'location' => 'Noida, Gautam Buddh Nagar',
                            'capacity' => '6.0 kW',
                            'generation' => '8,640 kWh / yr',
                            'outcome' => '100% Terrace Space Preserved',
                            'hardware' => '11x 550 Wp Bifacial + Hot-Dip GI 8 ft Elevated Structure',
                            'summary' => 'Custom 8-foot clear-height galvanized pergola allowing full family terrace utilization underneath while harvesting albedo gain on bifacial backsheets.',
                            'image' => 'images/solar/elevated-pergola-solar.jpg',
                        ],
                        [
                            'category' => 'commercial',
                            'categoryLabel' => 'Commercial & Industrial',
                            'title' => '35 kW Educational Campus Solar Plant — Gajraula, Amroha',
                            'location' => 'Amroha, Uttar Pradesh',
                            'capacity' => '35.0 kW',
                            'generation' => '50,400 kWh / yr',
                            'outcome' => '4.1-Year Capital Payback',
                            'hardware' => '580 Wp Mono-PERC + Dual-Inverter Telemetry & LA Protection',
                            'summary' => 'Powers daytime academic blocks, computer labs, and smart classrooms with dedicated lightning arrestors and 3-point chemical earthing.',
                            'image' => 'images/solar/institutional-campus-solar.jpg',
                        ],
                        [
                            'category' => 'hybrid',
                            'categoryLabel' => 'Hybrid Systems',
                            'title' => '8 kW Diagnostic Clinic Hybrid Array — Jawala Nagar, Rampur',
                            'location' => 'Rampur, Uttar Pradesh',
                            'capacity' => '8.0 kW',
                            'generation' => '11,520 kWh / yr',
                            'outcome' => 'Sub-10ms Critical Load Continuity',
                            'hardware' => '15x 540 Wp Modules + 3-Phase Hybrid Inverter + Dual LFP Rack',
                            'summary' => 'Keeps sensitive diagnostic instruments and cold-chain refrigerators protected against voltage fluctuations and unscheduled grid outages.',
                            'image' => 'images/solar/engineering-inspection.jpg',
                        ],
                    ];
                @endphp

                <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-7">
                    @foreach ($projects as $project)
                        <article x-show="matches('{{ $project['category'] }}')"
                                 x-transition.opacity
                                 class="rounded-2xl border border-[#E5E7EB] bg-white overflow-hidden shadow-sm flex flex-col justify-between">
                            <div>
                                <div class="relative">
                                    @include('public.partials.picture', [
                                        'src' => $project['image'],
                                        'alt' => $project['title'] . ' solar installation by Ztrack Energy',
                                        'width' => 1280,
                                        'height' => 720,
                                        'loading' => 'lazy',
                                        'decoding' => 'async',
                                        'class' => 'w-full h-52 object-cover',
                                    ])
                                    <span class="absolute top-3 left-3 px-3 py-1 rounded-full bg-white/95 border border-[#E5E7EB] text-[#064E3B] text-[11px] font-bold shadow-sm">
                                        {{ $project['categoryLabel'] }}
                                    </span>
                                </div>
                                <div class="p-6 space-y-4">
                                    <div>
                                        <div class="flex items-center gap-1.5 text-xs font-medium text-[#4B5563]">
                                            @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-3.5 h-3.5 text-[#047857]'])
                                            <span>{{ $project['location'] }}</span>
                                        </div>
                                        <h2 class="text-lg font-bold text-[#111827] mt-1">{{ $project['title'] }}</h2>
                                    </div>

                                    <div class="grid grid-cols-2 gap-3 p-3.5 rounded-2xl bg-[#FAF9F6] border border-[#E5E7EB]">
                                        <div>
                                            <div class="text-[11px] text-[#4B5563] font-medium">Capacity</div>
                                            <div class="text-sm font-extrabold text-[#111827] tabular-nums">{{ $project['capacity'] }}</div>
                                        </div>
                                        <div>
                                            <div class="text-[11px] text-[#4B5563] font-medium">Annual Output</div>
                                            <div class="text-sm font-extrabold text-[#047857] tabular-nums">{{ $project['generation'] }}</div>
                                        </div>
                                    </div>

                                    <div class="space-y-2 text-xs text-[#4B5563]">
                                        <div><strong class="text-[#111827]">Hardware:</strong> {{ $project['hardware'] }}</div>
                                        <div><strong class="text-[#111827]">Outcome:</strong> <span class="text-[#064E3B] font-semibold tabular-nums">{{ $project['outcome'] }}</span></div>
                                        <p class="leading-relaxed pt-1">{{ $project['summary'] }}</p>
                                    </div>
                                </div>
                            </div>

                            <div class="px-6 py-4 bg-[#FAF9F6] border-t border-[#E5E7EB]">
                                <a href="{{ route('public.contact') }}#quote-form"
                                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#064E3B] hover:text-[#047857] transition">
                                    <span>Request Similar Site Assessment</span>
                                    @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-3.5 h-3.5'])
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Bottom CTA Band --}}
        <section class="bg-[#ECFDF5] border-t border-[#D1FAE5] py-14">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                <div>
                    <h2 class="text-2xl font-extrabold text-[#111827]">Ready to Commission Your Rooftop Solar Plant?</h2>
                    <p class="text-sm text-[#4B5563] mt-1">Schedule a free engineering site survey anywhere in Moradabad, Sambhal, Ghaziabad, or Western UP.</p>
                </div>
                <a href="{{ route('public.contact') }}#quote-form"
                   class="inline-flex items-center gap-2 px-6 py-3.5 rounded-full bg-[#064E3B] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition shrink-0">
                    <span>Get Free Quote</span>
                    @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                </a>
            </div>
        </section>
    </div>
@endsection
