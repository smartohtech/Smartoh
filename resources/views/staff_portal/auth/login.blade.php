@php
    $brandColor = $brandedTenant?->brand_color ?: '#06b6d4';
    $accentColor = $brandedTenant?->accent_color ?: '#4f46e5';
    $ispName = $brandedTenant?->name ?: 'Smartoh Staff Portal';
    $ispLogo = $brandedTenant?->logo_url ?? null;
@endphp
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Employee Sign In — {{ $ispName }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #050a14; }
    </style>
</head>
<body class="min-h-screen flex flex-col justify-between bg-[#050a14] text-slate-100 relative overflow-x-hidden">
    <!-- Ambient Background Glow -->
    <div class="pointer-events-none fixed inset-0 overflow-hidden z-0">
        <div class="absolute -top-32 -left-32 w-96 h-96 rounded-full opacity-20 blur-3xl" style="background: {{ $brandColor }};"></div>
        <div class="absolute bottom-0 right-0 w-[28rem] h-[28rem] rounded-full opacity-15 blur-3xl" style="background: {{ $accentColor }};"></div>
    </div>

    <!-- Top Brand Header -->
    <header class="relative z-10 border-b border-slate-800/80 bg-slate-950/60 backdrop-blur-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                @if($ispLogo)
                    <img src="{{ $ispLogo }}" alt="{{ $ispName }}" class="h-9 w-9 rounded-xl object-contain bg-slate-900 p-1 border border-slate-700">
                @else
                    <div class="h-9 w-9 rounded-xl flex items-center justify-center font-extrabold text-white text-sm shadow-lg" style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                        {{ strtoupper(substr($ispName, 0, 2)) }}
                    </div>
                @endif
                <div>
                    <div class="text-sm font-bold text-white tracking-tight">{{ $ispName }}</div>
                    <div class="text-[11px] text-cyan-400 font-medium">Employee Self-Service &amp; Workforce Portal</div>
                </div>
            </div>

            <div class="flex items-center gap-3 text-xs">
                <a href="{{ route('staff.activate') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 font-semibold transition">
                    Activate Staff Account
                </a>
                <a href="{{ route('login') }}" class="text-slate-400 hover:text-white transition">
                    ISP Admin Console &rarr;
                </a>
            </div>
        </div>
    </header>

    <!-- Main Login Card -->
    <main class="relative z-10 flex-1 flex items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-md rounded-2xl border border-slate-800/90 bg-slate-900/85 backdrop-blur-xl p-6 sm:p-8 shadow-2xl space-y-6">
            <div class="text-center space-y-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                    Employer-Provisioned Access Only
                </span>
                <h1 class="text-2xl font-extrabold text-white tracking-tight">Staff Portal Sign In</h1>
                <p class="text-xs text-slate-400">
                    Sign in with your employer-assigned <strong>Staff Number</strong> or work email. Your ISP employer branding and permissions load automatically.
                </p>
            </div>

            @if(session('success'))
                <div class="rounded-xl border border-emerald-500/40 bg-emerald-950/60 px-4 py-3 text-xs text-emerald-200">
                    {{ session('success') }}
                </div>
            @endif

            @if(session('mfa_prompt'))
                <div class="rounded-xl border border-amber-500/40 bg-amber-950/60 px-4 py-3 text-xs text-amber-200">
                    {{ session('mfa_prompt') }}
                </div>
            @endif

            @if($errors->any())
                <div class="rounded-xl border border-rose-500/40 bg-rose-950/60 px-4 py-3 text-xs text-rose-200 space-y-1">
                    @foreach($errors->all() as $err)
                        <div>&bull; {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('staff.login.submit') }}" class="space-y-4 text-xs">
                @csrf
                @if($brandedTenant)
                    <input type="hidden" name="isp" value="{{ $brandedTenant->subdomain }}">
                @endif

                <div>
                    <label class="block text-slate-300 font-semibold mb-1.5">Staff Number or Work Email *</label>
                    <input type="text"
                           name="identifier"
                           value="{{ old('identifier') }}"
                           required
                           autofocus
                           placeholder="e.g. STF-1-89A2 or john@isp.co.ke"
                           class="w-full rounded-xl bg-slate-950 border border-slate-700 focus:border-cyan-500 focus:outline-none px-3.5 py-2.5 text-white font-medium">
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-slate-300 font-semibold">Password *</label>
                        <a href="{{ route('staff.password.forgot') }}" class="text-cyan-400 hover:underline font-medium">Forgot password?</a>
                    </div>
                    <input type="password"
                           name="password"
                           required
                           placeholder="Enter your password"
                           class="w-full rounded-xl bg-slate-950 border border-slate-700 focus:border-cyan-500 focus:outline-none px-3.5 py-2.5 text-white">
                </div>

                @if(old('require_mfa') || session('mfa_prompt'))
                    <div class="p-3.5 rounded-xl bg-slate-950 border border-amber-500/40">
                        <label class="block text-amber-300 font-bold mb-1">6-Digit Multi-Factor Authentication Code *</label>
                        <input type="text"
                               name="mfa_code"
                               maxlength="6"
                               placeholder="123456"
                               class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white font-mono text-sm tracking-widest">
                    </div>
                @endif

                <div class="flex items-center justify-between pt-1">
                    <label class="inline-flex items-center gap-2 text-slate-400 cursor-pointer">
                        <input type="checkbox" name="remember" value="1" class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                        <span>Keep session active on this device</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full py-3 rounded-xl text-white font-bold text-xs uppercase tracking-wider shadow-lg transition hover:opacity-95"
                        style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                    Sign In to Staff Portal
                </button>
            </form>

            <div class="pt-4 border-t border-slate-800/80 text-center space-y-2 text-[11px] text-slate-400">
                <div>
                    Received an account activation invitation from your ISP Employer?
                    <a href="{{ route('staff.activate') }}" class="text-cyan-400 hover:underline font-semibold ml-1">Activate Account</a>
                </div>
                <div class="text-slate-500">
                    Public self-registration is disabled. All employee accounts are provisioned directly by your ISP Administrator.
                </div>
            </div>
        </div>
    </main>

    <footer class="relative z-10 py-4 text-center text-[11px] text-slate-500 border-t border-slate-900">
        Powered by <strong>Smartoh Technologies</strong> &bull; Multi-Tenant ISP Workforce &amp; Employee Self-Service Suite
    </footer>
</body>
</html>
