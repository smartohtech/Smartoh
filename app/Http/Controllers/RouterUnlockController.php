<?php

namespace App\Http\Controllers;

use App\Models\ClientRouter;
use App\Models\Device;
use App\Models\RouterUnlockCycle;
use App\Models\RouterUnlockOperation;
use App\Models\Tenant;
use App\Services\RouterUnlock\RouterUnlockEngineService;
use App\Services\RouterUnlock\RouterUnlockEntitlementService;
use App\Services\UDIE\CapabilityEngine;
use App\Services\UDIE\DeviceImageResolver;
use App\Services\UDIE\DeviceIntelligenceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RouterUnlockController extends Controller
{
    public function __construct(
        protected RouterUnlockEntitlementService $entitlements,
        protected RouterUnlockEngineService $engine,
        protected CapabilityEngine $capabilityEngine,
        protected DeviceImageResolver $imageResolver,
        protected DeviceIntelligenceService $intelligence
    ) {}

    protected function resolveTenant(Request $request): Tenant
    {
        $tenantId = app()->bound('current_tenant_id')
            ? (int) app('current_tenant_id')
            : (int) ($request->user()?->tenant_id ?? 0);

        $tenant = $tenantId ? Tenant::find($tenantId) : null;
        if (!$tenant) {
            abort(403, 'Tenant workspace context is required for Router Unlock operations.');
        }

        return $tenant;
    }

    /**
     * Universal Router Unlock, Recovery & Hotspot Provisioning Engine Workbench.
     */
    public function index(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $unlockSummary = $this->entitlements->getTenantUsageSummary($tenant);

        // Tenant-isolated operations ledger with filtering
        $opsQuery = RouterUnlockOperation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with(['cycle', 'technician'])
            ->latest('id');

        if ($search = trim((string) $request->input('search'))) {
            $opsQuery->where(function ($q) use ($search) {
                $q->where('operation_id', 'LIKE', "%{$search}%")
                  ->orWhere('router_serial_number', 'LIKE', "%{$search}%")
                  ->orWhere('mac_address', 'LIKE', "%{$search}%")
                  ->orWhere('model', 'LIKE', "%{$search}%")
                  ->orWhere('technician_name', 'LIKE', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $opsQuery->where('status', $status);
        }

        if ($opType = $request->input('operation_type')) {
            $opsQuery->where('operation_type', $opType);
        }

        if ($cycleId = $request->input('cycle_id')) {
            $opsQuery->where('subscription_cycle_id', (int) $cycleId);
        }

        $operations = $opsQuery->paginate(15)->withQueryString();

        // Historical billing cycles report for this tenant
        $historicalCycles = RouterUnlockCycle::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with(['plan', 'subscription'])
            ->latest('period_start')
            ->limit(12)
            ->get();

        // Tenant devices available for quick selection (enriched from central registry)
        $this->intelligence->syncTenantHardwareIntoRegistry($tenant->id);

        $udieDevices = Device::withoutGlobalScopes()
            ->with(['deviceModel', 'tenantDeviceModel', 'evidences', 'childDevices'])
            ->where('tenant_id', $tenant->id)
            ->latest('id')
            ->limit(100)
            ->get();

        $deviceCompatibilityMap = $udieDevices->mapWithKeys(function (Device $d) {
            $imgMeta = $this->imageResolver->resolveImageMetadata($d, 'thumbnail');
            $recoveryCompat = $this->capabilityEngine->evaluateRecoveryCompatibility($d, RouterUnlockOperation::OP_ROUTER_UNLOCK);
            $hotspotCompat = $this->capabilityEngine->evaluateHotspotCapabilities($d);

            return [
                $d->id => [
                    'id'                    => $d->id,
                    'display_name'          => $d->display_name,
                    'manufacturer'          => $d->manufacturer,
                    'model'                 => $d->model,
                    'hardware_version'      => $d->hardware_version ?: 'Unreported',
                    'firmware_version'      => $d->firmware_version ?: 'Unreported',
                    'role_category'         => $d->role_category_label,
                    'ownership'             => $d->ownership_label,
                    'authorization_status'  => $d->authorization_status ?? 'authorized',
                    'identification_status' => $d->identification_status,
                    'confidence_score'      => (float) $d->confidence_score,
                    'image_url'             => $imgMeta['thumbnail_url'],
                    'image_match_label'     => $imgMeta['match_label'],
                    'is_bridged_ont'        => $d->isBridgedOnt(),
                    'recovery_compatible'   => $recoveryCompat['compatible'],
                    'recovery_code'         => $recoveryCompat['code'],
                    'recovery_reason'       => $recoveryCompat['reason'],
                    'recommended_method'    => $recoveryCompat['recommended_method'],
                    'supported_protocols'   => $recoveryCompat['supported_protocols'],
                    'hotspot_compatible'    => $hotspotCompat['can_configure_hotspot'],
                    'hotspot_reason'        => $hotspotCompat['blocking_reason'],
                    'hotspot_features'      => $hotspotCompat['features'],
                    'open_ssid_isolation'   => $hotspotCompat['open_ssid_isolation_policy'],
                ],
            ];
        });

        $cpeRouters = ClientRouter::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->latest('id')
            ->limit(100)
            ->get();

        $defaultIdempotencyKey = 'OP-' . strtoupper(Str::random(12));

        return view('router_unlock.index', compact(
            'tenant',
            'unlockSummary',
            'operations',
            'historicalCycles',
            'udieDevices',
            'deviceCompatibilityMap',
            'cpeRouters',
            'defaultIdempotencyKey'
        ));
    }

    /**
     * Live compatibility & capability verification JSON endpoint for a tenant device.
     */
    public function deviceCompatibility(Request $request, int $device)
    {
        $tenant = $this->resolveTenant($request);
        $device = Device::withoutGlobalScopes()->findOrFail($device);
        if ((int) $device->tenant_id !== (int) $tenant->id) {
            abort(403, 'Cross-tenant device compatibility check denied.');
        }

        $operationType = (string) $request->query('operation_type', RouterUnlockOperation::OP_ROUTER_UNLOCK);
        $protocol = $request->query('protocol');

        $compat = $this->capabilityEngine->evaluateRecoveryCompatibility($device, $operationType, $protocol);
        $hotspot = $this->capabilityEngine->evaluateHotspotCapabilities($device);
        $imgMeta = $this->imageResolver->resolveImageMetadata($device, 'thumbnail');

        return response()->json([
            'device' => [
                'id'                    => $device->id,
                'display_name'          => $device->display_name,
                'manufacturer'          => $device->manufacturer,
                'model'                 => $device->model,
                'hardware_version'      => $device->hardware_version,
                'firmware_version'      => $device->firmware_version,
                'identification_status' => $device->identification_status,
                'confidence_score'      => (float) $device->confidence_score,
                'role_category'         => $device->role_category_label,
                'image'                 => $imgMeta,
            ],
            'recovery' => $compat,
            'hotspot'  => $hotspot,
        ]);
    }

    /**
     * Execute an authorized Router Unlock, Recovery, or Non-Billable Management Operation.
     * Strictly enforced on the backend via subscription entitlements & atomic reservations.
     */
    public function execute(Request $request)
    {
        $tenant = $this->resolveTenant($request);

        $validated = $request->validate([
            'operation_type'        => 'required|string|in:' . implode(',', RouterUnlockOperation::allOperationTypes()),
            'idempotency_key'       => 'nullable|string|max:120',
            'router_device_id'      => 'nullable|integer',
            'router_device_type'    => 'nullable|string|in:device,client_router,standalone',
            'router_serial_number'  => 'nullable|string|max:120',
            'mac_address'           => 'nullable|string|max:64',
            'manufacturer'          => 'nullable|string|max:100',
            'model'                 => 'nullable|string|max:120',
            'recovery_protocol'     => 'nullable|string|in:tr069,tr181_usp,telnet,ssh_recovery,tftp_bootloader,mikrotik_api,hotspot_template',
            'hotspot_ssid'          => 'nullable|string|max:64',
            'hotspot_security_mode' => 'nullable|string|in:wpa2_wpa3,open_captive_portal',
            'hotspot_vlan_id'       => 'nullable|integer|min:1|max:4094',
            'hotspot_radius_profile'=> 'nullable|string|max:80',
            'wifi_password'         => 'nullable|string|max:64',
        ]);

        // Require at least one router identifier for billable unlock operations
        if (RouterUnlockOperation::isBillableType($validated['operation_type'])
            && empty($validated['router_device_id'])
            && empty($validated['router_serial_number'])
            && empty($validated['mac_address'])) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'code'    => 'DEVICE_IDENTIFIER_REQUIRED',
                    'message' => 'Please select a router device or provide a Router Serial Number or MAC Address.',
                ], 422);
            }
            return back()->withInput()->with('error', 'Please select a router device or provide a Router Serial Number or MAC Address.');
        }

        $hotspotConfig = array_filter([
            'ssid'           => $validated['hotspot_ssid'] ?? null,
            'security_mode'  => $validated['hotspot_security_mode'] ?? null,
            'vlan_id'        => $validated['hotspot_vlan_id'] ?? null,
            'radius_profile' => $validated['hotspot_radius_profile'] ?? null,
            'wifi_password'  => $validated['wifi_password'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $payload = [
            'operation_type'       => $validated['operation_type'],
            'idempotency_key'      => $validated['idempotency_key'] ?? null,
            'router_device_id'     => $validated['router_device_id'] ?? null,
            'router_device_type'   => $validated['router_device_type'] ?? 'standalone',
            'router_serial_number' => $validated['router_serial_number'] ?? null,
            'mac_address'          => $validated['mac_address'] ?? null,
            'manufacturer'         => $validated['manufacturer'] ?? null,
            'model'                => $validated['model'] ?? null,
            'recovery_protocol'    => $validated['recovery_protocol'] ?? 'tr069',
            'hotspot_config'       => !empty($hotspotConfig) ? $hotspotConfig : null,
        ];

        $result = $this->engine->executeOperation($tenant, $payload, $request->user());

        if ($request->expectsJson()) {
            $statusCode = match ($result['code']) {
                'QUOTA_EXHAUSTED' => 429,
                'TENANT_INACTIVE', 'NO_SUBSCRIPTION', 'SUBSCRIPTION_INELIGIBLE', 'TRIAL_LAPSED', 'GRACE_LAPSED', 'RENEWAL_REQUIRED' => 403,
                'DUPLICATE_REQUEST' => 200,
                default => $result['success'] ? 200 : 422,
            };

            return response()->json([
                'success'      => $result['success'],
                'is_duplicate' => $result['is_duplicate'] ?? false,
                'code'         => $result['code'],
                'message'      => $result['message'],
                'operation'    => $result['operation'],
                'summary'      => [
                    'subscription_name'  => $result['summary']['subscription_name'],
                    'monthly_allowance'  => $result['summary']['monthly_allowance'],
                    'successful_unlocks' => $result['summary']['successful_unlocks'],
                    'remaining_unlocks'  => $result['summary']['remaining_unlocks'],
                    'failed_attempts'    => $result['summary']['failed_attempts'],
                    'automatic_retries'  => $result['summary']['automatic_retries'],
                    'usage_percentage'   => $result['summary']['usage_percentage'],
                    'is_exhausted'       => $result['summary']['is_exhausted'],
                    'next_reset_date'    => $result['summary']['next_reset_date']?->toIso8601String(),
                    'upgrade_url'        => route('billing.subscription'),
                ],
            ], $statusCode);
        }

        if ($result['is_duplicate'] ?? false) {
            return redirect()->route('router-unlock.index')->with('warning', $result['message']);
        }

        return redirect()->route('router-unlock.index')
            ->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Live JSON summary endpoint for ISP dashboard widgets.
     */
    public function summary(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $s = $this->entitlements->getTenantUsageSummary($tenant);

        return response()->json([
            'tenant_id'            => $s['tenant_id'],
            'subscription_name'    => $s['subscription_name'],
            'subscription_status'  => $s['subscription_status'],
            'subscription_eligible'=> $s['subscription_eligible'],
            'monthly_allowance'    => $s['monthly_allowance'],
            'successful_unlocks'   => $s['successful_unlocks'],
            'reserved_unlocks'     => $s['reserved_unlocks'],
            'remaining_unlocks'    => $s['remaining_unlocks'],
            'failed_attempts'      => $s['failed_attempts'],
            'automatic_retries'    => $s['automatic_retries'],
            'usage_percentage'     => $s['usage_percentage'],
            'cycle_key'            => $s['cycle_key'],
            'billing_cycle_start'  => $s['billing_cycle_start']?->toIso8601String(),
            'billing_cycle_end'    => $s['billing_cycle_end']?->toIso8601String(),
            'next_reset_date'      => $s['next_reset_date']?->toIso8601String(),
            'is_exhausted'         => $s['is_exhausted'],
            'can_unlock'           => $s['can_unlock'],
        ]);
    }

    /**
     * Download tenant-isolated Router Unlock Operations Ledger as CSV.
     */
    public function exportOperationsCsv(Request $request)
    {
        $tenant = $this->resolveTenant($request);

        $operations = RouterUnlockOperation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with('cycle')
            ->latest('id')
            ->get();

        $lines = [
            'Operation ID,Idempotency Key,Tenant ID,Subscription Cycle Key,Router Device ID,Serial Number,MAC Address,Manufacturer,Model,Operation Type,Protocol,Technician ID,Technician Name,Status,Quota Eligible,Quota Deducted,Repeat Recovery Exempt,Auto Retries,Operation Result,Failure Reason,Timestamp',
        ];

        foreach ($operations as $op) {
            $lines[] = implode(',', [
                $this->csv($op->operation_id),
                $this->csv($op->idempotency_key),
                $op->tenant_id,
                $this->csv($op->cycle?->cycle_key ?? ''),
                $op->router_device_id ?? '',
                $this->csv($op->router_serial_number ?? ''),
                $this->csv($op->mac_address ?? ''),
                $this->csv($op->manufacturer ?? ''),
                $this->csv($op->model ?? ''),
                $this->csv($op->operation_type),
                $this->csv($op->recovery_protocol ?? ''),
                $op->technician_id ?? '',
                $this->csv($op->technician_name ?? ''),
                $this->csv($op->status),
                $op->quota_eligible ? 'YES' : 'NO',
                $op->quota_deducted ? 'YES' : 'NO',
                $op->repeat_recovery_exempt ? 'YES' : 'NO',
                $op->retry_count,
                $this->csv($op->operation_result ?? ''),
                $this->csv($op->failure_reason ?? ''),
                $this->csv(($op->completed_at ?? $op->created_at)?->toIso8601String() ?? ''),
            ]);
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="router_unlock_operations_' . $tenant->subdomain . '_' . date('Ymd_His') . '.csv"',
        ]);
    }

    /**
     * Download tenant-isolated Historical Billing Cycles Usage Report as CSV.
     */
    public function exportCyclesCsv(Request $request)
    {
        $tenant = $this->resolveTenant($request);

        $cycles = RouterUnlockCycle::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with('plan')
            ->latest('period_start')
            ->get();

        $lines = [
            'Cycle ID,Cycle Key,Plan,Period Start,Period End,Status,Base Allowance,Custom Override,Temp Bonus,Effective Allowance,Successful Unlocks,Remaining Unlocks,Failed Attempts,Automatic Retries,Non-Billable Ops,Usage %,Exhausted At,Reset At',
        ];

        foreach ($cycles as $c) {
            $lines[] = implode(',', [
                $c->id,
                $this->csv($c->cycle_key),
                $this->csv($c->plan?->name ?? 'N/A'),
                $this->csv($c->period_start?->toIso8601String() ?? ''),
                $this->csv($c->period_end?->toIso8601String() ?? ''),
                $this->csv($c->status),
                $c->base_allowance,
                $c->custom_limit_override ?? '',
                $c->bonus_allowance,
                $c->effective_allowance,
                $c->successful_unlocks_count,
                $c->remaining_unlocks,
                $c->failed_attempts_count,
                $c->automatic_retries_count,
                $c->non_billable_ops_count,
                $c->usage_percentage,
                $this->csv($c->exhausted_at?->toIso8601String() ?? ''),
                $this->csv($c->reset_at?->toIso8601String() ?? ''),
            ]);
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="router_unlock_billing_cycles_' . $tenant->subdomain . '_' . date('Ymd_His') . '.csv"',
        ]);
    }

    protected function csv(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
