<footer class="bg-[#0F172A] text-[#E2E8F0] border-t border-[#1E293B]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 lg:py-16">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-10">
            {{-- Corporate Identity & Statutory Credentials --}}
            <div class="lg:col-span-4 space-y-4">
                <div class="flex items-center gap-3">
                    @include('public.partials.picture', [
                        'src' => 'images/ztrack_logo.png',
                        'alt' => 'Ztrack Energy Private Limited Logo',
                        'width' => 44,
                        'height' => 44,
                        'loading' => 'lazy',
                        'decoding' => 'async',
                        'class' => 'w-11 h-11 rounded-xl bg-white p-1 object-contain shrink-0',
                    ])
                    <div>
                        <div class="font-display text-sm font-extrabold tracking-wide text-white uppercase">ZTRACK ENERGY PRIVATE LIMITED</div>
                        <div class="text-xs text-[#FBBF24] font-semibold mt-0.5">PM Surya Ghar Registered Solar EPC</div>
                    </div>
                </div>
                <p class="text-sm text-[#94A3B8] leading-relaxed">
                    Engineering-led residential, commercial, and hybrid rooftop solar installations across Sambhal, Moradabad, and Uttar Pradesh with transparent subsidy processing and serialized warranty tracking.
                </p>
                <div class="pt-1 flex flex-wrap gap-2 text-xs">
                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-[#065F46]/50 border border-[#10B981]/30 text-white tabular-nums">
                        @include('public.partials.icon', ['name' => 'shield-check', 'class' => 'w-4 h-4 text-[#F59E0B]'])
                        <span>Vendor Code: <strong class="font-mono">SMB25052726</strong></span>
                    </span>
                    <span class="inline-flex items-center px-3 py-1.5 rounded-full bg-[#1E293B] border border-[#334155] text-[#CBD5E1] font-mono tabular-nums">
                        GSTIN: 09AACCZ6168K1ZN
                    </span>
                </div>
            </div>

            {{-- Public Navigation --}}
            <div class="lg:col-span-2 space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-[#FBBF24]">Explore</h3>
                <ul class="space-y-2.5 text-sm text-[#CBD5E1]">
                    <li><a href="{{ route('public.inquiry') }}" class="hover:text-white transition">Home</a></li>
                    <li><a href="{{ route('public.calculator') }}" class="hover:text-white transition">Savings Calculator</a></li>
                    <li><a href="{{ route('public.subsidy') }}" class="hover:text-white transition">PM Surya Ghar Subsidy</a></li>
                    <li><a href="{{ route('public.services') }}" class="hover:text-white transition">Services</a></li>
                    <li><a href="{{ route('public.projects') }}" class="hover:text-white transition">Projects</a></li>
                    <li><a href="{{ route('public.faq') }}" class="hover:text-white transition">FAQ</a></li>
                    <li><a href="{{ route('public.about') }}" class="hover:text-white transition">About Us</a></li>
                    <li><a href="{{ route('public.contact') }}" class="hover:text-white transition">Contact</a></li>
                    <li><a href="{{ route('public.complaints') }}" class="hover:text-white transition">Customer Support / Complaint</a></li>
                </ul>
            </div>

            {{-- Solar Solutions --}}
            <div class="lg:col-span-3 space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-[#FBBF24]">Solutions &amp; Regions</h3>
                <ul class="space-y-2.5 text-sm text-[#CBD5E1]">
                    <li><a href="{{ route('public.services') }}#residential" class="hover:text-white transition">Residential Rooftop (1–10 kW)</a></li>
                    <li><a href="{{ route('public.services') }}#commercial" class="hover:text-white transition">Commercial &amp; Industrial Solar</a></li>
                    <li><a href="{{ route('public.services') }}#hybrid" class="hover:text-white transition">Smart Hybrid &amp; Battery Backup</a></li>
                    <li><a href="{{ route('public.services') }}#financing" class="hover:text-white transition">Bank Loan &amp; JanSamarth Desk</a></li>
                    <li><a href="{{ route('public.location.sambhal') }}" class="hover:text-white transition">Solar EPC: Sambhal &amp; Moradabad</a></li>
                    <li><a href="{{ route('public.location.delhi') }}" class="hover:text-white transition">Solar EPC: Delhi NCR</a></li>
                </ul>
            </div>

            {{-- Registered Office & Direct Contact --}}
            <div class="lg:col-span-3 space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-[#FBBF24]">Registered Office</h3>
                <div class="space-y-3 text-sm text-[#CBD5E1]">
                    <div class="flex items-start gap-2.5">
                        @include('public.partials.icon', ['name' => 'map-pin', 'class' => 'w-4 h-4 text-[#F59E0B] shrink-0 mt-1'])
                        <span>H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad, Uttar Pradesh - 244302</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        @include('public.partials.icon', ['name' => 'phone', 'class' => 'w-4 h-4 text-[#F59E0B] shrink-0'])
                        <a href="tel:+919411226000" class="text-white font-semibold hover:text-[#FBBF24] transition tabular-nums">+91 9411226000</a>
                    </div>
                    <div class="flex items-center gap-2.5">
                        @include('public.partials.icon', ['name' => 'mail', 'class' => 'w-4 h-4 text-[#F59E0B] shrink-0'])
                        <a href="mailto:admin@ztrackenergy.com" class="text-[#E2E8F0] hover:text-white transition">admin@ztrackenergy.com</a>
                    </div>
                    <div class="pt-2 flex flex-wrap gap-2">
                        <a href="https://wa.me/919411226000?text={{ urlencode('Hello Ztrack Energy, I would like a rooftop solar consultation.') }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-[#F59E0B] hover:bg-[#D97706] text-[#0F172A] text-xs font-bold shadow-sm transition">
                            @include('public.partials.icon', ['name' => 'message-circle', 'class' => 'w-3.5 h-3.5'])
                            <span>WhatsApp Desk</span>
                        </a>
                        <a href="{{ route('login') }}"
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-[#1E293B] hover:bg-[#334155] border border-[#334155] text-xs font-semibold text-white transition">
                            @include('public.partials.icon', ['name' => 'lock', 'class' => 'w-3.5 h-3.5 text-[#FBBF24]'])
                            <span>Staff Login</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="border-t border-[#1E293B] bg-[#0B1120]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col lg:flex-row items-center justify-between gap-4 text-xs text-[#CBD5E1]">
            <div>&copy; {{ date('Y') }} ZTRACK ENERGY PRIVATE LIMITED. All rights reserved.</div>
            <nav aria-label="Legal and Compliance Policies" class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                <a href="{{ route('public.privacy') }}" class="text-[#E2E8F0] hover:text-white underline decoration-[#475569] underline-offset-4 transition">Privacy Policy</a>
                <a href="{{ route('public.terms') }}" class="text-[#E2E8F0] hover:text-white underline decoration-[#475569] underline-offset-4 transition">Terms &amp; Conditions</a>
                <a href="{{ route('public.cookie_policy') }}" class="text-[#E2E8F0] hover:text-white underline decoration-[#475569] underline-offset-4 transition">Cookie Policy</a>
                <a href="{{ route('public.refund_policy') }}" class="text-[#E2E8F0] hover:text-white underline decoration-[#475569] underline-offset-4 transition">Refund &amp; Cancellation Policy</a>
                <span class="hidden xl:inline text-[#94A3B8]">Serving Delhi NCR, Sambhal, Moradabad &amp; Western UP</span>
            </nav>
        </div>
    </div>
</footer>
