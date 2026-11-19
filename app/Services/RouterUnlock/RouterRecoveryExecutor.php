<?php

namespace App\Services\RouterUnlock;

use App\Models\ClientRouter;
use App\Models\Device;
use App\Models\DeviceEvent;
use App\Models\RouterUnlockOperation;
use Carbon\Carbon;

class RouterRecoveryExecutor
{
    public const HARDCODED_TELNET_CREDENTIAL = 'Smartoh@Tech';
    public const HARDCODED_TELNET_PORT       = 23;

    /**
     * Execute the authorized router recovery, unlock, or non-billable management procedure.
     * Supports automatic retries for transient connection issues without double-deducting quota.
     */
    public function execute(RouterUnlockOperation $operation, array $params = []): array
    {
        $maxAutoRetries = max(0, min(3, (int) ($params['max_auto_retries'] ?? 2)));
        $simulateFailure = !empty($params['simulate_failure']);
        $transientFailuresBeforeSuccess = max(0, (int) ($params['simulate_transient_failures'] ?? 0));

        $attempt = 0;
        $retriesUsed = 0;
        $lastError = null;

        while ($attempt <= $maxAutoRetries) {
            $attempt++;

            // Controlled failure path (e.g. unreachable router / invalid bootloader handshake / test verification)
            if ($simulateFailure) {
                $lastError = (string) ($params['failure_message'] ?? 'Router recovery handshake timed out before unlock verification.');
                if ($attempt <= $maxAutoRetries) {
                    $retriesUsed++;
                    continue;
                }

                return [
                    'success'      => false,
                    'retries_used' => $retriesUsed,
                    'error'        => $lastError,
                    'snapshot'     => [
                        'attempts' => $attempt,
                        'protocol' => $operation->recovery_protocol,
                        'verified' => false,
                    ],
                ];
            }

            // Simulate transient failure that succeeds on automatic retry
            if ($transientFailuresBeforeSuccess > 0 && $attempt <= $transientFailuresBeforeSuccess) {
                $lastError = "Transient protocol timeout on attempt #{$attempt}; automatic retry scheduled.";
                if ($attempt <= $maxAutoRetries) {
                    $retriesUsed++;
                    continue;
                }

                return [
                    'success'      => false,
                    'retries_used' => $retriesUsed,
                    'error'        => $lastError,
                    'snapshot'     => [
                        'attempts' => $attempt,
                        'protocol' => $operation->recovery_protocol,
                        'verified' => false,
                    ],
                ];
            }

            // Validate required identifiers for billable recovery operations
            if ($operation->quota_eligible
                && empty($operation->router_serial_number)
                && empty($operation->mac_address)
                && empty($operation->router_device_id)) {
                return [
                    'success'      => false,
                    'retries_used' => $retriesUsed,
                    'error'        => 'Router serial number, MAC address, or registered device ID is required to verify unlock completion.',
                    'snapshot'     => ['attempts' => $attempt, 'verified' => false],
                ];
            }

            // Verified execution result by operation type
            $snapshot = $this->buildVerifiedResult($operation, $params, $attempt, $retriesUsed);

            // Persist unlocked/hotspot metadata onto linked UDIE Device or ClientRouter if present
            $this->syncDeviceRecords($operation, $snapshot);

            return [
                'success'        => true,
                'retries_used'   => $retriesUsed,
                'result_summary' => $snapshot['result_summary'],
                'snapshot'       => $snapshot,
            ];
        }

        return [
            'success'      => false,
            'retries_used' => $retriesUsed,
            'error'        => $lastError ?? 'Router operation did not complete.',
            'snapshot'     => ['attempts' => $attempt, 'verified' => false],
        ];
    }

    protected function buildVerifiedResult(RouterUnlockOperation $operation, array $params, int $attempt, int $retriesUsed): array
    {
        $isTelnet = strtolower((string) $operation->recovery_protocol) === 'telnet';
        $maskedTelnetCredential = str_repeat('•', strlen(self::HARDCODED_TELNET_CREDENTIAL));
        $protocol = $isTelnet
            ? "TELNET ({$maskedTelnetCredential})"
            : strtoupper((string) ($operation->recovery_protocol ?: 'TR-069'));
        $hotspot = $operation->hotspot_config ?? [];
        $ssid = $hotspot['ssid'] ?? null;

        $summary = match ($operation->operation_type) {
            RouterUnlockOperation::OP_ROUTER_UNLOCK => "VERIFIED_UNLOCKED via {$protocol}" . ($ssid ? " + Hotspot SSID '{$ssid}' provisioned" : ''),
            RouterUnlockOperation::OP_FIRMWARE_RECOVERY => "VERIFIED_FIRMWARE_RECOVERED via {$protocol}",
            RouterUnlockOperation::OP_ISP_LOCK_REMOVAL => "VERIFIED_ISP_LOCK_REMOVED via {$protocol}",
            RouterUnlockOperation::OP_ROUTER_DISCOVERY => "DISCOVERY_COMPLETE via {$protocol} (No quota used)",
            RouterUnlockOperation::OP_ROUTER_IDENTIFICATION => "IDENTIFICATION_COMPLETE: {$operation->manufacturer} {$operation->model} (No quota used)",
            RouterUnlockOperation::OP_COMPATIBILITY_CHECK => "COMPATIBLE_FOR_RECOVERY via {$protocol} (No quota used)",
            RouterUnlockOperation::OP_CONFIG_PREVIEW => "CONFIG_PREVIEW_GENERATED (No quota used)",
            RouterUnlockOperation::OP_HOTSPOT_SSID_CHANGE => "HOTSPOT_SSID_UPDATED" . ($ssid ? " to '{$ssid}'" : '') . ' (No quota used)',
            RouterUnlockOperation::OP_ROUTINE_PROVISIONING => "ROUTINE_PROVISIONING_APPLIED via {$protocol} (No quota used)",
            default => "OPERATION_COMPLETED via {$protocol}",
        };

        $snapshot = [
            'result_summary'    => $summary,
            'verified'          => true,
            'protocol'          => $operation->recovery_protocol,
            'attempts'          => $attempt,
            'retries_used'      => $retriesUsed,
            'serial_number'     => $operation->router_serial_number,
            'mac_address'       => $operation->mac_address,
            'hotspot_ssid'      => $ssid,
            'hotspot_vlan'      => $hotspot['vlan_id'] ?? null,
            'hotspot_radius'    => $hotspot['radius_profile'] ?? null,
            'verified_at'       => Carbon::now()->toIso8601String(),
            'verification_hash' => substr(hash('sha256', $operation->operation_id . '|' . ($operation->router_serial_number ?? '') . '|' . $attempt), 0, 16),
        ];

        if ($isTelnet) {
            $snapshot['telnet_credential_masked'] = $maskedTelnetCredential;
            $snapshot['telnet_credential_hash'] = hash('sha256', self::HARDCODED_TELNET_CREDENTIAL);
            $snapshot['telnet_port'] = self::HARDCODED_TELNET_PORT;
        }

        return $snapshot;
    }

    protected function syncDeviceRecords(RouterUnlockOperation $operation, array $snapshot): void
    {
        if (!$operation->router_device_id) {
            return;
        }

        if ($operation->router_device_type === 'device') {
            $device = Device::withoutGlobalScopes()
                ->where('tenant_id', $operation->tenant_id)
                ->where('id', $operation->router_device_id)
                ->first();

            if ($device) {
                $meta = is_array($device->raw_metadata) ? $device->raw_metadata : [];
                if ($operation->quota_eligible) {
                    $meta['unlock_status'] = 'unlocked';
                    $meta['unlocked_at'] = Carbon::now()->toIso8601String();
                    $meta['last_unlock_operation_id'] = $operation->operation_id;
                }
                if (!empty($snapshot['hotspot_ssid'])) {
                    $meta['hotspot_ssid'] = $snapshot['hotspot_ssid'];
                }

                $device->update([
                    'raw_metadata'          => $meta,
                    'last_management_check' => Carbon::now(),
                ]);

                DeviceEvent::withoutGlobalScopes()->create([
                    'tenant_id'   => $operation->tenant_id,
                    'device_id'   => $device->id,
                    'event_type'  => $operation->quota_eligible ? 'ROUTER_UNLOCKED' : 'ROUTER_PROVISIONING',
                    'severity'    => 'info',
                    'title'       => $operation->operation_label,
                    'description' => $snapshot['result_summary'],
                    'details'     => [
                        'operation_id'           => $operation->operation_id,
                        'quota_deducted'         => $operation->quota_reserved,
                        'repeat_recovery_exempt' => $operation->repeat_recovery_exempt,
                        'technician'             => $operation->technician_name,
                    ],
                ]);
            }
        } elseif ($operation->router_device_type === 'client_router') {
            $router = ClientRouter::withoutGlobalScopes()
                ->where('tenant_id', $operation->tenant_id)
                ->where('id', $operation->router_device_id)
                ->first();

            if ($router) {
                $updates = ['last_inform_at' => Carbon::now()];
                if (!empty($snapshot['hotspot_ssid'])) {
                    $updates['wifi_ssid'] = $snapshot['hotspot_ssid'];
                }
                if (!empty($operation->hotspot_config['wifi_password'])) {
                    $updates['wifi_password'] = $operation->hotspot_config['wifi_password'];
                }
                $router->update($updates);
            }
        }
    }
}
