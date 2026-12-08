@extends('layouts.portal')

@section('title', 'Ztrack Energy — Operations Portal Login')

@section('content')
<div class="min-h-screen bg-slate-900 flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl p-8 space-y-6">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
                @include('public.partials.picture', [
                    'src' => 'images/ztrack_logo.png',
                    'alt' => 'Ztrack Energy Logo',
                    'width' => 42,
                    'height' => 42,
                    'decoding' => 'async',
                    'class' => 'w-[42px] h-[42px] rounded-[10px] object-contain shrink-0',
                ])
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
                <input type="email" name="email" value="{{ old('email') }}" required autofocus
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required
                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-amber-500 outline-none">
            </div>
            @if (session('two_factor_required') || $errors->has('otp'))
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Authenticator Code (2FA)</label>
                    <input type="text" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required
                           class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm tracking-widest focus:ring-2 focus:ring-amber-500 outline-none">
                </div>
            @endif
            <div class="flex items-center justify-between text-xs">
                <label class="inline-flex items-center gap-2 text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300"> Keep me signed in
                </label>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-sm transition">
                Sign In to Portal &rarr;
            </button>
        </form>
    </div>
</div>
@endsection
