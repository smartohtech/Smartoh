<?php

namespace App\Services\RouterUnlock;

use App\Models\AuditLog;
use App\Models\RouterUnlockCycle;
use App\Models\RouterUnlockOperation;
use App\Models\RouterUnlockQuotaAdjustment;
use App\Models\SaasPlan;
use App\Models\SaasSubscription;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RouterUnlockEntitlementService
{
    /**
     * Evaluate whether a tenant currently has an active, eligible Smartoh subscription
     * for Router Unlock operations.
     */
    public function evaluateSubscriptionEligibility(Tenant $tenant, ?Carbon $asOf = null): array
    {
        $now = $asOf ? $asOf->copy() : Carbon::now();

        if ($tenant->status !== 'active') {
            return [
                'eligible'     => false,
                'code'         => 'TENANT_INACTIVE',
                'reason'       => "ISP tenant workspace is currently {$tenant->status}. Router unlocking requires an active subscription.",
                'subscription' => $tenant->activeSubscription()->with(['plan', 'planVersion'])->first(),
            ];
        }

        $subscription = $tenant->activeSubscription()->with(['plan.currentVersion', 'planVersion'])->first();

        if (!$subscription) {
            return [
                'eligible'     => false,
                'code'         => 'NO_SUBSCRIPTION',
                'reason'       => 'No active Smartoh ISP subscription found for this tenant.',
                'subscription' => null,
            ];
        }

        if (!$subscription->isOperational()) {
            return [
                'eligible'     => false,
                'code'         => 'SUBSCRIPTION_INELIGIBLE',
                'reason'       => "Subscription status is {$subscription->status}. Renew or reactivate your Smartoh subscription to resume router unlocking.",
                'subscription' => $subscription,
            ];
        }

        // Verify current billing/trial/grace period has not lapsed
        if ($subscription->isTrial() && $subscription->trial_ends_at && $now->greaterThanOrEqualTo($subscription->trial_ends_at)) {
            return [
                'eligible'     => false,
                'code'         => 'TRIAL_LAPSED',
                'reason'       => 'Your free trial window has ended. Activate a paid Smartoh subscription to continue router unlocking.',
                'subscription' => $subscription,
            ];
        }

        if ($subscription->status === SaasSubscription::STATUS_GRACE_PERIOD
            && $subscription->grace_period_ends_at
            && $now->greaterThanOrEqualTo($subscription->grace_period_ends_at)) {
            return [
                'eligible'     => false,
                'code'         => 'GRACE_LAPSED',
                'reason'       => 'Your subscription grace period has elapsed. Complete subscription renewal to restore router unlocking.',
                'subscription' => $subscription,
            ];
        }

        if ($subscription->status === SaasSubscription::STATUS_ACTIVE_PAID
            && $subscription->current_period_end
            && $now->greaterThanOrEqualTo($subscription->current_period_end)) {
            return [
                'eligible'     => false,
                'code'         => 'RENEWAL_REQUIRED',
                'reason'       => 'Current subscription billing cycle has ended and renewal has not yet been confirmed.',
                'subscription' => $subscription,
            ];
        }

        return [
            'eligible'     => true,
            'code'         => 'ELIGIBLE',
            'reason'       => 'Subscription active and eligible for included router unlock allowance.',
            'subscription' => $subscription,
        ];
    }

    /**
     * Compute the exact subscription-aligned billing cycle window [start, end, cycle_key]
     * anchored strictly to the ISP's subscription dates (never an unrelated calendar month).
     */
    public function resolveCycleWindow(SaasSubscription $subscription, ?Carbon $asOf = null): array
    {
        $now = $asOf ? $asOf->copy() : Carbon::now();

        $anchorStart = $subscription->current_period_start
            ?? $subscription->trial_started_at
            ?? $subscription->created_at
            ?? $now->copy();

        $anchorEnd = $subscription->current_period_end
            ?? $subscription->trial_ends_at
            ?? ($subscription->billing_interval === 'annually'
                ? $anchorStart->copy()->addYear()
                : $anchorStart->copy()->addMonth());

        $periodStart = $anchorStart->copy();
        $periodEnd = $anchorEnd->copy();

        // For annual subscriptions, divide the contract into subscription-anchored monthly allowance cycles
        // anchored to the subscription start day-of-month (NOT calendar month 1st).
        if ($subscription->billing_interval === 'annually' && $anchorStart->diffInDays($anchorEnd) > 45) {
            $sliceStart = $anchorStart->copy();
            $sliceEnd = $sliceStart->copy()->addMonthNoOverflow();

            while ($sliceEnd->lessThanOrEqualTo($now) && $sliceEnd->lessThan($anchorEnd)) {
                $sliceStart = $sliceEnd->copy();
                $sliceEnd = $sliceStart->copy()->addMonthNoOverflow();
            }

            if ($sliceEnd->greaterThan($anchorEnd)) {
                $sliceEnd = $anchorEnd->copy();
            }

            $periodStart = $sliceStart;
            $periodEnd = $sliceEnd;
        }

        $cycleKey = sprintf(
            'SUB-%d-%s-%s',
            $subscription->id,
            $periodStart->format('Ymd'),
            $periodEnd->format('Ymd')
        );

        return [
            'cycle_key'    => $cycleKey,
            'period_start' => $periodStart,
            'period_end'   => $periodEnd,
        ];
    }

    /**
     * Resolve or initialize the active RouterUnlockCycle for the tenant's current subscription billing cycle.
     * Automatically closes expired/prior cycles with ZERO carry-forward of unused quota.
     */
    public function resolveCurrentCycle(Tenant $tenant, ?Carbon $asOf = null): ?RouterUnlockCycle
    {
        $subscription = $tenant->activeSubscription()->with(['plan.currentVersion', 'planVersion'])->first();
        if (!$subscription) {
            return null;
        }

        $window = $this->resolveCycleWindow($subscription, $asOf);
        $baseAllowance = $subscription->resolvedMonthlyRouterUnlockAllowance();
        $now = $asOf ? $asOf->copy() : Carbon::now();

        return DB::transaction(function () use ($tenant, $subscription, $window, $baseAllowance, $now) {
            // Close any older active cycles for this tenant (strictly NO carry-forward of unused allowances)
            RouterUnlockCycle::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
                ->where(function ($q) use ($subscription, $window) {
                    $q->where('subscription_id', '!=', $subscription->id)
                      ->orWhere('cycle_key', '!=', $window['cycle_key']);
                })
                ->update([
                    'status'         => RouterUnlockCycle::STATUS_CLOSED,
                    'reserved_count' => 0,
                    'reset_at'       => $now,
                ]);

            $cycle = RouterUnlockCycle::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('subscription_id', $subscription->id)
                ->where('cycle_key', $window['cycle_key'])
                ->first();

            $targetStatus = match ($subscription->status) {
                SaasSubscription::STATUS_SUSPENDED => RouterUnlockCycle::STATUS_SUSPENDED,
                SaasSubscription::STATUS_CANCELLED => RouterUnlockCycle::STATUS_CANCELLED,
                default                            => RouterUnlockCycle::STATUS_ACTIVE,
            };

            if (!$cycle) {
                $cycle = RouterUnlockCycle::withoutGlobalScopes()->create([
                    'tenant_id'                => $tenant->id,
                    'subscription_id'          => $subscription->id,
                    'saas_plan_id'             => $subscription->saas_plan_id,
                    'cycle_key'                => $window['cycle_key'],
                    'period_start'             => $window['period_start'],
                    'period_end'               => $window['period_end'],
                    'status'                   => $targetStatus,
                    'base_allowance'           => $baseAllowance,
                    'custom_limit_override'    => null,
                    'bonus_allowance'          => 0,
                    'reserved_count'           => 0,
                    'successful_unlocks_count' => 0,
                    'failed_attempts_count'    => 0,
                    'automatic_retries_count'  => 0,
                    'non_billable_ops_count'   => 0,
                ]);
            } else {
                $updates = [];
                if ($cycle->saas_plan_id !== $subscription->saas_plan_id) {
                    $updates['saas_plan_id'] = $subscription->saas_plan_id;
                }
                if ($cycle->base_allowance !== $baseAllowance) {
                    $updates['base_allowance'] = $baseAllowance;
                }
                if ($cycle->status !== $targetStatus && $cycle->status !== RouterUnlockCycle::STATUS_CLOSED) {
                    $updates['status'] = $targetStatus;
                }
                if (!empty($updates)) {
                    $cycle->update($updates);
                    $cycle->refresh();
                    if ($cycle->remaining_unlocks > 0 && $cycle->exhausted_at !== null) {
                        $cycle->update(['exhausted_at' => null]);
                    }
                }
            }

            return $cycle;
        });
    }

    /**
     * Synchronize entitlement cycles whenever a subscription lifecycle transition occurs:
     * renewal, upgrade, downgrade, cancellation, suspension, reactivation, or trial start.
     */
    public function syncCycleOnSubscriptionEvent(SaasSubscription $subscription, string $event): ?RouterUnlockCycle
    {
        $tenant = $subscription->tenant;
        if (!$tenant) {
            return null;
        }

        $subscription->loadMissing(['plan.currentVersion', 'planVersion']);

        if (in_array($event, ['cancelled', 'suspended'], true)) {
            $newStatus = $event === 'cancelled'
                ? RouterUnlockCycle::STATUS_CANCELLED
                : RouterUnlockCycle::STATUS_SUSPENDED;

            RouterUnlockCycle::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
                ->update(['status' => $newStatus, 'reserved_count' => 0]);

            return RouterUnlockCycle::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->latest('id')
                ->first();
        }

        // For renewals, upgrades, downgrades, reactivations, and trial starts:
        $cycle = $this->resolveCurrentCycle($tenant);
        if (!$cycle) {
            return null;
        }

        if (in_array($event, ['upgraded', 'downgraded', 'reactivated', 'renewed'], true)) {
            $newBase = $subscription->resolvedMonthlyRouterUnlockAllowance();
            $updates = [
                'saas_plan_id'   => $subscription->saas_plan_id,
                'base_allowance' => $newBase,
                'status'         => RouterUnlockCycle::STATUS_ACTIVE,
            ];

            // Clear stale exhaustion timestamp if upgrade/reactivation/renewal restored remaining quota
            $effectiveAfter = max(0, ($cycle->custom_limit_override ?? $newBase) + $cycle->bonus_allowance);
            if ($effectiveAfter > $cycle->successful_unlocks_count) {
                $updates['exhausted_at'] = null;
            } elseif ($effectiveAfter <= $cycle->successful_unlocks_count && !$cycle->exhausted_at) {
                $updates['exhausted_at'] = Carbon::now();
            }

            $cycle->update($updates);
            $cycle->refresh();
        }

        return $cycle;
    }

    /**
     * Check whether the given router device qualifies for the Repeat Recovery Policy
     * (already successfully unlocked with a quota deduction in the current billing cycle).
     */
    public function isRepeatRecoveryExempt(
        int $tenantId,
        int $cycleId,
        ?string $serialNumber,
        ?string $macAddress,
        ?int $routerDeviceId = null,
        string $routerDeviceType = 'device'
    ): ?RouterUnlockOperation {
        $normalizedSerial = $serialNumber ? strtoupper(trim($serialNumber)) : null;
        $normalizedMac = $macAddress ? strtoupper(trim($macAddress)) : null;

        if (!$normalizedSerial && !$normalizedMac && !$routerDeviceId) {
            return null;
        }

        return RouterUnlockOperation::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('subscription_cycle_id', $cycleId)
            ->where('status', RouterUnlockOperation::STATUS_SUCCEEDED)
            ->where('quota_deducted', true)
            ->where(function ($q) use ($normalizedSerial, $normalizedMac, $routerDeviceId, $routerDeviceType) {
                if ($normalizedSerial) {
                    $q->orWhere('router_serial_number', $normalizedSerial);
                }
                if ($normalizedMac) {
                    $q->orWhere('mac_address', $normalizedMac);
                }
                if ($routerDeviceId) {
                    $q->orWhere(function ($sub) use ($routerDeviceId, $routerDeviceType) {
                        $sub->where('router_device_id', $routerDeviceId)
                            ->where('router_device_type', $routerDeviceType);
                    });
                }
            })
            ->latest('id')
            ->first();
    }

    /**
     * Atomically validate eligibility, enforce idempotency, check repeat-recovery policy,
     * and reserve 1 unlock slot inside a locked database transaction so concurrent requests
     * can NEVER exceed the ISP's monthly allowance.
     */
    public function reserveQuotaAtomically(Tenant $tenant, array $payload, ?User $technician = null): array
    {
        $operationType = (string) ($payload['operation_type'] ?? RouterUnlockOperation::OP_ROUTER_UNLOCK);
        $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            $idempotencyKey = 'AUTO-' . Str::uuid()->toString();
        }

        $serial = isset($payload['router_serial_number']) && trim((string) $payload['router_serial_number']) !== ''
            ? strtoupper(trim((string) $payload['router_serial_number']))
            : null;
        $mac = isset($payload['mac_address']) && trim((string) $payload['mac_address']) !== ''
            ? strtoupper(trim((string) $payload['mac_address']))
            : null;
        $routerDeviceId = !empty($payload['router_device_id']) ? (int) $payload['router_device_id'] : null;
        $routerDeviceType = (string) ($payload['router_device_type'] ?? 'device');
        $isAutomaticRetry = !empty($payload['is_automatic_retry']);
        $parentOperationId = !empty($payload['parent_operation_id']) ? (int) $payload['parent_operation_id'] : null;

        // Ensure current cycle record exists before locking
        $initialCycle = $this->resolveCurrentCycle($tenant);

        return DB::transaction(function () use (
            $tenant,
            $payload,
            $technician,
            $operationType,
            $idempotencyKey,
            $serial,
            $mac,
            $routerDeviceId,
            $routerDeviceType,
            $isAutomaticRetry,
            $parentOperationId,
            $initialCycle
        ) {
            // 0. Idempotency check FIRST (prevents duplicate quota reservations/deductions)
            $existing = RouterUnlockOperation::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return [
                    'allowed'      => false,
                    'is_duplicate' => true,
                    'code'         => 'DUPLICATE_REQUEST',
                    'message'      => "Duplicate request prevented by idempotency key ({$idempotencyKey}). Returning original operation {$existing->operation_id}.",
                    'operation'    => $existing,
                    'cycle'        => $existing->cycle,
                ];
            }

            // 1. Verify active eligible subscription
            $eligibility = $this->evaluateSubscriptionEligibility($tenant);
            /** @var SaasSubscription|null $subscription */
            $subscription = $eligibility['subscription'];

            if (!$eligibility['eligible'] || !$subscription || !$initialCycle) {
                $blockedOp = RouterUnlockOperation::withoutGlobalScopes()->create([
                    'operation_id'          => $this->generateOperationId(),
                    'idempotency_key'       => $idempotencyKey,
                    'tenant_id'             => $tenant->id,
                    'subscription_id'       => $subscription?->id,
                    'subscription_cycle_id' => $initialCycle?->id,
                    'router_device_id'      => $routerDeviceId,
                    'router_device_type'    => $routerDeviceType,
                    'router_serial_number'  => $serial,
                    'mac_address'           => $mac,
                    'manufacturer'          => $payload['manufacturer'] ?? null,
                    'model'                 => $payload['model'] ?? null,
                    'operation_type'        => $operationType,
                    'technician_id'         => $technician?->id,
                    'technician_name'       => $technician?->name ?? 'System',
                    'parent_operation_id'   => $parentOperationId,
                    'is_automatic_retry'    => $isAutomaticRetry,
                    'quota_eligible'        => RouterUnlockOperation::isBillableType($operationType),
                    'quota_reserved'        => false,
                    'quota_deducted'        => false,
                    'status'                => RouterUnlockOperation::STATUS_BLOCKED_SUBSCRIPTION_INACTIVE,
                    'operation_result'      => $eligibility['code'],
                    'failure_reason'        => $eligibility['reason'],
                    'recovery_protocol'     => $payload['recovery_protocol'] ?? 'tr069',
                    'hotspot_config'        => $payload['hotspot_config'] ?? null,
                    'completed_at'          => Carbon::now(),
                ]);

                return [
                    'allowed'      => false,
                    'is_duplicate' => false,
                    'code'         => $eligibility['code'],
                    'message'      => $eligibility['reason'],
                    'operation'    => $blockedOp,
                    'cycle'        => $initialCycle,
                ];
            }

            // 2. Acquire row-level lock on current billing cycle for strict concurrency safety
            $cycle = RouterUnlockCycle::withoutGlobalScopes()
                ->where('id', $initialCycle->id)
                ->lockForUpdate()
                ->firstOrFail();

            // 3. Check if operation is NON-BILLABLE (discovery, identification, compatibility, preview, SSID change, routine provisioning)
            $isBillable = RouterUnlockOperation::isBillableType($operationType);
            if (!$isBillable) {
                $op = RouterUnlockOperation::withoutGlobalScopes()->create([
                    'operation_id'          => $this->generateOperationId(),
                    'idempotency_key'       => $idempotencyKey,
                    'tenant_id'             => $tenant->id,
                    'subscription_id'       => $subscription->id,
                    'subscription_cycle_id' => $cycle->id,
                    'router_device_id'      => $routerDeviceId,
                    'router_device_type'    => $routerDeviceType,
                    'router_serial_number'  => $serial,
                    'mac_address'           => $mac,
                    'manufacturer'          => $payload['manufacturer'] ?? null,
                    'model'                 => $payload['model'] ?? null,
                    'operation_type'        => $operationType,
                    'technician_id'         => $technician?->id,
                    'technician_name'       => $technician?->name ?? 'System',
                    'parent_operation_id'   => $parentOperationId,
                    'is_automatic_retry'    => false,
                    'quota_eligible'        => false,
                    'quota_reserved'        => false,
                    'quota_deducted'        => false,
                    'status'                => RouterUnlockOperation::STATUS_EXECUTING,
                    'recovery_protocol'     => $payload['recovery_protocol'] ?? 'tr069',
                    'hotspot_config'        => $payload['hotspot_config'] ?? null,
                ]);

                return [
                    'allowed'      => true,
                    'is_duplicate' => false,
                    'code'         => 'NON_BILLABLE_ALLOWED',
                    'message'      => 'Non-billable router operation authorized without consuming unlock quota.',
                    'operation'    => $op,
                    'cycle'        => $cycle,
                ];
            }

            // 4. Repeat Recovery Policy Check (same device in current cycle does not consume multiple allowances)
            $priorUnlock = $this->isRepeatRecoveryExempt(
                $tenant->id,
                $cycle->id,
                $serial,
                $mac,
                $routerDeviceId,
                $routerDeviceType
            );

            if ($priorUnlock) {
                if ($isAutomaticRetry) {
                    $cycle->increment('automatic_retries_count');
                }

                $op = RouterUnlockOperation::withoutGlobalScopes()->create([
                    'operation_id'           => $this->generateOperationId(),
                    'idempotency_key'        => $idempotencyKey,
                    'tenant_id'              => $tenant->id,
                    'subscription_id'        => $subscription->id,
                    'subscription_cycle_id'  => $cycle->id,
                    'router_device_id'       => $routerDeviceId,
                    'router_device_type'     => $routerDeviceType,
                    'router_serial_number'   => $serial,
                    'mac_address'            => $mac,
                    'manufacturer'           => $payload['manufacturer'] ?? null,
                    'model'                  => $payload['model'] ?? null,
                    'operation_type'         => $operationType,
                    'technician_id'          => $technician?->id,
                    'technician_name'        => $technician?->name ?? 'System',
                    'parent_operation_id'    => $parentOperationId,
                    'is_automatic_retry'     => $isAutomaticRetry,
                    'quota_eligible'         => true,
                    'quota_reserved'         => false,
                    'quota_deducted'         => false,
                    'repeat_recovery_exempt' => true,
                    'exemption_reason'       => "Repeat recovery policy: device already unlocked in current billing cycle via {$priorUnlock->operation_id}. No additional allowance deducted.",
                    'status'                 => RouterUnlockOperation::STATUS_EXECUTING,
                    'recovery_protocol'      => $payload['recovery_protocol'] ?? 'tr069',
                    'hotspot_config'         => $payload['hotspot_config'] ?? null,
                ]);

                return [
                    'allowed'      => true,
                    'is_duplicate' => false,
                    'code'         => 'REPEAT_RECOVERY_EXEMPT',
                    'message'      => 'Repeat recovery authorized under same-cycle device deduplication policy (0 quota deducted).',
                    'operation'    => $op,
                    'cycle'        => $cycle->fresh(),
                ];
            }

            // 5. Calculate available remaining quota (accounting for both successful unlocks and in-flight reservations)
            $remaining = $cycle->remaining_unlocks;

            if ($remaining <= 0) {
                if (!$cycle->exhausted_at) {
                    $cycle->update(['exhausted_at' => Carbon::now()]);
                }

                $upgradeOptions = $this->availableUpgradePlans($subscription);
                $nextTier = $upgradeOptions->first();
                $upgradeHint = $nextTier
                    ? " Upgrade to {$nextTier->name} ({$nextTier->resolvedMonthlyRouterUnlocks()} unlocks/cycle) to unlock immediately."
                    : ' Contact Smartoh Super Admin for a temporary allowance adjustment or wait for your next billing cycle reset.';

                $blockedOp = RouterUnlockOperation::withoutGlobalScopes()->create([
                    'operation_id'          => $this->generateOperationId(),
                    'idempotency_key'       => $idempotencyKey,
                    'tenant_id'             => $tenant->id,
                    'subscription_id'       => $subscription->id,
                    'subscription_cycle_id' => $cycle->id,
                    'router_device_id'      => $routerDeviceId,
                    'router_device_type'    => $routerDeviceType,
                    'router_serial_number'  => $serial,
                    'mac_address'           => $mac,
                    'manufacturer'          => $payload['manufacturer'] ?? null,
                    'model'                 => $payload['model'] ?? null,
                    'operation_type'        => $operationType,
                    'technician_id'         => $technician?->id,
                    'technician_name'       => $technician?->name ?? 'System',
                    'parent_operation_id'   => $parentOperationId,
                    'is_automatic_retry'    => $isAutomaticRetry,
                    'quota_eligible'        => true,
                    'quota_reserved'        => false,
                    'quota_deducted'        => false,
                    'status'                => RouterUnlockOperation::STATUS_BLOCKED_QUOTA_EXHAUSTED,
                    'operation_result'      => 'QUOTA_EXHAUSTED',
                    'failure_reason'        => "Monthly router unlock allowance ({$cycle->effective_allowance}) exhausted for cycle {$cycle->cycle_key}.{$upgradeHint}",
                    'recovery_protocol'     => $payload['recovery_protocol'] ?? 'tr069',
                    'hotspot_config'        => $payload['hotspot_config'] ?? null,
                    'completed_at'          => Carbon::now(),
                ]);

                return [
                    'allowed'         => false,
                    'is_duplicate'    => false,
                    'code'            => 'QUOTA_EXHAUSTED',
                    'message'         => "Monthly router unlock allowance exhausted (0 remaining of {$cycle->effective_allowance}). Ordinary router management and hotspot configuration remain active.{$upgradeHint}",
                    'operation'       => $blockedOp,
                    'cycle'           => $cycle->fresh(),
                    'upgrade_options' => $upgradeOptions,
                ];
            }

            // 6. Atomically reserve 1 unlock slot before executing recovery
            $cycle->increment('reserved_count');
            if ($isAutomaticRetry) {
                $cycle->increment('automatic_retries_count');
            }

            $op = RouterUnlockOperation::withoutGlobalScopes()->create([
                'operation_id'          => $this->generateOperationId(),
                'idempotency_key'       => $idempotencyKey,
                'tenant_id'             => $tenant->id,
                'subscription_id'       => $subscription->id,
                'subscription_cycle_id' => $cycle->id,
                'router_device_id'      => $routerDeviceId,
                'router_device_type'    => $routerDeviceType,
                'router_serial_number'  => $serial,
                'mac_address'           => $mac,
                'manufacturer'          => $payload['manufacturer'] ?? null,
                'model'                 => $payload['model'] ?? null,
                'operation_type'        => $operationType,
                'technician_id'         => $technician?->id,
                'technician_name'       => $technician?->name ?? 'System',
                'parent_operation_id'   => $parentOperationId,
                'is_automatic_retry'    => $isAutomaticRetry,
                'quota_eligible'        => true,
                'quota_reserved'        => true,
                'quota_deducted'        => false,
                'status'                => RouterUnlockOperation::STATUS_RESERVED,
                'recovery_protocol'     => $payload['recovery_protocol'] ?? 'tr069',
                'hotspot_config'        => $payload['hotspot_config'] ?? null,
                'reserved_at'           => Carbon::now(),
            ]);

            return [
                'allowed'      => true,
                'is_duplicate' => false,
                'code'         => 'RESERVED',
                'message'      => 'Quota slot atomically reserved. Ready to execute authorized router recovery.',
                'operation'    => $op,
                'cycle'        => $cycle->fresh(),
            ];
        });
    }

    /**
     * Commit quota deduction ONLY after verified recovery success.
     */
    public function commitReservation(RouterUnlockOperation $operation, string $resultSummary, array $snapshot = [], int $retryCount = 0): RouterUnlockOperation
    {
        return DB::transaction(function () use ($operation, $resultSummary, $snapshot, $retryCount) {
            $op = RouterUnlockOperation::withoutGlobalScopes()
                ->where('id', $operation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($op->status === RouterUnlockOperation::STATUS_SUCCEEDED) {
                return $op;
            }

            $cycle = $op->subscription_cycle_id
                ? RouterUnlockCycle::withoutGlobalScopes()->where('id', $op->subscription_cycle_id)->lockForUpdate()->first()
                : null;

            $deducted = false;
            if ($cycle) {
                if ($retryCount > 0) {
                    $cycle->increment('automatic_retries_count', $retryCount);
                }

                if ($op->quota_reserved) {
                    $newReserved = max(0, (int) $cycle->reserved_count - 1);
                    $newSuccess = (int) $cycle->successful_unlocks_count + 1;
                    $updates = [
                        'reserved_count'           => $newReserved,
                        'successful_unlocks_count' => $newSuccess,
                    ];

                    $effective = $cycle->effective_allowance;
                    if ($newSuccess >= $effective && !$cycle->exhausted_at) {
                        $updates['exhausted_at'] = Carbon::now();
                    }

                    $cycle->update($updates);
                    $deducted = true;
                } elseif (!$op->quota_eligible || $op->repeat_recovery_exempt) {
                    $cycle->increment('non_billable_ops_count');
                }
            }

            $op->update([
                'status'           => RouterUnlockOperation::STATUS_SUCCEEDED,
                'quota_reserved'   => false,
                'quota_deducted'   => $deducted,
                'retry_count'      => max($op->retry_count, $retryCount),
                'operation_result' => $resultSummary,
                'device_snapshot'  => $snapshot,
                'completed_at'     => Carbon::now(),
            ]);

            return $op->fresh(['cycle']);
        });
    }

    /**
     * Release reserved quota on failure — NEVER deducts unlock allowance on failed operations.
     */
    public function releaseReservation(
        RouterUnlockOperation $operation,
        string $failureReason,
        bool $countAsFailure = true,
        int $retryCount = 0
    ): RouterUnlockOperation {
        return DB::transaction(function () use ($operation, $failureReason, $countAsFailure, $retryCount) {
            $op = RouterUnlockOperation::withoutGlobalScopes()
                ->where('id', $operation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($op->status, [RouterUnlockOperation::STATUS_FAILED, RouterUnlockOperation::STATUS_RELEASED, RouterUnlockOperation::STATUS_SUCCEEDED], true)) {
                return $op;
            }

            $cycle = $op->subscription_cycle_id
                ? RouterUnlockCycle::withoutGlobalScopes()->where('id', $op->subscription_cycle_id)->lockForUpdate()->first()
                : null;

            if ($cycle) {
                $updates = [];
                if ($op->quota_reserved) {
                    $updates['reserved_count'] = max(0, (int) $cycle->reserved_count - 1);
                }
                if ($countAsFailure) {
                    $updates['failed_attempts_count'] = (int) $cycle->failed_attempts_count + 1;
                }
                if ($retryCount > 0) {
                    $updates['automatic_retries_count'] = (int) $cycle->automatic_retries_count + $retryCount;
                }
                if (!empty($updates)) {
                    $cycle->update($updates);
                }
            }

            $op->update([
                'status'           => $countAsFailure ? RouterUnlockOperation::STATUS_FAILED : RouterUnlockOperation::STATUS_RELEASED,
                'quota_reserved'   => false,
                'quota_deducted'   => false,
                'retry_count'      => max($op->retry_count, $retryCount),
                'operation_result' => $countAsFailure ? 'FAILED_QUOTA_RELEASED' : 'RESERVATION_RELEASED',
                'failure_reason'   => $failureReason,
                'completed_at'     => Carbon::now(),
            ]);

            return $op->fresh(['cycle']);
        });
    }

    /**
     * Build the complete ISP Router Unlock Subscription Usage summary for Dashboard & Workbench.
     */
    public function getTenantUsageSummary(Tenant $tenant, ?Carbon $asOf = null): array
    {
        SaasPlan::ensureDefaultPlansExist();

        $eligibility = $this->evaluateSubscriptionEligibility($tenant, $asOf);
        /** @var SaasSubscription|null $subscription */
        $subscription = $eligibility['subscription'];
        $cycle = $this->resolveCurrentCycle($tenant, $asOf);

        $plan = $subscription?->plan;
        $allowance = $cycle ? $cycle->effective_allowance : ($subscription ? $subscription->resolvedMonthlyRouterUnlockAllowance() : 0);
        $successful = $cycle ? (int) $cycle->successful_unlocks_count : 0;
        $reserved = $cycle ? (int) $cycle->reserved_count : 0;
        $remaining = $cycle ? $cycle->remaining_unlocks : max(0, $allowance - $successful);
        $failed = $cycle ? (int) $cycle->failed_attempts_count : 0;
        $retries = $cycle ? (int) $cycle->automatic_retries_count : 0;
        $nonBillable = $cycle ? (int) $cycle->non_billable_ops_count : 0;
        $usagePct = $cycle ? $cycle->usage_percentage : 0.0;

        $upgradePlans = $subscription ? $this->availableUpgradePlans($subscription) : collect();

        return [
            'tenant_id'            => $tenant->id,
            'tenant_name'          => $tenant->name,
            'subscription'         => $subscription,
            'subscription_name'    => $plan?->name ?? ucfirst((string) ($tenant->subscription_tier ?? 'Starter')),
            'subscription_slug'    => $plan?->slug ?? strtolower((string) ($tenant->subscription_tier ?? 'starter')),
            'subscription_status'  => $subscription?->status ?? 'NONE',
            'subscription_eligible'=> $eligibility['eligible'],
            'eligibility_code'     => $eligibility['code'],
            'eligibility_reason'   => $eligibility['reason'],
            'cycle'                => $cycle,
            'cycle_id'             => $cycle?->id,
            'cycle_key'            => $cycle?->cycle_key ?? 'N/A',
            'billing_cycle_start'  => $cycle?->period_start,
            'billing_cycle_end'    => $cycle?->period_end,
            'next_reset_date'      => $cycle?->period_end,
            'base_allowance'       => $cycle ? (int) $cycle->base_allowance : $allowance,
            'custom_limit_override'=> $cycle?->custom_limit_override,
            'bonus_allowance'      => $cycle ? (int) $cycle->bonus_allowance : 0,
            'monthly_allowance'    => $allowance,
            'successful_unlocks'   => $successful,
            'reserved_unlocks'     => $reserved,
            'remaining_unlocks'    => $remaining,
            'failed_attempts'      => $failed,
            'automatic_retries'    => $retries,
            'non_billable_ops'     => $nonBillable,
            'usage_percentage'     => $usagePct,
            'is_exhausted'         => $remaining <= 0,
            'can_unlock'           => $eligibility['eligible'] && $remaining > 0,
            'upgrade_plans'        => $upgradePlans,
            'next_upgrade_plan'    => $upgradePlans->first(),
        ];
    }

    /**
     * Return active higher SaaS plans available for upgrade (strictly Smartoh subscription upgrades, never credit packs).
     */
    public function availableUpgradePlans(?SaasSubscription $subscription): Collection
    {
        if (!$subscription || !$subscription->plan) {
            return SaasPlan::where('is_active', true)->orderBy('monthly_router_unlocks')->get();
        }

        $currentPlan = $subscription->plan;
        $currentQuota = $currentPlan->resolvedMonthlyRouterUnlocks();

        return SaasPlan::with('currentVersion')
            ->where('is_active', true)
            ->where('id', '!=', $currentPlan->id)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (SaasPlan $p) => $p->resolvedMonthlyRouterUnlocks() > $currentQuota || $p->sort_order > $currentPlan->sort_order)
            ->values();
    }

    /**
     * Super Admin Action: Configure default monthly unlock limit for a SaaS Plan tier (Starter/Pro/Enterprise)
     * without modifying application code.
     */
    public function updatePlanMonthlyUnlockLimit(
        SaasPlan $plan,
        int $newLimit,
        User $admin,
        string $reason,
        ?string $ipAddress = null
    ): RouterUnlockQuotaAdjustment {
        return DB::transaction(function () use ($plan, $newLimit, $admin, $reason, $ipAddress) {
            $previousLimit = $plan->resolvedMonthlyRouterUnlocks();
            $plan->update(['monthly_router_unlocks' => $newLimit]);

            if ($currentVersion = $plan->currentVersion) {
                $features = $currentVersion->features ?? [];
                $features['monthly_router_unlocks'] = $newLimit;
                $currentVersion->update(['features' => $features]);
            }

            // Propagate updated plan base allowance to active cycles on this plan (preserving custom overrides & bonuses)
            RouterUnlockCycle::withoutGlobalScopes()
                ->where('saas_plan_id', $plan->id)
                ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
                ->update(['base_allowance' => $newLimit]);

            // Clear exhausted_at on active cycles whose effective allowance now exceeds usage
            RouterUnlockCycle::withoutGlobalScopes()
                ->where('saas_plan_id', $plan->id)
                ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
                ->whereNotNull('exhausted_at')
                ->get()
                ->each(function (RouterUnlockCycle $c) {
                    if ($c->remaining_unlocks > 0) {
                        $c->update(['exhausted_at' => null]);
                    }
                });

            $adjustment = RouterUnlockQuotaAdjustment::create([
                'tenant_id'       => null,
                'saas_plan_id'    => $plan->id,
                'admin_user_id'   => $admin->id,
                'admin_name'      => $admin->name,
                'adjustment_type' => RouterUnlockQuotaAdjustment::TYPE_PLAN_DEFAULT_UPDATED,
                'previous_limit'  => $previousLimit,
                'new_limit'       => $newLimit,
                'delta_amount'    => $newLimit - $previousLimit,
                'reason'          => $reason,
                'metadata'        => ['plan_slug' => $plan->slug, 'plan_name' => $plan->name],
                'ip_address'      => $ipAddress ?? request()?->ip() ?? '127.0.0.1',
            ]);

            AuditLog::create([
                'tenant_id'      => null,
                'user_id'        => $admin->id,
                'event'          => 'ROUTER_UNLOCK_PLAN_LIMIT_UPDATED',
                'auditable_type' => SaasPlan::class,
                'auditable_id'   => $plan->id,
                'old_values'     => ['monthly_router_unlocks' => $previousLimit],
                'new_values'     => [
                    'monthly_router_unlocks' => $newLimit,
                    'plan_name'              => $plan->name,
                    'admin_name'             => $admin->name,
                    'reason'                 => $reason,
                    'details'                => "Super Admin {$admin->name} updated {$plan->name} monthly router unlock allowance from {$previousLimit} to {$newLimit}. Reason: {$reason}",
                ],
                'ip_address'     => $ipAddress ?? request()?->ip() ?? '127.0.0.1',
            ]);

            return $adjustment;
        });
    }

    /**
     * Super Admin Action: Grant additional temporary router unlock allowance to an ISP for the current billing cycle.
     */
    public function grantTemporaryAllowance(
        Tenant $tenant,
        int $bonusAmount,
        User $admin,
        string $reason,
        ?Carbon $expiresAt = null,
        ?string $ipAddress = null
    ): RouterUnlockQuotaAdjustment {
        return DB::transaction(function () use ($tenant, $bonusAmount, $admin, $reason, $expiresAt, $ipAddress) {
            $cycle = $this->resolveCurrentCycle($tenant);
            if (!$cycle) {
                throw new \RuntimeException("Tenant {$tenant->name} does not have an active SaaS subscription.");
            }

            $locked = RouterUnlockCycle::withoutGlobalScopes()->where('id', $cycle->id)->lockForUpdate()->firstOrFail();
            $previousEffective = $locked->effective_allowance;
            $newBonus = (int) $locked->bonus_allowance + $bonusAmount;
            $locked->update([
                'bonus_allowance' => $newBonus,
                'exhausted_at'    => null,
            ]);
            $locked->refresh();

            $effectiveExpiry = $expiresAt && $expiresAt->lessThan($locked->period_end)
                ? $expiresAt
                : $locked->period_end;

            $adjustment = RouterUnlockQuotaAdjustment::create([
                'tenant_id'             => $tenant->id,
                'saas_plan_id'          => $locked->saas_plan_id,
                'subscription_id'       => $locked->subscription_id,
                'subscription_cycle_id' => $locked->id,
                'admin_user_id'         => $admin->id,
                'admin_name'            => $admin->name,
                'adjustment_type'       => RouterUnlockQuotaAdjustment::TYPE_TEMPORARY_ALLOWANCE_GRANTED,
                'previous_limit'        => $previousEffective,
                'new_limit'             => $locked->effective_allowance,
                'delta_amount'          => $bonusAmount,
                'expires_at'            => $effectiveExpiry,
                'reason'                => $reason,
                'metadata'              => ['cycle_key' => $locked->cycle_key, 'total_bonus_in_cycle' => $newBonus],
                'ip_address'            => $ipAddress ?? request()?->ip() ?? '127.0.0.1',
            ]);

            AuditLog::create([
                'tenant_id'      => $tenant->id,
                'user_id'        => $admin->id,
                'event'          => 'ROUTER_UNLOCK_TEMP_ALLOWANCE_GRANTED',
                'auditable_type' => RouterUnlockCycle::class,
                'auditable_id'   => $locked->id,
                'old_values'     => ['effective_allowance' => $previousEffective],
                'new_values'     => [
                    'effective_allowance' => $locked->effective_allowance,
                    'bonus_added'         => $bonusAmount,
                    'admin_name'          => $admin->name,
                    'reason'              => $reason,
                    'details'             => "Super Admin {$admin->name} granted +{$bonusAmount} temporary router unlocks to {$tenant->name} (cycle {$locked->cycle_key}: {$previousEffective} -> {$locked->effective_allowance}). Reason: {$reason}",
                ],
                'ip_address'     => $ipAddress ?? request()?->ip() ?? '127.0.0.1',
            ]);

            return $adjustment;
        });
    }

    /**
     * Super Admin Action: Adjust an ISP's custom router unlock limit override (pass null to restore plan default).
     */
    public function adjustTenantCycleLimit(
        Tenant $tenant,
        ?int $customLimit,
        User $admin,
        string $reason,
        bool $persistAcrossCycles = false,
        ?string $ipAddress = null
    ): RouterUnlockQuotaAdjustment {
        return DB::transaction(function () use ($tenant, $customLimit, $admin, $reason, $persistAcrossCycles, $ipAddress) {
            $cycle = $this->resolveCurrentCycle($tenant);
            if (!$cycle) {
                throw new \RuntimeException("Tenant {$tenant->name} does not have an active SaaS subscription.");
            }

            $locked = RouterUnlockCycle::withoutGlobalScopes()->where('id', $cycle->id)->lockForUpdate()->firstOrFail();
            $previousEffective = $locked->effective_allowance;

            $locked->update([
                'custom_limit_override' => $customLimit,
            ]);
            $locked->refresh();

            if ($locked->remaining_unlocks > 0 && $locked->exhausted_at) {
                $locked->update(['exhausted_at' => null]);
            } elseif ($locked->remaining_unlocks <= 0 && !$locked->exhausted_at) {
                $locked->update(['exhausted_at' => Carbon::now()]);
            }

            if ($persistAcrossCycles && $subscription = $locked->subscription) {
                $limits = is_array($subscription->custom_limits) ? $subscription->custom_limits : [];
                if ($customLimit === null) {
                    unset($limits['router_unlock_override']);
                } else {
                    $limits['router_unlock_override'] = $customLimit;
                }
                $subscription->update(['custom_limits' => $limits]);
            }

            $adjustment = RouterUnlockQuotaAdjustment::create([
                'tenant_id'             => $tenant->id,
                'saas_plan_id'          => $locked->saas_plan_id,
                'subscription_id'       => $locked->subscription_id,
                'subscription_cycle_id' => $locked->id,
                'admin_user_id'         => $admin->id,
                'admin_name'            => $admin->name,
                'adjustment_type'       => RouterUnlockQuotaAdjustment::TYPE_TENANT_LIMIT_ADJUSTED,
                'previous_limit'        => $previousEffective,
                'new_limit'             => $locked->effective_allowance,
                'delta_amount'          => $locked->effective_allowance - $previousEffective,
                'reason'                => $reason,
                'metadata'              => [
                    'cycle_key'             => $locked->cycle_key,
                    'custom_limit_override' => $customLimit,
                    'persist_across_cycles' => $persistAcrossCycles,
                ],
                'ip_address'            => $ipAddress ?? request()?->ip() ?? '127.0.0.1',
            ]);

            AuditLog::create([
                'tenant_id'      => $tenant->id,
                'user_id'        => $admin->id,
                'event'          => 'ROUTER_UNLOCK_TENANT_LIMIT_ADJUSTED',
                'auditable_type' => RouterUnlockCycle::class,
                'auditable_id'   => $locked->id,
                'old_values'     => ['effective_allowance' => $previousEffective],
                'new_values'     => [
                    'effective_allowance'   => $locked->effective_allowance,
                    'custom_limit_override' => $customLimit,
                    'persist_across_cycles' => $persistAcrossCycles,
                    'admin_name'            => $admin->name,
                    'reason'                => $reason,
                    'details'               => "Super Admin {$admin->name} adjusted router unlock limit for {$tenant->name} from {$previousEffective} to {$locked->effective_allowance}. Reason: {$reason}",
                ],
                'ip_address'     => $ipAddress ?? request()?->ip() ?? '127.0.0.1',
            ]);

            return $adjustment;
        });
    }

    /**
     * Automated billing-cycle rollover scan across all active ISP tenants (called by scheduler).
     */
    public function processScheduledCycleResets(?Carbon $asOf = null): array
    {
        $now = $asOf ? $asOf->copy() : Carbon::now();
        $closedCount = 0;
        $initializedCount = 0;

        $tenants = Tenant::where('status', 'active')->with('activeSubscription.plan')->get();

        foreach ($tenants as $tenant) {
            $sub = $tenant->activeSubscription;
            if (!$sub || !$sub->isOperational()) {
                continue;
            }

            $window = $this->resolveCycleWindow($sub, $now);
            $existingActive = RouterUnlockCycle::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
                ->first();

            if (!$existingActive || $existingActive->cycle_key !== $window['cycle_key']) {
                if ($existingActive) {
                    $closedCount++;
                }
                $this->resolveCurrentCycle($tenant, $now);
                $initializedCount++;
            }
        }

        return [
            'cycles_closed'      => $closedCount,
            'cycles_initialized' => $initializedCount,
        ];
    }

    /**
     * Detect unusual usage patterns across ISPs for Super Admin investigation.
     */
    public function detectUnusualUsagePatterns(): array
    {
        $alerts = [];

        $activeCycles = RouterUnlockCycle::withoutGlobalScopes()
            ->with(['tenant', 'plan', 'subscription'])
            ->where('status', RouterUnlockCycle::STATUS_ACTIVE)
            ->get();

        foreach ($activeCycles as $cycle) {
            $tenantName = $cycle->tenant?->name ?? "Tenant #{$cycle->tenant_id}";

            // 1. Quota Exhausted
            if ($cycle->isExhausted() && $cycle->effective_allowance > 0) {
                $alerts[] = [
                    'severity'    => 'critical',
                    'type'        => 'QUOTA_EXHAUSTED',
                    'tenant_id'   => $cycle->tenant_id,
                    'tenant_name' => $tenantName,
                    'plan_name'   => $cycle->plan?->name ?? 'N/A',
                    'message'     => "Quota exhausted ({$cycle->successful_unlocks_count}/{$cycle->effective_allowance}). New unlocks blocked until {$cycle->period_end?->format('M d, Y')} or tier upgrade.",
                    'detected_at' => $cycle->exhausted_at ?? $cycle->updated_at,
                ];
            }

            // 2. High Failure Ratio
            $totalAttempts = $cycle->successful_unlocks_count + $cycle->failed_attempts_count;
            if ($cycle->failed_attempts_count >= 5 && $totalAttempts > 0) {
                $failRate = round(($cycle->failed_attempts_count / $totalAttempts) * 100, 1);
                if ($failRate >= 40.0) {
                    $alerts[] = [
                        'severity'    => 'warning',
                        'type'        => 'HIGH_FAILURE_RATE',
                        'tenant_id'   => $cycle->tenant_id,
                        'tenant_name' => $tenantName,
                        'plan_name'   => $cycle->plan?->name ?? 'N/A',
                        'message'     => "Elevated unlock failure rate: {$failRate}% ({$cycle->failed_attempts_count} failed / {$totalAttempts} attempts). Investigate router compatibility or credentials.",
                        'detected_at' => $cycle->updated_at,
                    ];
                }
            }

            // 3. Burst Unlocking Spike (>= 10 billable operations in last 60 minutes)
            $recentBurst = RouterUnlockOperation::withoutGlobalScopes()
                ->where('tenant_id', $cycle->tenant_id)
                ->where('quota_eligible', true)
                ->where('created_at', '>=', Carbon::now()->subHour())
                ->count();

            if ($recentBurst >= 10) {
                $alerts[] = [
                    'severity'    => 'warning',
                    'type'        => 'RAPID_BURST_ACTIVITY',
                    'tenant_id'   => $cycle->tenant_id,
                    'tenant_name' => $tenantName,
                    'plan_name'   => $cycle->plan?->name ?? 'N/A',
                    'message'     => "Burst detected: {$recentBurst} router unlock operations initiated in the past 60 minutes.",
                    'detected_at' => Carbon::now(),
                ];
            }

            // 4. Repeated attempts on same device serial in current cycle (>= 3)
            $repeatDevice = RouterUnlockOperation::withoutGlobalScopes()
                ->select('router_serial_number', DB::raw('COUNT(*) as attempts'))
                ->where('tenant_id', $cycle->tenant_id)
                ->where('subscription_cycle_id', $cycle->id)
                ->whereNotNull('router_serial_number')
                ->where('quota_eligible', true)
                ->groupBy('router_serial_number')
                ->havingRaw('COUNT(*) >= 3')
                ->first();

            if ($repeatDevice) {
                $alerts[] = [
                    'severity'    => 'info',
                    'type'        => 'REPEATED_DEVICE_RECOVERY',
                    'tenant_id'   => $cycle->tenant_id,
                    'tenant_name' => $tenantName,
                    'plan_name'   => $cycle->plan?->name ?? 'N/A',
                    'message'     => "Router {$repeatDevice->router_serial_number} had {$repeatDevice->attempts} unlock/recovery operations in cycle {$cycle->cycle_key}.",
                    'detected_at' => Carbon::now(),
                ];
            }
        }

        return $alerts;
    }

    protected function generateOperationId(): string
    {
        return 'ULK-' . date('Ymd') . '-' . strtoupper(Str::random(8));
    }
}
