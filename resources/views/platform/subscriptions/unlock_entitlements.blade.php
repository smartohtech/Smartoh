@extends('layouts.platform')

@section('title', 'Router Unlock Subscription Entitlements')

@section('content')
<div x-data="{
        grantModal: false,
        adjustModal: false,
        selectedTenantId: null,
        selectedTenantName: '',
        selectedCurrentLimit: 150,
        selectedBaseLimit: 150,
        openGrant(tenantId, tenantName, currentLimit) {
            this.selectedTenantId = tenantId;
            this.selectedTenantName = tenantName;
            this.selectedCurrentLimit = currentLimit;
            this.grantModal = true;
        },
        openAdjust(tenantId, tenantName, currentLimit, baseLimit) {
            this.selectedTenantId = tenantId;
            this.selectedTenantName = tenantName;
            this.selectedCurrentLimit = currentLimit;
            this.selectedBaseLimit = baseLimit;
            this.adjustModal = true;
        }
     }" class="space-y-6">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center space-x-2 text-xs text-slate-400">
                <a href="{{ route('platform.subscriptions.index') }}" class="hover:text-white">&larr; Back to Subscriptions</a>
                <span>•</span>
                <span class="font-mono text-cyan-400 font-bold">Subscription Entitlement Governance</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-white tracking-tight mt-1">
                Router Unlock Entitlements Control Center
            </h1>
            <p class="text-xs text-slate-400 mt-1">
                Configure Starter, Pro &amp; Enterprise monthly unlock limits, monitor ISP quota exhaustion, grant temporary allowances, investigate unusual usage patterns, and audit every entitlement change.
            </p>
        </div>

        <div class="flex items-center space-x-2">
            <a href="{{ route('platform.subscriptions.unlock-entitlements.export-audit') }}" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 rounded-xl text-xs font-semibold transition">
                Export Audit CSV
            </a>
        </div>
    </div>

    <!-- Platform KPI Summary Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 font-mono text-xs">
        <div class="p-4 bg-slate-900/90 border border-slate-800 rounded-2xl">
            <span class="text-[10px] text-slate-500 uppercase block">Active ISP Cycles</span>
            <span class="text-xl font-black text-white mt-1 block">{{ number_format($kpis['total_isps_tracked']) }}</span>
        </div>
        <div class="p-4 bg-slate-900/90 border border-slate-800 rounded-2xl">
            <span class="text-[10px] text-slate-500 uppercase block">Successful Unlocks</span>
            <span class="text-xl font-black text-emerald-400 mt-1 block">{{ number_format($kpis['total_successful_unlocks']) }}</span>
        </div>
        <div class="p-4 bg-slate-900/90 border border-slate-800 rounded-2xl">
            <span class="text-[10px] text-slate-500 uppercase block">Failed Attempts</span>
            <span class="text-xl font-black text-amber-400 mt-1 block">{{ number_format($kpis['total_failed_attempts']) }}</span>
        </div>
        <div class="p-4 bg-slate-900/90 border border-slate-800 rounded-2xl">
            <span class="text-[10px] text-slate-500 uppercase block">Auto Retries</span>
            <span class="text-xl font-black text-cyan-400 mt-1 block">{{ number_format($kpis['total_automatic_retries']) }}</span>
        </div>
        <div class="p-4 bg-slate-900/90 border {{ $kpis['exhausted_isps_count'] > 0 ? 'border-rose-500/50' : 'border-slate-800' }} rounded-2xl">
            <span class="text-[10px] text-rose-400 uppercase block">Quota Exhausted</span>
            <span class="text-xl font-black text-rose-400 mt-1 block">{{ number_format($kpis['exhausted_isps_count']) }}</span>
        </div>
        <div class="p-4 bg-slate-900/90 border border-slate-800 rounded-2xl">
            <span class="text-[10px] text-amber-400 uppercase block">Near Limit (&ge;80%)</span>
            <span class="text-xl font-black text-amber-300 mt-1 block">{{ number_format($kpis['near_limit_isps_count']) }}</span>
        </div>
    </div>

    <!-- Section 1: Configure Starter, Pro & Enterprise Default Limits (No Code Changes) -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-xl space-y-4">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
            <div>
                <h2 class="text-sm font-bold text-white">Plan Tier Default Router Unlock Allowances</h2>
                <p class="text-xs text-slate-400">Configure Starter (default 150), Pro (default 350), and Enterprise (default 1,000) limits per billing cycle. All changes require an audit reason.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach($plans as $plan)
            <form method="POST" action="{{ route('platform.subscriptions.unlock-entitlements.plan-limit', $plan) }}" class="p-4 bg-slate-950 border border-slate-800 rounded-2xl space-y-3 text-xs">
                @csrf
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-sm font-extrabold text-white">{{ $plan->name }}</div>
                        <span class="text-[10px] font-mono text-cyan-400 uppercase">{{ $plan->slug }} • {{ $plan->subscriptions_count }} subscriptions</span>
                    </div>
                    <span class="px-2 py-1 rounded-lg bg-cyan-500/10 border border-cyan-500/30 text-cyan-300 font-mono font-bold">
                        {{ number_format($plan->resolvedMonthlyRouterUnlocks()) }} / cycle
                    </span>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Monthly Unlock Allowance *</label>
                    <input type="number" name="monthly_router_unlocks" min="0" max="100000" value="{{ $plan->resolvedMonthlyRouterUnlocks() }}" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-white font-mono font-bold">
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-300 mb-1">Audit Reason (Required) *</label>
                    <input type="text" name="reason" required minlength="5" placeholder="e.g. Updated Q4 Starter unlock allowance" class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-white">
                </div>

                <button type="submit" class="w-full py-2 bg-cyan-600 hover:bg-cyan-500 text-white font-bold rounded-xl transition">
                    Save {{ $plan->name }} Limit
                </button>
            </form>
            @endforeach
        </div>
    </div>

    <!-- Section 2: Unusual Usage Pattern & Quota Exhaustion Monitor -->
    @if(!empty($anomalies))
    <div class="bg-slate-900/90 border border-amber-500/40 rounded-2xl p-5 shadow-xl space-y-3">
        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
            <h2 class="text-sm font-bold text-white flex items-center space-x-2">
                <span class="w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse"></span>
                <span>Quota Exhaustion &amp; Unusual Usage Pattern Alerts ({{ count($anomalies) }})</span>
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
            @foreach($anomalies as $alert)
            <div class="p-3.5 rounded-xl bg-slate-950 border {{ $alert['severity'] === 'critical' ? 'border-rose-500/40' : ($alert['severity'] === 'warning' ? 'border-amber-500/40' : 'border-cyan-500/30') }} space-y-1">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-white">{{ $alert['tenant_name'] }} <span class="text-slate-400 font-normal">({{ $alert['plan_name'] }})</span></span>
                    <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase
                        {{ $alert['severity'] === 'critical' ? 'bg-rose-500/15 text-rose-300' : ($alert['severity'] === 'warning' ? 'bg-amber-500/15 text-amber-300' : 'bg-cyan-500/15 text-cyan-300') }}">
                        {{ str_replace('_', ' ', $alert['type']) }}
                    </span>
                </div>
                <p class="text-slate-300 text-[11px]">{{ $alert['message'] }}</p>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <!-- Section 3: ISP-Specific Quota Consumption Table -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl shadow-xl overflow-hidden">
        <div class="p-4 border-b border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-white">ISP-Specific Router Unlock Consumption</h2>
                <p class="text-xs text-slate-400">Monitor active billing cycle usage, grant temporary allowances, or adjust tenant-specific limits.</p>
            </div>

            <form method="GET" action="{{ route('platform.subscriptions.unlock-entitlements') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search ISP..." class="px-3 py-1.5 bg-slate-950 border border-slate-700 rounded-lg text-white font-mono">
                <select name="plan_id" class="px-2.5 py-1.5 bg-slate-950 border border-slate-700 rounded-lg text-white">
                    <option value="">All Plans</option>
                    @foreach($plans as $p)
                        <option value="{{ $p->id }}" {{ (string) request('plan_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
                <select name="quota_filter" class="px-2.5 py-1.5 bg-slate-950 border border-slate-700 rounded-lg text-white">
                    <option value="">All Consumption Levels</option>
                    <option value="exhausted" {{ request('quota_filter') === 'exhausted' ? 'selected' : '' }}>Exhausted Only</option>
                    <option value="near_limit" {{ request('quota_filter') === 'near_limit' ? 'selected' : '' }}>Near Limit (&ge;80%)</option>
                </select>
                <button type="submit" class="px-3 py-1.5 bg-cyan-600 hover:bg-cyan-500 text-white font-bold rounded-lg">Filter</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-950/80 text-slate-400 font-mono uppercase text-[10px] border-b border-slate-800">
                    <tr>
                        <th class="py-3 px-4">ISP Tenant</th>
                        <th class="py-3 px-4">Subscription</th>
                        <th class="py-3 px-4">Billing Cycle &amp; Reset</th>
                        <th class="py-3 px-4">Allowance</th>
                        <th class="py-3 px-4">Used / Remaining</th>
                        <th class="py-3 px-4">Failed / Retries</th>
                        <th class="py-3 px-4">Usage %</th>
                        <th class="py-3 px-4 text-right">Controls</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($allActiveCycles as $c)
                    <tr class="hover:bg-slate-800/30 transition">
                        <td class="py-3 px-4">
                            <div class="font-bold text-white">{{ $c->tenant->name ?? 'ISP #' . $c->tenant_id }}</div>
                            <div class="text-[10px] font-mono text-slate-400">{{ $c->tenant->subdomain ?? '' }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono">
                            <div class="text-slate-200 font-bold">{{ $c->plan->name ?? 'N/A' }}</div>
                            <span class="text-[10px] text-cyan-400">{{ $c->subscription->status ?? 'N/A' }}</span>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px] text-slate-300">
                            <div>{{ $c->period_start?->format('M d') }} &rarr; {{ $c->period_end?->format('M d, Y') }}</div>
                            <div class="text-[10px] text-slate-500">{{ $c->cycle_key }}</div>
                        </td>
                        <td class="py-3 px-4 font-mono">
                            <div class="font-bold text-white">{{ number_format($c->effective_allowance) }}</div>
                            <div class="text-[10px] text-slate-400">
                                Base: {{ $c->base_allowance }}
                                @if($c->custom_limit_override !== null) • Override: {{ $c->custom_limit_override }} @endif
                                @if($c->bonus_allowance != 0) • Bonus: {{ $c->bonus_allowance > 0 ? '+' : '' }}{{ $c->bonus_allowance }} @endif
                            </div>
                        </td>
                        <td class="py-3 px-4 font-mono">
                            <span class="text-emerald-400 font-bold">{{ number_format($c->successful_unlocks_count) }}</span>
                            <span class="text-slate-500">/</span>
                            <span class="{{ $c->isExhausted() ? 'text-rose-400 font-black' : 'text-cyan-400 font-bold' }}">{{ number_format($c->remaining_unlocks) }} left</span>
                        </td>
                        <td class="py-3 px-4 font-mono text-slate-300">
                            <span class="text-amber-400">{{ $c->failed_attempts_count }}</span> / <span class="text-cyan-300">{{ $c->automatic_retries_count }}</span>
                        </td>
                        <td class="py-3 px-4 font-mono">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold
                                {{ $c->isExhausted() ? 'bg-rose-500/15 text-rose-300 border border-rose-500/30' : ($c->usage_percentage >= 80 ? 'bg-amber-500/15 text-amber-300 border border-amber-500/30' : 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30') }}">
                                {{ number_format($c->usage_percentage, 1) }}%
                            </span>
                        </td>
                        <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                            <button type="button"
                                    @click="openGrant({{ $c->tenant_id }}, '{{ addslashes($c->tenant->name ?? 'ISP') }}', {{ $c->effective_allowance }})"
                                    class="px-2.5 py-1.5 bg-emerald-600/20 hover:bg-emerald-600 text-emerald-300 hover:text-white border border-emerald-500/30 rounded-lg text-[11px] font-semibold transition">
                                + Temp Allowance
                            </button>
                            <button type="button"
                                    @click="openAdjust({{ $c->tenant_id }}, '{{ addslashes($c->tenant->name ?? 'ISP') }}', {{ $c->effective_allowance }}, {{ $c->base_allowance }})"
                                    class="px-2.5 py-1.5 bg-slate-800 hover:bg-cyan-600 text-slate-200 hover:text-white border border-slate-700 rounded-lg text-[11px] font-semibold transition">
                                Adjust Limit
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-10 text-center text-slate-500 font-mono">No active ISP subscription cycles match your filter.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Section 4: Global Router Unlocking Activity Stream -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl shadow-xl overflow-hidden">
        <div class="p-4 border-b border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-white">Platform-Wide Router Unlocking Activity</h2>
                <p class="text-xs text-slate-400">Live log of router unlock, recovery, and blocked operations across all ISP tenants.</p>
            </div>
            <form method="GET" action="{{ route('platform.subscriptions.unlock-entitlements') }}" class="flex items-center gap-2 text-xs">
                <select name="activity_tenant_id" class="px-2.5 py-1.5 bg-slate-950 border border-slate-700 rounded-lg text-white">
                    <option value="">All ISPs</option>
                    @foreach($tenantsList as $t)
                        <option value="{{ $t->id }}" {{ (string) request('activity_tenant_id') === (string) $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
                <select name="activity_status" class="px-2.5 py-1.5 bg-slate-950 border border-slate-700 rounded-lg text-white">
                    <option value="">All Results</option>
                    <option value="succeeded" {{ request('activity_status') === 'succeeded' ? 'selected' : '' }}>Succeeded</option>
                    <option value="failed" {{ request('activity_status') === 'failed' ? 'selected' : '' }}>Failed</option>
                    <option value="blocked_quota_exhausted" {{ request('activity_status') === 'blocked_quota_exhausted' ? 'selected' : '' }}>Blocked (Exhausted)</option>
                </select>
                <button type="submit" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-white font-semibold rounded-lg">Filter</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-slate-950/80 text-slate-400 uppercase text-[10px] border-b border-slate-800">
                    <tr>
                        <th class="py-3 px-4">Operation ID</th>
                        <th class="py-3 px-4">ISP Tenant</th>
                        <th class="py-3 px-4">Serial / MAC</th>
                        <th class="py-3 px-4">Operation</th>
                        <th class="py-3 px-4">Technician</th>
                        <th class="py-3 px-4">Status &amp; Quota</th>
                        <th class="py-3 px-4">Timestamp</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($recentOperations as $op)
                    <tr>
                        <td class="py-3 px-4 font-bold text-cyan-400">{{ $op->operation_id }}</td>
                        <td class="py-3 px-4 font-sans font-bold text-white">{{ $op->tenant->name ?? 'Tenant #' . $op->tenant_id }}</td>
                        <td class="py-3 px-4 text-slate-300">
                            <div>{{ $op->router_serial_number ?? 'N/A' }}</div>
                            <div class="text-[10px] text-slate-500">{{ $op->mac_address ?? '' }}</div>
                        </td>
                        <td class="py-3 px-4 font-sans text-slate-300">{{ $op->operation_label }}</td>
                        <td class="py-3 px-4 font-sans text-slate-300">{{ $op->technician_name ?? 'System' }}</td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase
                                {{ $op->status === 'succeeded' ? 'bg-emerald-500/15 text-emerald-300' : ($op->status === 'failed' ? 'bg-amber-500/15 text-amber-300' : 'bg-rose-500/15 text-rose-300') }}">
                                {{ $op->status }}
                            </span>
                            <div class="text-[10px] text-slate-400 mt-0.5">{{ $op->quota_impact_label }}</div>
                        </td>
                        <td class="py-3 px-4 text-[11px] text-slate-400">{{ ($op->completed_at ?? $op->created_at)?->format('M d, Y H:i') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="py-8 text-center text-slate-500 font-sans">No router unlock operations recorded yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($recentOperations->hasPages())
        <div class="p-4 border-t border-slate-800">{{ $recentOperations->links() }}</div>
        @endif
    </div>

    <!-- Section 5: Entitlement Changes Audit Trail -->
    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl shadow-xl overflow-hidden">
        <div class="p-4 border-b border-slate-800 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-bold text-white">Entitlement Change Audit Ledger</h2>
                <p class="text-xs text-slate-400">Immutable record of every manual quota change with administrator identity, reason, timestamp, and IP.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-slate-950/80 text-slate-400 uppercase text-[10px] border-b border-slate-800">
                    <tr>
                        <th class="py-3 px-4">Timestamp</th>
                        <th class="py-3 px-4">Administrator</th>
                        <th class="py-3 px-4">Action Type</th>
                        <th class="py-3 px-4">Target Plan / ISP</th>
                        <th class="py-3 px-4">Change</th>
                        <th class="py-3 px-4">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                    @forelse($auditAdjustments as $adj)
                    <tr>
                        <td class="py-3 px-4 text-slate-400">{{ $adj->created_at?->format('M d, Y H:i:s') }}</td>
                        <td class="py-3 px-4 font-sans font-bold text-white">
                            {{ $adj->admin_name }}
                            <span class="block text-[10px] font-mono text-slate-500">Admin #{{ $adj->admin_user_id }} • {{ $adj->ip_address }}</span>
                        </td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded text-[10px] bg-cyan-500/15 text-cyan-300 uppercase font-bold">{{ str_replace('_', ' ', $adj->adjustment_type) }}</span>
                        </td>
                        <td class="py-3 px-4 font-sans text-slate-200">
                            {{ $adj->tenant?->name ?? ('Plan: ' . ($adj->plan?->name ?? 'Global')) }}
                        </td>
                        <td class="py-3 px-4 font-bold text-white">
                            {{ $adj->previous_limit ?? '-' }} &rarr; {{ $adj->new_limit ?? '-' }}
                            <span class="ml-1 {{ $adj->delta_amount >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">({{ $adj->delta_amount >= 0 ? '+' : '' }}{{ $adj->delta_amount }})</span>
                        </td>
                        <td class="py-3 px-4 font-sans text-slate-300 max-w-sm">{{ $adj->reason }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="py-8 text-center text-slate-500 font-sans">No manual entitlement adjustments recorded yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($auditAdjustments->hasPages())
        <div class="p-4 border-t border-slate-800">{{ $auditAdjustments->links() }}</div>
        @endif
    </div>

    <!-- MODAL 1: Grant Temporary Allowance -->
    <div x-show="grantModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur">
        <div @click.away="grantModal = false" class="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <h3 class="text-base font-bold text-white">Grant Temporary Unlock Allowance</h3>
                <button @click="grantModal = false" class="text-slate-400 hover:text-white">&times;</button>
            </div>
            <p class="text-xs text-slate-400">
                ISP Tenant: <strong class="text-cyan-400" x-text="selectedTenantName"></strong> (Current Allowance: <span class="font-mono text-white" x-text="selectedCurrentLimit"></span>)
            </p>
            <form :action="'/platform/subscriptions/unlock-entitlements/tenants/' + selectedTenantId + '/grant-temporary'" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Additional Temporary Unlocks (+) *</label>
                    <input type="number" name="bonus_amount" min="1" max="50000" value="50" required class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white font-mono font-bold">
                </div>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Mandatory Audit Reason *</label>
                    <textarea name="reason" rows="2" required minlength="5" placeholder="e.g. Emergency storm router replacement surge approved by NOC lead..." class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white"></textarea>
                </div>
                <div class="flex items-center justify-end space-x-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="grantModal = false" class="px-4 py-2 bg-slate-800 text-slate-300 rounded-xl">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl">Grant Allowance</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: Adjust Tenant Limit -->
    <div x-show="adjustModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur">
        <div @click.away="adjustModal = false" class="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <h3 class="text-base font-bold text-white">Adjust ISP Unlock Limit</h3>
                <button @click="adjustModal = false" class="text-slate-400 hover:text-white">&times;</button>
            </div>
            <p class="text-xs text-slate-400">
                ISP Tenant: <strong class="text-cyan-400" x-text="selectedTenantName"></strong> (Plan Base: <span class="font-mono text-white" x-text="selectedBaseLimit"></span>)
            </p>
            <form :action="'/platform/subscriptions/unlock-entitlements/tenants/' + selectedTenantId + '/adjust-limit'" method="POST" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Custom Monthly Unlock Limit</label>
                    <input type="number" name="custom_limit" min="0" max="100000" :value="selectedCurrentLimit" class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white font-mono font-bold">
                </div>
                <label class="flex items-center space-x-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" name="persist_across_cycles" value="1" class="rounded bg-slate-950 border-slate-700 text-cyan-600">
                    <span>Persist custom limit across future billing cycles</span>
                </label>
                <label class="flex items-center space-x-2 text-slate-300 cursor-pointer">
                    <input type="checkbox" name="reset_to_plan_default" value="1" class="rounded bg-slate-950 border-slate-700 text-amber-500">
                    <span>Reset to Plan Tier Default</span>
                </label>
                <div>
                    <label class="block font-semibold text-slate-300 mb-1">Mandatory Audit Reason *</label>
                    <textarea name="reason" rows="2" required minlength="5" placeholder="e.g. Enterprise SLA negotiated custom allowance..." class="w-full px-3 py-2 bg-slate-950 border border-slate-700 rounded-xl text-white"></textarea>
                </div>
                <div class="flex items-center justify-end space-x-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="adjustModal = false" class="px-4 py-2 bg-slate-800 text-slate-300 rounded-xl">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-cyan-600 hover:bg-cyan-500 text-white font-bold rounded-xl">Save Limit Adjustment</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
