<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouterUnlockOperation extends Model
{
    use HasFactory;
    use BelongsToTenant;

    // Billable operation types (eligible for subscription unlock quota deduction ONLY on verified success)
    public const OP_ROUTER_UNLOCK     = 'router_unlock';
    public const OP_FIRMWARE_RECOVERY = 'firmware_recovery';
    public const OP_ISP_LOCK_REMOVAL  = 'isp_lock_removal';

    // Non-billable operation types (NEVER deduct unlock quota)
    public const OP_ROUTER_DISCOVERY      = 'router_discovery';
    public const OP_ROUTER_IDENTIFICATION = 'router_identification';
    public const OP_COMPATIBILITY_CHECK   = 'compatibility_check';
    public const OP_CONFIG_PREVIEW        = 'config_preview';
    public const OP_HOTSPOT_SSID_CHANGE   = 'hotspot_ssid_change';
    public const OP_ROUTINE_PROVISIONING  = 'routine_provisioning';

    public const BILLABLE_OPERATIONS = [
        self::OP_ROUTER_UNLOCK,
        self::OP_FIRMWARE_RECOVERY,
        self::OP_ISP_LOCK_REMOVAL,
    ];

    public const NON_BILLABLE_OPERATIONS = [
        self::OP_ROUTER_DISCOVERY,
        self::OP_ROUTER_IDENTIFICATION,
        self::OP_COMPATIBILITY_CHECK,
        self::OP_CONFIG_PREVIEW,
        self::OP_HOTSPOT_SSID_CHANGE,
        self::OP_ROUTINE_PROVISIONING,
    ];

    public const OPERATION_LABELS = [
        self::OP_ROUTER_UNLOCK         => 'Universal Router Unlock & Recovery',
        self::OP_FIRMWARE_RECOVERY     => 'Locked Firmware / Bootloader Recovery',
        self::OP_ISP_LOCK_REMOVAL      => 'Carrier / ISP Lock Removal & Provisioning',
        self::OP_ROUTER_DISCOVERY      => 'Router Discovery (No Quota)',
        self::OP_ROUTER_IDENTIFICATION => 'Router Identification (No Quota)',
        self::OP_COMPATIBILITY_CHECK   => 'Compatibility Check (No Quota)',
        self::OP_CONFIG_PREVIEW        => 'Configuration Preview (No Quota)',
        self::OP_HOTSPOT_SSID_CHANGE   => 'Hotspot SSID / Wi-Fi Change (No Quota)',
        self::OP_ROUTINE_PROVISIONING  => 'Routine Provisioning of Unlocked Device (No Quota)',
    ];

    // Lifecycle statuses
    public const STATUS_PENDING                       = 'pending';
    public const STATUS_RESERVED                      = 'reserved';
    public const STATUS_EXECUTING                     = 'executing';
    public const STATUS_SUCCEEDED                     = 'succeeded';
    public const STATUS_FAILED                        = 'failed';
    public const STATUS_BLOCKED_QUOTA_EXHAUSTED       = 'blocked_quota_exhausted';
    public const STATUS_BLOCKED_SUBSCRIPTION_INACTIVE = 'blocked_subscription_inactive';
    public const STATUS_RELEASED                      = 'released';

    protected $table = 'router_unlock_operations';

    protected $fillable = [
        'operation_id',
        'idempotency_key',
        'tenant_id',
        'subscription_id',
        'subscription_cycle_id',
        'router_device_id',
        'router_device_type',
        'router_serial_number',
        'mac_address',
        'manufacturer',
        'model',
        'operation_type',
        'technician_id',
        'technician_name',
        'parent_operation_id',
        'is_automatic_retry',
        'retry_count',
        'quota_eligible',
        'quota_reserved',
        'quota_deducted',
        'repeat_recovery_exempt',
        'exemption_reason',
        'status',
        'operation_result',
        'failure_reason',
        'recovery_protocol',
        'hotspot_config',
        'device_snapshot',
        'reserved_at',
        'completed_at',
    ];

    protected $casts = [
        'is_automatic_retry'     => 'boolean',
        'retry_count'            => 'integer',
        'quota_eligible'         => 'boolean',
        'quota_reserved'         => 'boolean',
        'quota_deducted'         => 'boolean',
        'repeat_recovery_exempt' => 'boolean',
        'hotspot_config'         => 'array',
        'device_snapshot'        => 'array',
        'reserved_at'            => 'datetime',
        'completed_at'           => 'datetime',
    ];

    public static function isBillableType(string $operationType): bool
    {
        return in_array($operationType, self::BILLABLE_OPERATIONS, true);
    }

    public static function allOperationTypes(): array
    {
        return array_merge(self::BILLABLE_OPERATIONS, self::NON_BILLABLE_OPERATIONS);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(SaasSubscription::class, 'subscription_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(RouterUnlockCycle::class, 'subscription_cycle_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function parentOperation(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_operation_id');
    }

    public function getOperationLabelAttribute(): string
    {
        return self::OPERATION_LABELS[$this->operation_type] ?? ucwords(str_replace('_', ' ', $this->operation_type));
    }

    public function getQuotaImpactLabelAttribute(): string
    {
        if ($this->quota_deducted) {
            return '-1 Quota Deducted';
        }
        if ($this->repeat_recovery_exempt) {
            return '0 (Repeat Recovery Exempt)';
        }
        if (!$this->quota_eligible) {
            return '0 (Non-Billable Operation)';
        }
        if ($this->status === self::STATUS_FAILED || $this->status === self::STATUS_RELEASED) {
            return '0 (Reservation Released)';
        }
        if ($this->status === self::STATUS_BLOCKED_QUOTA_EXHAUSTED) {
            return 'Blocked (Quota Exhausted)';
        }
        if ($this->status === self::STATUS_BLOCKED_SUBSCRIPTION_INACTIVE) {
            return 'Blocked (Subscription Inactive)';
        }
        if ($this->quota_reserved) {
            return '1 Slot Reserved';
        }

        return '0 (No Deduction)';
    }
}
