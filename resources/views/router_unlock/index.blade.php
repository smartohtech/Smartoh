@extends('layouts.app')

@section('title', 'Universal Router Unlock, Recovery & Hotspot Provisioning')

@section('content')
@php
    $billableOps = \App\Models\RouterUnlockOperation::BILLABLE_OPERATIONS;
    $nonBillableOps = \App\Models\RouterUnlockOperation::NON_BILLABLE_OPERATIONS;
    $opLabels = \App\Models\RouterUnlockOperation::OPERATION_LABELS;
    $canUnlock = (bool) ($unlockSummary['can_unlock'] ?? false);
    $isExhausted = (bool) ($unlockSummary['is_exhausted'] ?? false);
@endphp

<div class="space-y-6 max-w-[1600px] mx-auto"
     x-data="{
        operationType: '{{ $canUnlock ? 'router_unlock' : 'hotspot_ssid_change' }}',
        recoveryProtocol: 'tr069',
        hotspotSecurityMode: 'wpa2_wpa3',
        selectedDevice: '',
        deviceId: '',
        deviceType: 'standalone',
        serialNumber: '',
        macAddress: '',
        manufacturer: '',
        model: '',
        compatMap: {{ Js::from($deviceCompatibilityMap ?? []) }},
        billableTypes: {{ Js::from($billableOps) }},
        canUnlock: {{ $canUnlock ? 'true' : 'false' }},
        get activeCompat() {
            if (this.deviceType === 'device' && this.deviceId && this.compatMap[this.deviceId]) {
                return this.compatMap[this.deviceId];
            }
            return null;
        },
        get isBillable() {
            return this.billableTypes.includes(this.operationType);
        },
        get deviceBlocksOperation() {
            if (!this.activeCompat) return false;
            if (this.isBillable && !this.activeCompat.recovery_compatible) return true;
            if (this.operationType === 'hotspot_ssid_change' && !this.activeCompat.hotspot_compatible) return true;
            return false;
        },
        get submitDisabled() {
            return (this.isBillable && !this.canUnlock) || this.deviceBlocksOperation;
        },
        pickDevice(e) {
            const opt = e.target.selectedOptions[0];
            if (!opt || !opt.value) {
                this.deviceId = '';
                this.deviceType = 'standalone';
                return;
            }
            this.deviceType = opt.dataset.type || 'standalone';
            this.deviceId = opt.dataset.id || '';
            this.serialNumber = opt.dataset.serial || '';
            this.macAddress = opt.dataset.mac || '';
            this.manufacturer = opt.dataset.manufacturer || '';
            this.model = opt.dataset.model || '';
            if (this.activeCompat && this.activeCompat.recommended_method) {
                this.recoveryProtocol = this.activeCompat.recommended_method;
            }
        }
     }">

    <!-- Page Header -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold uppercase bg-cyan-50 dark:bg-cyan-950/50 text-cyan-700 dark:text-cyan-300 border border-cyan-200 dark:border-cyan-800">
                    Subscription-Included Entitlement
                </span>
                <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400">Zero Separate Unlock Credit Charges</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white mt-1">
                Universal Router Unlock, Recovery &amp; Hotspot Provisioning Engine
            </h1>
            <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 mt-0.5">
                Authorized multi-vendor router recovery and hotspot provisioning governed strictly by your Smartoh ISP subscription allowance.
            </p>
        </div>

        <div class="flex items-center flex-wrap gap-2">
            <a href="{{ route('router-unlock.export.operations') }}" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl border border-slate-200 dark:border-slate-700 transition">
                Download Operations CSV
            </a>
            <a href="{{ route('router-unlock.export.cycles') }}" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-xl border border-slate-200 dark:border-slate-700 transition">
                Download Cycle Report CSV
            </a>
            <a href="{{ route('billing.subscription') }}" class="px-3.5 py-2 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl shadow transition">
                Manage Subscription Tier
            </a>
        </div>
    </div>

    <!-- Router Unlock Subscription Usage Widget -->
    @include('components.router-unlock-usage-widget', ['summary' => $unlockSummary, 'showLaunchButton' => false])

    <!-- Operation Execution Workbench & Counting Policy -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Left 7 Cols: Execute Authorized Router Operation -->
        <div class="lg:col-span-7 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-5">
            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Execute Authorized Router Operation</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Backend-enforced quota validation, atomic reservation, and idempotency protection.</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg text-[10px] font-mono font-bold uppercase"
                      :class="isBillable ? 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800' : 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800'"
                      x-text="isBillable ? 'Billable Unlock (-1 on verified success)' : 'Non-Billable (0 Quota Deducted)'">
                </span>
            </div>

            <form method="POST" action="{{ route('router-unlock.execute') }}" class="space-y-4 text-xs">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $defaultIdempotencyKey }}">
                <input type="hidden" name="router_device_id" :value="deviceId">
                <input type="hidden" name="router_device_type" :value="deviceType">

                <!-- Operation Type Selector -->
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1.5">Operation Type *</label>
                    <select name="operation_type" x-model="operationType" required class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-semibold">
                        <optgroup label="Billable Unlock &amp; Recovery Operations (Deducts 1 ONLY on Verified Success)">
                            @foreach($billableOps as $code)
                                <option value="{{ $code }}">{{ $opLabels[$code] ?? $code }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Ordinary Management &amp; Diagnostics (0 Quota Deducted — Always Allowed)">
                            @foreach($nonBillableOps as $code)
                                <option value="{{ $code }}">{{ $opLabels[$code] ?? $code }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>

                <!-- Registered Device Picker -->
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1.5">Select Registered Router / CPE (Optional)</label>
                    <select @change="pickDevice($event)" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                        <option value="">-- Enter Router Serial / MAC Manually --</option>
                        @if($udieDevices->isNotEmpty())
                            <optgroup label="UDIE Discovered Devices">
                                @foreach($udieDevices as $d)
                                    <option value="device:{{ $d->id }}"
                                            data-type="device"
                                            data-id="{{ $d->id }}"
                                            data-serial="{{ $d->serial_number }}"
                                            data-mac="{{ $d->mac_address }}"
                                            data-manufacturer="{{ $d->manufacturer }}"
                                            data-model="{{ $d->model }}">
                                        {{ $d->display_name }} — SN: {{ $d->serial_number ?? 'N/A' }} | MAC: {{ $d->mac_address ?? 'N/A' }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if($cpeRouters->isNotEmpty())
                            <optgroup label="TR-069 / CPE Client Routers">
                                @foreach($cpeRouters as $r)
                                    <option value="client_router:{{ $r->id }}"
                                            data-type="client_router"
                                            data-id="{{ $r->id }}"
                                            data-serial="{{ $r->serial_number }}"
                                            data-mac="{{ $r->mac_address }}"
                                            data-manufacturer="{{ $r->manufacturer }}"
                                            data-model="{{ $r->model }}">
                                        {{ $r->manufacturer }} {{ $r->model }} — SN: {{ $r->serial_number }} | MAC: {{ $r->mac_address }}
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                </div>

                <!-- Live Verified Device Identity, Image & Capability Compatibility Card -->
                <div x-show="activeCompat" x-cloak class="p-4 rounded-xl border space-y-3"
                     :class="deviceBlocksOperation ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-800' : 'bg-slate-50 dark:bg-slate-950/70 border-cyan-300/60 dark:border-cyan-800/60'">
                    <div class="flex items-start gap-3">
                        <div class="w-14 h-14 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 p-1.5 flex items-center justify-center shrink-0">
                            <img :src="activeCompat?.image_url" :alt="activeCompat?.display_name" class="w-full h-full object-contain">
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center flex-wrap gap-1.5">
                                <strong class="text-sm text-slate-900 dark:text-white" x-text="activeCompat?.display_name"></strong>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-blue-500/10 text-blue-600 dark:text-cyan-300" x-text="activeCompat?.role_category"></span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                                      :class="activeCompat?.recovery_compatible ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-300' : 'bg-rose-500/15 text-rose-600 dark:text-rose-300'"
                                      x-text="activeCompat?.recovery_compatible ? 'RECOVERY SUPPORTED' : activeCompat?.recovery_code"></span>
                            </div>
                            <div class="text-[11px] font-mono text-slate-500 mt-0.5">
                                HW: <span x-text="activeCompat?.hardware_version"></span> •
                                FW: <span x-text="activeCompat?.firmware_version"></span> •
                                Confidence: <span x-text="(activeCompat?.confidence_score || 0) + '%'"></span>
                            </div>
                            <p class="text-[11px] mt-1" :class="deviceBlocksOperation ? 'text-rose-700 dark:text-rose-300 font-semibold' : 'text-slate-600 dark:text-slate-300'" x-text="activeCompat?.recovery_reason"></p>
                        </div>
                    </div>

                    <!-- Hotspot Capability Badges for Selected Device -->
                    <div class="pt-2 border-t border-slate-200 dark:border-slate-800 flex flex-wrap gap-1.5 text-[10px] font-mono" x-show="activeCompat?.hotspot_features">
                        <template x-for="(feat, key) in (activeCompat?.hotspot_features || {})" :key="key">
                            <span class="px-2 py-0.5 rounded border"
                                  :class="feat.state === 'SUPPORTED' ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-300' : (feat.state === 'UNSUPPORTED' ? 'bg-rose-500/10 border-rose-500/30 text-rose-600 dark:text-rose-300' : 'bg-amber-500/10 border-amber-500/30 text-amber-700 dark:text-amber-300')"
                                  x-text="feat.label + ': ' + feat.state"></span>
                        </template>
                    </div>
                </div>

                <!-- Serial, MAC & Protocol -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Router Serial Number *</label>
                        <input type="text" name="router_serial_number" x-model="serialNumber" placeholder="e.g. ZTEGC89A12F0" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Router MAC Address</label>
                        <input type="text" name="mac_address" x-model="macAddress" placeholder="e.g. AA:BB:CC:11:22:33" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Manufacturer</label>
                        <input type="text" name="manufacturer" x-model="manufacturer" placeholder="Huawei / ZTE / Tenda" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Router Model</label>
                        <input type="text" name="model" x-model="model" placeholder="HG8145V5 / F670L" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Recovery Protocol</label>
                        <select name="recovery_protocol" x-model="recoveryProtocol" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono">
                            <option value="tr069">TR-069 CWMP</option>
                            <option value="tr181_usp">TR-181 USP</option>
                            <option value="telnet">Telnet Recovery</option>
                            <option value="ssh_recovery">SSH Recovery</option>
                            <option value="tftp_bootloader">TFTP Bootloader</option>
                            <option value="mikrotik_api">MikroTik API</option>
                            <option value="hotspot_template">Hotspot Template</option>
                        </select>
                    </div>
                </div>

                <!-- Hardcoded Telnet Configuration Display (Masked with Dots) -->
                <div x-show="recoveryProtocol === 'telnet'" x-cloak class="p-3.5 rounded-xl bg-cyan-50 dark:bg-cyan-950/30 border border-cyan-200 dark:border-cyan-800/70 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-cyan-800 dark:text-cyan-300">Telnet Recovery Profile (Hardcoded)</div>
                        <p class="text-[11px] text-cyan-700 dark:text-cyan-200">Standard Telnet port 23 using the hardcoded Smartoh recovery password.</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-[10px] font-mono uppercase text-cyan-700 dark:text-cyan-400">Password:</span>
                        <input type="password"
                               value="••••••••••••"
                               readonly
                               tabindex="-1"
                               aria-label="Hardcoded Telnet Password"
                               class="w-36 px-3 py-1.5 rounded-lg bg-white dark:bg-slate-950 border border-cyan-300 dark:border-cyan-700 font-mono text-sm tracking-widest text-center text-cyan-700 dark:text-cyan-300 select-none pointer-events-none">
                    </div>
                </div>

                <!-- Hotspot Provisioning Configuration -->
                <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800 space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Hotspot &amp; Wi-Fi Provisioning Parameters (Capability-Checked)</div>
                        <span class="text-[10px] font-mono text-cyan-600 dark:text-cyan-400">Open SSID Isolation Enforced</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Hotspot SSID</label>
                            <input type="text" name="hotspot_ssid" placeholder="e.g. Smartoh-Hotspot" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg text-slate-900 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Security Mode</label>
                            <select name="hotspot_security_mode" x-model="hotspotSecurityMode" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg text-slate-900 dark:text-white">
                                <option value="wpa2_wpa3">WPA / WPA2 / WPA3</option>
                                <option value="open_captive_portal">Open SSID + Captive Portal</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">VLAN ID</label>
                            <input type="number" name="hotspot_vlan_id" min="1" max="4094" placeholder="e.g. 100" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg text-slate-900 dark:text-white font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">RADIUS Profile</label>
                            <input type="text" name="hotspot_radius_profile" placeholder="e.g. hs-default" class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg text-slate-900 dark:text-white font-mono">
                        </div>
                    </div>
                    <div x-show="hotspotSecurityMode === 'open_captive_portal'" x-cloak class="p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-[11px] text-amber-800 dark:text-amber-200">
                        <strong>Mandatory Open SSID Security Isolation:</strong> Unauthenticated hotspot users are strictly isolated from private ISP subnets, customer LANs, and router administration interfaces via captive portal firewall rules.
                    </div>
                </div>

                <!-- Disabled Notice when Quota Exhausted & Billable Op Selected -->
                <div x-show="submitDisabled" x-cloak class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-medium">
                    New billable router unlocks are disabled because your current billing cycle quota is 0 (or your subscription requires renewal). Switch to a Non-Billable operation (SSID Change, Discovery, Config Preview, Routine Provisioning) or <a href="{{ route('billing.subscription') }}" class="underline font-bold">upgrade your Smartoh subscription tier</a>.
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-slate-200 dark:border-slate-800">
                    <span class="text-[11px] font-mono text-slate-500">Idempotency Key: <strong>{{ $defaultIdempotencyKey }}</strong></span>
                    <button type="submit"
                            :disabled="submitDisabled"
                            class="px-5 py-2.5 bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 disabled:opacity-40 disabled:cursor-not-allowed text-white font-bold rounded-xl shadow-lg shadow-cyan-600/20 transition">
                        <span x-text="isBillable ? 'Reserve Quota & Execute Recovery' : 'Run Non-Billable Operation (0 Quota)'"></span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Right 5 Cols: Entitlement Policy & Quota Rules -->
        <div class="lg:col-span-5 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-sm space-y-4">
            <h2 class="text-base font-extrabold text-slate-900 dark:text-white border-b border-slate-200 dark:border-slate-800 pb-3">
                Subscription Entitlement &amp; Quota Rules
            </h2>

            <div class="space-y-3 text-xs text-slate-600 dark:text-slate-300">
                <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/70">
                    <div class="font-bold text-emerald-800 dark:text-emerald-300 mb-1">100% Included in Your Smartoh Subscription</div>
                    <p>Starter includes <strong>150</strong> unlocks/cycle, Pro includes <strong>350</strong>, and Enterprise includes <strong>1,000</strong>. There are never any separate per-router unlock purchases or credit wallets.</p>
                </div>

                <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800 space-y-1.5">
                    <div class="font-bold text-slate-900 dark:text-white">Operations That NEVER Consume Quota:</div>
                    <ul class="list-disc pl-4 space-y-1 text-[11px]">
                        <li>Failed unlock attempts &amp; automatic retries (reservations released on failure)</li>
                        <li>Duplicate requests (blocked by idempotency keys)</li>
                        <li>Router discovery, identification, compatibility checks &amp; configuration previews</li>
                        <li>Ordinary hotspot SSID changes &amp; routine provisioning of unlocked devices</li>
                        <li><strong>Repeat Recovery Policy:</strong> Re-recovering the same device (serial/MAC) within the same billing cycle consumes 0 additional allowance</li>
                    </ul>
                </div>

                <div class="p-3.5 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800/70 space-y-1">
                    <div class="font-bold text-blue-800 dark:text-blue-300">Subscription-Aligned Billing Cycle Reset</div>
                    <p class="text-[11px]">Your unlock allowance automatically resets at the start of your ISP's subscription billing cycle ({{ $unlockSummary['next_reset_date']?->format('M d, Y') ?? 'on renewal' }}). Unused allowances do not roll over.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Operations Usage Ledger Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Router Unlock &amp; Recovery Ledger</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Tenant-isolated audit trail of every unlock, retry, failure, and non-billable operation.</p>
            </div>
            <form method="GET" action="{{ route('router-unlock.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search serial, MAC, Op ID..." class="px-3 py-1.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-lg text-slate-900 dark:text-white font-mono">
                <select name="status" class="px-2.5 py-1.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-lg text-slate-900 dark:text-white">
                    <option value="">All Statuses</option>
                    <option value="succeeded" {{ request('status') === 'succeeded' ? 'selected' : '' }}>Succeeded</option>
                    <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>Failed (Released)</option>
                    <option value="blocked_quota_exhausted" {{ request('status') === 'blocked_quota_exhausted' ? 'selected' : '' }}>Blocked (Exhausted)</option>
                </select>
                <button type="submit" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-500 text-white font-bold rounded-lg">Filter</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 dark:bg-slate-950 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 uppercase text-[10px] font-mono">
                    <tr>
                        <th class="py-3 px-4">Operation ID</th>
                        <th class="py-3 px-4">Router / Serial / MAC</th>
                        <th class="py-3 px-4">Operation Type</th>
                        <th class="py-3 px-4">Technician</th>
                        <th class="py-3 px-4">Cycle</th>
                        <th class="py-3 px-4">Result &amp; Status</th>
                        <th class="py-3 px-4">Quota Impact</th>
                        <th class="py-3 px-4">Timestamp</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/70">
                    @forelse($operations as $op)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/30 transition">
                        <td class="py-3 px-4 font-mono font-bold text-cyan-700 dark:text-cyan-400">
                            {{ $op->operation_id }}
                            @if($op->retry_count > 0)
                                <span class="block text-[10px] text-amber-600 dark:text-amber-400">{{ $op->retry_count }} auto-retry(s)</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 font-mono">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $op->router_serial_number ?? 'N/A' }}</div>
                            <div class="text-[10px] text-slate-500">{{ $op->mac_address ?? 'No MAC' }} • {{ trim(($op->manufacturer ?? '') . ' ' . ($op->model ?? '')) ?: 'Generic Router' }}</div>
                        </td>
                        <td class="py-3 px-4 font-semibold text-slate-800 dark:text-slate-200">{{ $op->operation_label }}</td>
                        <td class="py-3 px-4 text-slate-700 dark:text-slate-300">{{ $op->technician_name ?? 'System' }}</td>
                        <td class="py-3 px-4 font-mono text-[10px] text-slate-500">{{ $op->cycle?->cycle_key ?? 'N/A' }}</td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase font-mono
                                {{ $op->status === 'succeeded' ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : '' }}
                                {{ $op->status === 'failed' ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800' : '' }}
                                {{ str_starts_with($op->status, 'blocked') ? 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800' : '' }}">
                                {{ str_replace('_', ' ', $op->status) }}
                            </span>
                            <div class="text-[10px] text-slate-500 mt-0.5 max-w-xs truncate" title="{{ $op->failure_reason ?: $op->operation_result }}">
                                {{ $op->failure_reason ?: $op->operation_result }}
                            </div>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px] font-bold {{ $op->quota_deducted ? 'text-blue-600 dark:text-cyan-400' : 'text-slate-500' }}">
                            {{ $op->quota_impact_label }}
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px] text-slate-500">
                            {{ ($op->completed_at ?? $op->created_at)?->format('M d, Y H:i') }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-8 text-center text-slate-500">No router unlock or recovery operations recorded yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($operations->hasPages())
        <div class="p-4 border-t border-slate-200 dark:border-slate-800">
            {{ $operations->links() }}
        </div>
        @endif
    </div>

    <!-- Historical Usage Reports by Billing Cycle -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Historical Billing-Cycle Usage Reports</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Cycle-by-cycle entitlement utilization, resets, failures, and automatic retry counts.</p>
            </div>
            <a href="{{ route('router-unlock.export.cycles') }}" class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold rounded-lg">
                Download CSV
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead class="bg-slate-100 dark:bg-slate-950 border-b border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300 uppercase text-[10px]">
                    <tr>
                        <th class="py-3 px-4">Cycle Key</th>
                        <th class="py-3 px-4">Plan Tier</th>
                        <th class="py-3 px-4">Billing Window</th>
                        <th class="py-3 px-4">Allowance</th>
                        <th class="py-3 px-4">Successful</th>
                        <th class="py-3 px-4">Remaining</th>
                        <th class="py-3 px-4">Failed / Retries</th>
                        <th class="py-3 px-4">Usage %</th>
                        <th class="py-3 px-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/70">
                    @forelse($historicalCycles as $hc)
                    <tr>
                        <td class="py-3 px-4 font-bold text-slate-900 dark:text-white">{{ $hc->cycle_key }}</td>
                        <td class="py-3 px-4 font-sans font-semibold text-slate-700 dark:text-slate-200">{{ $hc->plan?->name ?? 'N/A' }}</td>
                        <td class="py-3 px-4 text-slate-600 dark:text-slate-300">{{ $hc->period_start?->format('M d, Y') }} &rarr; {{ $hc->period_end?->format('M d, Y') }}</td>
                        <td class="py-3 px-4 font-bold text-slate-900 dark:text-white">{{ number_format($hc->effective_allowance) }}</td>
                        <td class="py-3 px-4 font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($hc->successful_unlocks_count) }}</td>
                        <td class="py-3 px-4 font-bold text-blue-600 dark:text-cyan-400">{{ number_format($hc->remaining_unlocks) }}</td>
                        <td class="py-3 px-4">{{ $hc->failed_attempts_count }} / {{ $hc->automatic_retries_count }}</td>
                        <td class="py-3 px-4 font-bold">{{ number_format($hc->usage_percentage, 1) }}%</td>
                        <td class="py-3 px-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $hc->status === 'active' ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400' }}">
                                {{ $hc->status }}
                            </span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="py-8 text-center text-slate-500 font-sans">No billing cycles initialized yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
