<?php

namespace App\Services\AI;

use App\Models\Client;
use App\Models\MikroTikDevice;
use App\Models\ONTDevice;

class AIOperationsAssistant
{
    /**
     * Autonomous ISP Network Diagnostic Scan
     */
    public function scanNetworkHealth(?int $tenantId = null): array
    {
        $findings = [];
        $tenantId = $tenantId
            ?? (app()->bound('current_tenant_id') ? (int) app('current_tenant_id') : null)
            ?? auth()->user()?->tenant_id;

        if (!$tenantId) {
            return [[
                'type' => 'info',
                'category' => 'Tenant Required',
                'title' => 'Select a tenant before scanning network health.',
                'recommendation' => 'No tenant telemetry was queried.',
            ]];
        }

        // Check high CPU routers
        $highCpuRouters = MikroTikDevice::where('tenant_id', $tenantId)
            ->where('cpu_load', '>', 75)
            ->get();
        foreach ($highCpuRouters as $r) {
            $findings[] = [
                'type' => 'critical',
                'category' => 'Router Overload',
                'title' => "Router '{$r->name}' running at {$r->cpu_load}% CPU load",
                'recommendation' => 'Enable FastPath/FastTrack or review packet mangle rules and queue tree contention.',
            ];
        }

        // Check optical signal degradation on ONTs
        $poorOpticalOnts = ONTDevice::where('tenant_id', $tenantId)
            ->whereNotNull('rx_power_dbm')
            ->where('rx_power_dbm', '<', -26.5)
            ->with('client')
            ->get();
        foreach ($poorOpticalOnts as $ont) {
            $clientName = $ont->client ? $ont->client->name : 'Unassigned';
            $findings[] = [
                'type' => 'warning',
                'category' => 'Optical Loss Warning',
                'title' => "ONT {$ont->serial_number} ({$clientName}) optical power degraded to {$ont->rx_power_dbm} dBm",
                'recommendation' => 'Inspect fiber drop cable connector and check splitter insertion loss on PON Port ' . $ont->pon_port,
            ];
        }

        // Check high churn risk clients (repeatedly suspended or overdue)
        $atRiskCount = Client::where('tenant_id', $tenantId)
            ->whereIn('status', ['overdue', 'suspended'])
            ->count();
        if ($atRiskCount > 0) {
            $findings[] = [
                'type' => 'info',
                'category' => 'Churn Risk Assessment',
                'title' => "{$atRiskCount} subscriber(s) currently overdue or suspended",
                'recommendation' => 'Trigger targeted SMS payment discount reminder or dispatch loyalty offer.',
            ];
        }

        if (empty($findings)) {
            $hasTelemetry = MikroTikDevice::where('tenant_id', $tenantId)->exists()
                || ONTDevice::where('tenant_id', $tenantId)->whereNotNull('rx_power_dbm')->exists();
            $findings[] = [
                'type' => $hasTelemetry ? 'success' : 'info',
                'category' => $hasTelemetry ? 'Stored Telemetry' : 'Telemetry Unavailable',
                'title' => $hasTelemetry
                    ? 'No stored router or optical readings exceed the configured alert thresholds.'
                    : 'No router or optical telemetry is available for this tenant.',
                'recommendation' => $hasTelemetry
                    ? 'This assessment uses stored readings and does not verify current device connectivity.'
                    : 'Connect a device and collect telemetry before relying on network health results.',
            ];
        }

        return $findings;
    }

    /**
     * AI Interactive Query Assistant
     */
    public function answerQuery(string $query): string
    {
        $q = strtolower($query);

        if (str_contains($q, 'optical') || str_contains($q, 'dbm') || str_contains($q, 'ont') || str_contains($q, 'rx')) {
            return "Optical Signal Standards for GPON:\n• Optimal: -15 dBm to -24 dBm (Low BER, maximum throughput)\n• Acceptable: -24.1 dBm to -27 dBm\n• Critical: Below -27 dBm (Risk of LOS, packet drops, FEC exhaustion)\nCheck connector cleanliness and splice loss if power drops below -25 dBm.";
        }

        if (str_contains($q, 'capacity') || str_contains($q, 'headroom') || str_contains($q, 'pulled') || str_contains($q, 'remaining') || str_contains($q, 'sale') || str_contains($q, 'sell')) {
            return "ISP Bandwidth Capacity Telemetry Diagnostics:\n• Capacity Remaining to Sell: Shows total unallocated upstream bandwidth available for provisioning without risking circuit over-saturation. Contention ratios (e.g. 1:4) allow safe oversubscription multipliers.\n• Real-Time Capacity Pulled: Measures aggregate live Rx/Tx throughput across core MikroTik/CCR gateway WAN uplinks.\n• Saturation Alert: If real-time pulled traffic exceeds 85% of total contracted capacity, initiate wholesale upstream upgrades immediately.";
        }

        if (str_contains($q, 'fup') || str_contains($q, 'throttle') || str_contains($q, 'bandwidth')) {
            return "Fair Usage Policy (FUP) Engine automatically reduces subscriber speed upon exceeding monthly quota limit (e.g. 500GB -> 2Mbps). Once renewed via payment or voucher, original CIR/PIR queue tree limits are restored instantly in RouterOS.";
        }

        if (str_contains($q, 'mpesa') || str_contains($q, 'payment') || str_contains($q, 'daraja')) {
            return "Smartoh integrates with Safaricom Daraja STK Push & C2B. Transactions use idempotent reference keys and atomic database row locking to prevent duplicate reconciliations, automatically unblocking suspended PPPoE secrets.";
        }

        if (str_contains($q, 'tr069') || str_contains($q, 'cwmp') || str_contains($q, 'acs')) {
            return "TR-069 CWMP ACS service processes device periodic informs every 300 seconds, supporting zero-touch provisioning of PPPoE WAN credentials, Wi-Fi SSIDs, and remote firmware downloads.";
        }

        return "I do not have a data-backed answer for that question. Ask about an available capacity metric, stored optical reading, or known platform workflow.";
    }
}
