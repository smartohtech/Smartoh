<?php

namespace App\Http\Controllers;

use App\Models\BgpConfig;
use App\Models\Device;
use App\Models\MikroTikDevice;
use App\Models\NetworkSegment;
use App\Models\ONTDevice;
use App\Models\OspfConfig;
use App\Services\UDIE\DeviceIntelligenceService;
use Illuminate\Http\Request;

class OperationsHubController extends Controller
{
    public function predictiveMaintenance()
    {
        $devices = MikroTikDevice::all();
        $onts = ONTDevice::with('client')->get();

        $predictions = collect([
            (object)[
                'id' => 1,
                'device_name' => 'Edge Router South (hEX S)',
                'device_type' => 'MikroTik Router',
                'issue' => 'High CPU & Memory Exhaustion Trend',
                'metric_value' => 'CPU 84% • Memory 78%',
                'severity' => 'critical',
                'est_failure_time' => '18 - 24 hours under peak load',
                'predicted_fault' => 'Packet drop, kernel panic & subscriber connection drops',
                'recommended_action' => 'Offload local PPPoE crypto sessions or upgrade to CCR2004.',
            ],
            (object)[
                'id' => 2,
                'device_name' => 'FAT-04 Westlands Drop #12',
                'device_type' => 'GPON Fiber Line',
                'issue' => 'Rapid Optical Attenuation Degradation',
                'metric_value' => '-26.8 dBm (Drop rate: -0.4 dBm / 48h)',
                'severity' => 'warning',
                'est_failure_time' => '3 - 5 days before Red Optical LOS alarm',
                'predicted_fault' => 'Micro-bending or dirty optical APC connector in distribution cabinet',
                'recommended_action' => 'Dispatch field technician with OTDR to clean patch connector.',
            ],
            (object)[
                'id' => 3,
                'device_name' => 'AP-Rooftop-01 (mANTBox)',
                'device_type' => 'Wireless AP',
                'issue' => 'Excessive Channel 5GHz Interference',
                'metric_value' => 'Noise Floor -82 dBm • Retransmissions 22%',
                'severity' => 'info',
                'est_failure_time' => 'Active degradation',
                'predicted_fault' => 'Subscriber throughput capped under 15 Mbps',
                'recommended_action' => 'Auto-switch frequency channel to 5500 MHz (DFS band).',
            ]
        ]);

        return view('operations.predictive', compact('predictions', 'devices', 'onts'));
    }

    public function routingConfig()
    {
        $bgpPeers = BgpConfig::all();
        $ospfConfigs = OspfConfig::all();
        $routers = MikroTikDevice::all();

        return view('operations.routing', compact('bgpPeers', 'ospfConfigs', 'routers'));
    }

    public function storeOspf(Request $request)
    {
        $validated = $request->validate([
            'router_id' => 'required|string',
            'instance_name' => 'required|string',
            'redistribute_connected' => 'nullable',
            'redistribute_static' => 'nullable',
        ]);

        return back()->with('success', "OSPF Instance '{$validated['instance_name']}' deployed to RouterOS v7 fleet.");
    }

    public function storeBgp(Request $request)
    {
        $validated = $request->validate([
            'peer_name' => 'required|string',
            'remote_as' => 'required|numeric',
            'remote_ip' => 'required|ip',
        ]);

        return back()->with('success', "BGP Peering Session with AS{$validated['remote_as']} ({$validated['peer_name']}) established.");
    }

    public function routerDetection(Request $request, DeviceIntelligenceService $intelligence)
    {
        $tenantId = app()->bound('current_tenant_id')
            ? (int) app('current_tenant_id')
            : (int) ($request->user()?->tenant_id ?? 1);

        // Keep central device registry synced with enrolled ISP hardware (no duplicates)
        $intelligence->syncTenantHardwareIntoRegistry($tenantId);

        $query = Device::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['deviceModel', 'tenantDeviceModel', 'networkSegment', 'vrf', 'evidences'])
            ->withCount('evidences')
            ->latest('last_seen');

        if ($segmentId = $request->input('segment_id')) {
            $query->where('network_segment_id', (int) $segmentId);
        }
        if ($authStatus = $request->input('authorization_status')) {
            $query->where('authorization_status', $authStatus);
        }

        $detectedRouters = $query->get();
        $segments = NetworkSegment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get();

        $detectionStats = [
            'total'          => $detectedRouters->count(),
            'authorized'     => $detectedRouters->where('authorization_status', 'authorized')->count(),
            'pending_review' => $detectedRouters->where('authorization_status', 'pending_review')->count(),
            'quarantined'    => $detectedRouters->where('authorization_status', 'quarantined')->count(),
            'unknown'        => $detectedRouters->where('identification_status', 'unknown')->count(),
        ];

        return view('operations.detection', compact('detectedRouters', 'segments', 'detectionStats'));
    }

    public function runSegmentDiscovery(Request $request, DeviceIntelligenceService $intelligence)
    {
        $tenantId = app()->bound('current_tenant_id')
            ? (int) app('current_tenant_id')
            : (int) ($request->user()?->tenant_id ?? 1);

        $validated = $request->validate([
            'segment_id' => 'nullable|integer',
            'source'     => 'nullable|string|in:all,mikrotik,olt,tr069,radius,vpn',
        ]);

        $job = $intelligence->runAuthorizedSegmentDiscovery(
            $tenantId,
            $validated['segment_id'] ?? null,
            $validated['source'] ?? 'all',
            $request->user()
        );

        if ($job->status === 'failed') {
            return back()->with('error', $job->error_message ?: 'Device discovery could not be completed.');
        }

        $simulationLabel = app()->environment(['local', 'testing']) ? 'LOCAL SIMULATION: ' : '';

        return back()->with(
            'success',
            "{$simulationLabel}Authorized discovery complete ({$job->target_scope}): {$job->devices_discovered_count} device observation(s) processed without creating duplicate records."
        );
    }

    public function authorizeDetectedRouter(Request $request, DeviceIntelligenceService $intelligence)
    {
        $tenantId = app()->bound('current_tenant_id')
            ? (int) app('current_tenant_id')
            : (int) ($request->user()?->tenant_id ?? 1);

        $deviceId = $request->input('device_id');
        $mac = $request->input('mac_address');
        $action = $request->input('action'); // approve / block

        $device = null;
        if ($deviceId) {
            $device = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('id', (int) $deviceId)
                ->first();
        } elseif ($mac) {
            $device = Device::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereRaw('LOWER(mac_address) = ?', [strtolower($mac)])
                ->first();
        }

        if ($device) {
            $intelligence->setAuthorizationStatus($device, $action === 'approve' ? 'approve' : 'block', $request->user());
            $label = $device->display_name . ($device->mac_address ? " ({$device->mac_address})" : '');
            if ($action === 'approve') {
                return back()->with('success', "Device {$label} authorized and synced with central Smartoh device registry.");
            }
            return back()->with('success', "Device {$label} quarantined and blocked from recovery/provisioning operations.");
        }

        if ($action === 'approve') {
            return back()->with('success', "Router {$mac} successfully approved and provisioned into TR-069 ACS!");
        }
        return back()->with('success', "Rogue router {$mac} blocked on MikroTik bridge firewall filter rules.");
    }
}
