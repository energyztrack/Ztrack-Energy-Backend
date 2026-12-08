<aside x-data="ztrackCookieConsent()"
       x-show="visible"
       x-cloak
       x-transition:enter="transition ease-out duration-200"
       x-transition:enter-start="opacity-0 translate-y-3"
       x-transition:enter-end="opacity-100 translate-y-0"
       x-transition:leave="transition ease-in duration-150"
       x-transition:leave-start="opacity-100 translate-y-0"
       x-transition:leave-end="opacity-0 translate-y-3"
       role="region"
       aria-label="Cookie Consent Notice"
       class="fixed bottom-3 inset-x-3 sm:bottom-5 sm:left-auto sm:right-5 sm:max-w-md z-50 rounded-2xl bg-[#0F172A] text-[#FAF9F6] border border-[#334155] shadow-[0_20px_50px_-15px_rgba(15,23,42,0.55)] p-4 sm:p-5 space-y-3.5">
    <div class="flex items-start justify-between gap-3">
        <div class="space-y-1">
            <h2 class="font-display text-sm font-bold text-white">Cookie &amp; Privacy Preferences</h2>
            <p class="text-xs text-[#E2E8F0] leading-relaxed">
                We use essential session &amp; security cookies to keep solar inquiry forms safe, plus optional performance telemetry.
                <a href="{{ route('public.cookie_policy') }}" class="font-semibold text-[#FBBF24] hover:text-[#FDE68A] underline underline-offset-2">
                    Cookie Policy
                </a>
            </p>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
        <button type="button"
                @click="acceptAll()"
                class="flex-1 sm:flex-none px-4 py-2 rounded-full bg-[#FFD600] hover:bg-[#FACC15] text-[#0F172A] text-xs font-extrabold transition shadow-sm">
            Accept All
        </button>
        <button type="button"
                @click="acceptEssential()"
                class="flex-1 sm:flex-none px-4 py-2 rounded-full bg-[#1E293B] hover:bg-[#334155] border border-[#475569] text-white text-xs font-semibold transition">
            Essential Only
        </button>
        <a href="{{ route('public.cookie_policy') }}"
           class="text-xs font-medium text-[#CBD5E1] hover:text-white underline underline-offset-2 ml-auto">
            Learn More
        </a>
    </div>
</aside>
