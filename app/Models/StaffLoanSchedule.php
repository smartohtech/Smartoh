<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffLoanSchedule extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'staff_loan_id',
        'technician_id',
        'installment_number',
        'due_date',
        'opening_balance',
        'principal_component',
        'interest_component',
        'scheduled_installment',
        'amount_paid',
        'closing_balance',
        'status',
        'paid_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'opening_balance' => 'decimal:2',
        'principal_component' => 'decimal:2',
        'interest_component' => 'decimal:2',
        'scheduled_installment' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'closing_balance' => 'decimal:2',
    ];

    public function getInstallmentAmountAttribute(): float
    {
        return (float) ($this->attributes['scheduled_installment'] ?? 0.0);
    }

    public function setInstallmentAmountAttribute($value): void
    {
        $this->attributes['scheduled_installment'] = $value;
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(StaffLoan::class, 'staff_loan_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
