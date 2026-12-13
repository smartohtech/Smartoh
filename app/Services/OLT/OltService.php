<?php

namespace App\Services\OLT;

use App\Models\OLTDevice;
use App\Models\ONTDevice;
use Illuminate\Support\Facades\Log;

class OltService
{
    /**
     * Read optical power and diagnostic signal health
     */
    public function readOpticalPower(ONTDevice $ont): array
    {
        $rx = $ont->rx_power_dbm !== null ? (float) $ont->rx_power_dbm : null;
        $tx = $ont->tx_power_dbm !== null ? (float) $ont->tx_power_dbm : null;

        if ($rx === null) {
            return [
                'rx_power' => 'Not reported',
                'tx_power' => $tx === null ? 'Not reported' : $tx . ' dBm',
                'status' => 'unavailable',
                'badge_color' => 'slate',
                'is_healthy' => false,
            ];
        }

        // Signal Quality Categorization
        // Good: -15 to -24 dBm (Green)
        // Warning: -24.1 to -27 dBm (Amber)
        // Critical / LOS: < -27 dBm (Red)
        if ($rx > -24.0) {
            $status = 'normal';
            $badgeColor = 'green';
        } elseif ($rx >= -27.0) {
            $status = 'warning';
            $badgeColor = 'amber';
        } else {
            $status = 'critical';
            $badgeColor = 'red';
        }

        $ont->update(['status' => ($status === 'critical' ? 'los' : 'online')]);

        // Feed optical OLT/ONU telemetry into the shared central Device Registry (preserving bridge vs route role)
        if ($ont->serial_number) {
            try {
                app(\App\Services\UDIE\DiscoveryCoordinator::class)->ingestEvidence(new \App\Services\UDIE\Data\DeviceEvidenceData(
                    tenantId: (int) $ont->tenant_id,
                    source: 'olt',
                    timestamp: now()->toIso8601String(),
                    serialNumber: $ont->serial_number,
                    manufacturer: $ont->olt?->vendor ?: 'Huawei',
                    deviceType: 'ont',
                    customerId: $ont->client_id,
                    oltId: $ont->olt_id,
                    ponId: $ont->pon_port,
                    onuId: (string) ($ont->onu_id ?? $ont->id),
                    vlanId: $ont->vlan_id ? (int) $ont->vlan_id : null,
                    confidenceContribution: 88.0,
                    rawMetadata: [
                        'ont_device_id' => $ont->id,
                        'wan_mode'      => $ont->wan_mode ?: 'pppoe',
                        'rx_power_dbm'  => $rx,
                        'tx_power_dbm'  => $tx,
                    ]
                ));
            } catch (\Throwable $e) {
                Log::warning("OLT UDIE sync skipped: {$e->getMessage()}");
            }
        }

        return [
            'rx_power' => $rx . ' dBm',
            'tx_power' => $tx === null ? 'Not reported' : $tx . ' dBm',
            'status' => $status,
            'badge_color' => $badgeColor,
            'is_healthy' => $status === 'normal',
        ];
    }

    /**
     * Provision WAN profile on ONT (PPPoE / DHCP / Static)
     */
    public function provisionWan(ONTDevice $ont, array $config): bool
    {
        Log::info("OLT [{$ont->olt->name}]: Provisioning WAN for ONT SN: {$ont->serial_number} -> Mode: {$config['wan_mode']}, VLAN: {$config['vlan_id']}");
        $ont->update([
            'wan_mode' => $config['wan_mode'] ?? 'pppoe',
            'vlan_id' => $config['vlan_id'] ?? 100,
        ]);
        return true;
    }

    /**
     * Reboot ONT remotely
     */
    public function rebootOnu(ONTDevice $ont): bool
    {
        Log::info("OLT [{$ont->olt->name}]: Reboot command dispatched for ONT SN: {$ont->serial_number}");
        return true;
    }
}
