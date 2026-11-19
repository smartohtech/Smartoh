<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouterUnlockQuotaAdjustment extends Model
{
    use HasFactory;

    public const TYPE_PLAN_DEFAULT_UPDATED        = 'plan_default_updated';
    public const TYPE_TEMPORARY_ALLOWANCE_GRANTED = 'temporary_allowance_granted';
    public const TYPE_TENANT_LIMIT_ADJUSTED       = 'tenant_limit_adjusted';
    public const TYPE_CYCLE_MANUAL_RESET          = 'cycle_manual_reset';

    protected $table = 'router_unlock_quota_adjustments';

    protected $fillable = [
        'tenant_id',
        'saas_plan_id',
        'subscription_id',
        'subscription_cycle_id',
        'admin_user_id',
        'admin_name',
        'adjustment_type',
        'previous_limit',
        'new_limit',
        'delta_amount',
        'expires_at',
        'reason',
        'metadata',
        'ip_address',
    ];

    protected $casts = [
        'previous_limit' => 'integer',
        'new_limit'      => 'integer',
        'delta_amount'   => 'integer',
        'expires_at'     => 'datetime',
        'metadata'       => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(SaasSubscription::class, 'subscription_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(RouterUnlockCycle::class, 'subscription_cycle_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }
}
