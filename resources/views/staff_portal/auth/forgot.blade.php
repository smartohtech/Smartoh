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
    <title>Password Reset — {{ $ispName }}</title>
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
                    <div class="text-[11px] text-cyan-400">Staff Account Recovery</div>
                </div>
            </div>
            <a href="{{ route('staff.login') }}" class="text-xs text-cyan-400 hover:underline font-semibold">&larr; Back to Staff Login</a>
        </div>
    </header>

    <main class="flex-1 flex items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900/90 p-6 sm:p-8 shadow-2xl space-y-5">
            <div>
                <h1 class="text-xl font-extrabold text-white">Staff Password Reset</h1>
                <p class="text-xs text-slate-400 mt-1">
                    Request a password reset verification code using your Staff Number or work email, or complete your password reset below.
                </p>
            </div>

            @if(session('success'))
                <div class="rounded-xl border border-emerald-500/40 bg-emerald-950/60 px-4 py-3 text-xs text-emerald-200">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="rounded-xl border border-rose-500/40 bg-rose-950/60 px-4 py-3 text-xs text-rose-200 space-y-1">
                    @foreach($errors->all() as $err)
                        <div>&bull; {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <!-- Step 1: Request Reset Token -->
            <form method="POST" action="{{ route('staff.password.reset') }}" class="space-y-3 text-xs border-b border-slate-800 pb-5">
                @csrf
                <input type="hidden" name="action" value="request_token">
                <div>
                    <label class="block text-slate-300 font-semibold mb-1">Step 1: Enter Staff Number or Work Email *</label>
                    <div class="flex gap-2">
                        <input type="text" name="identifier" required placeholder="e.g. STF-1-89A2" class="flex-1 rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-white">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-cyan-300 font-bold whitespace-nowrap">
                            Send Code
                        </button>
                    </div>
                </div>
            </form>

            <!-- Step 2: Reset Password with Token -->
            <form method="POST" action="{{ route('staff.password.reset') }}" class="space-y-3.5 text-xs">
                @csrf
                <input type="hidden" name="action" value="complete_reset">
                <div class="font-bold text-slate-300">Step 2: Verify Code &amp; Set New Password</div>
                <div>
                    <label class="block text-slate-400 mb-1">Staff Number *</label>
                    <input type="text" name="staff_number" value="{{ session('reset_staff_number', old('staff_number')) }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-white font-mono">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">8-Character Reset Code *</label>
                    <input type="text" name="reset_token" value="{{ session('reset_token_generated', old('reset_token')) }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-cyan-300 font-mono">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">New Password (Min 8 chars) *</label>
                    <input type="password" name="password" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-white">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Confirm New Password *</label>
                    <input type="password" name="password_confirmation" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-white">
                </div>
                <button type="submit"
                        class="w-full py-2.5 rounded-xl text-white font-bold uppercase tracking-wider shadow-lg"
                        style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                    Reset Password
                </button>
            </form>
        </div>
    </main>

    <footer class="py-4 text-center text-[11px] text-slate-500 border-t border-slate-900">
        Smartoh Technologies &bull; Employee Account Security
    </footer>
</body>
</html>
