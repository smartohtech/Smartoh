<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Device;
use App\Models\RouterUnlockCycle;
use App\Models\RouterUnlockOperation;
use App\Models\RouterUnlockQuotaAdjustment;
use App\Models\SaasPlan;
use App\Models\SaasSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RouterUnlock\RouterUnlockEngineService;
use App\Services\RouterUnlock\RouterUnlockEntitlementService;
use App\Services\SaaS\SubscriptionLifecycleService;
use Carbon\Carbon;
use Database\Seeders\SaasPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouterUnlockSubscriptionEntitlementTest extends TestCase
{
    use RefreshDatabase;

    protected SaasPlan $starterPlan;
    protected SaasPlan $proPlan;
    protected SaasPlan $enterprisePlan;
    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SaasPlanSeeder::class);

        $this->starterPlan = SaasPlan::where('slug', 'starter')->with('currentVersion')->firstOrFail();
        $this->proPlan = SaasPlan::where('slug', 'pro')->with('currentVersion')->firstOrFail();
        $this->enterprisePlan = SaasPlan::where('slug', 'enterprise')->with('currentVersion')->firstOrFail();

        $this->superAdmin = User::create([
            'name'        => 'Platform Super Admin',
            'email'       => 'superadmin@smartoh.co.ke',
            'password'    => bcrypt('password123'),
            'role'        => 'super_admin',
            'tenant_id'   => null,
            'is_approved' => true,
        ]);
    }

    protected function createIspTenantWithPlan(
        SaasPlan $plan,
        string $subdomain,
        string $status = SaasSubscription::STATUS_ACTIVE_PAID,
        ?Carbon $periodStart = null,
        ?Carbon $periodEnd = null,
        string $interval = 'monthly'
    ): array {
        $tenant = Tenant::create([
            'name'              => ucfirst($subdomain) . ' Fiber ISP',
            'subdomain'         => $subdomain,
            'subscription_tier' => $plan->slug,
            'status'            => 'active',
        ]);

        $admin = User::create([
            'name'        => ucfirst($subdomain) . ' Admin',
            'email'       => "admin@{$subdomain}.co.ke",
            'password'    => bcrypt('password123'),
            'role'        => 'isp_admin',
            'tenant_id'   => $tenant->id,
            'is_approved' => true,
        ]);

        $tech = User::create([
            'name'        => ucfirst($subdomain) . ' Tech',
            'email'       => "tech@{$subdomain}.co.ke",
            'password'    => bcrypt('password123'),
            'role'        => 'technician',
            'tenant_id'   => $tenant->id,
            'is_approved' => true,
        ]);

        $start = $periodStart ?? Carbon::now()->subDays(10);
        $end = $periodEnd ?? ($interval === 'annually' ? $start->copy()->addYear() : $start->copy()->addMonth());

        $subscription = SaasSubscription::create([
            'tenant_id'            => $tenant->id,
            'saas_plan_id'         => $plan->id,
            'saas_plan_version_id' => $plan->currentVersion->id,
            'status'               => $status,
            'billing_interval'     => $interval,
            'amount'               => $interval === 'annually' ? $plan->annual_price : $plan->monthly_price,
            'currency'             => 'KES',
            'current_period_start' => $start,
            'current_period_end'   => $end,
            'trial_started_at'     => $status === SaasSubscription::STATUS_TRIAL_ACTIVE ? $start : null,
            'trial_ends_at'        => $status === SaasSubscription::STATUS_TRIAL_ACTIVE ? $end : null,
        ]);

        return [$tenant, $admin, $tech, $subscription];
    }

    /**
     * 1. Starter = 150, Pro = 350, Enterprise = 1,000 unlocks per billing cycle; no separate credit payments.
     */
    public function test_default_subscription_tiers_grant_150_350_and_1000_router_unlocks(): void
    {
        $entitlements = app(RouterUnlockEntitlementService::class);

        $this->assertEquals(150, $this->starterPlan->resolvedMonthlyRouterUnlocks());
        $this->assertEquals(350, $this->proPlan->resolvedMonthlyRouterUnlocks());
        $this->assertEquals(1000, $this->enterprisePlan->resolvedMonthlyRouterUnlocks());

        [$starterTenant, $starterAdmin] = $this->createIspTenantWithPlan($this->starterPlan, 'starterisp');
        [$proTenant] = $this->createIspTenantWithPlan($this->proPlan, 'proisp');
        [$entTenant] = $this->createIspTenantWithPlan($this->enterprisePlan, 'enterpriseisp');

        $this->assertEquals(150, $entitlements->getTenantUsageSummary($starterTenant)['monthly_allowance']);
        $this->assertEquals(350, $entitlements->getTenantUsageSummary($proTenant)['monthly_allowance']);
        $this->assertEquals(1000, $entitlements->getTenantUsageSummary($entTenant)['monthly_allowance']);

        // Confirm workbench renders subscription-included model with NO KSh 100 / KSh 150 unlock credit prompts
        $res = $this->actingAs($starterAdmin)->get(route('router-unlock.index'));
        $res->assertOk();
        $res->assertSee('Universal Router Unlock, Recovery &amp; Hotspot Provisioning Engine', false);
        $res->assertSee('150');
        $res->assertDontSee('KSh 100');
        $res->assertDontSee('KSh 150');
        $res->assertDontSee('TelnetPilot');
    }

    /**
     * 2. Successful unlock deducts 1 quota and persists full audit/tracking metadata.
     */
    public function test_successful_unlock_deducts_quota_and_tracks_all_required_fields(): void
    {
        [$tenant, , $tech] = $this->createIspTenantWithPlan($this->starterPlan, 'trackisp');

        $device = Device::withoutGlobalScopes()->create([
            'tenant_id'             => $tenant->id,
            'device_type'           => 'ont',
            'manufacturer'          => 'Huawei',
            'model'                 => 'HG8145V5',
            'serial_number'         => 'HWTC9911AA22',
            'mac_address'           => 'AA:BB:CC:DD:EE:01',
            'status'                => 'online',
            'identification_status' => 'verified',
            'confidence_score'      => 95.0,
        ]);

        $engine = app(RouterUnlockEngineService::class);
        $result = $engine->executeOperation($tenant, [
            'operation_type'     => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'    => 'IDEMP-TRACK-001',
            'router_device_id'   => $device->id,
            'router_device_type' => 'device',
            'recovery_protocol'  => 'tr069',
            'hotspot_config'     => ['ssid' => 'TrackISP-WiFi', 'vlan_id' => 100],
        ], $tech);

        $this->assertTrue($result['success']);
        $this->assertEquals('UNLOCK_VERIFIED_QUOTA_DEDUCTED', $result['code']);

        /** @var RouterUnlockOperation $op */
        $op = $result['operation'];
        $this->assertEquals($tenant->id, $op->tenant_id);
        $this->assertEquals($device->id, $op->router_device_id);
        $this->assertEquals('HWTC9911AA22', $op->router_serial_number);
        $this->assertEquals('AA:BB:CC:DD:EE:01', $op->mac_address);
        $this->assertNotEmpty($op->operation_id);
        $this->assertEquals($tech->id, $op->technician_id);
        $this->assertNotNull($op->completed_at);
        $this->assertNotNull($op->subscription_cycle_id);
        $this->assertStringContainsString('VERIFIED_UNLOCKED', $op->operation_result);
        $this->assertTrue($op->quota_deducted);
        $this->assertFalse($op->quota_reserved);

        $summary = $result['summary'];
        $this->assertEquals(150, $summary['monthly_allowance']);
        $this->assertEquals(1, $summary['successful_unlocks']);
        $this->assertEquals(149, $summary['remaining_unlocks']);
        $this->assertEquals(0, $summary['reserved_unlocks']);
    }

    /**
     * 3. Non-billable operations, failures, automatic retries, duplicates & repeat recovery rules.
     */
    public function test_non_billable_operations_failures_retries_idempotency_and_repeat_recovery_do_not_double_deduct(): void
    {
        [$tenant, , $tech] = $this->createIspTenantWithPlan($this->starterPlan, 'rulesisp');
        $engine = app(RouterUnlockEngineService::class);
        $entitlements = app(RouterUnlockEntitlementService::class);

        // A. All 6 non-billable operation types must NEVER deduct quota
        foreach (RouterUnlockOperation::NON_BILLABLE_OPERATIONS as $idx => $opType) {
            $res = $engine->executeOperation($tenant, [
                'operation_type'       => $opType,
                'idempotency_key'      => "NONBILL-{$idx}",
                'router_serial_number' => 'SN-NONBILL-001',
                'mac_address'          => '11:22:33:44:55:66',
                'hotspot_config'       => ['ssid' => 'Ordinary-Hotspot'],
            ], $tech);

            $this->assertTrue($res['success'], "Non-billable {$opType} should succeed");
            $this->assertFalse($res['operation']->quota_deducted);
        }

        $summary = $entitlements->getTenantUsageSummary($tenant);
        $this->assertEquals(0, $summary['successful_unlocks']);
        $this->assertEquals(150, $summary['remaining_unlocks']);

        // B. Failed unlock attempt releases reservation and does NOT deduct quota
        $failedRes = $engine->executeOperation($tenant, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'FAIL-OP-001',
            'router_serial_number' => 'SN-FAIL-001',
            'mac_address'          => 'AA:11:22:33:44:55',
            'simulate_failure'     => true,
            'max_auto_retries'     => 1,
        ], $tech);

        $this->assertFalse($failedRes['success']);
        $this->assertEquals('RECOVERY_FAILED_QUOTA_RELEASED', $failedRes['code']);
        $this->assertFalse($failedRes['operation']->quota_deducted);
        $this->assertFalse($failedRes['operation']->quota_reserved);

        $summary = $entitlements->getTenantUsageSummary($tenant);
        $this->assertEquals(0, $summary['successful_unlocks']);
        $this->assertEquals(0, $summary['reserved_unlocks']);
        $this->assertEquals(150, $summary['remaining_unlocks']);
        $this->assertEquals(1, $summary['failed_attempts']);
        $this->assertEquals(1, $summary['automatic_retries']);

        // C. Transient failure that succeeds on automatic retry deducts ONLY 1 quota (not 2 or 3)
        $retrySuccess = $engine->executeOperation($tenant, [
            'operation_type'              => RouterUnlockOperation::OP_FIRMWARE_RECOVERY,
            'idempotency_key'             => 'RETRY-SUCCESS-001',
            'router_serial_number'        => 'SN-RETRY-001',
            'mac_address'                 => 'BB:11:22:33:44:55',
            'simulate_transient_failures' => 2,
            'max_auto_retries'            => 2,
        ], $tech);

        $this->assertTrue($retrySuccess['success']);
        $this->assertTrue($retrySuccess['operation']->quota_deducted);
        $this->assertEquals(2, $retrySuccess['operation']->retry_count);

        $summary = $entitlements->getTenantUsageSummary($tenant);
        $this->assertEquals(1, $summary['successful_unlocks']);
        $this->assertEquals(149, $summary['remaining_unlocks']);
        $this->assertEquals(3, $summary['automatic_retries']); // 1 from failed + 2 from transient retry

        // D. Duplicate request with same idempotency key is prevented and does NOT deduct again
        $dupRes = $engine->executeOperation($tenant, [
            'operation_type'       => RouterUnlockOperation::OP_FIRMWARE_RECOVERY,
            'idempotency_key'      => 'RETRY-SUCCESS-001',
            'router_serial_number' => 'SN-RETRY-001',
            'mac_address'          => 'BB:11:22:33:44:55',
        ], $tech);

        $this->assertTrue($dupRes['is_duplicate']);
        $this->assertEquals('DUPLICATE_REQUEST', $dupRes['code']);
        $this->assertEquals(1, $entitlements->getTenantUsageSummary($tenant)['successful_unlocks']);

        // E. Repeat recovery on the SAME router serial in the SAME billing cycle consumes 0 extra quota
        $repeatRes = $engine->executeOperation($tenant, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'REPEAT-RECOVERY-002',
            'router_serial_number' => 'SN-RETRY-001',
            'mac_address'          => 'BB:11:22:33:44:55',
        ], $tech);

        $this->assertTrue($repeatRes['success']);
        $this->assertEquals('UNLOCK_VERIFIED_REPEAT_EXEMPT', $repeatRes['code']);
        $this->assertTrue($repeatRes['operation']->repeat_recovery_exempt);
        $this->assertFalse($repeatRes['operation']->quota_deducted);
        $this->assertEquals(1, $entitlements->getTenantUsageSummary($tenant)['successful_unlocks']);
        $this->assertEquals(149, $entitlements->getTenantUsageSummary($tenant)['remaining_unlocks']);
    }

    /**
     * 4. Atomic quota reservation prevents concurrent technician jobs from exceeding the ISP's allowance.
     */
    public function test_atomic_reservation_prevents_concurrent_requests_from_exceeding_allowance(): void
    {
        [$tenant, , $tech] = $this->createIspTenantWithPlan($this->starterPlan, 'concurrentisp');
        $entitlements = app(RouterUnlockEntitlementService::class);

        $cycle = $entitlements->resolveCurrentCycle($tenant);
        // Set cycle to 149/150 used -> only 1 unlock slot remaining
        $cycle->update(['successful_unlocks_count' => 149]);

        // Technician 1 atomically reserves the final remaining slot (in-flight, not yet committed)
        $res1 = $entitlements->reserveQuotaAtomically($tenant, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'CONC-1',
            'router_serial_number' => 'SN-CONC-1',
        ], $tech);

        $this->assertTrue($res1['allowed']);
        $this->assertEquals('RESERVED', $res1['code']);
        $this->assertEquals(1, $cycle->fresh()->reserved_count);
        $this->assertEquals(0, $cycle->fresh()->remaining_unlocks);

        // Technician 2 concurrently attempts to reserve a slot while Tech 1 is still executing -> MUST BE BLOCKED
        $res2 = $entitlements->reserveQuotaAtomically($tenant, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'CONC-2',
            'router_serial_number' => 'SN-CONC-2',
        ], $tech);

        $this->assertFalse($res2['allowed']);
        $this->assertEquals('QUOTA_EXHAUSTED', $res2['code']);

        // If Technician 1's recovery fails, reservation is released -> slot becomes available again!
        $entitlements->releaseReservation($res1['operation'], 'Simulated router disconnect');
        $this->assertEquals(0, $cycle->fresh()->reserved_count);
        $this->assertEquals(1, $cycle->fresh()->remaining_unlocks);

        // Now Technician 3 can reserve & commit the final slot cleanly
        $res3 = $entitlements->reserveQuotaAtomically($tenant, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'CONC-3',
            'router_serial_number' => 'SN-CONC-3',
        ], $tech);
        $this->assertTrue($res3['allowed']);

        $entitlements->commitReservation($res3['operation'], 'VERIFIED_UNLOCKED');
        $cycle->refresh();
        $this->assertEquals(150, $cycle->successful_unlocks_count);
        $this->assertEquals(0, $cycle->reserved_count);
        $this->assertEquals(0, $cycle->remaining_unlocks);
        $this->assertNotNull($cycle->exhausted_at);
    }

    /**
     * 5. Quota exhaustion disables billable unlocks, shows 0 remaining, offers subscription upgrade,
     *    never requests KSh 100/150, and still allows ordinary hotspot SSID & management ops.
     */
    public function test_quota_exhaustion_blocks_unlocks_but_allows_ordinary_management_and_hotspot_config(): void
    {
        [$tenant, $admin] = $this->createIspTenantWithPlan($this->starterPlan, 'exhaustedisp');
        $entitlements = app(RouterUnlockEntitlementService::class);

        $cycle = $entitlements->resolveCurrentCycle($tenant);
        $cycle->update([
            'successful_unlocks_count' => 150,
            'exhausted_at'             => Carbon::now(),
        ]);

        // Billable unlock via JSON endpoint must be rejected with 429 QUOTA_EXHAUSTED
        $blocked = $this->actingAs($admin)->postJson(route('router-unlock.execute'), [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'EXH-BLOCK-1',
            'router_serial_number' => 'SN-EXH-001',
        ]);

        $blocked->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'QUOTA_EXHAUSTED')
            ->assertJsonPath('summary.remaining_unlocks', 0)
            ->assertJsonPath('summary.is_exhausted', true);

        // Ordinary hotspot SSID change MUST STILL SUCCEED even while unlock quota is 0!
        $hotspotOk = $this->actingAs($admin)->postJson(route('router-unlock.execute'), [
            'operation_type'       => RouterUnlockOperation::OP_HOTSPOT_SSID_CHANGE,
            'idempotency_key'      => 'EXH-SSID-1',
            'router_serial_number' => 'SN-EXH-001',
            'hotspot_ssid'         => 'Smartoh-Guest-WiFi',
        ]);

        $hotspotOk->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 'NON_BILLABLE_COMPLETED');

        // Dashboard & Workbench render quota-exhausted notice + upgrade offer, zero KSh 100/150 prompts
        $page = $this->actingAs($admin)->get(route('router-unlock.index'));
        $page->assertOk();
        $page->assertSee('Monthly Router Unlock Allowance Exhausted (0 Remaining)');
        $page->assertSee('Upgrade Subscription Tier');
        $page->assertDontSee('KSh 100');
        $page->assertDontSee('KSh 150');
    }

    /**
     * 6. Billing-cycle reset follows ISP's exact subscription cycle (not unrelated calendar month)
     *    with ZERO carry-forward of unused quota, and handles renewals, upgrades, downgrades, cancellations.
     */
    public function test_subscription_aligned_cycle_reset_no_carryover_and_lifecycle_transitions(): void
    {
        // ISP starts billing cycle on the 14th (mid-month), NOT the 1st of a calendar month
        $cycle1Start = Carbon::create(2026, 10, 14, 9, 0, 0);
        $cycle1End   = Carbon::create(2026, 11, 14, 9, 0, 0);

        [$tenant, , $tech, $sub] = $this->createIspTenantWithPlan(
            $this->starterPlan,
            'lifecycleisp',
            SaasSubscription::STATUS_ACTIVE_PAID,
            $cycle1Start,
            $cycle1End
        );

        $entitlements = app(RouterUnlockEntitlementService::class);
        $lifecycle = app(SubscriptionLifecycleService::class);
        $engine = app(RouterUnlockEngineService::class);

        // Inside cycle 1 (e.g. Nov 1 — calendar month changed, but ISP billing cycle is STILL Oct 14 -> Nov 14!)
        Carbon::setTestNow(Carbon::create(2026, 11, 1, 12, 0, 0));
        $cycle1 = $entitlements->resolveCurrentCycle($tenant);
        $this->assertEquals('SUB-' . $sub->id . '-20261014-20261114', $cycle1->cycle_key);

        // Use 40 unlocks in cycle 1 (110 unused)
        $cycle1->update(['successful_unlocks_count' => 40]);

        // Calendar month rolls from Oct -> Nov (still before Nov 14): MUST NOT reset on Nov 1!
        Carbon::setTestNow(Carbon::create(2026, 11, 5, 12, 0, 0));
        $stillCycle1 = $entitlements->resolveCurrentCycle($tenant);
        $this->assertEquals($cycle1->id, $stillCycle1->id);
        $this->assertEquals(40, $stillCycle1->successful_unlocks_count);

        // Renewal happens on Nov 14 -> opens new billing cycle Nov 14 -> Dec 14 with 150 allowance & 0 used (NO carryover of 110!)
        Carbon::setTestNow(Carbon::create(2026, 11, 14, 10, 0, 0));
        $lifecycle->recordPaymentAndActivate($sub, 5000.00, 'MPESA-REN-001', 'mpesa');

        $cycle2 = $entitlements->resolveCurrentCycle($tenant);
        $this->assertNotEquals($cycle1->id, $cycle2->id);
        $this->assertEquals(RouterUnlockCycle::STATUS_CLOSED, $cycle1->fresh()->status);
        $this->assertEquals(150, $cycle2->effective_allowance); // Strictly 150, NOT 150 + 110!
        $this->assertEquals(0, $cycle2->successful_unlocks_count);

        // Mid-cycle Upgrade Starter (150) -> Pro (350): allowance immediately expands to 350!
        $cycle2->update(['successful_unlocks_count' => 150, 'exhausted_at' => Carbon::now()]);
        $this->assertTrue($cycle2->fresh()->isExhausted());

        $req = $lifecycle->submitPlanChangeRequest($tenant, $this->proPlan, $tech, [
            'billing_interval' => 'monthly',
            'remaining_days'   => 20,
            'total_cycle_days' => 30,
            'pay_now'          => true,
        ]);
        $this->assertEquals('completed', $req->status);

        $afterUpgrade = $entitlements->getTenantUsageSummary($tenant);
        $this->assertEquals(350, $afterUpgrade['monthly_allowance']);
        $this->assertEquals(150, $afterUpgrade['successful_unlocks']);
        $this->assertEquals(200, $afterUpgrade['remaining_unlocks']);
        $this->assertFalse($afterUpgrade['is_exhausted']);

        // Failed renewal (PAST_DUE) or cancellation MUST block new router unlocks immediately
        $sub->fresh()->update(['status' => SaasSubscription::STATUS_PAST_DUE]);
        $pastDueRes = $engine->executeOperation($tenant->fresh(), [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'PAST-DUE-1',
            'router_serial_number' => 'SN-PASTDUE-1',
        ], $tech);

        $this->assertFalse($pastDueRes['success']);
        $this->assertEquals('SUBSCRIPTION_INELIGIBLE', $pastDueRes['code']);

        // Cancellation blocks unlocks; reactivation restores access
        $sub->fresh()->update(['status' => SaasSubscription::STATUS_CANCELLED]);
        $cancelRes = $engine->executeOperation($tenant->fresh(), [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'CANCEL-1',
            'router_serial_number' => 'SN-CANCEL-1',
        ], $tech);
        $this->assertFalse($cancelRes['success']);

        $lifecycle->reinstateTenant($tenant->fresh(), $this->superAdmin);
        $reactivatedRes = $engine->executeOperation($tenant->fresh(), [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'REACTIVATE-1',
            'router_serial_number' => 'SN-REACT-1',
        ], $tech);
        $this->assertTrue($reactivatedRes['success']);

        Carbon::setTestNow();
    }

    /**
     * 7. ISP Dashboard Widget renders all 9 required metrics, CSV exports work, and tenant isolation is strict.
     */
    public function test_isp_dashboard_widget_csv_exports_and_strict_tenant_isolation(): void
    {
        [$tenantA, $adminA, $techA] = $this->createIspTenantWithPlan($this->proPlan, 'tenanta');
        [$tenantB, $adminB, $techB] = $this->createIspTenantWithPlan($this->starterPlan, 'tenantb');

        $engine = app(RouterUnlockEngineService::class);
        $engine->executeOperation($tenantA, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'TA-OP-1',
            'router_serial_number' => 'SN-TENANT-A-ONLY',
        ], $techA);

        $engine->executeOperation($tenantB, [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'TB-OP-1',
            'router_serial_number' => 'SN-TENANT-B-SECRET',
        ], $techB);

        // Tenant A dashboard shows Router Unlock Subscription Usage widget with all metrics
        $dashRes = $this->actingAs($adminA)->get(route('dashboard'));
        $dashRes->assertOk();
        $dashRes->assertSee('Router Unlock Subscription Usage');
        $dashRes->assertSee('Pro Growth ISP');
        $dashRes->assertSee('Monthly Allowance');
        $dashRes->assertSee('Successful Unlocks');
        $dashRes->assertSee('Remaining Unlocks');
        $dashRes->assertSee('Failed / Auto Retries');
        $dashRes->assertSee('Current Billing Cycle:');
        $dashRes->assertSee('Next Quota Reset Date:');

        // Tenant A workbench sees ONLY Tenant A's serial, NEVER Tenant B's
        $wbRes = $this->actingAs($adminA)->get(route('router-unlock.index'));
        $wbRes->assertOk();
        $wbRes->assertSee('SN-TENANT-A-ONLY');
        $wbRes->assertDontSee('SN-TENANT-B-SECRET');

        // CSV exports are strictly tenant-isolated
        $opsCsv = $this->actingAs($adminA)->get(route('router-unlock.export.operations'));
        $opsCsv->assertOk();
        $this->assertStringContainsString('SN-TENANT-A-ONLY', $opsCsv->getContent());
        $this->assertStringNotContainsString('SN-TENANT-B-SECRET', $opsCsv->getContent());

        $cyclesCsv = $this->actingAs($adminA)->get(route('router-unlock.export.cycles'));
        $cyclesCsv->assertOk();
        $this->assertStringContainsString('Pro Growth ISP', $cyclesCsv->getContent());

        // Cross-tenant parameter tampering returns 403
        $tamper = $this->actingAs($adminA)->get(route('router-unlock.index', ['tenant_id' => $tenantB->id]));
        $tamper->assertStatus(403);
    }

    /**
     * 8. Super Admin Router Unlock Entitlements Control Center:
     *    configure plan limits, grant temporary allowance, adjust tenant limit, mandatory audit trail, RBAC guard.
     */
    public function test_super_admin_can_configure_plan_limits_grant_temporary_allowance_and_audit_changes(): void
    {
        [$tenant, $ispAdmin] = $this->createIspTenantWithPlan($this->starterPlan, 'superctrlisp');
        $entitlements = app(RouterUnlockEntitlementService::class);

        // ISP Admin is strictly forbidden (403) from Super Admin entitlement routes
        $this->actingAs($ispAdmin)
            ->get(route('platform.subscriptions.unlock-entitlements'))
            ->assertStatus(403);

        // Super Admin loads Router Unlock Entitlements Control Center
        $this->actingAs($this->superAdmin)
            ->get(route('platform.subscriptions.unlock-entitlements'))
            ->assertOk()
            ->assertSee('Router Unlock Entitlements Control Center')
            ->assertSee('Starter ISP')
            ->assertSee('Pro Growth ISP')
            ->assertSee('Enterprise Tier-2 Core');

        // 1. Missing reason MUST be rejected by validation
        $this->actingAs($this->superAdmin)
            ->post(route('platform.subscriptions.unlock-entitlements.plan-limit', $this->starterPlan), [
                'monthly_router_unlocks' => 200,
                'reason'                 => '',
            ])
            ->assertSessionHasErrors('reason');

        // 2. Super Admin updates Starter plan default from 150 -> 180 with mandatory reason
        $this->actingAs($this->superAdmin)
            ->post(route('platform.subscriptions.unlock-entitlements.plan-limit', $this->starterPlan), [
                'monthly_router_unlocks' => 180,
                'reason'                 => 'Promotional Q4 starter router unlock allowance increase',
            ])
            ->assertRedirect();

        $this->assertEquals(180, $this->starterPlan->fresh()->resolvedMonthlyRouterUnlocks());
        $this->assertEquals(180, $entitlements->getTenantUsageSummary($tenant)['monthly_allowance']);

        // 3. Super Admin grants +45 temporary allowance to specific ISP with mandatory reason
        $this->actingAs($this->superAdmin)
            ->post(route('platform.subscriptions.unlock-entitlements.grant-temp', $tenant), [
                'bonus_amount' => 45,
                'reason'       => 'Regional fiber migration temporary burst allowance',
            ])
            ->assertRedirect();

        $afterBonus = $entitlements->getTenantUsageSummary($tenant);
        $this->assertEquals(225, $afterBonus['monthly_allowance']); // 180 + 45
        $this->assertEquals(45, $afterBonus['bonus_allowance']);

        // 4. Super Admin adjusts ISP custom limit override to 500
        $this->actingAs($this->superAdmin)
            ->post(route('platform.subscriptions.unlock-entitlements.adjust-limit', $tenant), [
                'custom_limit'          => 500,
                'persist_across_cycles' => 1,
                'reason'                => 'Custom negotiated SLA contract for regional ISP',
            ])
            ->assertRedirect();

        $afterOverride = $entitlements->getTenantUsageSummary($tenant);
        $this->assertEquals(545, $afterOverride['monthly_allowance']); // 500 override + 45 cycle bonus

        // 5. Verify every manual adjustment recorded admin identity, reason, timestamp & immutable AuditLog
        $adjustments = RouterUnlockQuotaAdjustment::orderBy('id')->get();
        $this->assertCount(3, $adjustments);

        foreach ($adjustments as $adj) {
            $this->assertEquals($this->superAdmin->id, $adj->admin_user_id);
            $this->assertEquals('Platform Super Admin', $adj->admin_name);
            $this->assertNotEmpty($adj->reason);
            $this->assertNotNull($adj->created_at);
        }

        $this->assertGreaterThanOrEqual(3, AuditLog::whereIn('event', [
            'ROUTER_UNLOCK_PLAN_LIMIT_UPDATED',
            'ROUTER_UNLOCK_TEMP_ALLOWANCE_GRANTED',
            'ROUTER_UNLOCK_TENANT_LIMIT_ADJUSTED',
        ])->count());

        // 6. Audit CSV export works for Super Admin
        $auditCsv = $this->actingAs($this->superAdmin)
            ->get(route('platform.subscriptions.unlock-entitlements.export-audit'));
        $auditCsv->assertOk();
        $this->assertStringContainsString('Platform Super Admin', $auditCsv->getContent());
        $this->assertStringContainsString('Regional fiber migration temporary burst allowance', $auditCsv->getContent());
    }

    /**
     * 9. Telnet recovery protocol is available, uses hardcoded 'Smartoh@Tech' on backend, and masks it with dots in UI/responses.
     */
    public function test_telnet_recovery_protocol_uses_hardcoded_smartoh_tech_credential(): void
    {
        [$tenant, $admin] = $this->createIspTenantWithPlan($this->starterPlan, 'telnetisp');

        $this->assertEquals('Smartoh@Tech', \App\Services\RouterUnlock\RouterRecoveryExecutor::HARDCODED_TELNET_CREDENTIAL);

        // UI renders Telnet Recovery option with dot-masked password and never exposes plaintext password
        $page = $this->actingAs($admin)->get(route('router-unlock.index'));
        $page->assertOk();
        $page->assertSee('Telnet Recovery');
        $page->assertSee('••••••••••••');
        $page->assertDontSee('Smartoh@Tech');

        // Executing unlock over telnet succeeds, enforces hardcoded credential internally, and returns masked dots + hash
        $res = $this->actingAs($admin)->postJson(route('router-unlock.execute'), [
            'operation_type'       => RouterUnlockOperation::OP_ROUTER_UNLOCK,
            'idempotency_key'      => 'TELNET-OP-001',
            'router_serial_number' => 'SN-TELNET-001',
            'recovery_protocol'    => 'telnet',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('operation.recovery_protocol', 'telnet')
            ->assertJsonPath('operation.device_snapshot.telnet_credential_masked', '••••••••••••')
            ->assertJsonPath('operation.device_snapshot.telnet_credential_hash', hash('sha256', 'Smartoh@Tech'))
            ->assertJsonPath('operation.device_snapshot.telnet_port', 23);

        $this->assertStringContainsString('TELNET (••••••••••••)', $res->json('operation.operation_result'));
        $this->assertStringNotContainsString('Smartoh@Tech', $res->getContent());
    }
}
