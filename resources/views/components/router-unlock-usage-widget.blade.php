@php
    $s = $summary ?? null;
    $showLaunchButton = $showLaunchButton ?? true;
@endphp

@if($s)
@php
    $pct = (float) ($s['usage_percentage'] ?? 0);
    $isExhausted = (bool) ($s['is_exhausted'] ?? false);
    $isEligible = (bool) ($s['subscription_eligible'] ?? false);
    $barColor = $isExhausted
        ? 'bg-rose-600'
        : ($pct >= 80 ? 'bg-amber-500' : 'bg-gradient-to-r from-cyan-500 to-blue-600');
@endphp

<div class="bg-white dark:bg-slate-900 border {{ $isExhausted ? 'border-rose-300 dark:border-rose-700/80' : 'border-slate-200 dark:border-slate-800' }} rounded-2xl p-5 shadow-sm space-y-4">
    <!-- Widget Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-slate-200 dark:border-slate-800">
        <div class="flex items-start sm:items-center gap-3">
            <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $isExhausted ? 'bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800' : 'bg-cyan-50 dark:bg-cyan-950/50 text-cyan-600 dark:text-cyan-400 border border-cyan-200 dark:border-cyan-800' }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" /></svg>
            </div>
            <div>
                <div class="flex items-center flex-wrap gap-2">
                    <span class="text-[11px] font-mono font-bold uppercase tracking-wider text-cyan-600 dark:text-cyan-400">Router Unlock Subscription Usage</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider
                        {{ $isExhausted ? 'bg-rose-100 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800' : ($isEligible ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : 'bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800') }}">
                        {{ $isExhausted ? 'Quota Exhausted' : ($isEligible ? 'Included Entitlement Active' : str_replace('_', ' ', $s['subscription_status'])) }}
                    </span>
                </div>
                <h3 class="text-base font-extrabold text-slate-900 dark:text-white mt-0.5">
                    {{ $s['subscription_name'] }}
                    <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400 ml-1">
                        • {{ number_format($s['monthly_allowance']) }} unlocks / billing cycle
                    </span>
                </h3>
            </div>
        </div>

        <div class="flex items-center flex-wrap gap-2">
            @if($showLaunchButton)
            <a href="{{ route('router-unlock.index') }}" class="px-3.5 py-2 bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold rounded-xl shadow-sm transition flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                <span>Open Unlock Engine</span>
            </a>
            @endif
            <a href="{{ route('router-unlock.export.operations') }}" class="px-3 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-xl border border-slate-200 dark:border-slate-700 transition">
                Export CSV
            </a>
            @if(($isExhausted || $pct >= 80) && !empty($s['next_upgrade_plan']))
            <a href="{{ route('billing.subscription') }}" class="px-3.5 py-2 bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 text-white text-xs font-bold rounded-xl shadow-md transition">
                Upgrade to {{ $s['next_upgrade_plan']->name }} ({{ number_format($s['next_upgrade_plan']->resolvedMonthlyRouterUnlocks()) }}/cycle)
            </a>
            @endif
        </div>
    </div>

    {{-- Quota Exhausted Alert Banner --}}
    @if($isExhausted)
    <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/80 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="space-y-1">
            <div class="text-xs font-extrabold text-rose-700 dark:text-rose-300 uppercase tracking-wider flex items-center gap-1.5">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Monthly Router Unlock Allowance Exhausted (0 Remaining)</span>
            </div>
            <p class="text-xs text-rose-700/90 dark:text-rose-200/90">
                New billable router unlock operations are paused for this billing cycle. Ordinary router management, monitoring, diagnostics, and hotspot SSID configuration remain fully available. Your full allowance automatically resets on <strong>{{ $s['next_reset_date']?->format('M d, Y') ?? 'next billing cycle' }}</strong>.
            </p>
        </div>
        <div class="shrink-0">
            <a href="{{ route('billing.subscription') }}" class="inline-flex items-center gap-1.5 px-4 py-2 bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold rounded-xl shadow transition">
                <span>Upgrade Subscription Tier</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </a>
        </div>
    </div>
    @elseif(!$isEligible)
    <div class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/80 text-xs text-amber-800 dark:text-amber-200 flex items-center justify-between gap-3">
        <span><strong>Subscription Action Required:</strong> {{ $s['eligibility_reason'] }}</span>
        <a href="{{ route('billing.subscription') }}" class="px-3 py-1.5 bg-amber-600 hover:bg-amber-500 text-white font-bold rounded-lg shrink-0">Manage Subscription</a>
    </div>
    @endif

    <!-- Usage Progress Bar -->
    <div class="space-y-1.5">
        <div class="flex items-center justify-between text-xs">
            <span class="font-semibold text-slate-700 dark:text-slate-200">
                Cycle Utilization: <strong class="font-mono {{ $isExhausted ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($pct, 1) }}%</strong>
                @if(($s['bonus_allowance'] ?? 0) > 0)
                    <span class="ml-2 px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[10px] font-mono">
                        Includes +{{ number_format($s['bonus_allowance']) }} Super Admin Bonus
                    </span>
                @endif
            </span>
            <span class="font-mono font-bold text-slate-800 dark:text-white">
                {{ number_format($s['successful_unlocks']) }} / {{ number_format($s['monthly_allowance']) }} Successful Unlocks
            </span>
        </div>
        <div class="w-full bg-slate-200 dark:bg-slate-800 h-2.5 rounded-full overflow-hidden">
            <div class="h-full rounded-full transition-all duration-500 {{ $barColor }}" style="width: {{ min(100, $pct) }}%"></div>
        </div>
    </div>

    <!-- 9 Required Subscription Usage Metrics Grid -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 text-xs">
        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
            <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">Current Subscription</div>
            <div class="text-sm font-extrabold text-slate-900 dark:text-white mt-0.5 truncate">{{ $s['subscription_name'] }}</div>
            <div class="text-[10px] font-mono text-cyan-600 dark:text-cyan-400 mt-0.5">{{ str_replace('_', ' ', $s['subscription_status']) }}</div>
        </div>

        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
            <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">Monthly Allowance</div>
            <div class="text-lg font-black font-mono text-slate-900 dark:text-white mt-0.5">{{ number_format($s['monthly_allowance']) }}</div>
            <div class="text-[10px] text-slate-500">Included in plan (no credit fees)</div>
        </div>

        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
            <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">Successful Unlocks</div>
            <div class="text-lg font-black font-mono text-emerald-600 dark:text-emerald-400 mt-0.5">{{ number_format($s['successful_unlocks']) }}</div>
            <div class="text-[10px] text-slate-500">{{ number_format($pct, 1) }}% of cycle quota</div>
        </div>

        <div class="p-3 rounded-xl {{ $isExhausted ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800' : 'bg-slate-50 dark:bg-slate-950/60 border-slate-200 dark:border-slate-800' }} border">
            <div class="text-[10px] font-mono uppercase {{ $isExhausted ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500 dark:text-slate-400' }}">Remaining Unlocks</div>
            <div class="text-lg font-black font-mono {{ $isExhausted ? 'text-rose-600 dark:text-rose-400' : 'text-blue-600 dark:text-cyan-400' }} mt-0.5">{{ number_format($s['remaining_unlocks']) }}</div>
            <div class="text-[10px] text-slate-500">Reserved in-flight: {{ $s['reserved_unlocks'] }}</div>
        </div>

        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800 col-span-2 sm:col-span-1">
            <div class="text-[10px] font-mono uppercase text-slate-500 dark:text-slate-400">Failed / Auto Retries</div>
            <div class="text-lg font-black font-mono text-slate-900 dark:text-white mt-0.5">
                <span class="text-rose-600 dark:text-rose-400">{{ number_format($s['failed_attempts']) }}</span>
                <span class="text-slate-400 text-xs mx-0.5">/</span>
                <span class="text-amber-600 dark:text-amber-400">{{ number_format($s['automatic_retries']) }}</span>
            </div>
            <div class="text-[10px] text-slate-500">0 quota deducted for failures/retries</div>
        </div>
    </div>

    <!-- Billing Cycle & Next Quota Reset Strip -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-3 border-t border-slate-100 dark:border-slate-800 text-[11px] font-mono text-slate-600 dark:text-slate-400">
        <div class="flex items-center flex-wrap gap-x-4 gap-y-1">
            <span>
                <strong class="text-slate-800 dark:text-slate-200">Current Billing Cycle:</strong>
                {{ $s['billing_cycle_start']?->format('M d, Y') ?? 'N/A' }} &rarr; {{ $s['billing_cycle_end']?->format('M d, Y') ?? 'N/A' }}
            </span>
            <span class="text-slate-400">({{ $s['cycle_key'] }})</span>
        </div>
        <div>
            <strong class="text-slate-800 dark:text-slate-200">Next Quota Reset Date:</strong>
            <span class="text-cyan-600 dark:text-cyan-400 font-bold">{{ $s['next_reset_date']?->format('M d, Y H:i') ?? 'On Subscription Renewal' }}</span>
            <span class="text-slate-400">(No unused carryover)</span>
        </div>
    </div>
</div>
@endif
