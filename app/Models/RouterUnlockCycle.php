<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RouterUnlockCycle extends Model
{
    use HasFactory;
    use BelongsToTenant;

    public const STATUS_ACTIVE    = 'active';
    public const STATUS_CLOSED    = 'closed';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'router_unlock_cycles';

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'saas_plan_id',
        'cycle_key',
        'period_start',
        'period_end',
        'status',
        'base_allowance',
        'custom_limit_override',
        'bonus_allowance',
        'reserved_count',
        'successful_unlocks_count',
        'failed_attempts_count',
        'automatic_retries_count',
        'non_billable_ops_count',
        'exhausted_at',
        'reset_at',
    ];

    protected $casts = [
        'period_start'             => 'datetime',
        'period_end'               => 'datetime',
        'exhausted_at'             => 'datetime',
        'reset_at'                 => 'datetime',
        'base_allowance'           => 'integer',
        'custom_limit_override'    => 'integer',
        'bonus_allowance'          => 'integer',
        'reserved_count'           => 'integer',
        'successful_unlocks_count' => 'integer',
        'failed_attempts_count'    => 'integer',
        'automatic_retries_count'  => 'integer',
        'non_billable_ops_count'   => 'integer',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(SaasSubscription::class, 'subscription_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(RouterUnlockOperation::class, 'subscription_cycle_id')->latest('id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(RouterUnlockQuotaAdjustment::class, 'subscription_cycle_id')->latest('id');
    }

    /**
     * Effective unlock allowance for this billing cycle (base or override + temporary bonus).
     */
    public function getEffectiveAllowanceAttribute(): int
    {
        $base = $this->custom_limit_override !== null
            ? (int) $this->custom_limit_override
            : (int) $this->base_allowance;

        return max(0, $base + (int) $this->bonus_allowance);
    }

    /**
     * Remaining available unlock quota accounting for both committed unlocks and active reservations.
     */
    public function getRemainingUnlocksAttribute(): int
    {
        return max(0, $this->effective_allowance - (int) $this->successful_unlocks_count - (int) $this->reserved_count);
    }

    /**
     * Usage percentage based on committed successful unlocks against effective allowance.
     */
    public function getUsagePercentageAttribute(): float
    {
        $allowance = $this->effective_allowance;
        if ($allowance <= 0) {
            return $this->successful_unlocks_count > 0 ? 100.0 : 0.0;
        }

        return round(min(100, ($this->successful_unlocks_count / $allowance) * 100), 1);
    }

    public function isExhausted(): bool
    {
        return $this->remaining_unlocks <= 0;
    }
}
