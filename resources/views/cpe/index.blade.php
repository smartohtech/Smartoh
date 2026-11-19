@extends('layouts.app')

@section('content')
<div x-data="{ wgModal: false }" class="space-y-6">

    <!-- Header & Action -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">Universal CPE, TR-069 ACS &amp; OLT Provisioning</h1>
            <p class="text-xs sm:text-sm font-medium text-slate-600 dark:text-slate-300 mt-1">Hardware-agnostic management engine: CWMP, TR-181 USP, GPON ONTs, and WireGuard remote tunnels.</p>
        </div>
        <div class="flex items-center gap-2 self-start sm:self-auto">
            <a href="{{ route('router-unlock.index') }}" class="px-4 py-2.5 bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 dark:hover:bg-slate-700 text-cyan-400 text-xs font-bold rounded-xl border border-cyan-500/30 flex items-center space-x-2 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" /></svg>
                <span>Router Unlock Engine</span>
            </a>
            <button @click="wgModal = true" class="px-4 py-2.5 bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white text-xs font-bold rounded-xl shadow-lg shadow-cyan-600/20 flex items-center space-x-2 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                <span>Provision WireGuard Peer</span>
            </button>
        </div>
    </div>

    <!-- Management Path Abstraction Counters -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        @foreach([
            ['label' => 'TR-069 CWMP', 'count' => $pathCounts['tr069'], 'color' => 'cyan'],
            ['label' => 'TR-181 USP', 'count' => $pathCounts['tr181_usp'], 'color' => 'blue'],
            ['label' => 'WireGuard VPN', 'count' => $pathCounts['wireguard'], 'color' => 'purple'],
            ['label' => 'Smart OLT API', 'count' => $pathCounts['olt_api'], 'color' => 'emerald'],
            ['label' => 'LAN Direct', 'count' => $pathCounts['lan_direct'], 'color' => 'amber'],
            ['label' => 'Manual Profile', 'count' => $pathCounts['manual'], 'color' => 'slate'],
        ] as $item)
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5 text-center shadow-sm">
            <div class="text-[10px] uppercase font-mono font-bold text-slate-600 dark:text-slate-300 truncate">{{ $item['label'] }}</div>
            <div class="text-xl font-extrabold text-slate-900 dark:text-white font-mono mt-1">{{ $item['count'] }}</div>
        </div>
        @endforeach
    </div>

    <!-- Section 1: GPON OLT & Optical Power ONTs -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">GPON Optical Line Terminals (OLT) & Connected ONUs</h3>
                <p class="text-xs font-medium text-slate-600 dark:text-slate-300">Huawei MA5800 / ZTE / VSOL / SmartOLT adapter integration</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30 font-mono">OPTICAL LINK MONITOR</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead>
                    <tr class="bg-slate-100 dark:bg-slate-950 border-b border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 font-bold uppercase tracking-wider">
                        <th class="p-4">ONT Serial Number</th>
                        <th class="p-4">Subscriber</th>
                        <th class="p-4">OLT & PON Port</th>
                        <th class="p-4">Optical RX Power</th>
                        <th class="p-4">Signal Quality</th>
                        <th class="p-4">WAN Mode</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/60">
                    @forelse($onts as $ont)
                    @php $intel = $ontIntelligence[$ont->id] ?? null; @endphp
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/30 transition">
                        <td class="p-4">
                            <div class="flex items-center gap-2.5">
                                <img src="{{ $intel['image_url'] ?? '/images/devices/generic_ont.svg' }}" alt="{{ $ont->serial_number }}" class="w-9 h-9 rounded-lg object-contain bg-slate-100 dark:bg-slate-800 p-1 border border-slate-200 dark:border-slate-700 shrink-0">
                                <div>
                                    <div class="font-bold text-cyan-600 dark:text-cyan-400">{{ $ont->serial_number }}</div>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ ($intel['is_bridged'] ?? false) ? 'bg-indigo-500/15 text-indigo-500 border border-indigo-500/30' : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' }}">
                                        {{ $intel['role_label'] ?? 'ONT / ONU' }}
                                    </span>
                                </div>
                            </div>
                        </td>
                        <td class="p-4 font-sans font-bold text-slate-900 dark:text-white">{{ $ont->client?->name ?? 'Unassigned' }}</td>
                        <td class="p-4 font-medium text-slate-700 dark:text-slate-200">{{ $ont->olt?->name }} (Port {{ $ont->pon_port }})</td>
                        <td class="p-4 font-bold text-slate-900 dark:text-white">{{ $ont->rx_power_dbm }} dBm</td>
                        <td class="p-4">
                            @if($ont->rx_power_dbm >= -24.0)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30">GOOD (-15 to -24 dBm)</span>
                            @elseif($ont->rx_power_dbm >= -27.0)
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-500/30">WARNING (-25 to -27 dBm)</span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-500/30">CRITICAL LOS (&lt; -27 dBm)</span>
                            @endif
                        </td>
                        <td class="p-4 uppercase font-semibold text-slate-600 dark:text-slate-300">{{ $ont->wan_mode }} (VLAN {{ $ont->vlan_id }})</td>
                        <td class="p-4 text-right">
                            <form method="POST" action="{{ route('cpe.ont.test', $ont) }}">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 text-[11px] font-bold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-cyan-700 dark:text-cyan-400 rounded-lg border border-slate-300 dark:border-slate-700 transition">
                                    Test Optical Power
                                </button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="p-8 text-center text-slate-600 dark:text-slate-400 font-sans font-medium">No ONTs enrolled.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Section 2: Universal CPEs & TR-069 ACS Inform Log -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">TR-069 / TR-181 Auto Configuration Server (ACS) Devices</h3>
                <p class="text-xs font-medium text-slate-600 dark:text-slate-300">Zero-touch provisioning, periodic informs, and parameter configuration</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-purple-50 dark:bg-purple-500/10 text-purple-700 dark:text-purple-400 border border-purple-200 dark:border-purple-500/30 font-mono">ACS PORT: 7547</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead>
                    <tr class="bg-slate-100 dark:bg-slate-950 border-b border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-200 font-bold uppercase tracking-wider">
                        <th class="p-4">Serial / Model</th>
                        <th class="p-4">Subscriber</th>
                        <th class="p-4">Management Path</th>
                        <th class="p-4">Wi-Fi SSID & Key</th>
                        <th class="p-4">Last Inform</th>
                        <th class="p-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/60">
                    @forelse($routers as $r)
                    @php $rIntel = $routerIntelligence[$r->id] ?? null; @endphp
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/30 transition">
                        <td class="p-4">
                            <div class="flex items-center gap-2.5">
                                <img src="{{ $rIntel['image_url'] ?? '/images/devices/generic_router.svg' }}" alt="{{ $r->model }}" class="w-9 h-9 rounded-lg object-contain bg-slate-100 dark:bg-slate-800 p-1 border border-slate-200 dark:border-slate-700 shrink-0">
                                <div>
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $r->serial_number }}</div>
                                    <div class="text-[10px] font-medium text-slate-600 dark:text-slate-300">{{ $r->manufacturer }} • {{ $r->model }} • <span class="text-cyan-500">{{ $rIntel['role_label'] ?? 'Managed Router' }}</span></div>
                                </div>
                            </div>
                        </td>
                        <td class="p-4 font-sans font-bold text-slate-900 dark:text-white">{{ $r->client?->name ?? 'Unassigned' }}</td>
                        <td class="p-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-cyan-50 dark:bg-cyan-500/10 text-cyan-700 dark:text-cyan-400 border border-cyan-200 dark:border-cyan-500/30 uppercase">
                                {{ $r->preferred_management_path }}
                            </span>
                        </td>
                        <td class="p-4">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $r->wifi_ssid ?? 'N/A' }}</div>
                            <div class="text-[10px] font-medium text-slate-600 dark:text-slate-400">Key: {{ $r->wifi_password ?? 'N/A' }}</div>
                        </td>
                        <td class="p-4 font-medium text-slate-600 dark:text-slate-300 text-[11px]">{{ $r->last_inform_at ? $r->last_inform_at->diffForHumans() : 'Never' }}</td>
                        <td class="p-4">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30">ONLINE</span>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-600 dark:text-slate-400 font-sans font-medium">No CPE routers synced to ACS.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Section 3: WireGuard VPN Remote Tunnels -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">WireGuard Remote Management Tunnels</h3>
                <p class="text-xs font-medium text-slate-600 dark:text-slate-300">Encrypted peer-to-peer overlay tunnels for non-TR-069 equipment</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-indigo-50 dark:bg-indigo-500/10 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-500/30 font-mono">PORT 51820</span>
        </div>
        <div class="divide-y divide-slate-200 dark:divide-slate-800/60 p-4 font-mono text-xs space-y-3">
            @forelse($vpnTunnels as $tun)
            <div class="flex items-center justify-between p-3 bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800 rounded-xl">
                <div>
                    <div class="font-bold text-slate-900 dark:text-white flex items-center space-x-2">
                        <span>{{ $tun->tunnel_name }}</span>
                        <span class="text-cyan-600 dark:text-cyan-400">({{ $tun->assigned_ip }})</span>
                    </div>
                    <div class="text-[11px] font-medium text-slate-600 dark:text-slate-300 mt-1 truncate max-w-lg">Public Key: {{ $tun->public_key }}</div>
                    <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400 mt-0.5">Endpoint: {{ $tun->server_endpoint }} • Last Handshake: {{ $tun->last_handshake_at ? $tun->last_handshake_at->diffForHumans() : 'Never' }}</div>
                </div>
                <div class="text-right">
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30">TUNNEL UP</span>
                </div>
            </div>
            @empty
            <div class="text-center py-4 text-slate-600 dark:text-slate-400 font-sans font-medium">No WireGuard tunnels active.</div>
            @endforelse
        </div>
    </div>

    <!-- WireGuard Modal -->
    <div x-show="wgModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur">
        <div @click.away="wgModal = false" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                <h3 class="text-base font-extrabold text-slate-900 dark:text-white">Provision WireGuard Peer</h3>
                <button @click="wgModal = false" class="text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white text-xl font-bold">&times;</button>
            </div>

            <form method="POST" action="{{ route('cpe.wireguard.store') }}" class="space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Tunnel Name *</label>
                    <input type="text" name="tunnel_name" placeholder="e.g. wg-cpe-branch01" required class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-800 rounded-xl text-slate-900 dark:text-white font-medium">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Assigned Overlay IP *</label>
                    <input type="text" name="assigned_ip" value="10.150.0.15/32" required class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-800 rounded-xl text-slate-900 dark:text-white font-mono font-semibold">
                </div>

                <div class="p-3 bg-slate-50 dark:bg-slate-950/70 border border-slate-200 dark:border-slate-800 rounded-xl text-slate-600 dark:text-slate-300 text-[11px] font-medium">
                    Private & Public Curve25519 cryptographic keypairs will be automatically generated and encrypted at rest.
                </div>

                <div class="flex items-center justify-end space-x-3 pt-3 border-t border-slate-200 dark:border-slate-800">
                    <button type="button" @click="wgModal = false" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-semibold rounded-xl">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-cyan-600 hover:bg-cyan-500 text-white font-bold rounded-xl shadow-lg shadow-cyan-600/30">
                        Generate & Provision
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
