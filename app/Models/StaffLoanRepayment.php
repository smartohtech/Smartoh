<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffLoanRepayment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'staff_loan_id',
        'technician_id',
        'schedule_id',
        'transaction_reference',
        'payment_date',
        'repayment_type',
        'payroll_period',
        'amount',
        'principal_portion',
        'interest_portion',
        'balance_before',
        'balance_after',
        'payment_channel',
        'external_reference',
        'notes',
        'recorded_by_user_id',
        'is_immutable',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'principal_portion' => 'decimal:2',
        'interest_portion' => 'decimal:2',
        'balance_before' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'is_immutable' => 'boolean',
    ];

    public function getTransactionNumberAttribute(): ?string
    {
        return $this->attributes['transaction_reference'] ?? null;
    }

    public function getPaymentTypeAttribute(): ?string
    {
        return $this->attributes['repayment_type'] ?? 'payroll_deduction';
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(StaffLoan::class, 'staff_loan_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
