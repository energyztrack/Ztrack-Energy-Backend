@extends('layouts.public')

@section('title', 'Privacy Policy (DPDP Act 2023) — Ztrack Energy Private Limited')
@section('meta_description', 'DPDP Act 2023 compliant Privacy Policy for Ztrack Energy Private Limited (ztrackenergy.com): personal data & KYC collection, PM Surya Ghar purpose, encrypted R2 storage, retention, and user rights.')
@section('canonical_url', route('public.privacy'))

@section('content')
    <section class="bg-[#FAF9F6] border-b border-[#E2E8F0] py-12 lg:py-14">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-3">
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-xs font-bold text-[#065F46] uppercase tracking-wide">
                Legal &amp; DPDP Act 2023 Compliance
            </span>
            <h1 class="font-display text-3xl sm:text-4xl font-extrabold text-[#0F172A]">Privacy Policy</h1>
            <p class="text-sm text-[#475569]">
                Effective Date: January 1, 2026 &bull; <strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong> &bull; Vendor Code: <span class="font-mono text-[#0F172A]">SMB25052726</span> &bull; GSTIN: <span class="font-mono text-[#0F172A]">09AACCZ6168K1ZN</span>
            </p>
        </div>
    </section>

    <section class="bg-white py-12 lg:py-16">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8 text-sm text-[#334155] leading-relaxed">
            <p>
                <strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong> (&ldquo;Ztrack Energy&rdquo;, &ldquo;we&rdquo;, &ldquo;our&rdquo;, &ldquo;us&rdquo;) acts as a Data Fiduciary under the <strong class="text-[#0F172A]">Digital Personal Data Protection Act, 2023 (DPDP Act)</strong> of India. This Privacy Policy explains how we collect, process, store, share, retain, and safeguard personal data submitted via <span class="font-medium text-[#0F172A]">ztrackenergy.com</span> and during rooftop solar execution.
            </p>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">1. What Personal Data We Collect</h2>
                <p>Depending on whether you request a solar consultation or proceed with a commissioned installation, we collect only the details strictly necessary for the service:</p>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li><strong class="text-[#0F172A]">Inquiry &amp; Survey Details:</strong> Consumer Full Name, Mobile Phone Number, Installation Address, City/State, Pincode, System Capacity/Architecture Requirement, and Optional GPS Location Link (Google Maps / WhatsApp pin).</li>
                    <li><strong class="text-[#0F172A]">KYC &amp; Commissioning Documentation (Upon Booking):</strong> Latest Electricity Bill, Aadhaar Card &amp; PAN Card copies, Bank Cancelled Cheque / Security Cheques (for subsidy DBT &amp; Pay After Connection compliance), and Consumer Signature on statutory agreements.</li>
                    <li><strong class="text-[#0F172A]">Technical &amp; Security Logs:</strong> Strictly necessary CSRF/session tokens, rate-limit metadata, and optional Web Vitals telemetry (only if consented via Cookie Preferences).</li>
                </ul>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">2. Purpose of Collection &amp; Lawful Processing</h2>
                <p>We process your personal data strictly for the following specified purposes with your explicit consent:</p>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li>Preparing customized rooftop solar engineering quotations and scheduling a free technical site survey.</li>
                    <li>Filing and tracking <strong class="text-[#0F172A]">PM Surya Ghar Muft Bijli Yojana</strong> (Central &amp; State DBT) subsidy applications under Vendor Code <span class="font-mono">SMB25052726</span>.</li>
                    <li>Coordinating <strong class="text-[#0F172A]">DISCOM net-metering</strong> approvals, load enhancement, and bidirectional meter commissioning (PVVNL, DVVNL, MVVNL, PuVVNL, NPCL, BSES, TPDDL).</li>
                    <li>Facilitating <strong class="text-[#0F172A]">bank solar loan processing</strong> (including JanSamarth portal documentation) when opted by the consumer.</li>
                    <li>Executing physical rooftop solar installation, 21-point photo/video quality audits, and 25-year OEM warranty serial registration.</li>
                </ul>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">3. Storage, Encryption &amp; Access Security</h2>
                <p>
                    We do <strong class="text-[#0F172A]">not</strong> sell, rent, or trade your personal information to third-party marketing brokers. All KYC documents, electricity bills, bank cheques, and signatures are stored in encrypted form on Indian / Cloudflare R2 private object storage infrastructure, protected by:
                </p>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li>Strict Role-Based Access Control (RBAC) ensuring staff only view records assigned to their operational stage.</li>
                    <li>Short-lived cryptographically signed download URLs, TLS encryption in transit, and encrypted database fields for sensitive Aadhaar/PAN/cheque identifiers.</li>
                    <li>Immutable audit logs tracking access to sensitive KYC records.</li>
                </ul>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">4. Authorised Disclosures</h2>
                <p>
                    Your documents are shared strictly on a need-to-know basis with: (a) relevant State Electricity DISCOMs and CEIG inspectors, (b) MNRE / PM Surya Ghar / UPNEDA / Delhi State subsidy portals, and (c) scheduled commercial banks or NBFCs explicitly selected by you for solar loan processing.
                </p>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">5. Data Retention Policy</h2>
                <p>
                    Inquiry data for leads that do not convert is retained for up to <strong class="text-[#0F172A]">24 months</strong> for customer support unless earlier deletion is requested. For commissioned solar installations, project, GST billing, DISCOM compliance, and serialized warranty records are retained for the statutory tax/regulatory period and active warranty lifecycle, after which records are securely purged or anonymized.
                </p>
            </div>

            <div class="space-y-3">
                <h2 class="font-display text-lg font-bold text-[#0F172A]">6. Your Rights Under India DPDP Act 2023</h2>
                <p>As a Data Principal, you have the right to:</p>
                <ul class="list-disc pl-5 space-y-1.5">
                    <li><strong class="text-[#0F172A]">Right to Access:</strong> Request a summary of your personal data held by Ztrack Energy and the processing activities undertaken.</li>
                    <li><strong class="text-[#0F172A]">Right to Correction &amp; Updating:</strong> Request correction of inaccurate, incomplete, or outdated personal details.</li>
                    <li><strong class="text-[#0F172A]">Right to Erasure &amp; Consent Withdrawal:</strong> Withdraw consent or request deletion of your personal data where retention is no longer required by law, DISCOM audit, or active warranty obligations.</li>
                    <li><strong class="text-[#0F172A]">Right to Grievance Redressal:</strong> Escalate any privacy concern directly to our Grievance Officer below.</li>
                </ul>
            </div>

            <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-6 space-y-2">
                <h2 class="font-display text-base font-bold text-[#0F172A]">7. Grievance Officer &amp; Corporate Contact</h2>
                <p><strong class="text-[#0F172A]">Ztrack Energy Private Limited</strong> (GSTIN: <span class="font-mono">09AACCZ6168K1ZN</span> &bull; Vendor Code: <span class="font-mono">SMB25052726</span>)</p>
                <p>Registered Office: H. No. 12, Turtipur Ilha, Near Aara Machine, Sambhal, Moradabad, UP - 244302</p>
                <p>
                    Email for Access / Correction / Deletion Requests: <a href="mailto:admin@ztrackenergy.com" class="text-[#065F46] font-semibold underline hover:text-[#047857]">admin@ztrackenergy.com</a> &bull;
                    Phone: <a href="tel:+919411226000" class="text-[#065F46] font-semibold underline hover:text-[#047857] tabular-nums">+91 9411226000</a>
                </p>
            </div>
        </div>
    </section>
@endsection
