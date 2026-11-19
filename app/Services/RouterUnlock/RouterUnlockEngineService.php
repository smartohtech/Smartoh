<?php

namespace App\Services\RouterUnlock;

use App\Models\ClientRouter;
use App\Models\Device;
use App\Models\RouterUnlockOperation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\UDIE\CapabilityEngine;
use App\Services\UDIE\DeviceIntelligenceService;
use Throwable;

class RouterUnlockEngineService
{
    public function __construct(
        protected RouterUnlockEntitlementService $entitlements,
        protected RouterRecoveryExecutor $executor,
        protected CapabilityEngine $capabilityEngine,
        protected DeviceIntelligenceService $intelligence
    ) {}

    /**
     * Complete subscription-governed & capability-verified Router Unlock & Provisioning pipeline:
     * 0. Retrieve verified device identity & check exact model/hardware/firmware capability compatibility
     * 1-6. Verify subscription, idempotency, repeat-recovery policy & atomically reserve quota
     * 7. Execute authorized recovery procedure (with automatic retry support)
     * 8. Commit quota deduction ONLY after verified success
     * 9. Release reservation on failure
     */
    public function executeOperation(Tenant $tenant, array $payload, ?User $technician = null): array
    {
        // Enrich serial / MAC / model from registered device if a tenant device ID was selected
        $payload = $this->hydrateDeviceMetadata($tenant, $payload);

        // Step 0: Capability & Identity Verification against the shared central Device Registry
        $operationType = (string) ($payload['operation_type'] ?? RouterUnlockOperation::OP_ROUTER_UNLOCK);
        $protocol = $payload['recovery_protocol'] ?? null;
        $centralDevice = $this->resolveCentralDevice($tenant, $payload);

        if ($centralDevice) {
            $compat = $this->capabilityEngine->evaluateRecoveryCompatibility($centralDevice, $operationType, $protocol);

            if (!$compat['compatible']) {
                return [
                    'success'         => false,
                    'is_duplicate'    => false,
                    'code'            => $compat['code'],
                    'message'         => $compat['reason'],
                    'operation'       => null,
                    'compatibility'   => $compat,
                    'summary'         => $this->entitlements->getTenantUsageSummary($tenant),
                    'upgrade_options' => collect(),
                ];
            }

            // Enforce Open SSID isolation policy if configuring an open captive-portal SSID
            if (!empty($payload['hotspot_config']) && is_array($payload['hotspot_config'])) {
                $hs = $this->capabilityEngine->evaluateHotspotCapabilities($centralDevice);
                if (!$hs['can_configure_hotspot']) {
                    return [
                        'success'       => false,
                        'is_duplicate'  => false,
                        'code'          => 'HOTSPOT_UNSUPPORTED',
                        'message'       => $hs['blocking_reason'] ?? 'Hotspot configuration is not supported on this device.',
                        'operation'     => null,
                        'compatibility' => $compat,
                        'summary'       => $this->entitlements->getTenantUsageSummary($tenant),
                    ];
                }

                // Automatically enforce Open SSID isolation from private ISP subnets & router admin
                if (($payload['hotspot_config']['security_mode'] ?? '') === 'open_captive_portal') {
                    $payload['hotspot_config']['client_isolation'] = true;
                    $payload['hotspot_config']['isolate_private_isp_networks'] = true;
                    $payload['hotspot_config']['block_router_admin_access'] = true;
                }
            }
        }

        // Steps 1-6: Idempotency check, subscription verification, repeat-recovery policy, atomic reservation
        $reservation = $this->entitlements->reserveQuotaAtomically($tenant, $payload, $technician);

        if (!$reservation['allowed']) {
            return [
                'success'         => false,
                'is_duplicate'    => $reservation['is_duplicate'] ?? false,
                'code'            => $reservation['code'],
                'message'         => $reservation['message'],
                'operation'       => $reservation['operation'] ?? null,
                'summary'         => $this->entitlements->getTenantUsageSummary($tenant),
                'upgrade_options' => $reservation['upgrade_options'] ?? collect(),
            ];
        }

        /** @var RouterUnlockOperation $operation */
        $operation = $reservation['operation'];

        try {
            // Step 7: Execute authorized recovery / provisioning procedure
            $exec = $this->executor->execute($operation, $payload);

            if (!empty($exec['success'])) {
                // Step 8: Commit quota deduction ONLY after verified success
                $committed = $this->entitlements->commitReservation(
                    $operation,
                    (string) ($exec['result_summary'] ?? 'VERIFIED_SUCCESS'),
                    $exec['snapshot'] ?? [],
                    (int) ($exec['retries_used'] ?? 0)
                );

                return [
                    'success'      => true,
                    'is_duplicate' => false,
                    'code'         => $committed->quota_deducted
                        ? 'UNLOCK_VERIFIED_QUOTA_DEDUCTED'
                        : ($committed->repeat_recovery_exempt ? 'UNLOCK_VERIFIED_REPEAT_EXEMPT' : 'NON_BILLABLE_COMPLETED'),
                    'message'      => $committed->quota_deducted
                        ? "Router operation {$committed->operation_id} succeeded and verified. 1 unlock allowance deducted from your current billing cycle."
                        : ($committed->repeat_recovery_exempt
                            ? "Repeat recovery {$committed->operation_id} verified! No additional unlock allowance consumed under repeat-recovery policy."
                            : "Operation {$committed->operation_id} completed successfully with 0 unlock quota deducted."),
                    'operation'    => $committed,
                    'summary'      => $this->entitlements->getTenantUsageSummary($tenant),
                ];
            }

            // Step 9: Failure -> release reservation, NEVER deduct quota
            $failed = $this->entitlements->releaseReservation(
                $operation,
                (string) ($exec['error'] ?? 'Router recovery verification failed.'),
                true,
                (int) ($exec['retries_used'] ?? 0)
            );

            return [
                'success'      => false,
                'is_duplicate' => false,
                'code'         => 'RECOVERY_FAILED_QUOTA_RELEASED',
                'message'      => "Router operation {$failed->operation_id} failed: {$failed->failure_reason} Reserved unlock quota has been released (0 deducted).",
                'operation'    => $failed,
                'summary'      => $this->entitlements->getTenantUsageSummary($tenant),
            ];
        } catch (Throwable $e) {
            // Guaranteed safety net: ALWAYS release reservation on unexpected exception
            $released = $this->entitlements->releaseReservation(
                $operation,
                'Unexpected recovery engine error: ' . $e->getMessage(),
                true
            );

            return [
                'success'      => false,
                'is_duplicate' => false,
                'code'         => 'ENGINE_EXCEPTION_QUOTA_RELEASED',
                'message'      => "Operation {$released->operation_id} encountered an error and your reserved unlock slot was safely released.",
                'operation'    => $released,
                'summary'      => $this->entitlements->getTenantUsageSummary($tenant),
            ];
        }
    }

    /**
     * Resolve device metadata strictly within the calling tenant's scope.
     */
    protected function hydrateDeviceMetadata(Tenant $tenant, array $payload): array
    {
        if (empty($payload['router_device_id'])) {
            return $payload;
        }

        $deviceId = (int) $payload['router_device_id'];
        $deviceType = (string) ($payload['router_device_type'] ?? 'device');

        if ($deviceType === 'device') {
            $device = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('id', $deviceId)
                ->first();

            if ($device) {
                $payload['router_serial_number'] = ($payload['router_serial_number'] ?? null) ?: $device->serial_number;
                $payload['mac_address'] = ($payload['mac_address'] ?? null) ?: $device->mac_address;
                $payload['manufacturer'] = ($payload['manufacturer'] ?? null) ?: $device->manufacturer;
                $payload['model'] = ($payload['model'] ?? null) ?: $device->model;
            } else {
                // Reject cross-tenant device references silently by nulling device link
                $payload['router_device_id'] = null;
            }
        } elseif ($deviceType === 'client_router') {
            $router = ClientRouter::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('id', $deviceId)
                ->first();

            if ($router) {
                $payload['router_serial_number'] = ($payload['router_serial_number'] ?? null) ?: $router->serial_number;
                $payload['mac_address'] = ($payload['mac_address'] ?? null) ?: $router->mac_address;
                $payload['manufacturer'] = ($payload['manufacturer'] ?? null) ?: $router->manufacturer;
                $payload['model'] = ($payload['model'] ?? null) ?: $router->model;
            } else {
                $payload['router_device_id'] = null;
            }
        }

        return $payload;
    }

    /**
     * Locate matching central Device registry record within the same tenant for capability verification.
     */
    protected function resolveCentralDevice(Tenant $tenant, array $payload): ?Device
    {
        if (!empty($payload['router_device_id']) && ($payload['router_device_type'] ?? 'device') === 'device') {
            return Device::withoutGlobalScopes()
                ->with(['deviceModel', 'tenantDeviceModel', 'evidences', 'childDevices'])
                ->where('tenant_id', $tenant->id)
                ->where('id', (int) $payload['router_device_id'])
                ->first();
        }

        return $this->intelligence->findCentralDevice(
            $tenant->id,
            $payload['router_serial_number'] ?? null,
            $payload['mac_address'] ?? null,
            null
        );
    }
}
