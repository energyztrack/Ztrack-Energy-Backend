@extends('layouts.public')

@section('title', $metaTitle)
@section('meta_description', $metaDescription)
@section('meta_keywords', $metaKeywords)

@section('content')
    <section class="bg-[#FAF9F6] border-b border-[#E2E8F0] py-14 lg:py-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-3xl space-y-4">
                <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                    @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-4 h-4 text-[#D97706]'])
                    <span>{{ $badge }}</span>
                </div>
                <h1 class="font-display text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-[#0F172A]">
                    {{ $headline }}
                </h1>
                <p class="text-base text-[#475569] leading-relaxed">
                    {{ $intro }}
                </p>
                <div class="flex flex-wrap gap-3 pt-2">
                    <a href="#quote-section"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition">
                        <span>Book Free {{ $regionName }} Site Visit</span>
                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                    </a>
                    <a href="{{ route('public.subsidy') }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-full bg-white hover:bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] text-sm font-semibold transition">
                        <span>View Subsidy Slabs</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section class="bg-white py-14 lg:py-16 border-b border-[#E2E8F0]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid md:grid-cols-3 gap-6">
            <div class="rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-3">
                <span class="inline-flex w-10 h-10 rounded-xl bg-[#ECFDF5] text-[#065F46] items-center justify-center">
                    @include('public.partials.icon', ['name' => 'landmark', 'class' => 'w-5 h-5'])
                </span>
                <div class="text-xs font-bold uppercase tracking-wider text-[#475569]">Max Residential Subsidy</div>
                <div class="font-display text-2xl font-extrabold text-[#065F46]">{{ $maxSubsidyHeadline }}</div>
                <p class="text-sm text-[#475569] leading-relaxed">{{ $maxSubsidyNote }}</p>
            </div>

            <div class="rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-3">
                <span class="inline-flex w-10 h-10 rounded-xl bg-[#FEF3C7] text-[#D97706] items-center justify-center">
                    @include('public.partials.icon', ['name' => 'zap', 'class' => 'w-5 h-5'])
                </span>
                <div class="text-xs font-bold uppercase tracking-wider text-[#475569]">DISCOMs &amp; Net-Metering</div>
                <ul class="space-y-1.5 text-sm text-[#0F172A] font-medium">
                    @foreach ($discoms as $discom)
                        <li class="flex items-center gap-2">
                            @include('public.partials.icon', ['name' => 'check', 'class' => 'w-3.5 h-3.5 text-[#065F46] shrink-0'])
                            <span>{{ $discom }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div class="rounded-3xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-3">
                <span class="inline-flex w-10 h-10 rounded-xl bg-[#ECFDF5] text-[#065F46] items-center justify-center">
                    @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-5 h-5'])
                </span>
                <div class="text-xs font-bold uppercase tracking-wider text-[#475569]">Covered Cities &amp; Pin Zones</div>
                <div class="flex flex-wrap gap-2 pt-1">
                    @foreach ($districts as $district)
                        <span class="px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-xs font-semibold text-[#0F172A]">{{ $district }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section id="quote-section" class="bg-[#FAF9F6] py-14 lg:py-16 scroll-mt-24">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="text-center space-y-2">
                <h2 class="font-display text-2xl sm:text-3xl font-extrabold text-[#0F172A]">
                    Request a Free Solar Survey in {{ $regionName }}
                </h2>
                <p class="text-sm text-[#475569]">
                    Empaneled PM Surya Ghar Vendor ID <span class="font-mono font-bold text-[#0F172A]">SMB25052726</span> &bull; Call <a href="tel:+919411226000" class="font-semibold text-[#065F46]">+91 9411226000</a>
                </p>
            </div>
            @include('public.partials.inquiry-form')
        </div>
    </section>
@endsection
