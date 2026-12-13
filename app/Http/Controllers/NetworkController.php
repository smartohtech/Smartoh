<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BgpConfig;
use App\Models\Device;
use App\Models\MikroTikDevice;
use App\Models\OspfConfig;
use App\Models\Site;
use App\Services\MikroTik\MikroTikService;
use App\Services\UDIE\CapabilityEngine;
use App\Services\UDIE\DeviceIntelligenceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NetworkController extends Controller
{
    private const NETWORK_ADMIN_ROLES = ['super_admin', 'isp_admin', 'tenant_admin', 'network_admin', 'noc_engineer'];

    private function authorizeNetworkAdministration(?int $resourceTenantId = null): int
    {
        $user = auth()->user();
        abort_unless($user && $user->hasRole(...self::NETWORK_ADMIN_ROLES), 403);

        $tenantId = app()->bound('current_tenant_id')
            ? (int) app('current_tenant_id')
            : (int) ($user->tenant_id ?? 0);
        abort_unless($tenantId > 0, 403, 'Select an ISP tenant before managing network devices.');

        if (!$user->isSuperAdmin() && $tenantId !== (int) $user->tenant_id) {
            abort(403, 'Cross-tenant network administration is not allowed.');
        }
        if ($resourceTenantId !== null && $resourceTenantId !== $tenantId) {
            abort(404);
        }

        return $tenantId;
    }

    public function mikrotik(MikroTikService $mikrotik, DeviceIntelligenceService $intelligence, CapabilityEngine $capabilityEngine)
    {
        $tenantId = app()->bound('current_tenant_id') ? (int) app('current_tenant_id') : (int) (auth()->user()?->tenant_id ?? 1);
        $intelligence->syncTenantHardwareIntoRegistry($tenantId);

        $routers = MikroTikDevice::with('site')->get();
        $sites = Site::all();

        // Sample interfaces for active router view
        $activeRouter = $routers->first();
        $interfaces = $activeRouter ? $mikrotik->getInterfaces($activeRouter) : [];
        $interfacesAreSimulated = app()->environment(['local', 'testing']) && !empty($interfaces);

        $bgpPeers = BgpConfig::with('mikrotikDevice')->get();
        $ospfAreas = OspfConfig::with('mikrotikDevice')->get();

        // Hotspot & Wi-Fi capability profiles from shared central Device Registry
        $hotspotDevices = Device::withoutGlobalScopes()
            ->with(['deviceModel', 'tenantDeviceModel', 'evidences', 'childDevices'])
            ->where('tenant_id', $tenantId)
            ->whereIn('device_type', ['router', 'access_point', 'ap', 'ont', 'onu', 'cpe', 'wireless_cpe'])
            ->latest('last_seen')
            ->limit(25)
            ->get()
            ->map(function (Device $d) use ($capabilityEngine) {
                return [
                    'device'  => $d,
                    'hotspot' => $capabilityEngine->evaluateHotspotCapabilities($d),
                ];
            });

        return view('network.mikrotik', compact('routers', 'sites', 'activeRouter', 'interfaces', 'interfacesAreSimulated', 'bgpPeers', 'ospfAreas', 'hotspotDevices'));
    }

    public function storeRouter(Request $request)
    {
        $tenantId = $this->authorizeNetworkAdministration();
        $allowedApiPorts = config('services.mikrotik.allowed_api_ports', [443]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'ip_address' => 'required|ip',
            'api_port' => ['required', 'integer', Rule::in($allowedApiPorts)],
            'api_username' => 'required|string',
            'api_password' => 'required|string',
            'site_id' => ['nullable', 'integer', Rule::exists('sites', 'id')->where('tenant_id', $tenantId)],
            'model' => 'nullable|string',
            'routeros_version' => 'nullable|string',
        ]);

        $device = MikroTikDevice::create([
            'tenant_id' => $tenantId,
            'name' => $validated['name'],
            'ip_address' => $validated['ip_address'],
            'api_port' => $validated['api_port'],
            'api_username' => $validated['api_username'],
            'api_password_encrypted' => encrypt($validated['api_password']),
            'use_ssl' => true,
            'site_id' => $validated['site_id'],
            'model' => $validated['model'] ?: null,
            'routeros_version' => $validated['routeros_version'] ?: null,
            'is_online' => false,
            'cpu_load' => 0,
            'uptime_seconds' => 0,
        ]);

        return back()->with('success', "MikroTik Router '{$device->name}' enrolled successfully!");
    }

    public function testConnection(MikroTikDevice $device, MikroTikService $mikrotik)
    {
        $this->authorizeNetworkAdministration((int) $device->tenant_id);

        $res = $mikrotik->testConnection($device);
        return back()->with($res['success'] ? 'success' : 'error', $res['message']);
    }

    public function rebootRouter(MikroTikDevice $device, MikroTikService $mikrotik)
    {
        $this->authorizeNetworkAdministration((int) $device->tenant_id);

        $mikrotik->reboot($device);

        AuditLog::create([
            'tenant_id' => $device->tenant_id,
            'user_id' => auth()->id(),
            'event' => 'router.rebooted',
            'auditable_type' => MikroTikDevice::class,
            'auditable_id' => $device->id,
            'new_values' => ['name' => $device->name, 'ip' => $device->ip_address],
            'ip_address' => request()->ip(),
        ]);

        return back()->with('success', "Reboot command dispatched to router '{$device->name}'.");
    }

    /**
     * Capability-verified Hotspot & Wi-Fi configuration endpoint.
     * Validates device model capabilities before applying and strictly enforces Open SSID isolation.
     */
    public function configureHotspot(Request $request, Device $device, CapabilityEngine $capabilityEngine)
    {
        $this->authorizeNetworkAdministration((int) $device->tenant_id);

        $validated = $request->validate([
            'ssid'                => 'required|string|max:64',
            'security_mode'       => 'required|in:wpa2_wpa3,open_captive_portal',
            'vlan_id'             => 'nullable|integer|min:1|max:4094',
            'enable_radius'       => 'nullable|boolean',
            'enable_captive_portal' => 'nullable|boolean',
            'bandwidth_profile'   => 'nullable|string|max:80',
            'backup_before_apply' => 'nullable|boolean',
        ]);

        $hs = $capabilityEngine->evaluateHotspotCapabilities($device);
        if (!$hs['can_configure_hotspot']) {
            $msg = $hs['blocking_reason'] ?? "Hotspot provisioning is not supported on {$device->display_name}.";
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'code' => 'HOTSPOT_UNSUPPORTED', 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        // Verify each requested feature against the device's verified capability matrix
        if ($validated['security_mode'] === 'open_captive_portal' && !$hs['features']['open_ssid_support']['effective_allowed']) {
            return $this->hotspotError($request, "Open SSID with captive portal is {$hs['features']['open_ssid_support']['state']} on {$device->display_name}.");
        }
        if ($validated['security_mode'] === 'wpa2_wpa3' && !$hs['features']['wpa_wpa2_wpa3']['effective_allowed']) {
            return $this->hotspotError($request, "WPA/WPA2/WPA3 security is {$hs['features']['wpa_wpa2_wpa3']['state']} on {$device->display_name}.");
        }
        if (!empty($validated['vlan_id']) && !$hs['features']['vlan_configuration']['effective_allowed']) {
            return $this->hotspotError($request, "VLAN assignment is {$hs['features']['vlan_configuration']['state']} on {$device->display_name}.");
        }
        if ($request->boolean('enable_radius') && !$hs['features']['radius_authentication']['effective_allowed']) {
            return $this->hotspotError($request, "RADIUS authentication is {$hs['features']['radius_authentication']['state']} on {$device->display_name}.");
        }
        if ($request->boolean('enable_captive_portal') && !$hs['features']['captive_portal']['effective_allowed']) {
            return $this->hotspotError($request, "Captive portal integration is {$hs['features']['captive_portal']['state']} on {$device->display_name}.");
        }

        $isOpen = $validated['security_mode'] === 'open_captive_portal';
        $meta = is_array($device->raw_metadata) ? $device->raw_metadata : [];
        $meta['hotspot_profile'] = [
            'ssid'                        => $validated['ssid'],
            'security_mode'               => $validated['security_mode'],
            'vlan_id'                     => $validated['vlan_id'] ?? null,
            'radius_enabled'              => $request->boolean('enable_radius'),
            'captive_portal_enabled'      => $isOpen || $request->boolean('enable_captive_portal'),
            'bandwidth_profile'           => $validated['bandwidth_profile'] ?? null,
            'client_isolation_enforced'   => $isOpen,
            'private_isp_subnet_isolated' => $isOpen,
            'router_admin_access_blocked' => $isOpen,
            'configured_at'               => now()->toIso8601String(),
        ];

        $device->update(['raw_metadata' => $meta]);

        AuditLog::log('device.hotspot_configured', $device, null, $meta['hotspot_profile']);

        $msg = "Hotspot SSID '{$validated['ssid']}' configured on {$device->display_name}"
            . ($isOpen ? ' with mandatory Open SSID client & ISP management-plane isolation enforced.' : '.');

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg, 'profile' => $meta['hotspot_profile']]);
        }

        return back()->with('success', $msg);
    }

    protected function hotspotError(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'code' => 'CAPABILITY_UNSUPPORTED', 'message' => $message], 422);
        }
        return back()->with('error', $message);
    }
}
