<?php

namespace App\Http\Controllers;

use App\Models\ClientRouter;
use App\Models\Device;
use App\Models\OLTDevice;
use App\Models\ONTDevice;
use App\Models\VPNTunnel;
use App\Services\OLT\OltService;
use App\Services\TR069\AcsService;
use App\Services\UDIE\CapabilityEngine;
use App\Services\UDIE\DeviceIntelligenceService;
use App\Services\WireGuard\WireGuardService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;

class UniversalCpeController extends Controller
{
    public function index(DeviceIntelligenceService $intelligence, CapabilityEngine $capabilityEngine)
    {
        $tenantId = app()->bound('current_tenant_id') ? (int) app('current_tenant_id') : (int) (auth()->user()?->tenant_id ?? 1);

        // Sync OLTs, ONTs, and TR-069 CPEs into the single shared central device registry
        $intelligence->syncTenantHardwareIntoRegistry($tenantId);

        $routers = ClientRouter::with('client')->latest()->get();
        $olts = OLTDevice::with('ontDevices.client')->get();
        $onts = ONTDevice::with(['olt', 'client'])->get();
        $vpnTunnels = VPNTunnel::latest()->get();

        // Map central Device records (images, verified models, bridged vs routed classification, 3-state capabilities)
        $centralDevices = Device::withoutGlobalScopes()
            ->with(['deviceModel', 'tenantDeviceModel', 'parentDevice', 'childDevices'])
            ->where('tenant_id', $tenantId)
            ->get();

        $centralBySerial = $centralDevices->filter(fn ($d) => !empty($d->serial_number))
            ->keyBy(fn ($d) => strtoupper((string) $d->serial_number));

        $ontIntelligence = [];
        foreach ($onts as $ont) {
            $dev = $ont->serial_number ? ($centralBySerial[strtoupper($ont->serial_number)] ?? null) : null;
            $isBridged = ($ont->wan_mode === 'bridge') || ($dev && $dev->isBridgedOnt());
            $ontIntelligence[$ont->id] = [
                'device'      => $dev,
                'image_url'   => $dev ? $dev->resolved_thumbnail_url : '/images/devices/generic_ont.svg',
                'is_bridged'  => $isBridged,
                'role_label'  => $isBridged ? 'Bridged ONT (L2 Optical Bridge)' : 'Routed ONT / ONU',
                'matrix'      => $dev ? $capabilityEngine->evaluateCapabilityMatrix($dev) : [],
            ];
        }

        $routerIntelligence = [];
        foreach ($routers as $r) {
            $dev = $r->serial_number ? ($centralBySerial[strtoupper($r->serial_number)] ?? null) : null;
            $routerIntelligence[$r->id] = [
                'device'     => $dev,
                'image_url'  => $dev ? $dev->resolved_thumbnail_url : '/images/devices/generic_router.svg',
                'role_label' => $dev ? $dev->role_category_label : 'Independently Managed Router',
                'matrix'     => $dev ? $capabilityEngine->evaluateCapabilityMatrix($dev) : [],
            ];
        }

        $pathCounts = [
            'tr069' => ClientRouter::where('preferred_management_path', 'tr069')->count(),
            'tr181_usp' => ClientRouter::where('preferred_management_path', 'tr181_usp')->count(),
            'wireguard' => ClientRouter::where('preferred_management_path', 'wireguard')->count(),
            'olt_api' => ClientRouter::where('preferred_management_path', 'olt_api')->count(),
            'lan_direct' => ClientRouter::where('preferred_management_path', 'lan_direct')->count(),
            'manual' => ClientRouter::where('preferred_management_path', 'manual')->count(),
        ];

        return view('cpe.index', compact('routers', 'olts', 'onts', 'vpnTunnels', 'pathCounts', 'ontIntelligence', 'routerIntelligence'));
    }

    public function testOptical(ONTDevice $ont, OltService $oltService)
    {
        $res = $oltService->readOpticalPower($ont);
        if ($res['status'] === 'unavailable') {
            return back()->with('error', "No stored optical RX reading is available for ONT {$ont->serial_number}.");
        }
        return back()->with('success', "Optical RX Power for ONT {$ont->serial_number}: {$res['rx_power']} (Status: {$res['status']})");
    }

    public function createWireGuardTunnel(Request $request, WireGuardService $wireguard)
    {
        $validated = $request->validate([
            'tunnel_name' => 'required|string|max:100',
            'assigned_ip' => 'required|string',
        ]);

        $keys = $wireguard->generateKeyPair();

        $tunnel = VPNTunnel::create([
            'tenant_id' => app('current_tenant_id') ?? 1,
            'tunnel_name' => $validated['tunnel_name'],
            'tunnel_type' => 'wireguard',
            'assigned_ip' => $validated['assigned_ip'],
            'server_endpoint' => 'vpn.smartoh.net:51820',
            'public_key' => $keys['public_key'],
            'private_key_encrypted' => $keys['private_key'],
            'preshared_key_encrypted' => $keys['preshared_key'],
            'allowed_ips' => '0.0.0.0/0',
            'is_active' => true,
        ]);

        return back()->with('success', "WireGuard Tunnel '{$tunnel->tunnel_name}' provisioned! Endpoint assigned: {$tunnel->assigned_ip}");
    }

    public function handleCwmpInform(Request $request, AcsService $acs)
    {
        if (!$request->isSecure()) {
            return response('CWMP Inform requires HTTPS.', 426);
        }

        $xml = $request->getContent();
        preg_match('/<(?:[\w.-]+:)?SerialNumber\b[^>]*>(.*?)<\/(?:[\w.-]+:)?SerialNumber\s*>/is', $xml, $matches);
        $serial = isset($matches[1]) ? trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_XML1, 'UTF-8')) : '';
        $username = $request->getUser();
        $password = $request->getPassword();

        if ($serial === '' || !is_string($username) || !is_string($password)) {
            return response('CWMP authentication failed.', 401);
        }

        $router = ClientRouter::withoutGlobalScopes()
            ->where('serial_number', $serial)
            ->first();

        if (
            !$router
            || !$router->cwmp_username
            || !$router->cwmp_password_encrypted
            || (app()->bound('current_tenant_id') && (int) app('current_tenant_id') !== (int) $router->tenant_id)
        ) {
            return response('CWMP authentication failed.', 401);
        }

        try {
            $expectedPassword = decrypt($router->cwmp_password_encrypted);
        } catch (DecryptException) {
            return response('CWMP authentication failed.', 401);
        }

        if (
            !hash_equals((string) $router->cwmp_username, $username)
            || !hash_equals((string) $expectedPassword, $password)
        ) {
            return response('CWMP authentication failed.', 401);
        }

        $res = $acs->handleInform($xml, (int) $router->tenant_id);

        return response($res['soap_response'], isset($res['error']) ? 400 : 200, ['Content-Type' => 'text/xml']);
    }
}
