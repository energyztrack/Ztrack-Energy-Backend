@php
    $quoteHref = match (true) {
        request()->routeIs('public.inquiry', 'public.inquiry.alias', 'public.calculator', 'public.location.sambhal', 'public.location.delhi') => '#quote-section',
        request()->routeIs('public.contact') => '#quote-form',
        default => route('public.inquiry') . '#quote-section',
    };
@endphp

<header x-data="{ mobileOpen: false }" class="sticky top-0 z-40 bg-[#FAF9F6]/95 backdrop-blur-md border-b border-[#E2E8F0]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 sm:h-[72px] flex items-center justify-between gap-4">
        {{-- Brand Logo --}}
        <a href="{{ route('public.inquiry') }}" class="flex items-center gap-3 shrink-0 group">
            @include('public.partials.picture', [
                'src' => 'images/ztrack_logo.png',
                'alt' => 'Ztrack Energy Private Limited Logo',
                'width' => 40,
                'height' => 40,
                'decoding' => 'async',
                'class' => 'w-10 h-10 rounded-xl object-contain shrink-0 border border-[#E2E8F0] bg-white p-0.5',
            ])
            <div>
                <div class="font-display text-sm sm:text-base font-extrabold tracking-tight text-[#0F172A] leading-none group-hover:text-[#065F46] transition">
                    Ztrack Energy
                </div>
                <div class="text-[10px] font-semibold uppercase tracking-wider text-[#475569] mt-1">
                    Private Limited
                </div>
            </div>
        </a>

        {{-- Centered Editorial Navigation Links --}}
        <nav aria-label="Primary Navigation" class="hidden lg:flex items-center gap-1">
            <a href="{{ route('public.calculator') }}"
               class="px-3.5 py-2 rounded-full text-sm font-medium transition {{ request()->routeIs('public.calculator') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#475569] hover:text-[#065F46] hover:bg-[#ECFDF5]' }}">
                Calculator
            </a>
            <a href="{{ route('public.subsidy') }}"
               class="px-3.5 py-2 rounded-full text-sm font-medium transition {{ request()->routeIs('public.subsidy') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#475569] hover:text-[#065F46] hover:bg-[#ECFDF5]' }}">
                Subsidy Guide
            </a>
            <a href="{{ route('public.services') }}"
               class="px-3.5 py-2 rounded-full text-sm font-medium transition {{ request()->routeIs('public.services') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#475569] hover:text-[#065F46] hover:bg-[#ECFDF5]' }}">
                Services
            </a>
            <a href="{{ route('public.projects') }}"
               class="px-3.5 py-2 rounded-full text-sm font-medium transition {{ request()->routeIs('public.projects') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#475569] hover:text-[#065F46] hover:bg-[#ECFDF5]' }}">
                Projects
            </a>
            <a href="{{ route('public.faq') }}"
               class="px-3.5 py-2 rounded-full text-sm font-medium transition {{ request()->routeIs('public.faq') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#475569] hover:text-[#065F46] hover:bg-[#ECFDF5]' }}">
                FAQ
            </a>
            <a href="{{ route('public.complaints') }}"
               class="px-3.5 py-2 rounded-full text-sm font-medium transition whitespace-nowrap {{ request()->routeIs('public.complaints') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#475569] hover:text-[#065F46] hover:bg-[#ECFDF5]' }}">
                Customer Support / Complaint
            </a>
        </nav>

        {{-- Right CTA & Subtle Staff Login --}}
        <div class="hidden lg:flex items-center gap-3 shrink-0">
            <a href="{{ route('login') }}"
               class="inline-flex items-center gap-1.5 px-3 py-2 rounded-full text-xs font-medium text-[#475569] hover:text-[#0F172A] hover:bg-white transition">
                @include('public.partials.icon', ['name' => 'lock', 'class' => 'w-3.5 h-3.5 text-[#475569]'])
                <span>Staff Login</span>
            </a>
            <a href="{{ $quoteHref }}"
               class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-sm font-semibold shadow-sm transition">
                <span>Get Free Quote</span>
                @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
            </a>
        </div>

        {{-- Mobile Actions --}}
        <div class="flex lg:hidden items-center gap-2">
            <a href="{{ $quoteHref }}"
               class="inline-flex items-center px-3.5 py-2 rounded-full bg-[#065F46] hover:bg-[#047857] text-white text-xs font-semibold shadow-sm transition">
                Get Free Quote
            </a>
            <button type="button"
                    @click="mobileOpen = !mobileOpen"
                    :aria-expanded="mobileOpen.toString()"
                    aria-label="Toggle Menu"
                    class="relative w-11 h-11 p-2 rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-[#FAF9F6] transition flex items-center justify-center">
                <span class="icon-blur-crossfade absolute inset-0"
                      :class="mobileOpen ? 'opacity-0 blur-[2px] scale-90 pointer-events-none' : 'opacity-100 blur-0 scale-100'">
                    @include('public.partials.icon', ['name' => 'menu', 'class' => 'w-5 h-5'])
                </span>
                <span class="icon-blur-crossfade absolute inset-0"
                      :class="mobileOpen ? 'opacity-100 blur-0 scale-100' : 'opacity-0 blur-[2px] scale-90 pointer-events-none'">
                    @include('public.partials.icon', ['name' => 'x', 'class' => 'w-5 h-5'])
                </span>
            </button>
        </div>
    </div>

    {{-- Mobile Navigation Drawer --}}
    <div x-show="mobileOpen"
         x-cloak
         x-transition:enter="drawer-spring"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="drawer-spring"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         class="lg:hidden border-t border-[#E2E8F0] bg-white overscroll-bounce">
        <div class="max-w-7xl mx-auto px-4 py-4 space-y-1">
            <a href="{{ route('public.calculator') }}" @click="mobileOpen = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-medium {{ request()->routeIs('public.calculator') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#0F172A] hover:bg-[#ECFDF5] hover:text-[#065F46]' }}">Solar Calculator</a>
            <a href="{{ route('public.subsidy') }}" @click="mobileOpen = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-medium {{ request()->routeIs('public.subsidy') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#0F172A] hover:bg-[#ECFDF5] hover:text-[#065F46]' }}">PM Surya Ghar Subsidy</a>
            <a href="{{ route('public.services') }}" @click="mobileOpen = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-medium {{ request()->routeIs('public.services') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#0F172A] hover:bg-[#ECFDF5] hover:text-[#065F46]' }}">Services</a>
            <a href="{{ route('public.projects') }}" @click="mobileOpen = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-medium {{ request()->routeIs('public.projects') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#0F172A] hover:bg-[#ECFDF5] hover:text-[#065F46]' }}">Projects</a>
            <a href="{{ route('public.faq') }}" @click="mobileOpen = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-medium {{ request()->routeIs('public.faq') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#0F172A] hover:bg-[#ECFDF5] hover:text-[#065F46]' }}">FAQ</a>
            <a href="{{ route('public.complaints') }}" @click="mobileOpen = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-medium {{ request()->routeIs('public.complaints') ? 'bg-[#ECFDF5] text-[#065F46] font-semibold' : 'text-[#0F172A] hover:bg-[#ECFDF5] hover:text-[#065F46]' }}">Customer Support / Complaint</a>

            <div class="pt-3 mt-3 border-t border-[#E2E8F0] grid grid-cols-3 gap-2 text-center">
                <a href="{{ route('public.location.sambhal') }}" @click="mobileOpen = false" class="px-2 py-2 rounded-xl bg-[#FAF9F6] border border-[#E2E8F0] text-xs font-medium text-[#475569]">Sambhal EPC</a>
                <a href="{{ route('public.about') }}" @click="mobileOpen = false" class="px-2 py-2 rounded-xl bg-[#FAF9F6] border border-[#E2E8F0] text-xs font-medium text-[#475569]">About Us</a>
                <a href="{{ route('public.contact') }}" @click="mobileOpen = false" class="px-2 py-2 rounded-xl bg-[#FAF9F6] border border-[#E2E8F0] text-xs font-medium text-[#475569]">Contact</a>
            </div>

            <div class="pt-3 mt-3 border-t border-[#E2E8F0] flex flex-col gap-2">
                <a href="tel:+919411226000" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-[#ECFDF5] text-sm font-semibold text-[#065F46] tabular-nums">
                    <span class="inline-flex items-center gap-2">
                        @include('public.partials.icon', ['name' => 'phone', 'class' => 'w-4 h-4 text-[#065F46]'])
                        <span>+91 9411226000</span>
                    </span>
                    <span class="text-xs font-medium text-[#047857]">Solar Hotline</span>
                </a>
                <a href="{{ route('login') }}" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] text-sm font-medium text-[#475569] hover:bg-[#FAF9F6]">
                    <span class="inline-flex items-center gap-2">
                        @include('public.partials.icon', ['name' => 'lock', 'class' => 'w-4 h-4 text-[#475569]'])
                        <span>Staff Login</span>
                    </span>
                    @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                </a>
            </div>
        </div>
    </div>
</header>
