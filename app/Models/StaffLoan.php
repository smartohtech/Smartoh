<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffLoan extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = [
        'emergency' => 'Emergency Loan',
        'salary_advance' => 'Salary Advance',
        'personal' => 'Personal Loan',
        'development' => 'Development Loan',
        'other' => 'Other Loan',
    ];

    protected $fillable = [
        'tenant_id', 'technician_id', 'user_id', 'loan_number',
        'loan_category', 'other_category_specify', 'purpose',
        'supporting_document_path', 'supporting_document_name',
        'requested_amount', 'requested_duration_months', 'requested_interest_rate',
        'requested_interest_method', 'preferred_deduction_pct', 'preferred_monthly_deduction_amount',
        'estimated_total_interest', 'estimated_total_repayment', 'estimated_monthly_installment',
        'approved_amount', 'approved_duration_months', 'approved_interest_rate',
        'approved_interest_method', 'approved_deduction_pct', 'approved_monthly_deduction_amount',
        'approved_total_interest', 'approved_total_repayment', 'approved_monthly_installment',
        'principal_paid', 'interest_paid', 'total_paid',
        'outstanding_principal', 'outstanding_interest', 'outstanding_balance',
        'status', 'reviewed_by_user_id', 'reviewed_at', 'admin_comments',
        'disbursed_by_user_id', 'disbursed_at', 'disbursement_method',
        'disbursement_reference', 'agreement_number', 'agreement_locked', 'next_deduction_date',
    ];

    protected $casts = [
        'requested_amount' => 'decimal:2',
        'requested_interest_rate' => 'decimal:2',
        'preferred_deduction_pct' => 'decimal:2',
        'preferred_monthly_deduction_amount' => 'decimal:2',
        'estimated_total_interest' => 'decimal:2',
        'estimated_total_repayment' => 'decimal:2',
        'estimated_monthly_installment' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'approved_interest_rate' => 'decimal:2',
        'approved_deduction_pct' => 'decimal:2',
        'approved_monthly_deduction_amount' => 'decimal:2',
        'approved_total_interest' => 'decimal:2',
        'approved_total_repayment' => 'decimal:2',
        'approved_monthly_installment' => 'decimal:2',
        'principal_paid' => 'decimal:2',
        'interest_paid' => 'decimal:2',
        'total_paid' => 'decimal:2',
        'outstanding_principal' => 'decimal:2',
        'outstanding_interest' => 'decimal:2',
        'outstanding_balance' => 'decimal:2',
        'reviewed_at' => 'datetime',
        'disbursed_at' => 'datetime',
        'next_deduction_date' => 'date',
        'agreement_locked' => 'boolean',
    ];

    // Normalized getters so all views and APIs work seamlessly
    public function getAnnualInterestRateAttribute(): float
    {
        return (float) ($this->attributes['approved_interest_rate'] ?? $this->attributes['requested_interest_rate'] ?? 12.0);
    }

    public function getInterestMethodAttribute(): string
    {
        return (string) ($this->attributes['approved_interest_method'] ?? $this->attributes['requested_interest_method'] ?? 'reducing_balance');
    }

    public function getPreferredDeductionPercentAttribute(): float
    {
        return (float) ($this->attributes['preferred_deduction_pct'] ?? 15.0);
    }

    public function getPreferredMonthlyDeductionAttribute(): float
    {
        return (float) ($this->attributes['preferred_monthly_deduction_amount'] ?? 0.0);
    }

    public function getApprovedDeductionPercentAttribute(): ?float
    {
        return isset($this->attributes['approved_deduction_pct']) ? (float) $this->attributes['approved_deduction_pct'] : null;
    }

    public function getApprovedMonthlyDeductionAttribute(): ?float
    {
        return isset($this->attributes['approved_monthly_deduction_amount']) ? (float) $this->attributes['approved_monthly_deduction_amount'] : null;
    }

    public function getTotalInterestAttribute(): float
    {
        return (float) ($this->attributes['approved_total_interest'] ?? $this->attributes['estimated_total_interest'] ?? 0.0);
    }

    public function getTotalRepaymentAttribute(): float
    {
        return (float) ($this->attributes['approved_total_repayment'] ?? $this->attributes['estimated_total_repayment'] ?? 0.0);
    }

    public function getMonthlyInstallmentAttribute(): float
    {
        return (float) ($this->attributes['approved_monthly_installment'] ?? $this->attributes['estimated_monthly_installment'] ?? 0.0);
    }

    public function getTotalRepaidAttribute(): float
    {
        return (float) ($this->attributes['total_paid'] ?? 0.0);
    }

    public function getPrincipalRepaidAttribute(): float
    {
        return (float) ($this->attributes['principal_paid'] ?? 0.0);
    }

    public function getInterestRepaidAttribute(): float
    {
        return (float) ($this->attributes['interest_paid'] ?? 0.0);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function disburser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by_user_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(StaffLoanSchedule::class)->orderBy('installment_number');
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(StaffLoanRepayment::class)->latest('payment_date');
    }

    public function categoryLabel(): string
    {
        if ($this->loan_category === 'other' && $this->other_category_specify) {
            return 'Other (' . $this->other_category_specify . ')';
        }
        return self::CATEGORIES[$this->loan_category] ?? ucfirst($this->loan_category);
    }

    public function effectiveAmount(): float
    {
        return (float) ($this->approved_amount ?? $this->requested_amount);
    }

    public function effectiveMonthlyDeduction(): float
    {
        return (float) ($this->approved_monthly_deduction_amount ?? $this->preferred_monthly_deduction_amount ?? $this->estimated_monthly_installment);
    }
}
