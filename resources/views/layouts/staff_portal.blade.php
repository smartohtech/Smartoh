@php
    /** @var \App\Models\Tenant|null $tenant */
    $tenant = $tenant ?? ($technician->tenant ?? null);
    $brandColor = $tenant?->brand_color ?: '#0891b2';
    $accentColor = $tenant?->accent_color ?: '#4f46e5';
    $companyName = $tenant?->name ?: 'Smartoh ISP Partner';
    $companyLogo = $tenant?->logo_url ?? null;
    $companyEmail = $tenant?->company_email ?: 'hr@smartoh.com';
    $companyPhone = $tenant?->company_phone ?: '+254 700 000 000';
@endphp
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $companyName . ' — Smartoh Staff Portal')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        :root {
            --isp-brand: {{ $brandColor }};
            --isp-accent: {{ $accentColor }};
        }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: #060b16;
            color: #f1f5f9;
        }
        [x-cloak] { display: none !important; }
        .isp-brand-gradient {
            background: linear-gradient(135deg, var(--isp-brand), var(--isp-accent));
        }
        .isp-brand-border {
            border-color: color-mix(in srgb, var(--isp-brand) 45%, transparent);
        }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="min-h-screen bg-[#060b16] text-slate-100 antialiased selection:bg-cyan-500 selection:text-white">
    @yield('portal_body')
</body>
</html>
