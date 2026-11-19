<?php

namespace App\Services\UDIE;

use App\Models\Device;
use App\Models\RouterUnlockOperation;

class CapabilityEngine
{
    public const STATE_SUPPORTED   = 'SUPPORTED';
    public const STATE_UNSUPPORTED = 'UNSUPPORTED';
    public const STATE_UNKNOWN     = 'UNKNOWN';

    /**
     * Features actually implemented in the Smartoh platform.
     * Distinguishes: (1) Smartoh implemented vs (2) Device supported vs (3) Live verified.
     */
    public const SMARTOH_IMPLEMENTED_CAPABILITIES = [
        'snmp_monitoring'          => true,
        'ssh_management'           => true,
        'https_api_management'     => true,
        'routeros_api'             => true,
        'telnet_management'        => true,
        'tr069'                    => true,
        'tr369_usp'                => true,
        'olt_omci'                 => true,
        'wireguard_vpn'            => true,
        'hotspot_support'          => true,
        'open_ssid_support'        => true,
        'multiple_ssids'           => true,
        'wpa_wpa2_wpa3'            => true,
        'vlan_configuration'       => true,
        'radius_authentication'    => true,
        'captive_portal'           => true,
        'bandwidth_access_controls'=> true,
        'firmware_upgrade'         => true,
        'authorized_recovery'      => true,
        'config_backup_restore'    => true,
    ];

    public const CAPABILITY_LABELS = [
        'snmp_monitoring'          => 'SNMP Monitoring',
        'ssh_management'           => 'SSH Management',
        'https_api_management'     => 'HTTPS API Management',
        'routeros_api'             => 'RouterOS API',
        'telnet_management'        => 'Controlled Telnet',
        'tr069'                    => 'TR-069 CWMP',
        'tr369_usp'                => 'TR-369 / TR-181 USP',
        'olt_omci'                 => 'OLT / OMCI Optical Mgmt',
        'wireguard_vpn'            => 'WireGuard VPN Overlay',
        'hotspot_support'          => 'Hotspot Support',
        'open_ssid_support'        => 'Open SSID (Isolated Captive Portal)',
        'multiple_ssids'           => 'Multiple SSIDs',
        'wpa_wpa2_wpa3'            => 'WPA / WPA2 / WPA3 Security',
        'vlan_configuration'       => 'VLAN Assignment',
        'radius_authentication'    => 'RADIUS Authentication',
        'captive_portal'           => 'Captive Portal Integration',
        'bandwidth_access_controls'=> 'Bandwidth & Access Controls',
        'firmware_upgrade'         => 'Firmware Upgrade',
        'authorized_recovery'      => 'Authorized Local / Vendor Recovery',
        'config_backup_restore'    => 'Configuration Backup & Restore',
    ];

    /**
     * Legacy protocol detection map (preserved for backwards compatibility with existing UDIE callers & tests).
     */
    public function detectCapabilities(Device $device, array $activeSignals = []): array
    {
        $capabilities = [
            'tr069'         => 'unavailable',
            'tr181_usp'     => 'unavailable',
            'mikrotik_api'  => 'unavailable',
            'olt_api'       => 'unavailable',
            'wireguard_vpn' => 'unavailable',
            'snmp'          => 'unavailable',
            'lan_http'      => 'available',
        ];

        $modelCaps = $device->deviceModel?->capabilities ?? [];

        if (!empty($activeSignals['tr069_verified']) || $device->evidences()->where('source', 'tr069')->exists()) {
            $capabilities['tr069'] = 'verified';
        } elseif (in_array('tr069', $modelCaps, true)) {
            $capabilities['tr069'] = 'supported_unverified';
        }

        if (!empty($activeSignals['tr181_verified']) || $device->evidences()->where('source', 'tr181_usp')->exists()) {
            $capabilities['tr181_usp'] = 'verified';
        } elseif (in_array('tr181_usp', $modelCaps, true)) {
            $capabilities['tr181_usp'] = 'supported_unverified';
        }

        if (strtolower($device->manufacturer ?? '') === 'mikrotik' || !empty($activeSignals['mikrotik_verified']) || $device->evidences()->where('source', 'mikrotik_api')->exists()) {
            $capabilities['mikrotik_api'] = 'verified';
        }

        if ($device->olt_id && in_array($device->device_type, ['ont', 'onu'], true)) {
            $capabilities['olt_api'] = 'verified';
        }

        if ($device->vpn_peer_id || !empty($activeSignals['vpn_connected'])) {
            $capabilities['wireguard_vpn'] = 'connected';
        } elseif (in_array('wireguard_vpn', $modelCaps, true)) {
            $capabilities['wireguard_vpn'] = 'supported_unverified';
        }

        if (!empty($activeSignals['snmp_verified']) || $device->evidences()->where('source', 'snmp')->exists()) {
            $capabilities['snmp'] = 'verified';
        }

        return $capabilities;
    }

    /**
     * Evaluate the structured 3-state Capability Matrix (SUPPORTED / UNSUPPORTED / UNKNOWN)
     * validated against exact model, hardware revision, firmware, topology role (e.g. Bridged ONT),
     * and live verified evidence signals.
     *
     * Explicitly distinguishes:
     * 1. smartoh_implemented (bool)
     * 2. state / device_support (SUPPORTED | UNSUPPORTED | UNKNOWN)
     * 3. verified_on_device (bool)
     * 4. effective_allowed (bool)
     */
    public function evaluateCapabilityMatrix(Device $device, array $activeSignals = []): array
    {
        $device->loadMissing(['deviceModel', 'tenantDeviceModel']);

        $legacy = is_array($device->capabilities) && !empty($device->capabilities)
            ? $device->capabilities
            : $this->detectCapabilities($device, $activeSignals);

        $globalModel = $device->deviceModel;
        $tenantModel = $device->tenantDeviceModel;

        $isUnknownModel = $device->identification_status === 'unknown'
            || (float) $device->confidence_score < 50.0
            || empty($device->model)
            || strtolower((string) $device->model) === 'model not verified'
            || strtolower((string) $device->model) === 'unknown device';

        $isBridgedOnt = $device->isBridgedOnt();
        $deviceType = strtolower((string) ($device->device_type ?: 'unknown'));

        // Base model capability matrix (global model + tenant model overrides)
        $modelMatrix = $this->resolveModelMatrix($device, $isUnknownModel);

        // Live evidence sources observed on this exact connected device
        $observedSources = $device->relationLoaded('evidences')
            ? $device->evidences->pluck('source')->map(fn ($s) => strtolower((string) $s))->unique()->all()
            : $device->evidences()->pluck('source')->map(fn ($s) => strtolower((string) $s))->unique()->all();

        $matrix = [];

        foreach (self::SMARTOH_IMPLEMENTED_CAPABILITIES as $key => $implemented) {
            $state = $modelMatrix[$key] ?? ($isUnknownModel ? self::STATE_UNKNOWN : self::STATE_UNSUPPORTED);
            $verified = false;
            $reason = null;

            // Live verification checks from telemetry / evidence
            if ($key === 'tr069' && (($legacy['tr069'] ?? '') === 'verified' || in_array('tr069', $observedSources, true) || !empty($activeSignals['tr069_verified']))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'tr369_usp' && (($legacy['tr181_usp'] ?? '') === 'verified' || in_array('tr181_usp', $observedSources, true) || in_array('tr369_usp', $observedSources, true) || !empty($activeSignals['tr181_verified']))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'routeros_api' && (($legacy['mikrotik_api'] ?? '') === 'verified' || in_array('mikrotik_api', $observedSources, true) || !empty($activeSignals['mikrotik_verified']))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'snmp_monitoring' && (($legacy['snmp'] ?? '') === 'verified' || in_array('snmp', $observedSources, true) || !empty($activeSignals['snmp_verified']))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'olt_omci' && (($legacy['olt_api'] ?? '') === 'verified' || in_array('olt', $observedSources, true))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'wireguard_vpn' && (($legacy['wireguard_vpn'] ?? '') === 'connected' || !empty($device->vpn_peer_id) || !empty($activeSignals['vpn_connected']))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'ssh_management' && (in_array('ssh', $observedSources, true) || !empty($activeSignals['ssh_verified']))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'https_api_management' && (in_array('https_api', $observedSources, true) || in_array('lan_api', $observedSources, true))) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            } elseif ($key === 'telnet_management' && in_array('telnet', $observedSources, true)) {
                $state = self::STATE_SUPPORTED;
                $verified = true;
            }

            // Firmware minimum check if model requires newer firmware for advanced features
            if ($globalModel && $globalModel->min_firmware && $device->firmware_version
                && in_array($key, ['tr369_usp', 'wpa_wpa2_wpa3', 'captive_portal'], true)
                && $state === self::STATE_SUPPORTED) {
                if (version_compare(ltrim((string) $device->firmware_version, 'vV'), ltrim((string) $globalModel->min_firmware, 'vV'), '<')) {
                    $state = self::STATE_UNSUPPORTED;
                    $reason = "Firmware {$device->firmware_version} is below required minimum {$globalModel->min_firmware} for this feature.";
                }
            }

            // Strict Architectural Rule: Bridged ONTs MUST NOT be classified as routers or offered Wi-Fi/Hotspot/Router-Unlock ops
            if ($isBridgedOnt && in_array($key, [
                'hotspot_support',
                'open_ssid_support',
                'multiple_ssids',
                'wpa_wpa2_wpa3',
                'radius_authentication',
                'captive_portal',
                'bandwidth_access_controls',
                'authorized_recovery',
            ], true)) {
                $state = self::STATE_UNSUPPORTED;
                $verified = false;
                $reason = 'Device is a Bridged ONT (Layer-2 optical bridge). Downstream router manages Wi-Fi, Hotspot, and Layer-3 services.';
            }

            // Switches & OLTs do not run wireless SSID / Hotspot captive portal functions
            if (in_array($deviceType, ['switch', 'olt'], true) && in_array($key, [
                'hotspot_support',
                'open_ssid_support',
                'multiple_ssids',
                'wpa_wpa2_wpa3',
                'captive_portal',
            ], true)) {
                $state = self::STATE_UNSUPPORTED;
                $verified = false;
                $reason = strtoupper($deviceType) . ' hardware does not provide wireless hotspot SSID interfaces.';
            }

            // Tenant-level explicit custom_capabilities override (if approved)
            if ($tenantModel && is_array($tenantModel->custom_capabilities) && isset($tenantModel->custom_capabilities[$key])) {
                $overrideVal = strtoupper((string) $tenantModel->custom_capabilities[$key]);
                if (in_array($overrideVal, [self::STATE_SUPPORTED, self::STATE_UNSUPPORTED, self::STATE_UNKNOWN], true)) {
                    $state = $overrideVal;
                }
            }

            if ($reason === null) {
                $reason = match ($state) {
                    self::STATE_SUPPORTED   => $verified
                        ? 'Verified live on connected device and implemented in Smartoh.'
                        : 'Supported by verified model/firmware specification (not yet live-verified).',
                    self::STATE_UNSUPPORTED => 'Not supported by this device model, hardware revision, or role.',
                    default                 => 'Device identity or model capability has not yet been verified.',
                };
            }

            $matrix[$key] = [
                'key'                 => $key,
                'label'               => self::CAPABILITY_LABELS[$key] ?? ucwords(str_replace('_', ' ', $key)),
                'smartoh_implemented' => $implemented,
                'state'               => $state,
                'verified_on_device'  => $verified,
                'effective_allowed'   => $implemented && $state === self::STATE_SUPPORTED,
                'reason'              => $reason,
            ];
        }

        return $matrix;
    }

    /**
     * Evaluate whether a specific Router Unlocker / Recovery operation and protocol
     * are verified and supported on the given device.
     */
    public function evaluateRecoveryCompatibility(Device $device, string $operationType, ?string $protocol = null): array
    {
        $matrix = $this->evaluateCapabilityMatrix($device);
        $isBillable = RouterUnlockOperation::isBillableType($operationType);

        // 1. Quarantined / unauthorized devices cannot execute recovery or provisioning
        if ($device->isQuarantined()) {
            return [
                'compatible'          => false,
                'code'                => 'DEVICE_QUARANTINED',
                'reason'              => "Device {$device->display_name} is currently quarantined. Approve authorization in Router Detection before running operations.",
                'recommended_method'  => null,
                'matrix'              => $matrix,
                'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
            ];
        }

        // 2. Non-billable inspection operations (discovery, identification, compatibility check, config preview) are always allowed
        if (in_array($operationType, [
            RouterUnlockOperation::OP_ROUTER_DISCOVERY,
            RouterUnlockOperation::OP_ROUTER_IDENTIFICATION,
            RouterUnlockOperation::OP_COMPATIBILITY_CHECK,
            RouterUnlockOperation::OP_CONFIG_PREVIEW,
        ], true)) {
            return [
                'compatible'          => true,
                'code'                => 'INSPECTION_ALLOWED',
                'reason'              => 'Read-only discovery, identification, compatibility check, or configuration preview is allowed.',
                'recommended_method'  => $device->primary_management_protocol ?: 'tr069',
                'matrix'              => $matrix,
                'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
            ];
        }

        // 3. Hotspot SSID change requires verified wireless/hotspot capability
        if ($operationType === RouterUnlockOperation::OP_HOTSPOT_SSID_CHANGE) {
            $hs = $this->evaluateHotspotCapabilities($device);
            if (!$hs['can_configure_hotspot']) {
                return [
                    'compatible'          => false,
                    'code'                => 'HOTSPOT_UNSUPPORTED',
                    'reason'              => $hs['blocking_reason'] ?? 'This device does not support Hotspot / Wi-Fi SSID provisioning.',
                    'recommended_method'  => null,
                    'matrix'              => $matrix,
                    'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
                ];
            }

            return [
                'compatible'          => true,
                'code'                => 'HOTSPOT_COMPATIBLE',
                'reason'              => 'Device verified for Hotspot / Wi-Fi SSID configuration.',
                'recommended_method'  => $device->primary_management_protocol ?: 'tr069',
                'matrix'              => $matrix,
                'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
            ];
        }

        // 4. Bridged ONT strictly blocks router unlock / recovery operations
        if ($device->isBridgedOnt()) {
            return [
                'compatible'          => false,
                'code'                => 'BRIDGED_ONT_UNSUPPORTED',
                'reason'              => "Device {$device->display_name} is a Bridged ONT. Router unlock and hotspot recovery operations are unsupported on bridged ONUs; target the downstream router instead.",
                'recommended_method'  => 'olt_api',
                'matrix'              => $matrix,
                'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
            ];
        }

        // 5. Require verified or high-confidence identity before executing billable recovery
        if ($isBillable && ($device->identification_status === 'unknown' || (float) $device->confidence_score < 50.0)) {
            return [
                'compatible'          => false,
                'code'                => 'IDENTITY_UNVERIFIED',
                'reason'              => "Device identity is unverified ({$device->confidence_score}% confidence). Run discovery or manually verify the exact model and hardware revision before executing recovery.",
                'recommended_method'  => null,
                'matrix'              => $matrix,
                'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
            ];
        }

        // 6. Check authorized_recovery capability state
        $recoveryCap = $matrix['authorized_recovery'] ?? ['state' => self::STATE_UNKNOWN, 'effective_allowed' => false, 'reason' => 'Unknown recovery capability.'];
        if ($isBillable && !$recoveryCap['effective_allowed']) {
            return [
                'compatible'          => false,
                'code'                => 'OPERATION_UNSUPPORTED',
                'reason'              => "Authorized recovery is {$recoveryCap['state']} on {$device->display_name}: {$recoveryCap['reason']}",
                'recommended_method'  => null,
                'matrix'              => $matrix,
                'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
            ];
        }

        // 7. Check requested protocol compatibility if explicitly specified
        if ($protocol) {
            $protoCapKey = $this->mapRecoveryProtocolToCapability($protocol);
            if ($protoCapKey && isset($matrix[$protoCapKey]) && $matrix[$protoCapKey]['state'] === self::STATE_UNSUPPORTED) {
                return [
                    'compatible'          => false,
                    'code'                => 'PROTOCOL_UNSUPPORTED',
                    'reason'              => "Protocol '" . strtoupper($protocol) . "' is UNSUPPORTED on {$device->display_name}. Select a supported management protocol instead.",
                    'recommended_method'  => $this->bestAuthorizedMethod($matrix),
                    'matrix'              => $matrix,
                    'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
                ];
            }
        }

        return [
            'compatible'          => true,
            'code'                => 'COMPATIBLE',
            'reason'              => "Verified compatible with {$device->display_name} (HW: " . ($device->hardware_version ?: 'Std') . ', FW: ' . ($device->firmware_version ?: 'Detected') . ').',
            'recommended_method'  => $this->bestAuthorizedMethod($matrix),
            'matrix'              => $matrix,
            'supported_protocols' => $this->supportedRecoveryProtocols($matrix),
        ];
    }

    /**
     * Evaluate all 8 Hotspot & Wi-Fi Management capabilities for a device,
     * including mandatory network isolation policy for Open SSIDs.
     */
    public function evaluateHotspotCapabilities(Device $device): array
    {
        $matrix = $this->evaluateCapabilityMatrix($device);

        $keys = [
            'multiple_ssids',
            'open_ssid_support',
            'wpa_wpa2_wpa3',
            'vlan_configuration',
            'radius_authentication',
            'captive_portal',
            'bandwidth_access_controls',
            'config_backup_restore',
        ];

        $features = [];
        foreach ($keys as $k) {
            $features[$k] = $matrix[$k];
        }

        $hotspotCap = $matrix['hotspot_support'];
        $canConfigure = $hotspotCap['effective_allowed'] && !$device->isBridgedOnt() && !$device->isQuarantined();

        $blockingReason = null;
        if ($device->isQuarantined()) {
            $blockingReason = 'Device is quarantined and cannot receive Wi-Fi/Hotspot configurations.';
        } elseif ($device->isBridgedOnt()) {
            $blockingReason = 'Bridged ONT does not terminate Hotspot/Wi-Fi services; configure the downstream router instead.';
        } elseif (!$hotspotCap['effective_allowed']) {
            $blockingReason = "Hotspot management is {$hotspotCap['state']} on {$device->display_name}.";
        }

        return [
            'device_id'                 => $device->id,
            'display_name'              => $device->display_name,
            'can_configure_hotspot'     => $canConfigure,
            'hotspot_state'             => $hotspotCap['state'],
            'blocking_reason'           => $blockingReason,
            'features'                  => $features,
            'open_ssid_isolation_policy'=> [
                'client_isolation_required' => true,
                'block_private_isp_subnets' => true,
                'block_router_admin_ports'  => true,
                'enforcement_note'          => 'Open SSIDs strictly isolate unauthenticated clients from private ISP subnets and router administration planes via captive portal firewall rules.',
            ],
        ];
    }

    protected function resolveModelMatrix(Device $device, bool $isUnknownModel): array
    {
        if ($isUnknownModel) {
            return array_fill_keys(array_keys(self::SMARTOH_IMPLEMENTED_CAPABILITIES), self::STATE_UNKNOWN);
        }

        $model = $device->deviceModel;
        if ($model && is_array($model->capability_matrix) && !empty($model->capability_matrix)) {
            $normalized = [];
            foreach (self::SMARTOH_IMPLEMENTED_CAPABILITIES as $key => $_) {
                $val = strtoupper((string) ($model->capability_matrix[$key] ?? self::STATE_UNKNOWN));
                $normalized[$key] = in_array($val, [self::STATE_SUPPORTED, self::STATE_UNSUPPORTED, self::STATE_UNKNOWN], true)
                    ? $val
                    : self::STATE_UNKNOWN;
            }
            return $normalized;
        }

        // Derive strictly from exact device model's declared capabilities & device_type
        $caps = array_map('strtolower', $model?->capabilities ?? []);
        $protos = array_map('strtolower', $model?->supported_protocols ?? []);
        $type = strtolower((string) ($model?->device_type ?? $device->device_type ?? 'unknown'));
        $mfg = strtolower((string) ($model?->manufacturer ?? $device->manufacturer ?? ''));

        $isMikroTik = $mfg === 'mikrotik' || in_array('mikrotik_api', $caps, true);
        $isWifiCapable = in_array($type, ['router', 'access_point', 'ap', 'ont', 'onu', 'cpe', 'wireless_cpe'], true)
            && !in_array($type, ['switch', 'olt'], true);

        return [
            'snmp_monitoring'           => in_array('snmp', $caps, true) || $isMikroTik || in_array($type, ['switch', 'olt'], true) ? self::STATE_SUPPORTED : self::STATE_UNKNOWN,
            'ssh_management'            => $isMikroTik || in_array('ssh', $protos, true) || in_array($type, ['switch', 'olt'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'https_api_management'      => in_array('lan_http', $caps, true) || $isMikroTik ? self::STATE_SUPPORTED : self::STATE_UNKNOWN,
            'routeros_api'              => $isMikroTik ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'telnet_management'         => in_array('telnet', $protos, true) || in_array($type, ['ont', 'onu', 'olt', 'router'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'tr069'                     => (in_array('tr069', $caps, true) || (!$model && in_array($type, ['ont', 'onu', 'cpe'], true))) ? self::STATE_SUPPORTED : ($model ? self::STATE_UNSUPPORTED : self::STATE_UNKNOWN),
            'tr369_usp'                 => in_array('tr181_usp', $caps, true) ? self::STATE_SUPPORTED : ($model ? self::STATE_UNSUPPORTED : self::STATE_UNKNOWN),
            'olt_omci'                  => in_array('olt_api', $caps, true) || in_array($type, ['ont', 'onu', 'olt'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'wireguard_vpn'             => in_array('wireguard_vpn', $caps, true) || $isMikroTik ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'hotspot_support'           => $isWifiCapable ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'open_ssid_support'         => $isWifiCapable ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'multiple_ssids'            => $isWifiCapable ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'wpa_wpa2_wpa3'             => $isWifiCapable ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'vlan_configuration'        => in_array($type, ['router', 'switch', 'olt', 'ont', 'onu', 'access_point', 'ap'], true) ? self::STATE_SUPPORTED : self::STATE_UNKNOWN,
            'radius_authentication'     => $isMikroTik || in_array($type, ['router', 'access_point', 'ap'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'captive_portal'            => $isMikroTik || in_array($type, ['router', 'access_point', 'ap'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'bandwidth_access_controls' => $isMikroTik || in_array($type, ['router', 'ont', 'onu', 'olt'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'firmware_upgrade'          => in_array($type, ['router', 'ont', 'onu', 'olt', 'switch', 'access_point', 'ap', 'cpe'], true) ? self::STATE_SUPPORTED : self::STATE_UNKNOWN,
            'authorized_recovery'       => in_array($type, ['router', 'ont', 'onu', 'cpe', 'wireless_cpe', 'access_point', 'ap'], true) ? self::STATE_SUPPORTED : self::STATE_UNSUPPORTED,
            'config_backup_restore'     => in_array($type, ['router', 'switch', 'olt', 'ont', 'onu', 'access_point', 'ap'], true) ? self::STATE_SUPPORTED : self::STATE_UNKNOWN,
        ];
    }

    protected function mapRecoveryProtocolToCapability(string $protocol): ?string
    {
        return match (strtolower($protocol)) {
            'tr069'           => 'tr069',
            'tr181_usp', 'tr369_usp' => 'tr369_usp',
            'mikrotik_api'    => 'routeros_api',
            'ssh_recovery'    => 'ssh_management',
            'telnet'          => 'telnet_management',
            'hotspot_template'=> 'hotspot_support',
            'tftp_bootloader' => 'authorized_recovery',
            default           => null,
        };
    }

    protected function bestAuthorizedMethod(array $matrix): string
    {
        foreach ([
            'routeros_api'         => 'mikrotik_api',
            'tr369_usp'            => 'tr181_usp',
            'tr069'                => 'tr069',
            'ssh_management'       => 'ssh_recovery',
            'https_api_management' => 'hotspot_template',
            'telnet_management'    => 'telnet',
        ] as $capKey => $proto) {
            if (($matrix[$capKey]['state'] ?? '') === self::STATE_SUPPORTED) {
                return $proto;
            }
        }

        return 'tr069';
    }

    protected function supportedRecoveryProtocols(array $matrix): array
    {
        $map = [
            'tr069'            => 'tr069',
            'tr181_usp'        => 'tr369_usp',
            'mikrotik_api'     => 'routeros_api',
            'ssh_recovery'     => 'ssh_management',
            'telnet'           => 'telnet_management',
            'tftp_bootloader'  => 'authorized_recovery',
            'hotspot_template' => 'hotspot_support',
        ];

        $result = [];
        foreach ($map as $proto => $capKey) {
            $result[$proto] = $matrix[$capKey]['state'] ?? self::STATE_UNKNOWN;
        }
        return $result;
    }
}
