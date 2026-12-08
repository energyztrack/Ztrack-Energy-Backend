@extends('layouts.public')

@section('title', 'Contact & Free Solar Site Survey — Ztrack Energy Private Limited')
@section('meta_description', 'Book a free rooftop solar technical survey with Ztrack Energy Private Limited. Call +91 9411226000 or submit your electricity bill & pincode for Delhi NCR, Sambhal, Moradabad & UP.')
@section('meta_keywords', 'contact Ztrack Energy, free solar site survey, book rooftop solar inspection Sambhal Moradabad Delhi NCR')

@section('content')
    {{-- Page Hero --}}
    <section class="bg-[#FAF9F6] border-b border-[#E5E7EB] py-12 lg:py-14">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-3xl space-y-3">
                <div class="inline-flex items-center px-3 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                    Contact &amp; Free Site Survey
                </div>
                <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-[#111827]">
                    Schedule Your Engineering Rooftop Assessment
                </h1>
                <p class="text-base text-[#4B5563]">
                    Reach our registered headquarters in Sambhal, Moradabad or submit your rooftop inquiry below for instant registration with our Tele-Sales solar desk.
                </p>
            </div>
        </div>
    </section>

    {{-- Contact Details + Map + Inquiry Form --}}
    <section class="bg-white py-14 lg:py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-12 gap-10 items-start">
                {{-- Left Column: Office Identity & Google Map --}}
                <div class="lg:col-span-5 space-y-6">
                    <div class="rounded-3xl border border-[#E5E7EB] bg-[#FAF9F6] p-6 space-y-5 shadow-sm">
                        <div>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-[#E5E7EB] text-xs font-semibold text-[#064E3B]">
                                @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-3.5 h-3.5 text-[#047857]'])
                                <span>Registered Corporate Office</span>
                            </span>
                            <h2 class="text-lg font-extrabold text-[#111827] mt-3">ZTRACK ENERGY PRIVATE LIMITED</h2>
                        </div>

                        <div class="space-y-4 text-sm">
                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-xl bg-white border border-[#E5E7EB] text-[#047857] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-4 h-4'])
                                </div>
                                <div>
                                    <div class="text-xs font-semibold text-[#4B5563]">Registered Address</div>
                                    <p class="text-[#111827] mt-0.5 leading-relaxed">
                                        H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad, Uttar Pradesh - 244302
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-xl bg-white border border-[#E5E7EB] text-[#047857] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'phone', 'class' => 'w-4 h-4'])
                                </div>
                                <div>
                                    <div class="text-xs font-semibold text-[#4B5563]">Direct Solar Hotline</div>
                                    <a href="tel:+919411226000" class="text-base font-bold text-[#064E3B] hover:text-[#047857] transition tabular-nums">
                                        +91 9411226000
                                    </a>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-xl bg-white border border-[#E5E7EB] text-[#047857] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'mail', 'class' => 'w-4 h-4'])
                                </div>
                                <div>
                                    <div class="text-xs font-semibold text-[#4B5563]">Corporate Email</div>
                                    <a href="mailto:admin@ztrackenergy.com" class="font-semibold text-[#111827] hover:text-[#047857] transition">
                                        admin@ztrackenergy.com
                                    </a>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-xl bg-white border border-[#E5E7EB] text-[#047857] flex items-center justify-center shrink-0">
                                    @include('public.partials.icon', ['name' => 'clock', 'class' => 'w-4 h-4'])
                                </div>
                                <div>
                                    <div class="text-xs font-semibold text-[#4B5563]">Survey &amp; Office Hours</div>
                                    <p class="text-[#111827] mt-0.5">Monday – Saturday, 9:30 AM – 6:30 PM IST</p>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-[#E5E7EB] grid grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded-2xl bg-white border border-[#E5E7EB]">
                                <div class="text-[#4B5563] font-medium">GSTIN</div>
                                <div class="font-mono font-bold text-[#111827] tabular-nums mt-0.5">09AACCZ6168K1ZN</div>
                            </div>
                            <div class="p-3 rounded-2xl bg-white border border-[#E5E7EB]">
                                <div class="text-[#4B5563] font-medium">Vendor Code</div>
                                <div class="font-mono font-bold text-[#047857] tabular-nums mt-0.5">SMB25052726</div>
                            </div>
                        </div>
                    </div>

                    {{-- Privacy-Safe Click-to-Load Google Map for Sambhal / Moradabad --}}
                    <div class="rounded-3xl border border-[#E5E7EB] bg-white overflow-hidden shadow-sm" x-data="ztrackMapEmbed()">
                        <div class="px-4 py-3 border-b border-[#E5E7EB] flex items-center justify-between bg-[#FAF9F6]">
                            <span class="text-xs font-bold text-[#111827]">Sambhal / Moradabad Office Map</span>
                            <a href="https://maps.google.com/?q=Turtipur+Ilha+Sambhal+Moradabad+Uttar+Pradesh+244302"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="inline-flex items-center gap-1 text-xs font-semibold text-[#064E3B] hover:text-[#047857]">
                                <span>Open in Maps</span>
                                @include('public.partials.icon', ['name' => 'external-link', 'class' => 'w-3.5 h-3.5'])
                            </a>
                        </div>

                        <div x-show="!loaded" class="p-6 h-64 bg-[#FAF9F6] flex flex-col items-center justify-center text-center space-y-3">
                            <span class="w-11 h-11 rounded-2xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center">
                                @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-5 h-5'])
                            </span>
                            <div class="space-y-1 max-w-xs">
                                <div class="text-sm font-bold text-[#0F172A]">Privacy-Safe Interactive Map</div>
                                <p class="text-xs text-[#475569] leading-relaxed">
                                    Third-party Google Maps scripts are blocked until you choose to load the map.
                                </p>
                            </div>
                            <button type="button"
                                    @click="loadMap()"
                                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-xs font-bold shadow-sm transition">
                                @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-3.5 h-3.5'])
                                <span>Load Interactive Map</span>
                            </button>
                        </div>

                        <template x-if="loaded">
                            <iframe
                                title="Ztrack Energy Private Limited Office Map - Sambhal, Moradabad, UP 244302"
                                src="https://maps.google.com/maps?q=Turtipur%20Ilha%20Sambhal%20Moradabad%20Uttar%20Pradesh%20244302&t=&z=13&ie=UTF8&iwloc=&output=embed"
                                class="w-full h-64 border-0"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                                sandbox="allow-scripts allow-same-origin allow-popups"></iframe>
                        </template>
                    </div>
                </div>

                {{-- Right Column: Full Consumer Solar Inquiry Form --}}
                <div class="lg:col-span-7">
                    @include('public.partials.inquiry-form', [
                        'prefillKw' => $prefillKw ?? null,
                        'prefillSystem' => $prefillSystem ?? null,
                        'prefillConnection' => $prefillConnection ?? null,
                        'formTitle' => 'Consumer Solar Inquiry & Free Site Survey',
                    ])
                </div>
            </div>
        </div>
    </section>
@endsection
