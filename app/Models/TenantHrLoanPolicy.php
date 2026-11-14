<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantHrLoanPolicy extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'default_annual_interest_rate',
        'default_interest_method',
        'max_repayment_months',
        'min_salary_deduction_pct',
        'max_salary_deduction_pct',
        'allowed_deduction_rates_json',
        'allow_custom_deduction_rate',
        'max_loan_multiplier',
        'max_loan_cap',
        'category_interest_rates_json',
        'policy_notes',
    ];

    protected $casts = [
        'default_annual_interest_rate' => 'decimal:2',
        'max_repayment_months' => 'integer',
        'min_salary_deduction_pct' => 'decimal:2',
        'max_salary_deduction_pct' => 'decimal:2',
        'allowed_deduction_rates_json' => 'array',
        'allow_custom_deduction_rate' => 'boolean',
        'max_loan_multiplier' => 'decimal:2',
        'max_loan_cap' => 'decimal:2',
        'category_interest_rates_json' => 'array',
    ];

    public function getMinDeductionPercentAttribute(): float
    {
        return (float) ($this->attributes['min_salary_deduction_pct'] ?? 5.0);
    }

    public function getMaxDeductionPercentAttribute(): float
    {
        return (float) ($this->attributes['max_salary_deduction_pct'] ?? 33.33);
    }

    public function getMaxSalaryMultiplierAttribute(): float
    {
        return (float) ($this->attributes['max_loan_multiplier'] ?? 3.0);
    }

    public function getRequireDocumentsAboveAmountAttribute(): float
    {
        return 50000.0;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public static function forTenant(int $tenantId): self
    {
        return static::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'default_annual_interest_rate' => 12.00,
                'default_interest_method' => 'reducing_balance',
                'max_repayment_months' => 24,
                'min_salary_deduction_pct' => 5.00,
                'max_salary_deduction_pct' => 33.33,
                'allowed_deduction_rates_json' => [5, 10, 15, 20, 25, 30],
                'allow_custom_deduction_rate' => true,
                'max_loan_multiplier' => 3.00,
                'max_loan_cap' => 500000.00,
                'category_interest_rates_json' => [
                    'emergency' => 6.00,
                    'salary_advance' => 0.00,
                    'personal' => 12.00,
                    'development' => 10.00,
                    'other' => 12.00,
                ],
            ]
        );
    }

    public function allowedDeductionRates(): array
    {
        $rates = $this->allowed_deduction_rates_json;
        if (!is_array($rates) || empty($rates)) {
            return [5, 10, 15, 20, 25];
        }
        return array_values(array_map('floatval', $rates));
    }

    public function interestRateForCategory(string $category): float
    {
        $map = $this->category_interest_rates_json ?? [];
        if (isset($map[$category]) && is_numeric($map[$category])) {
            return (float) $map[$category];
        }
        return (float) $this->default_annual_interest_rate;
    }
}
