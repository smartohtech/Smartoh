<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\RouterUnlockCycle;
use App\Models\RouterUnlockOperation;
use App\Models\RouterUnlockQuotaAdjustment;
use App\Models\SaasPlan;
use App\Models\Tenant;
use App\Services\RouterUnlock\RouterUnlockEntitlementService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PlatformRouterUnlockController extends Controller
{
    public function __construct(
        protected RouterUnlockEntitlementService $entitlements
    ) {}

    /**
     * Super Admin Router Unlock Entitlements Control Center.
     * - Configure Starter / Pro / Enterprise monthly unlock limits without code edits
     * - View ISP-specific quota consumption & monitor quota exhaustion
     * - Grant temporary allowances & adjust tenant limits with mandatory audit reason
     * - Investigate unusual usage patterns & review global unlocking activity + audit trail
     */
    public function index(Request $request)
    {
        SaasPlan::ensureDefaultPlansExist();

        $plans = SaasPlan::with('currentVersion')
            ->withCount('subscriptions')
            ->orderBy('sort_order')
            ->get();

        // Ensure all active tenants with subscriptions have a synced current cycle visible in monitoring
        $activeTenants = Tenant::with('activeSubscription.plan')
            ->whereHas('activeSubscription')
            ->get();

        foreach ($activeTenants as $t) {
            $this->entitlements->resolveCurrentCycle($t);
        }

        // ISP-specific active cycle consumption list
        $cycleQuery = RouterUnlockCycle::withoutGlobalScopes()
            ->with(['tenant', 'plan', 'subscription'])
            ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
            ->orderByDesc('successful_unlocks_count');

        if ($search = trim((string) $request->input('search'))) {
            $cycleQuery->whereHas('tenant', function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('subdomain', 'LIKE', "%{$search}%");
            });
        }

        if ($planId = $request->input('plan_id')) {
            $cycleQuery->where('saas_plan_id', (int) $planId);
        }

        $allActiveCycles = $cycleQuery->get();

        $filterMode = $request->input('quota_filter');
        if ($filterMode === 'exhausted') {
            $allActiveCycles = $allActiveCycles->filter(fn (RouterUnlockCycle $c) => $c->isExhausted())->values();
        } elseif ($filterMode === 'near_limit') {
            $allActiveCycles = $allActiveCycles->filter(fn (RouterUnlockCycle $c) => $c->usage_percentage >= 80 && !$c->isExhausted())->values();
        }

        // Platform KPIs
        $totalActiveCycles = RouterUnlockCycle::withoutGlobalScopes()->where('status', RouterUnlockCycle::STATUS_ACTIVE)->get();
        $kpis = [
            'total_isps_tracked'        => $totalActiveCycles->count(),
            'total_successful_unlocks'  => $totalActiveCycles->sum('successful_unlocks_count'),
            'total_failed_attempts'     => $totalActiveCycles->sum('failed_attempts_count'),
            'total_automatic_retries'   => $totalActiveCycles->sum('automatic_retries_count'),
            'exhausted_isps_count'      => $totalActiveCycles->filter(fn (RouterUnlockCycle $c) => $c->isExhausted())->count(),
            'near_limit_isps_count'     => $totalActiveCycles->filter(fn (RouterUnlockCycle $c) => $c->usage_percentage >= 80 && !$c->isExhausted())->count(),
        ];

        // Unusual usage pattern detection
        $anomalies = $this->entitlements->detectUnusualUsagePatterns();

        // Recent global unlocking activity across ISPs
        $activityQuery = RouterUnlockOperation::withoutGlobalScopes()
            ->with(['tenant', 'cycle', 'technician'])
            ->latest('id');

        if ($activityTenantId = $request->input('activity_tenant_id')) {
            $activityQuery->where('tenant_id', (int) $activityTenantId);
        }
        if ($activityStatus = $request->input('activity_status')) {
            $activityQuery->where('status', $activityStatus);
        }

        $recentOperations = $activityQuery->paginate(15, ['*'], 'ops_page')->withQueryString();

        // Entitlement change audit log
        $auditAdjustments = RouterUnlockQuotaAdjustment::with(['tenant', 'plan', 'admin'])
            ->latest('id')
            ->paginate(15, ['*'], 'audit_page')
            ->withQueryString();

        $tenantsList = Tenant::orderBy('name')->get(['id', 'name', 'subdomain']);

        return view('platform.subscriptions.unlock_entitlements', compact(
            'plans',
            'allActiveCycles',
            'kpis',
            'anomalies',
            'recentOperations',
            'auditAdjustments',
            'tenantsList'
        ));
    }

    /**
     * Configure Starter, Pro, Enterprise (or any SaaS Plan) default monthly unlock limit without modifying code.
     */
    public function updatePlanLimit(Request $request, SaasPlan $plan)
    {
        $validated = $request->validate([
            'monthly_router_unlocks' => 'required|integer|min:0|max:100000',
            'reason'                 => 'required|string|min:5|max:500',
        ]);

        $adjustment = $this->entitlements->updatePlanMonthlyUnlockLimit(
            $plan,
            (int) $validated['monthly_router_unlocks'],
            $request->user(),
            trim($validated['reason']),
            $request->ip()
        );

        return back()->with(
            'success',
            "Updated {$plan->name} monthly router unlock allowance from {$adjustment->previous_limit} to {$adjustment->new_limit} (Audit #{$adjustment->id})."
        );
    }

    /**
     * Grant additional temporary router unlock allowance to a specific ISP for its current billing cycle.
     */
    public function grantTemporaryAllowance(Request $request, Tenant $tenant)
    {
        $validated = $request->validate([
            'bonus_amount' => 'required|integer|min:1|max:50000',
            'reason'       => 'required|string|min:5|max:500',
            'expires_at'   => 'nullable|date|after:now',
        ]);

        $expiresAt = !empty($validated['expires_at']) ? Carbon::parse($validated['expires_at']) : null;

        $adjustment = $this->entitlements->grantTemporaryAllowance(
            $tenant,
            (int) $validated['bonus_amount'],
            $request->user(),
            trim($validated['reason']),
            $expiresAt,
            $request->ip()
        );

        return back()->with(
            'success',
            "Granted +{$validated['bonus_amount']} temporary router unlocks to {$tenant->name}. Effective allowance is now {$adjustment->new_limit} (Audit #{$adjustment->id})."
        );
    }

    /**
     * Adjust an ISP's custom monthly unlock limit override (or restore plan default).
     */
    public function adjustTenantLimit(Request $request, Tenant $tenant)
    {
        $validated = $request->validate([
            'custom_limit'          => 'nullable|integer|min:0|max:100000',
            'reset_to_plan_default' => 'nullable|boolean',
            'persist_across_cycles' => 'nullable|boolean',
            'reason'                => 'required|string|min:5|max:500',
        ]);

        $customLimit = $request->boolean('reset_to_plan_default')
            ? null
            : ($validated['custom_limit'] !== null ? (int) $validated['custom_limit'] : null);

        $adjustment = $this->entitlements->adjustTenantCycleLimit(
            $tenant,
            $customLimit,
            $request->user(),
            trim($validated['reason']),
            $request->boolean('persist_across_cycles'),
            $request->ip()
        );

        return back()->with(
            'success',
            "Adjusted router unlock limit for {$tenant->name}: {$adjustment->previous_limit} -> {$adjustment->new_limit} (Audit #{$adjustment->id})."
        );
    }

    /**
     * Export platform-wide Router Unlock Audit & Adjustment records as CSV.
     */
    public function exportAuditCsv()
    {
        $adjustments = RouterUnlockQuotaAdjustment::with(['tenant', 'plan', 'admin'])
            ->latest('id')
            ->get();

        $lines = [
            'Audit ID,Timestamp,Admin ID,Admin Name,Adjustment Type,Tenant,Plan,Previous Limit,New Limit,Delta,Expires At,Reason,IP Address',
        ];

        foreach ($adjustments as $adj) {
            $lines[] = implode(',', [
                $adj->id,
                '"' . ($adj->created_at?->toIso8601String() ?? '') . '"',
                $adj->admin_user_id,
                '"' . str_replace('"', '""', $adj->admin_name) . '"',
                '"' . $adj->adjustment_type . '"',
                '"' . str_replace('"', '""', $adj->tenant?->name ?? 'Global Plan Tier') . '"',
                '"' . str_replace('"', '""', $adj->plan?->name ?? 'N/A') . '"',
                $adj->previous_limit ?? '',
                $adj->new_limit ?? '',
                $adj->delta_amount,
                '"' . ($adj->expires_at?->toIso8601String() ?? '') . '"',
                '"' . str_replace('"', '""', $adj->reason) . '"',
                '"' . ($adj->ip_address ?? '') . '"',
            ]);
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="smartoh_router_unlock_entitlement_audit_' . date('Ymd_His') . '.csv"',
        ]);
    }
}
