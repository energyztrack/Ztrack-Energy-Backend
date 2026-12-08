@extends('layouts.public')

@section('title', 'Cookie Policy — Ztrack Energy Private Limited')
@section('meta_description', 'Cookie Policy for Ztrack Energy Private Limited (ztrackenergy.com): strictly necessary session/CSRF cookies, security & rate-limit protections, optional performance analytics, and preference controls.')
@section('canonical_url', route('public.cookie_policy'))

@section('content')
    <section class="bg-[#FAF9F6] border-b border-[#E2E8F0] py-12 lg:py-14">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-3">
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-xs font-bold text-[#065F46] uppercase tracking-wide">
                Legal &amp; Cookie Governance
            </span>
            <h1 class="font-display text-3xl sm:text-4xl font-extrabold text-[#0F172A]">Cookie Policy</h1>
            <p class="text-sm text-[#475569]">
                Effective Date: January 1, 2026 &bull; <strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong> &bull; Vendor Code: <span class="font-mono text-[#0F172A]">SMB25052726</span>
            </p>
        </div>
    </section>

    <section class="bg-white py-12 lg:py-16">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8 text-sm text-[#334155] leading-relaxed">
            <p>
                <strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong> uses a minimal set of cookies and browser storage on <span class="font-medium text-[#0F172A]">ztrackenergy.com</span> to keep inquiry forms secure, prevent abuse, and optionally measure website loading performance. We do not run third-party advertising trackers or sell browsing data.
            </p>

            {{-- Manage Cookie Preferences Interactive Card --}}
            <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-4" x-data="ztrackCookiePreferences()">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <h2 class="font-display text-base font-bold text-[#0F172A]">Your Current Cookie Preference</h2>
                        <p class="text-xs text-[#475569]">
                            Current status:
                            <strong class="text-[#065F46]" x-text="preferenceLabel"></strong>
                        </p>
                    </div>
                    <button type="button"
                            @click="resetPreferences()"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-[#FFD600] hover:bg-[#EAB308] text-[#0F172A] text-xs sm:text-sm font-bold border border-[#CA8A04]/40 shadow-sm transition shrink-0">
                        Manage Cookie Preferences
                    </button>
                </div>
                <p x-show="resetConfirmed" x-cloak role="status" aria-live="polite" class="text-xs font-semibold text-[#065F46]">
                    Cookie preferences cleared. Use the bottom consent banner to select &ldquo;Accept All&rdquo; or &ldquo;Essential Only&rdquo;.
                </p>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">1. Strictly Necessary Session &amp; CSRF Cookies</h2>
                <p>
                    These cookies are essential for core website security and form submission and cannot be switched off:
                </p>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li><strong class="text-[#0F172A]">Session Cookie (<code>ztrack_session</code>):</strong> Maintains encrypted server session state for web form feedback and staff portal authentication (<code class="text-xs">HttpOnly</code>, <code class="text-xs">SameSite=Lax</code>).</li>
                    <li><strong class="text-[#0F172A]">CSRF Protection Cookie (<code>XSRF-TOKEN</code>):</strong> Protects public inquiry and login forms against Cross-Site Request Forgery attacks.</li>
                    <li><strong class="text-[#0F172A]">Consent Preference Record (<code>ztrack_cookie_consent</code>):</strong> Remembers whether you selected &ldquo;Accept All&rdquo; or &ldquo;Essential Only&rdquo; in both cookie and <code class="text-xs">localStorage</code> so the banner does not repeatedly interrupt you.</li>
                </ul>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">2. Security &amp; Rate-Limit Cookies / Protections</h2>
                <p>
                    Our edge and application firewalls enforce rate-limiting and anti-spam verification on public inquiry and authentication endpoints to protect consumer inquiry queues from automated abuse. These controls do not build marketing profiles.
                </p>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">3. Optional Performance &amp; Analytics Preferences</h2>
                <p>
                    When you click <strong class="text-[#0F172A]">&ldquo;Accept All&rdquo;</strong>, lightweight first-party Real-User Monitoring (Core Web Vitals: LCP, INP, CLS) records anonymous page-speed telemetry to help our engineering team keep the site fast on Indian mobile networks. If you choose <strong class="text-[#0F172A]">&ldquo;Essential Only&rdquo;</strong>, optional performance telemetry is disabled.
                </p>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">4. Third-Party Embeds (Google Maps)</h2>
                <p>
                    Embedded office location maps on our Contact page remain blocked behind a click-to-load facade until you explicitly click <strong class="text-[#0F172A]">&ldquo;Load Interactive Map&rdquo;</strong>, preventing third-party map trackers from firing before your interaction.
                </p>
            </div>

            <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-2">
                <h2 class="font-display text-base font-bold text-[#0F172A]">Questions About Cookies?</h2>
                <p><strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong> &bull; GSTIN: <span class="font-mono">09AACCZ6168K1ZN</span> &bull; Vendor Code: <span class="font-mono">SMB25052726</span></p>
                <p>H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad, UP - 244302</p>
                <p>
                    Email: <a href="mailto:admin@ztrackenergy.com" class="text-[#065F46] font-semibold underline hover:text-[#047857]">admin@ztrackenergy.com</a> &bull;
                    Phone: <a href="tel:+919411226000" class="text-[#065F46] font-semibold underline hover:text-[#047857] tabular-nums">+91 9411226000</a>
                </p>
            </div>
        </div>
    </section>
@endsection
