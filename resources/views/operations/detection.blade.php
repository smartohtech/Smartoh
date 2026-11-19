@extends('layouts.app')

@section('content')
<div class="space-y-6">

    <!-- Header & Authorized Segment Discovery Trigger -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm">
        <div>
            <div class="flex items-center flex-wrap gap-2">
                <span class="text-xs font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider font-mono">Intelligent Router Detection</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-cyan-50 dark:bg-cyan-950/40 text-cyan-700 dark:text-cyan-300 border border-cyan-200 dark:border-cyan-800 font-mono">
                    Shared Device Registry • ARP / DHCP / SNMP / TR-069 / RouterOS / OLT
                </span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white mt-1">
                Router Detection, Identity Recognition &amp; Quarantine
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Automatic discovery across authorized ISP network segments with verified manufacturer/model recognition, device imagery, confidence evidence, and duplicate-free IP change tracking.
            </p>
        </div>

        <form method="POST" action="{{ route('operations.detection.discover') }}" class="flex flex-wrap items-center gap-2 text-xs">
            @csrf
            <select name="segment_id" class="px-3 py-2 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white">
                <option value="">All Authorized Segments</option>
                @foreach($segments ?? [] as $seg)
                    <option value="{{ $seg->id }}">{{ $seg->name }} ({{ $seg->subnet_cidr ?? 'VLAN ' . $seg->vlan_id }})</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white font-bold rounded-xl shadow-md transition flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <span>Discover Authorized Segments</span>
            </button>
        </form>
    </div>

    <!-- Detection Summary KPIs -->
    @if(!empty($detectionStats))
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs font-mono">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5">
            <div class="text-[10px] uppercase text-slate-400">Detected Devices</div>
            <div class="text-xl font-black text-slate-900 dark:text-white mt-0.5">{{ $detectionStats['total'] }}</div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5">
            <div class="text-[10px] uppercase text-emerald-500">Authorized</div>
            <div class="text-xl font-black text-emerald-600 dark:text-emerald-400 mt-0.5">{{ $detectionStats['authorized'] }}</div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5">
            <div class="text-[10px] uppercase text-amber-500">Pending Review</div>
            <div class="text-xl font-black text-amber-600 dark:text-amber-400 mt-0.5">{{ $detectionStats['pending_review'] }}</div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5">
            <div class="text-[10px] uppercase text-rose-500">Quarantined</div>
            <div class="text-xl font-black text-rose-600 dark:text-rose-400 mt-0.5">{{ $detectionStats['quarantined'] }}</div>
        </div>
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5">
            <div class="text-[10px] uppercase text-cyan-500">Unknown / Unverified</div>
            <div class="text-xl font-black text-cyan-600 dark:text-cyan-400 mt-0.5">{{ $detectionStats['unknown'] }}</div>
        </div>
    </div>
    @endif

    <!-- Discovered Network Hardware Table (Backed by Centralized Device Registry) -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white text-sm">Discovered &amp; Recognized Network Hardware</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Live records from Smartoh's centralized Device Registry — IP changes update existing records rather than creating duplicates.</p>
            </div>
            <a href="{{ route('udie.index') }}" class="text-xs font-semibold text-blue-600 dark:text-cyan-400 hover:underline">
                Open Full Device Management &rarr;
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-950/60 border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase tracking-wider font-mono text-[10px]">
                        <th class="p-4">Device &amp; Identity</th>
                        <th class="p-4">IP / MAC / Serial</th>
                        <th class="p-4">HW Rev &amp; Firmware</th>
                        <th class="p-4">Protocols &amp; Segment</th>
                        <th class="p-4">Confidence &amp; Evidence</th>
                        <th class="p-4">Authorization</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse($detectedRouters as $device)
                    @php
                        $conf = (float) ($device->confidence_score ?? 0);
                        $authStatus = $device->authorization_status ?? 'authorized';
                        $imgMeta = $device->resolved_image_metadata;
                    @endphp
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                        <td class="p-4">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-1.5 flex items-center justify-center shrink-0">
                                    <img src="{{ $imgMeta['thumbnail_url'] }}" alt="{{ $device->display_name }}" class="w-full h-full object-contain">
                                </div>
                                <div class="min-w-0">
                                    <a href="{{ route('udie.show', $device) }}" class="font-bold text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-cyan-400 block truncate">
                                        {{ $device->display_name }}
                                    </a>
                                    <div class="text-[10px] text-slate-500 flex items-center gap-1.5 flex-wrap">
                                        <span>{{ $device->role_category_label }}</span>
                                        <span>•</span>
                                        <span class="font-mono text-cyan-600 dark:text-cyan-400">{{ $imgMeta['match_label'] }}</span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="p-4 font-mono">
                            <div class="font-bold text-blue-600 dark:text-blue-400">
                                {{ $device->ip_address ?? 'Unassigned' }}
                                @if($device->last_ip_address && $device->last_ip_address !== $device->ip_address)
                                    <span class="block text-[10px] text-amber-500">Prev IP: {{ $device->last_ip_address }}</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-700 dark:text-slate-300">MAC: {{ $device->mac_address ?? 'N/A' }}</div>
                            <div class="text-[10px] text-slate-500">SN: {{ $device->serial_number ?? 'Unreported' }}</div>
                        </td>
                        <td class="p-4 font-mono text-[11px]">
                            <div class="text-slate-800 dark:text-slate-200">HW: {{ $device->hardware_version ?: 'Unreported' }}</div>
                            <div class="text-slate-500">FW: {{ $device->firmware_version ?: 'Unreported' }}</div>
                            @if($device->hostname)
                                <div class="text-[10px] text-slate-400 truncate max-w-[140px]">{{ $device->hostname }}</div>
                            @endif
                        </td>
                        <td class="p-4 font-mono text-[11px]">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800 uppercase">
                                {{ strtoupper(str_replace('_', ' ', $device->primary_management_protocol ?? 'pending')) }}
                            </span>
                            <div class="text-[10px] text-slate-500 mt-1">
                                {{ $device->networkSegment?->name ?? ($device->vlan_id ? 'VLAN ' . $device->vlan_id : 'Default Segment') }}
                            </div>
                        </td>
                        <td class="p-4 font-mono">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border
                                {{ $conf >= 90 ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : ($conf >= 50 ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800' : 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800') }}">
                                {{ round($conf, 1) }}% {{ strtoupper(str_replace('_', ' ', $device->identification_status ?? 'unknown')) }}
                            </span>
                            <div class="text-[10px] text-slate-500 mt-1">
                                {{ $device->evidences_count ?? $device->evidences->count() }} evidence item(s) • {{ $device->last_seen?->diffForHumans() ?? 'Just now' }}
                            </div>
                        </td>
                        <td class="p-4">
                            @if($authStatus === 'authorized')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 uppercase font-mono">Authorized</span>
                            @elseif($authStatus === 'quarantined')
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800 uppercase font-mono">Quarantined</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 border border-amber-200 dark:border-amber-800 uppercase font-mono">Pending Review</span>
                            @endif
                        </td>
                        <td class="p-4 text-right">
                            <div class="flex items-center justify-end space-x-2">
                                <form method="POST" action="{{ route('router.detection.action') }}">
                                    @csrf
                                    <input type="hidden" name="device_id" value="{{ $device->id }}">
                                    <input type="hidden" name="mac_address" value="{{ $device->mac_address }}">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="px-2.5 py-1 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/60 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs font-semibold transition">
                                        Approve
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('router.detection.action') }}">
                                    @csrf
                                    <input type="hidden" name="device_id" value="{{ $device->id }}">
                                    <input type="hidden" name="mac_address" value="{{ $device->mac_address }}">
                                    <input type="hidden" name="action" value="block">
                                    <button type="submit" class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-900/60 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800 rounded-lg text-xs font-semibold transition">
                                        Quarantine
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="p-8 text-center text-slate-500">
                            No devices discovered yet. Click <strong>Discover Authorized Segments</strong> to scan connected ISP network segments.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
