<!DOCTYPE html>
<html lang="en" class="dark" x-data="{
    darkMode: localStorage.getItem('theme') !== 'light',
    toggleTheme() {
        this.darkMode = !this.darkMode;
        localStorage.setItem('theme', this.darkMode ? 'dark' : 'light');
        if (this.darkMode) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    }
}" :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Smartoh Technologies - ISP Billing &amp; Network Management Suite</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">


    <link rel="icon" type="image/jpeg" href="{{ asset('images/smartoh_logo.jpeg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])

</head>
<body class="bg-slate-50 dark:bg-slate-950 text-slate-800 dark:text-slate-100 min-h-screen flex items-center justify-center p-4 font-sans antialiased selection:bg-blue-600 selection:text-white relative overflow-hidden transition-colors">

    <!-- Ambient Glow -->
    <div class="absolute -top-40 -left-40 w-96 h-96 bg-blue-500/10 rounded-full blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-40 -right-40 w-96 h-96 bg-indigo-600/10 rounded-full blur-3xl pointer-events-none"></div>

    <!-- Theme Switcher -->
    <div class="absolute top-4 right-4">
        <button @click="toggleTheme()" class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 shadow-sm transition">
            <template x-if="darkMode">
                <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
            </template>
            <template x-if="!darkMode">
                <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
            </template>
        </button>
    </div>

    <div class="max-w-md w-full relative z-10">

        <!-- Header & Logo -->
        <div class="text-center mb-6">
            <a href="{{ url('/') }}" class="inline-block hover:scale-105 transition-transform mb-3">
                <img src="{{ asset('images/smartoh_logo.jpeg') }}" alt="Smartoh Technologies Logo" class="w-16 h-16 rounded-2xl object-contain bg-white dark:bg-slate-900 shadow-xl shadow-blue-500/10 border border-slate-200 dark:border-slate-800 p-1 mx-auto">
            </a>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Smartoh Technologies</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Create a secure new password</p>
        </div>

        <!-- Login Card -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 sm:p-8 shadow-xl">

            @if ($errors->any())
            <div class="mb-4 p-3 bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 rounded-xl text-xs text-rose-600 dark:text-rose-400">
                {{ $errors->first() }}
            </div>
            @endif

            @if (session('success'))
            <div class="mb-4 p-3 bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 rounded-xl text-xs text-emerald-600 dark:text-emerald-400">
                {{ session('success') }}
            </div>
            @endif

            <form method="POST" action="{{ route("password.update") }}" class="space-y-4">@csrf <input type="hidden" name="token" value="{{ $token }}"><label class="block text-sm font-semibold">Email Address</label><input type="email" name="email" value="{{ $email }}" required autocomplete="email" class="w-full p-3 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl"><label class="block text-sm font-semibold">New Password</label><input type="password" name="password" required minlength="12" autocomplete="new-password" placeholder="Minimum 12 characters" class="w-full p-3 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl"><label class="block text-sm font-semibold">Confirm Password</label><input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password" class="w-full p-3 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl"><button type="submit" class="w-full py-3 bg-blue-600 hover:bg-blue-500 text-white font-semibold rounded-xl">Reset Password</button></form>

            <!-- Register Link -->
            <div class="mt-5 pt-5 border-t border-slate-100 dark:border-slate-800 text-center">
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    New ISP?
                    <a href="{{ route('register') }}" class="text-blue-600 dark:text-blue-400 font-semibold hover:underline">Register your company &rarr;</a>
                </p>
            </div>
        </div>

        <!-- Footer Notice -->
        <div class="text-center mt-5 text-xs text-slate-400 font-mono">
            Smartoh Technologies &bull; Intelligent ISP Billing Platform v2.0
        </div>
    </div>

</body>
</html>
