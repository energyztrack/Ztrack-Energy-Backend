<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Ztrack Energy Private Limited — Rooftop Solar & PM Surya Ghar EPC')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/ztrack_logo.png') }}">
    <meta name="description" content="@yield('meta_description', 'Ztrack Energy Private Limited is a PM Surya Ghar registered solar EPC vendor (SMB25052726) delivering DCR bifacial rooftop solar systems across Delhi NCR, Sambhal, Moradabad, and Uttar Pradesh.')">
    <meta name="keywords" content="@yield('meta_keywords', 'PM Surya Ghar solar subsidy, rooftop solar EPC India, Ztrack Energy, Sambhal solar EPC, Moradabad rooftop solar, Delhi NCR solar panel subsidy, DCR bifacial solar installation')">
    <meta name="robots" content="@yield('meta_robots', 'index, follow')">
    <meta name="author" content="Ztrack Energy Private Limited">
    <link rel="canonical" href="@yield('canonical_url', url()->current())">

    <!-- Open Graph -->
    <meta property="og:site_name" content="Ztrack Energy Private Limited">
    <meta property="og:locale" content="en_IN">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="@yield('title', 'Ztrack Energy Private Limited — Rooftop Solar & PM Surya Ghar EPC')">
    <meta property="og:description" content="@yield('meta_description', 'Ztrack Energy Private Limited is a PM Surya Ghar registered solar EPC vendor (SMB25052726) delivering DCR bifacial rooftop solar systems across Delhi NCR, Sambhal, Moradabad, and Uttar Pradesh.')">
    <meta property="og:url" content="@yield('canonical_url', url()->current())">
    <meta property="og:image" content="@yield('og_image', asset('images/ztrack_logo.png'))">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title', 'Ztrack Energy Private Limited — Rooftop Solar & PM Surya Ghar EPC')">
    <meta name="twitter:description" content="@yield('meta_description', 'Ztrack Energy Private Limited is a PM Surya Ghar registered solar EPC vendor (SMB25052726) delivering DCR bifacial rooftop solar systems across Delhi NCR, Sambhal, Moradabad, and Uttar Pradesh.')">
    <meta name="twitter:image" content="@yield('og_image', asset('images/ztrack_logo.png'))">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @php
        $ztrackOrgSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => 'Ztrack Energy Private Limited',
            'url' => url('/'),
            'logo' => asset('images/ztrack_logo.png'),
            'image' => asset('images/ztrack_logo.png'),
            'telephone' => '+91-9411226000',
            'email' => 'admin@ztrackenergy.com',
            'priceRange' => '₹₹',
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => 'Sambhal',
                'addressRegion' => 'Uttar Pradesh',
                'addressCountry' => 'IN',
            ],
            'areaServed' => ['Delhi NCR', 'Sambhal', 'Moradabad', 'Amroha', 'Rampur', 'Noida', 'Ghaziabad', 'Uttar Pradesh'],
            'description' => 'MNRE PM Surya Ghar registered rooftop solar EPC company (Vendor ID: SMB25052726) delivering DCR bifacial rooftop solar installations and subsidy processing.',
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($ztrackOrgSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @stack('structured_data')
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
