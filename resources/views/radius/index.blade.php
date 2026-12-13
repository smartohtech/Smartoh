@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{ configModal: false }">

    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm">
        <div>
            <div class="flex items-center space-x-2">
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider font-mono">Access Management</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $config?->is_active ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-700' }} border font-mono">
                    {{ $config?->is_active ? "Ports {$config->auth_port}/{$config->acct_port} configured" : 'RADIUS not configured' }}
                </span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white mt-0.5">AAA / RADIUS Server Management</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Centralized subscriber authentication, real-time accounting, CoA disconnect, and anti-sharing enforcement.</p>
        </div>

        <div class="flex items-center space-x-2">
            <button @click="configModal = true" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold rounded-xl shadow-md shadow-blue-600/20 flex items-center space-x-1.5 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                <span>RADIUS Status</span>
            </button>
        </div>
    </div>

    <!-- Overview Spec Grid (Matching Base44 Radius.js) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        
        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Router Integration</span>
            <div class="text-lg font-bold text-slate-900 dark:text-white mt-1">{{ $config?->server_ip ?? 'Not configured' }}</div>
            <div class="text-xs text-blue-600 dark:text-blue-400 font-mono mt-0.5">
                {{ $config ? "Auth {$config->auth_port} / Accounting {$config->acct_port}" : 'No tenant RADIUS server record' }}
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Anti-Sharing Protection</span>
            <div class="text-lg font-bold text-slate-500 dark:text-slate-400 mt-1">Not configured</div>
            <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">No anti-sharing policy is stored for this tenant.</div>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Active RADIUS Sessions</span>
            <div class="text-lg font-bold text-slate-900 dark:text-white mt-1 font-mono">{{ $activeSessions->count() }} recorded</div>
            <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Open accounting records, up to 100</div>
        </div>

        <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 p-4 shadow-sm">
            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Persistence Engine</span>
            <div class="text-lg font-bold text-slate-600 dark:text-slate-300 mt-1">Accounting records</div>
            <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Session state from stored interim updates</div>
        </div>

    </div>

    <!-- Active RADIUS Sessions Table -->
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white text-sm">Active RADIUS &amp; PPPoE Sessions</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Open accounting records for the current tenant</p>
            </div>
            <span class="px-2.5 py-1 rounded text-xs font-mono bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 border border-blue-200 dark:border-blue-800">
                NAS IP: {{ $activeSessions->first()?->nas_ip ?? 'Not reported' }}
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs font-mono">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-950/60 border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                        <th class="p-4">Session ID</th>
                        <th class="p-4">Subscriber / Username</th>
                        <th class="p-4">Framed IP &amp; MAC</th>
                        <th class="p-4">Plan &amp; Speed</th>
                        <th class="p-4">Session Uptime</th>
                        <th class="p-4">Traffic (Down / Up)</th>
                        <th class="p-4 text-right">CoA Disconnect</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse($activeSessions as $ses)
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                        <td class="p-4 text-blue-600 dark:text-blue-400 font-semibold">{{ $ses->session_id }}</td>
                        <td class="p-4">
                            <div class="font-sans font-semibold text-slate-900 dark:text-white">{{ $ses->username }}</div>
                            <div class="text-[10px] text-slate-400 uppercase font-mono">{{ $ses->service }}</div>
                        </td>
                        <td class="p-4">
                            <div class="text-slate-800 dark:text-slate-200">{{ $ses->ip_address ?? 'Not reported' }}</div>
                            <div class="text-[10px] text-slate-400">{{ $ses->mac_address ?? 'Not reported' }}</div>
                        </td>
                        <td class="p-4 font-sans text-slate-700 dark:text-slate-300">
                            {{ $ses->plan_name ?? 'Not assigned' }}
                        </td>
                        <td class="p-4 text-emerald-600 dark:text-emerald-400">
                            {{ $ses->uptime }}
                        </td>
                        <td class="p-4 text-slate-800 dark:text-slate-200">
                            <span class="text-blue-600 dark:text-blue-400">{{ $ses->download_mb }} MB</span> ↓ / 
                            <span class="text-cyan-600 dark:text-cyan-400">{{ $ses->upload_mb }} MB</span> ↑
                        </td>
                        <td class="p-4 text-right">
                            <span class="text-slate-500">CoA unavailable</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="p-8 text-center text-slate-400 font-sans">No open accounting records are available for this tenant.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- RADIUS Status Modal -->
    <div x-show="configModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm">
        <div @click.away="configModal = false" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Stored RADIUS Configuration</h3>
                <button @click="configModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-white">&times;</button>
            </div>

            @if($config)
                <dl class="space-y-3 text-xs">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Server</dt><dd class="font-mono text-slate-900 dark:text-white">{{ $config->server_ip }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Authentication port</dt><dd class="font-mono text-slate-900 dark:text-white">{{ $config->auth_port }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Accounting port</dt><dd class="font-mono text-slate-900 dark:text-white">{{ $config->acct_port }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Status</dt><dd class="font-mono text-slate-900 dark:text-white">{{ $config->is_active ? 'Enabled in configuration' : 'Disabled' }}</dd></div>
                </dl>
            @else
                <p class="text-sm text-slate-500 dark:text-slate-400">No RADIUS server configuration is stored for this tenant.</p>
            @endif
            <p class="text-xs text-slate-500 dark:text-slate-400">Shared secrets are not displayed. This page currently cannot persist RADIUS policy or bridge changes.</p>
            <div class="flex justify-end pt-3 border-t border-slate-100 dark:border-slate-800">
                <button type="button" @click="configModal = false" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 rounded-xl">Close</button>
            </div>
        </div>
    </div>

</div>
@endsection
