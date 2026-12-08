@extends('layouts.public')

@section('title', 'Solar Savings & PM Surya Ghar Subsidy Calculator — Ztrack Energy Private Limited')
@section('meta_description', 'Calculate your recommended rooftop solar capacity (kW), PM Surya Ghar Central + Delhi/UP state subsidy, monthly savings, and payback period from your electricity bill.')
@section('meta_keywords', 'solar panel calculator India, rooftop solar subsidy calculator Delhi UP, PM Surya Ghar bill calculator, kW solar calculator')

@section('content')
    {{-- Hero --}}
    <section class="bg-[#0F172A] text-white py-12 lg:py-14 border-b border-[#1E293B]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-3">
            <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#065F46]/60 border border-[#10B981]/30 text-xs font-bold text-[#FBBF24] uppercase tracking-wide">
                @include('public.partials.icon', ['name' => 'sliders', 'class' => 'w-3.5 h-3.5'])
                <span>Instant Sizing &amp; Subsidy Tool</span>
            </span>
            <h1 class="font-display text-3xl sm:text-4xl font-extrabold tracking-tight">
                Rooftop Solar Size &amp; Subsidy Calculator
            </h1>
            <p class="text-sm sm:text-base text-[#CBD5E1] max-w-2xl">
                Preview your ideal kW capacity, net investment after Delhi or UP subsidies, monthly bill savings, and lock the configuration directly into an engineering callback request below.
            </p>
        </div>
    </section>

    @include('public.partials.calculator')

    {{-- Quote Form Section linked by Continue With This System Size --}}
    <section id="quote-section" class="bg-white py-14 lg:py-16 scroll-mt-24">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="text-center space-y-2">
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-xs font-bold text-[#065F46] uppercase tracking-wide">
                    Free Engineering Quote
                </span>
                <h2 class="font-display text-2xl sm:text-3xl font-extrabold text-[#0F172A]">
                    Lock Your Calculated System Size for a Free Survey
                </h2>
                <p class="text-sm text-[#475569]">
                    Click <strong class="text-[#0F172A]">Continue With This System Size</strong> above or edit your target capacity directly below.
                </p>
            </div>
            @include('public.partials.inquiry-form')
        </div>
    </section>
@endsection
