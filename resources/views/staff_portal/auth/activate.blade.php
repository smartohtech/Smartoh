@php
    $brandColor = $brandedTenant?->brand_color ?: '#06b6d4';
    $accentColor = $brandedTenant?->accent_color ?: '#4f46e5';
    $ispName = $brandedTenant?->name ?: 'Smartoh Staff Portal';
@endphp
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Activate Staff Account — {{ $ispName }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: 'Inter', sans-serif; background-color: #050a14; }</style>
</head>
<body class="min-h-screen flex flex-col justify-between bg-[#050a14] text-slate-100">
    <header class="border-b border-slate-800/80 bg-slate-950/70">
        <div class="max-w-5xl mx-auto px-4 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-xl flex items-center justify-center font-extrabold text-white text-sm" style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                    {{ strtoupper(substr($ispName, 0, 2)) }}
                </div>
                <div>
                    <div class="text-sm font-bold text-white">{{ $ispName }}</div>
                    <div class="text-[11px] text-cyan-400">Employee Account Activation</div>
                </div>
            </div>
            <a href="{{ route('staff.login') }}" class="text-xs text-cyan-400 hover:underline font-semibold">&larr; Back to Staff Login</a>
        </div>
    </header>

    <main class="flex-1 flex items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900/90 p-6 sm:p-8 shadow-2xl space-y-5">
            <div>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                    Employer Invitation Activation
                </span>
                <h1 class="text-xl font-extrabold text-white mt-2">Activate Your Staff Portal Account</h1>
                @if($employee)
                    <p class="text-xs text-slate-300 mt-1">
                        Welcome, <strong>{{ $employee->name }}</strong> ({{ $employee->roleLabel() }} at <strong>{{ $employee->tenant?->name }}</strong>).
                        Confirm your Staff Number and set your personal password below.
                    </p>
                @else
                    <p class="text-xs text-slate-400 mt-1">
                        Enter the Activation Token and Staff Number provided by your ISP Administrator to set your password and activate your portal.
                    </p>
                @endif
            </div>

            @if($errors->any())
                <div class="rounded-xl border border-rose-500/40 bg-rose-950/60 px-4 py-3 text-xs text-rose-200 space-y-1">
                    @foreach($errors->all() as $err)
                        <div>&bull; {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('staff.activate.submit') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block text-slate-300 font-semibold mb-1">Employer Activation Token *</label>
                    <input type="text"
                           name="activation_token"
                           value="{{ old('activation_token', $token) }}"
                           required
                           placeholder="Paste your 40-character invitation token"
                           class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-cyan-300 font-mono">
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1">Assigned Staff Number *</label>
                    <input type="text"
                           name="staff_number"
                           value="{{ old('staff_number', $employee?->staff_id_number) }}"
                           required
                           placeholder="e.g. STF-1-89A2"
                           class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white font-mono">
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1">Set Personal Password (Min 8 chars) *</label>
                    <input type="password"
                           name="password"
                           required
                           class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                </div>

                <div>
                    <label class="block text-slate-300 font-semibold mb-1">Confirm Personal Password *</label>
                    <input type="password"
                           name="password_confirmation"
                           required
                           class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                </div>

                <button type="submit"
                        class="w-full py-3 rounded-xl text-white font-bold uppercase tracking-wider shadow-lg"
                        style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                    Activate Account &amp; Enter Portal
                </button>
            </form>
        </div>
    </main>

    <footer class="py-4 text-center text-[11px] text-slate-500 border-t border-slate-900">
        Smartoh Technologies &bull; Multi-Tenant Employee Self-Service Portal
    </footer>
</body>
</html>
