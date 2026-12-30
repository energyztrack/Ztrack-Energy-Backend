@extends('layouts.public')

@section('title', 'Customer Support & Solar Service Complaint — Ztrack Energy Private Limited')
@section('meta_description', 'Register a solar service complaint, inverter fault, generation query, or track your live repair ticket with Ztrack Energy Private Limited.')
@section('meta_keywords', 'Ztrack Energy customer complaint, solar service support, inverter repair ticket, PM Surya Ghar complaint status')

@section('content')
    {{-- Page Hero --}}
    <section class="bg-[#FAF9F6] border-b border-[#E2E8F0] py-12 lg:py-14">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-3xl space-y-3">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#FEF3C7] border border-[#FDE68A] text-xs font-bold text-[#92400E]">
                    @include('public.partials.icon', ['name' => 'wrench', 'class' => 'w-3.5 h-3.5 text-[#92400E]'])
                    <span>Customer Support &amp; Service Desk</span>
                </div>
                <h1 class="font-display text-3xl sm:text-4xl font-extrabold tracking-tight text-[#0F172A]">
                    Customer Support &amp; Complaint Portal
                </h1>
                <p class="text-base text-[#475569] leading-relaxed">
                    Submit a service request or technical complaint for your rooftop solar system. Every ticket is routed directly to our Operations Manager and Service Admin team with live status tracking.
                </p>
            </div>
        </div>
    </section>

    {{-- Complaint Submission + Live Ticket Tracker --}}
    <section class="bg-white py-12 lg:py-16" x-data="ztrackComplaintPage()">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-12 gap-10 items-start">
                {{-- Left Column: Submit a Complaint Form --}}
                <div class="lg:col-span-7">
                    <div class="bg-white rounded-3xl border border-[#E2E8F0] shadow-[0_20px_60px_-28px_rgba(15,23,42,0.16)] p-6 sm:p-8">
                        <template x-if="submittedTicket">
                            <div class="py-2 space-y-5" role="status" aria-live="polite">
                                <div class="flex items-start gap-4">
                                    <div class="w-12 h-12 rounded-2xl bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] flex items-center justify-center shrink-0">
                                        @include('public.partials.icon', ['name' => 'check-circle-2', 'class' => 'w-6 h-6'])
                                    </div>
                                    <div>
                                        <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]">
                                            Service Ticket Registered
                                        </span>
                                        <h2 class="font-display text-xl font-bold text-[#0F172A] mt-2">
                                            Thank You, <span x-text="submittedTicket.consumer_name"></span>
                                        </h2>
                                        <p class="text-sm text-[#475569] mt-1 leading-relaxed">
                                            Your complaint has been transmitted directly to our Operations Manager &amp; Admin desk. Save your Ticket ID below to track live updates.
                                        </p>
                                    </div>
                                </div>

                                <div class="rounded-2xl bg-[#FAF9F6] border border-[#E2E8F0] p-4 space-y-3 text-sm">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wider text-[#475569]">Complaint Ticket ID</span>
                                        <span class="font-mono text-base font-bold text-[#065F46] tabular-nums px-3 py-1 rounded-xl bg-white border border-[#E2E8F0]"
                                              x-text="submittedTicket.complaint_code"></span>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-[#475569]">Issue Category</span>
                                        <span class="font-semibold text-[#0F172A]" x-text="submittedTicket.category_label"></span>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-[#475569]">Current Status</span>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-[#FEF3C7] text-[#92400E] border border-[#FDE68A]"
                                              x-text="submittedTicket.status_label || 'Open'"></span>
                                    </div>
                                    <template x-if="submittedTicket.project_code">
                                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#E2E8F0]">
                                            <span class="text-[#475569]">Linked Solar Project</span>
                                            <span class="font-mono font-bold text-[#0F172A]" x-text="submittedTicket.project_code"></span>
                                        </div>
                                    </template>
                                </div>

                                <div class="flex flex-col sm:flex-row gap-3">
                                    <button type="button"
                                            @click="trackByCode(submittedTicket.complaint_code)"
                                            class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-[#065F46] hover:bg-[#047857] text-white text-sm font-semibold transition">
                                        <span>Track Ticket Status Now</span>
                                        @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                                    </button>
                                    <button type="button"
                                            @click="resetForm()"
                                            class="px-4 py-3 rounded-xl bg-[#FAF9F6] hover:bg-[#F3F4F6] border border-[#E2E8F0] text-[#0F172A] text-sm font-semibold transition">
                                        Submit Another Complaint
                                    </button>
                                </div>
                            </div>
                        </template>

                        <form x-show="!submittedTicket" @submit.prevent="submitComplaint" class="space-y-5" enctype="multipart/form-data">
                            <div class="border-b border-[#E2E8F0] pb-4">
                                <h2 class="font-display text-xl font-bold tracking-tight text-[#0F172A]">Submit a Complaint</h2>
                                <p class="text-xs text-[#475569] mt-1">All complaints are reviewed promptly by Ztrack Engineering &amp; Operations.</p>
                            </div>

                            <div x-show="formError" x-cloak class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium" role="alert" x-text="formError"></div>

                            <div class="grid sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="complaint_name" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Full Name *</label>
                                    <input id="complaint_name" type="text" x-model.trim="form.consumer_name" required placeholder="e.g. Rajesh Kumar Sharma"
                                           class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                                </div>
                                <div>
                                    <label for="complaint_phone" class="block text-xs font-semibold text-[#0F172A] mb-1.5">10-Digit Mobile Number *</label>
                                    <div class="flex rounded-xl border border-[#E2E8F0] bg-white focus-within:border-[#065F46] focus-within:ring-2 focus-within:ring-[#065F46]/15 overflow-hidden transition">
                                        <span class="inline-flex items-center px-3 bg-[#FAF9F6] border-r border-[#E2E8F0] text-xs font-semibold text-[#475569] tabular-nums">+91</span>
                                        <input id="complaint_phone" type="tel" x-model.trim="form.phone" required inputmode="numeric" maxlength="15" placeholder="98XXXXXXXX"
                                               class="w-full px-3 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] outline-none tabular-nums">
                                    </div>
                                </div>
                            </div>

                            <div class="grid sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="complaint_ca" class="block text-xs font-semibold text-[#0F172A] mb-1.5">CA Number / Project ID (Optional)</label>
                                    <input id="complaint_ca" type="text" x-model.trim="form.ca_number" placeholder="e.g. UP1234567890 or ZTR-2026-0001"
                                           class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                                </div>
                                <div>
                                    <label for="complaint_category" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Issue Category *</label>
                                    <select id="complaint_category" x-model="form.category" required
                                            class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3 py-2.5 text-sm text-[#0F172A] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                                        <option value="generation_issue">Low / No Solar Generation</option>
                                        <option value="inverter_fault">Inverter Fault / Error</option>
                                        <option value="panel_structure">Panel / Mounting Structure Issue</option>
                                        <option value="net_metering_delay">Net Metering Delay</option>
                                        <option value="subsidy_query">PM Surya Ghar / State Subsidy Query</option>
                                        <option value="other">Other Support Issue</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid sm:grid-cols-12 gap-4">
                                <div class="sm:col-span-4">
                                    <label for="complaint_pincode" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Pincode *</label>
                                    <input id="complaint_pincode" type="text" x-model.trim="form.pincode" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="e.g. 244302"
                                           class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] tabular-nums placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                                </div>
                                <div class="sm:col-span-8">
                                    <label for="complaint_address" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Site Address *</label>
                                    <input id="complaint_address" type="text" x-model.trim="form.address" required placeholder="House No, Mohalla/Sector, City"
                                           class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                                </div>
                            </div>

                            <div>
                                <label for="complaint_description" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Detailed Description *</label>
                                <textarea id="complaint_description" x-model.trim="form.description" required rows="4" minlength="10" maxlength="3000"
                                          placeholder="Describe the fault code on inverter, low unit generation, structural concern, or subsidy/net-metering delay..."
                                          class="w-full rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition"></textarea>
                            </div>

                            <div>
                                <label for="complaint_attachment" class="block text-xs font-semibold text-[#0F172A] mb-1.5">Photo or PDF Attachment (Optional — JPG, PNG, WEBP, PDF up to 15 MB)</label>
                                <input id="complaint_attachment" x-ref="attachmentInput" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf"
                                       @change="onFileChange($event)"
                                       class="w-full rounded-xl border border-[#E2E8F0] bg-[#FAF9F6] px-3 py-2 text-xs text-[#0F172A] file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-[#065F46] file:text-white file:font-semibold hover:file:bg-[#047857]">
                                <p x-show="attachmentLabel" x-cloak class="text-[11px] font-medium text-[#065F46] mt-1" x-text="attachmentLabel"></p>
                            </div>

                            <div class="rounded-xl bg-[#FAF9F6] border border-[#E2E8F0] p-3.5 space-y-2">
                                <label for="complaint_dpdp_consent" class="flex items-start gap-2.5 cursor-pointer select-none">
                                    <input id="complaint_dpdp_consent" type="checkbox" x-model="form.dpdp_consent" required
                                           class="mt-0.5 h-4 w-4 rounded border-[#64748B] text-[#065F46] focus:ring-[#065F46]">
                                    <span class="text-xs text-[#0F172A] leading-relaxed">
                                        I consent to Ztrack Energy Private Limited processing my contact, address, and complaint details for service resolution under the <a href="{{ route('public.privacy') }}" class="underline font-semibold text-[#065F46]">Privacy Policy</a> and <a href="{{ route('public.terms') }}" class="underline font-semibold text-[#065F46]">Terms &amp; Conditions</a>.
                                    </span>
                                </label>
                            </div>

                            <button type="submit" :disabled="submitting"
                                    class="w-full inline-flex items-center justify-center gap-2 py-3.5 px-6 rounded-xl bg-[#065F46] hover:bg-[#047857] text-white font-bold text-sm shadow-sm transition disabled:opacity-60">
                                <span x-show="!submitting">Submit Service Complaint</span>
                                <span x-show="submitting" x-cloak>Submitting Complaint...</span>
                                @include('public.partials.icon', ['name' => 'arrow-right', 'class' => 'w-4 h-4'])
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Right Column: Track Complaint Status Box + Support Desk Card --}}
                <div class="lg:col-span-5 space-y-6">
                    <div class="rounded-3xl border border-[#E2E8F0] bg-[#FAF9F6] p-6 space-y-4 shadow-sm">
                        <div class="space-y-1">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-xs font-semibold text-[#065F46]">
                                @include('public.partials.icon', ['name' => 'gauge', 'class' => 'w-3.5 h-3.5 text-[#065F46]'])
                                <span>Live Ticket Lookup</span>
                            </span>
                            <h2 class="font-display text-lg font-extrabold text-[#0F172A] pt-1">Track Complaint Status</h2>
                            <p class="text-xs text-[#475569]">Enter your Complaint Ticket ID (e.g. ZTC-2026-0001) or 10-digit registered mobile number.</p>
                        </div>

                        <form @submit.prevent="trackComplaint()" class="space-y-3">
                            <div class="flex gap-2">
                                <input type="text" x-model.trim="trackQuery" required placeholder="ZTC-2026-0001 or 98XXXXXXXX"
                                       class="flex-1 rounded-xl border border-[#E2E8F0] bg-white px-3.5 py-2.5 text-sm text-[#0F172A] placeholder:text-[#64748B] focus:border-[#065F46] focus:ring-2 focus:ring-[#065F46]/15 outline-none transition">
                                <button type="submit" :disabled="tracking"
                                        class="px-4 py-2.5 rounded-xl bg-[#0F172A] hover:bg-[#1E293B] text-white text-xs font-bold transition disabled:opacity-60">
                                    <span x-text="tracking ? 'Checking...' : 'Track'"></span>
                                </button>
                            </div>
                        </form>

                        <div x-show="trackError" x-cloak class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium" x-text="trackError"></div>

                        <template x-if="trackedTickets.length > 0">
                            <div class="space-y-3 pt-1">
                                <template x-for="ticket in trackedTickets" :key="ticket.complaint_code">
                                    <div class="rounded-2xl bg-white border border-[#E2E8F0] p-4 space-y-2 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-mono font-bold text-sm text-[#0F172A]" x-text="ticket.complaint_code"></span>
                                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                                  :class="{
                                                      'bg-[#FEF3C7] text-[#92400E] border-[#FDE68A]': ticket.status === 'open',
                                                      'bg-blue-50 text-blue-800 border-blue-200': ticket.status === 'in_progress',
                                                      'bg-indigo-50 text-indigo-800 border-indigo-200': ticket.status === 'installer_assigned',
                                                      'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]': ticket.status === 'resolved'
                                                  }"
                                                  x-text="ticket.status_label"></span>
                                        </div>
                                        <div class="text-[#475569]">
                                            <strong class="text-[#0F172A]" x-text="ticket.consumer_name"></strong>
                                            &bull; <span x-text="ticket.category_label"></span>
                                        </div>
                                        <template x-if="ticket.assigned_technician_name">
                                            <div class="text-[#065F46] font-semibold">
                                                Assigned Field Technician: <span x-text="ticket.assigned_technician_name"></span>
                                            </div>
                                        </template>
                                        <template x-if="ticket.resolution_notes">
                                            <div class="p-2.5 rounded-xl bg-[#FAF9F6] border border-[#E2E8F0] text-[#0F172A]">
                                                <div class="text-[10px] font-bold uppercase text-[#475569]">Service Remarks</div>
                                                <p class="mt-0.5" x-text="ticket.resolution_notes"></p>
                                            </div>
                                        </template>
                                        <div class="text-[11px] text-[#64748B]" x-show="ticket.created_at"
                                             x-text="'Submitted: ' + String(ticket.created_at).slice(0, 10)"></div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <div class="rounded-3xl border border-[#E2E8F0] bg-white p-6 space-y-3 text-sm">
                        <h3 class="font-display font-bold text-[#0F172A]">Direct Engineering Escalation</h3>
                        <p class="text-xs text-[#475569] leading-relaxed">
                            For urgent inverter shutdowns or electrical safety checks, reach our service helpline directly during support hours (Mon–Sat, 9:30 AM – 6:30 PM IST).
                        </p>
                        <div class="flex flex-wrap gap-2.5 pt-1">
                            <a href="tel:+919411226000"
                               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-[#ECFDF5] border border-[#A7F3D0] text-[#065F46] text-xs font-bold tabular-nums hover:bg-[#D1FAE5] transition">
                                @include('public.partials.icon', ['name' => 'phone', 'class' => 'w-3.5 h-3.5'])
                                <span>+91 9411226000</span>
                            </a>
                            <a href="mailto:admin@ztrackenergy.com"
                               class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-[#FAF9F6] border border-[#E2E8F0] text-[#0F172A] text-xs font-semibold hover:bg-[#F1F5F9] transition">
                                @include('public.partials.icon', ['name' => 'mail', 'class' => 'w-3.5 h-3.5'])
                                <span>admin@ztrackenergy.com</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
