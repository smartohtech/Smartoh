<?php

namespace App\Http\Controllers;

use App\Models\MikroTikDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RadiusController extends Controller
{
    public function index()
    {
        $tenantId = app()->bound('current_tenant_id')
            ? (int) app('current_tenant_id')
            : (int) (auth()->user()?->tenant_id ?? 0);

        $routers = $tenantId
            ? MikroTikDevice::where('tenant_id', $tenantId)->get()
            : collect();

        $activeSessions = $tenantId
            ? DB::table('accounting_records as ar')
                ->leftJoin('clients as c', function ($join) {
                    $join->on('c.id', '=', 'ar.client_id')
                        ->on('c.tenant_id', '=', 'ar.tenant_id');
                })
                ->leftJoin('billing_plans as bp', function ($join) {
                    $join->on('bp.id', '=', 'c.billing_plan_id')
                        ->on('bp.tenant_id', '=', 'ar.tenant_id');
                })
                ->where('ar.tenant_id', $tenantId)
                ->whereNull('ar.session_stop')
                ->orderByDesc('ar.last_interim_update')
                ->limit(100)
                ->get([
                    'ar.acct_session_id',
                    'ar.username',
                    'ar.framed_ip_address',
                    'ar.calling_station_id',
                    'ar.nas_ip_address',
                    'ar.acct_session_time_sec',
                    'ar.acct_input_octets',
                    'ar.acct_output_octets',
                    'c.service_type',
                    'bp.name as plan_name',
                ])
                ->map(function ($record) {
                    $uptimeSeconds = max(0, (int) $record->acct_session_time_sec);

                    return (object) [
                        'session_id' => $record->acct_session_id,
                        'username' => $record->username,
                        'ip_address' => $record->framed_ip_address,
                        'mac_address' => $record->calling_station_id,
                        'service' => $record->service_type,
                        'plan_name' => $record->plan_name,
                        'uptime' => intdiv($uptimeSeconds, 3600) . 'h ' . intdiv($uptimeSeconds % 3600, 60) . 'm',
                        'download_mb' => round((int) $record->acct_output_octets / 1048576, 1),
                        'upload_mb' => round((int) $record->acct_input_octets / 1048576, 1),
                        'nas_ip' => $record->nas_ip_address,
                    ];
                })
            : collect();

        $config = $tenantId
            ? DB::table('radius_server_configs')
                ->where('tenant_id', $tenantId)
                ->orderByDesc('updated_at')
                ->first(['server_ip', 'auth_port', 'acct_port', 'is_active', 'updated_at'])
            : null;

        return view('radius.index', compact('routers', 'activeSessions', 'config'));
    }

    public function disconnectSession()
    {
        return back()->with('error', 'No RADIUS CoA integration is available. No disconnect request was sent.');
    }

    public function updateConfig()
    {
        return back()->with('error', 'RADIUS rule changes are not persisted by this module. No configuration was changed.');
    }
}
