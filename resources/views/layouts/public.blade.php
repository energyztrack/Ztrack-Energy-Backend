<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Ztrack Energy Private Limited — Rooftop Solar & PM Surya Ghar EPC')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ztrack_logo.png') }}">
    <meta name="description" content="@yield('meta_description', 'Ztrack Energy Private Limited is a PM Surya Ghar registered solar EPC vendor (SMB25052726) delivering DCR bifacial rooftop solar systems across Delhi NCR, Sambhal, Moradabad, and Uttar Pradesh.')">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="bg-[#FAF9F6] text-[#0F172A] font-sans antialiased min-h-screen flex flex-col selection:bg-[#D1FAE5] selection:text-[#065F46]">
    @include('public.partials.navbar')

    <main class="flex-1">
        @yield('content')
    </main>

    @include('public.partials.footer')
    @stack('scripts')
</body>
</html>
