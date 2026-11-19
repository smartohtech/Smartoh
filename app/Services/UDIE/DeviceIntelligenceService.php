<?php

namespace App\Services\UDIE;

use App\Models\AuditLog;
use App\Models\ClientRouter;
use App\Models\Device;
use App\Models\DeviceEvent;
use App\Models\DeviceTopology;
use App\Models\DiscoveryJob;
use App\Models\MikroTikDevice;
use App\Models\NetworkSegment;
use App\Models\OLTDevice;
use App\Models\ONTDevice;
use App\Models\User;
use App\Services\UDIE\Data\DeviceEvidenceData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Shared Background Intelligence Service Facade.
 * Single centralized Device Registry, Image Recognition, Capability Verification,
 * Credential Vault, and Discovery Engine consumed by all existing Networking Operations modules:
 * - Router Detection
 * - Devices Management
 * - Router Unlocker / Recovery
 * - Hotspot & Wi-Fi Management
 * - Network Map / GIS Topology
 * - NOC Center
 * - OLT / ONU / TR-069 / TR-369 Management
 * - Technician Portal
 */
class DeviceIntelligenceService
{
    public const NOC_DISCOVERY_EVENT_TYPES = [
        'DEVICE_DISCOVERED',
        'UNKNOWN_DEVICE_DETECTED',
        'IDENTIFICATION_FAILED',
        'DEVICE_DISAPPEARED',
        'DEVICE_IP_CHANGED',
        'DEVICE_FIRMWARE_CHANGED',
        'MANAGEMENT_PROTOCOL_FAILED',
        'CAPABILITY_CHANGED',
        'UNAUTHORIZED_DEVICE_DETECTED',
        'CONTRADICTION_DETECTED',
        'DEVICE_REPLACEMENT_DETECTED',
        'DEVICE_TOPOLOGY_CHANGED',
        'IDENTIFICATION_MISMATCH_REPORTED',
    ];

    public function __construct(
        protected DiscoveryCoordinator $coordinator,
        protected CapabilityEngine $capabilityEngine,
        protected DeviceImageResolver $imageResolver,
        protected ConfidenceEngine $confidenceEngine,
        protected IdentificationEngine $identificationEngine
    ) {}

    /**
     * Synchronize existing ISP enrolled hardware (MikroTik routers, OLTs, ONTs, TR-069 CPEs)
     * into the single central `devices` registry without creating duplicates.
     */
    public function syncTenantHardwareIntoRegistry(int $tenantId): array
    {
        $synced = 0;

        // 1. Core MikroTik Gateways
        $mikrotiks = MikroTikDevice::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        foreach ($mikrotiks as $mt) {
            $existing = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where(function ($q) use ($mt) {
                    $q->where('ip_address', $mt->ip_address)
                      ->orWhere('hostname', $mt->name);
                })
                ->first();

            if (!$existing) {
                $this->coordinator->ingestEvidence(new DeviceEvidenceData(
                    tenantId: $tenantId,
                    source: 'mikrotik_api',
                    timestamp: now()->toIso8601String(),
                    ipAddress: $mt->ip_address,
                    hostname: $mt->name,
                    manufacturer: 'MikroTik',
                    model: $mt->model ?: 'CCR2004-16G-2S+',
                    firmwareVersion: $mt->routeros_version ?: 'v7.16',
                    deviceType: 'router',
                    siteId: $mt->site_id,
                    confidenceContribution: 92.0,
                    rawMetadata: ['mikrotik_device_id' => $mt->id, 'ownership_type' => 'isp_owned']
                ));
                $synced++;
            }
        }

        // 2. GPON OLTs
        $olts = OLTDevice::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        foreach ($olts as $olt) {
            $existing = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where(function ($q) use ($olt) {
                    $q->where('olt_id', $olt->id)->where('device_type', 'olt')
                      ->orWhere('ip_address', $olt->ip_address);
                })
                ->first();

            if (!$existing) {
                $this->coordinator->ingestEvidence(new DeviceEvidenceData(
                    tenantId: $tenantId,
                    source: 'olt',
                    timestamp: now()->toIso8601String(),
                    ipAddress: $olt->ip_address,
                    hostname: $olt->name,
                    manufacturer: $olt->vendor ?: 'Huawei',
                    model: $olt->model ?: 'SmartAX MA5800-X7',
                    deviceType: 'olt',
                    siteId: $olt->site_id,
                    oltId: $olt->id,
                    confidenceContribution: 95.0,
                    rawMetadata: ['olt_device_id' => $olt->id, 'ownership_type' => 'isp_owned']
                ));
                $synced++;
            }
        }

        // 3. GPON ONTs / ONUs (preserving Bridged vs Routed WAN mode!)
        $onts = ONTDevice::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        foreach ($onts as $ont) {
            if (!$ont->serial_number) {
                continue;
            }
            $existing = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('serial_number', $ont->serial_number)
                ->first();

            if (!$existing) {
                $this->coordinator->ingestEvidence(new DeviceEvidenceData(
                    tenantId: $tenantId,
                    source: 'olt',
                    timestamp: now()->toIso8601String(),
                    serialNumber: $ont->serial_number,
                    manufacturer: $ont->olt?->vendor ?: 'Huawei',
                    model: 'HG8145H',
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
                        'rx_power_dbm'  => $ont->rx_power_dbm,
                    ]
                ));
                $synced++;
            }
        }

        // 4. TR-069 / CPE ClientRouters
        $cpes = ClientRouter::withoutGlobalScopes()->where('tenant_id', $tenantId)->get();
        foreach ($cpes as $cpe) {
            if (!$cpe->serial_number && !$cpe->mac_address) {
                continue;
            }
            $existing = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where(function ($q) use ($cpe) {
                    if ($cpe->serial_number) {
                        $q->orWhere('serial_number', $cpe->serial_number);
                    }
                    if ($cpe->mac_address) {
                        $q->orWhereRaw('LOWER(mac_address) = ?', [strtolower($cpe->mac_address)]);
                    }
                })
                ->first();

            if (!$existing) {
                $this->coordinator->ingestEvidence(new DeviceEvidenceData(
                    tenantId: $tenantId,
                    source: $cpe->preferred_management_path === 'tr181_usp' ? 'tr181_usp' : 'tr069',
                    timestamp: now()->toIso8601String(),
                    ipAddress: $cpe->ip_address,
                    macAddress: $cpe->mac_address,
                    serialNumber: $cpe->serial_number,
                    manufacturer: $cpe->manufacturer,
                    model: $cpe->model,
                    firmwareVersion: $cpe->software_version,
                    hardwareVersion: $cpe->hardware_version,
                    deviceType: 'router',
                    customerId: $cpe->client_id,
                    siteId: $cpe->site_id,
                    confidenceContribution: 90.0,
                    rawMetadata: ['client_router_id' => $cpe->id, 'wifi_ssid' => $cpe->wifi_ssid]
                ));
                $synced++;
            }
        }

        return ['synced_count' => $synced];
    }

    /**
     * Run authorized discovery scoped strictly to the tenant's authorized network segments & gateways.
     */
    public function runAuthorizedSegmentDiscovery(int $tenantId, ?int $segmentId = null, string $source = 'all', ?User $actor = null): DiscoveryJob
    {
        $segment = $segmentId
            ? NetworkSegment::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($segmentId)
            : null;

        $job = DiscoveryJob::create([
            'tenant_id'    => $tenantId,
            'site_id'      => $segment?->site_id,
            'vrf_id'       => $segment?->vrf_id,
            'source'       => $source,
            'target_scope' => $segment ? "{$segment->name} ({$segment->subnet_cidr})" : 'Authorized ISP Network Segments',
            'status'       => 'pending',
        ]);

        // Synchronize enrolled assets into central registry first (no duplicates)
        $this->syncTenantHardwareIntoRegistry($tenantId);

        // Dispatch existing UDIE discovery pipeline
        \App\Jobs\RunDeviceDiscoveryJob::dispatchSync($job->id);

        // Detect disappeared devices that haven't been seen within 24 hours
        $staleDevices = Device::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', 'online')
            ->whereNotNull('last_seen')
            ->where('last_seen', '<', now()->subHours(24))
            ->get();

        foreach ($staleDevices as $stale) {
            $stale->update(['status' => 'offline']);
            DeviceEvent::create([
                'tenant_id'   => $tenantId,
                'device_id'   => $stale->id,
                'event_type'  => 'DEVICE_DISAPPEARED',
                'severity'    => 'warning',
                'title'       => "Device Disappeared / Unreachable: {$stale->display_name}",
                'description' => "Device {$stale->display_name} ({$stale->ip_address} / {$stale->mac_address}) has not responded during authorized discovery.",
                'details'     => ['last_seen' => $stale->last_seen?->toIso8601String()],
            ]);
        }

        if ($actor) {
            AuditLog::log('device_intelligence.discovery_run', $job, null, [
                'source'       => $source,
                'target_scope' => $job->target_scope,
                'discovered'   => $job->fresh()->devices_discovered_count,
            ]);
        }

        return $job->fresh();
    }

    /**
     * Authorize or Quarantine a discovered router in the central device registry.
     */
    public function setAuthorizationStatus(Device $device, string $action, ?User $actor = null, ?string $reason = null): Device
    {
        $oldStatus = $device->authorization_status ?? 'authorized';
        $newStatus = $action === 'approve' ? 'authorized' : 'quarantined';

        $device->update([
            'authorization_status' => $newStatus,
            'management_status'    => $newStatus === 'quarantined' ? 'quarantined' : ($device->management_status ?: 'managed'),
        ]);

        DeviceEvent::create([
            'tenant_id'   => $device->tenant_id,
            'device_id'   => $device->id,
            'event_type'  => $newStatus === 'quarantined' ? 'UNAUTHORIZED_DEVICE_DETECTED' : 'DEVICE_AUTHORIZED',
            'severity'    => $newStatus === 'quarantined' ? 'critical' : 'info',
            'title'       => $newStatus === 'quarantined'
                ? "Device Quarantined: {$device->display_name}"
                : "Device Approved & Authorized: {$device->display_name}",
            'description' => $reason ?: ($newStatus === 'quarantined'
                ? "Device ({$device->mac_address} / {$device->ip_address}) blocked and quarantined by " . ($actor?->name ?? 'Operator')
                : "Device ({$device->mac_address} / {$device->ip_address}) authorized for ISP operations by " . ($actor?->name ?? 'Operator')),
            'details'     => [
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'actor_id'   => $actor?->id,
            ],
        ]);

        AuditLog::log('device.authorization_' . $newStatus, $device, ['authorization_status' => $oldStatus], [
            'authorization_status' => $newStatus,
            'mac_address'          => $device->mac_address,
            'reason'               => $reason,
        ]);

        return $device->fresh();
    }

    /**
     * Store a tenant-isolated device photograph in private storage (never cross-tenant accessible).
     */
    public function storeDevicePhoto(Device $device, UploadedFile $file, ?User $actor = null): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $path = $file->storeAs(
            "private/device_photos/tenant_{$device->tenant_id}",
            "device_{$device->id}_" . time() . ".{$ext}",
            'local'
        );

        // Remove older uploaded photo for this same device if present
        if (!empty($device->custom_image_path) && Storage::disk('local')->exists($device->custom_image_path)) {
            Storage::disk('local')->delete($device->custom_image_path);
        }

        $device->update(['custom_image_path' => $path]);

        AuditLog::log('device.photo_uploaded', $device, null, [
            'device_id' => $device->id,
            'uploaded_by' => $actor?->name,
        ]);

        return $path;
    }

    /**
     * Store encrypted management credentials in backend vault (NEVER returned in API/JSON/frontend).
     */
    public function storeEncryptedCredentials(Device $device, array $credentials, ?User $actor = null): void
    {
        $encrypted = Crypt::encryptString(json_encode($credentials));
        $device->update(['encrypted_credentials' => $encrypted]);

        AuditLog::log('device.credentials_updated', $device, null, [
            'device_id' => $device->id,
            'keys'      => array_keys($credentials),
            'actor'     => $actor?->name,
        ]);
    }

    /**
     * Decrypt device credentials strictly on backend for authorized management execution.
     */
    public function readDecryptedCredentials(Device $device): array
    {
        $raw = $device->getRawOriginal('encrypted_credentials');
        if (empty($raw)) {
            return [];
        }

        try {
            $decoded = json_decode(Crypt::decryptString($raw), true);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Allow authorized technicians to flag an incorrect automatic device identification for review.
     */
    public function reportIncorrectIdentification(Device $device, User $reporter, string $suggestedModel, string $notes): DeviceEvent
    {
        $event = DeviceEvent::create([
            'tenant_id'   => $device->tenant_id,
            'device_id'   => $device->id,
            'event_type'  => 'IDENTIFICATION_MISMATCH_REPORTED',
            'severity'    => 'warning',
            'title'       => "Identification Correction Requested for {$device->display_name}",
            'description' => "Reported by {$reporter->name}: Suggested '{$suggestedModel}'. Notes: {$notes}",
            'details'     => [
                'current_manufacturer' => $device->manufacturer,
                'current_model'        => $device->model,
                'suggested_model'      => $suggestedModel,
                'notes'                => $notes,
                'reported_by_user_id'  => $reporter->id,
            ],
            'is_resolved' => false,
        ]);

        AuditLog::log('device.identification_reported', $device, null, [
            'suggested_model' => $suggestedModel,
            'notes'           => $notes,
            'reporter'        => $reporter->name,
        ]);

        return $event;
    }

    /**
     * Retrieve unresolved discovery & capability alerts for the existing NOC Center.
     */
    public function getNocDiscoveryAlerts(int $tenantId, int $limit = 20): Collection
    {
        return DeviceEvent::withoutGlobalScopes()
            ->with('device')
            ->where('tenant_id', $tenantId)
            ->whereIn('event_type', self::NOC_DISCOVERY_EVENT_TYPES)
            ->where('is_resolved', false)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Build deduplicated GIS / Topology device & relationship dataset from the central registry.
     */
    public function getTopologyDataForGis(int $tenantId): array
    {
        $devices = Device::withoutGlobalScopes()
            ->with(['deviceModel', 'tenantDeviceModel', 'parentDevice', 'networkSegment', 'site', 'customer'])
            ->where('tenant_id', $tenantId)
            ->latest('last_seen')
            ->limit(150)
            ->get();

        $links = DeviceTopology::withoutGlobalScopes()
            ->with(['parentDevice', 'childDevice'])
            ->where('tenant_id', $tenantId)
            ->latest('last_verified_at')
            ->limit(150)
            ->get();

        return [
            'devices' => $devices,
            'links'   => $links,
        ];
    }

    /**
     * Find a matching central `Device` record by serial, MAC, or IP within a tenant.
     */
    public function findCentralDevice(int $tenantId, ?string $serial = null, ?string $mac = null, ?string $ip = null): ?Device
    {
        if (!$serial && !$mac && !$ip) {
            return null;
        }

        return Device::withoutGlobalScopes()
            ->with(['deviceModel', 'tenantDeviceModel', 'parentDevice', 'childDevices'])
            ->where('tenant_id', $tenantId)
            ->where(function ($q) use ($serial, $mac, $ip) {
                if ($serial) {
                    $q->orWhere('serial_number', $serial);
                }
                if ($mac) {
                    $q->orWhereRaw('LOWER(mac_address) = ?', [strtolower($mac)]);
                }
                if ($ip) {
                    $q->orWhere('ip_address', $ip);
                }
            })
            ->first();
    }

    public function getCapabilityEngine(): CapabilityEngine
    {
        return $this->capabilityEngine;
    }

    public function getImageResolver(): DeviceImageResolver
    {
        return $this->imageResolver;
    }

    public function getConfidenceEngine(): ConfidenceEngine
    {
        return $this->confidenceEngine;
    }
}
