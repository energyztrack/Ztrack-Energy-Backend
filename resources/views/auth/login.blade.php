@extends('layouts.portal')

@section('title', 'Ztrack Energy — Operations Portal Login')

@section('content')
<div class="min-h-screen bg-slate-900 flex items-center justify-center p-4" x-data="{ email: '{{ old('email') }}', password: '' }">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl p-8 space-y-6">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-500 text-slate-950 flex items-center justify-center font-black text-xl">Z</div>
                <div>
                    <h1 class="font-bold text-lg text-slate-900">Ztrack Operations</h1>
                    <p class="text-xs text-slate-500">Admin &amp; Team Web Portal</p>
                </div>
            </div>
            <a href="{{ route('public.inquiry') }}" class="text-xs font-semibold text-amber-600 hover:underline">Public Form</a>
        </div>

        @if ($errors->any())
            <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.submit') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Work Email</label>
                <input type="email" name="email" x-model="email" required autofocus
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" x-model="password" required
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
            </div>
            <div class="flex items-center justify-between text-xs">
                <label class="inline-flex items-center gap-2 text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300"> Keep me signed in
                </label>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-sm transition">
                Sign In to Portal &rarr;
            </button>
        </form>

        <div class="border-t border-slate-100 pt-4">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-2">Seeded Team Accounts (Quick Fill)</p>
            <div class="grid grid-cols-2 gap-2 text-xs">
                <button type="button" @click="email='superadmin@ztrackenergy.com';password='SuperAdmin@12345'" class="px-2.5 py-1.5 rounded-lg bg-amber-50 border border-amber-200 hover:bg-amber-100 text-left font-medium">Super Admin</button>
                <button type="button" @click="email='admin@ztrackenergy.com';password='Admin@12345'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Admin</button>
                <button type="button" @click="email='telesales@ztrackenergy.com';password='Ztrack@123'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Tele-Sales</button>
                <button type="button" @click="email='sales@ztrackenergy.com';password='Ztrack@123'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Sales Exec</button>
                <button type="button" @click="email='docs@ztrackenergy.com';password='Ztrack@123'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Documentator</button>
                <button type="button" @click="email='subsidy@ztrackenergy.com';password='Ztrack@123'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Subsidy Team</button>
                <button type="button" @click="email='collection@ztrackenergy.com';password='Ztrack@123'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Collection Team</button>
                <button type="button" @click="email='installer@ztrackenergy.com';password='Ztrack@123'" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-left font-medium">Installer</button>
            </div>
        </div>
    </div>
</div>
@endsection
