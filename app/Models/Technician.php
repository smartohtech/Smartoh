<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Technician extends Model
{
    use BelongsToTenant;

    /**
     * Supported Employee Categories (Requirement 8: Role-Based Portal Configuration)
     */
    public const EMPLOYEE_ROLES = [
        'technician'         => 'Field Staff / Network Technician',
        'field_installer'    => 'Field Staff / Fiber Installer',
        'customer_support'   => 'Customer Care & Support Officer',
        'noc_engineer'       => 'NOC / Network Operations Engineer',
        'network_admin'      => 'Network Administrator',
        'billing_officer'    => 'Billing & Collections Officer',
        'sales_officer'      => 'Sales & CRM Officer',
        'finance_officer'    => 'Finance & Accounts Officer',
        'storekeeper'        => 'Storekeeper / Inventory Officer',
        'hr_officer'         => 'HR & Administration Officer',
        'department_manager' => 'Operations Supervisor / Manager',
        'custom'             => 'Other Custom Staff Role',
    ];

    protected $fillable = [
        'tenant_id',
        'user_id',
        'site_id',
        'department_id',
        'department_name',
        'supervisor_id',
        'name',
        'email',
        'staff_id_number',
        'phone',
        'specialization',
        'employee_role',
        'custom_role_title',
        'job_title',
        'assigned_zone',
        'employment_type',
        'employment_status',
        'portal_status',
        'activation_token',
        'activation_sent_at',
        'activated_at',
        'password_reset_token',
        'password_reset_expires_at',
        'mfa_enabled',
        'mfa_code',
        'mfa_expires_at',
        'hire_date',
        'national_id',
        'emergency_contact_name',
        'emergency_contact_phone',
        'basic_salary',
        'house_allowance',
        'transport_allowance',
        'currency',
        'bank_name',
        'bank_account_number',
        'mpesa_payroll_phone',
        'photo_path',
        'skills_json',
        'assigned_equipment_json',
        'permissions_json',
        'annual_leave_entitlement',
        'annual_leave_used',
        'sick_leave_entitlement',
        'sick_leave_used',
        'compassionate_leave_entitlement',
        'compassionate_leave_used',
        'paternity_maternity_entitlement',
        'paternity_maternity_used',
        'loan_eligible',
        'max_loan_multiplier',
        'max_loan_limit',
        'performance_rating',
        'is_available',
        'current_latitude',
        'current_longitude',
        'last_active_at',
    ];

    protected $casts = [
        'is_available' => 'boolean',
        'loan_eligible' => 'boolean',
        'mfa_enabled' => 'boolean',
        'hire_date' => 'date',
        'activation_sent_at' => 'datetime',
        'activated_at' => 'datetime',
        'password_reset_expires_at' => 'datetime',
        'mfa_expires_at' => 'datetime',
        'last_active_at' => 'datetime',
        'basic_salary' => 'decimal:2',
        'house_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'max_loan_multiplier' => 'decimal:2',
        'max_loan_limit' => 'decimal:2',
        'performance_rating' => 'decimal:2',
        'skills_json' => 'array',
        'assigned_equipment_json' => 'array',
        'permissions_json' => 'array',
    ];

    // Backward-compatible virtual attributes so any template or controller works seamlessly
    public function getStaffNumberAttribute(): ?string
    {
        return $this->attributes['staff_id_number'] ?? null;
    }

    public function setStaffNumberAttribute($value): void
    {
        $this->attributes['staff_id_number'] = $value;
    }

    public function getNameAttribute($value): string
    {
        if (!empty($value)) {
            return (string) $value;
        }
        return (string) ($this->user?->name ?? 'Employee');
    }

    public function getEmailAttribute($value): ?string
    {
        if (!empty($value)) {
            return (string) $value;
        }
        return $this->user?->email;
    }

    public function getPerformanceScoreAttribute(): float
    {
        $rating = (float) ($this->attributes['performance_rating'] ?? 4.8);
        return $rating <= 5.0 ? round($rating * 20, 1) : round($rating, 1);
    }

    public function roleLabel(): string
    {
        $role = $this->employee_role ?: 'technician';
        if ($role === 'custom' && !empty($this->custom_role_title)) {
            return $this->custom_role_title;
        }
        return self::EMPLOYEE_ROLES[$role] ?? ucwords(str_replace('_', ' ', $role));
    }

    public function isFieldTechnicianRole(): bool
    {
        return in_array($this->employee_role ?: 'technician', ['technician', 'field_installer', 'noc_engineer', 'network_admin'], true);
    }

    public function isCustomerCareRole(): bool
    {
        return in_array($this->employee_role, ['customer_support', 'sales_officer'], true);
    }

    public function portalName(): string
    {
        $role = $this->employee_role ?: 'technician';
        return match ($role) {
            'technician', 'field_installer' => 'Field Staff Self-Service Portal',
            'customer_support'              => 'Customer Care & Support Portal',
            'noc_engineer', 'network_admin' => 'NOC & Engineering Staff Portal',
            'billing_officer', 'finance_officer' => 'Billing & Finance Staff Portal',
            'sales_officer'                 => 'Sales & CRM Staff Portal',
            'storekeeper'                   => 'Inventory & Storekeeper Portal',
            'department_manager'            => 'Operations Supervisor Portal',
            'hr_officer'                    => 'HR & Administration Staff Portal',
            default                         => 'Smartoh Staff Self-Service Portal',
        };
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'supervisor_id');
    }

    public function installationJobs(): HasMany
    {
        return $this->hasMany(InstallationJob::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class);
    }

    public function leaveApplications(): HasMany
    {
        return $this->hasMany(LeaveApplication::class);
    }

    public function staffLoans(): HasMany
    {
        return $this->hasMany(StaffLoan::class);
    }

    public function loanRepayments(): HasMany
    {
        return $this->hasMany(StaffLoanRepayment::class);
    }

    public function staffRecords(): HasMany
    {
        return $this->hasMany(StaffRecord::class);
    }

    public function grossSalary(): float
    {
        return (float) $this->basic_salary + (float) $this->house_allowance + (float) $this->transport_allowance;
    }

    public function availableAnnualLeave(): int
    {
        return max(0, (int) $this->annual_leave_entitlement - (int) $this->annual_leave_used);
    }

    public function availableSickLeave(): int
    {
        return max(0, (int) $this->sick_leave_entitlement - (int) $this->sick_leave_used);
    }

    public function availableCompassionateLeave(): int
    {
        return max(0, (int) $this->compassionate_leave_entitlement - (int) $this->compassionate_leave_used);
    }

    public function availableParentalLeave(): int
    {
        return max(0, (int) $this->paternity_maternity_entitlement - (int) $this->paternity_maternity_used);
    }

    public function activeLoanBalance(): float
    {
        return (float) $this->staffLoans()
            ->whereIn('status', ['active', 'overdue', 'approved_pending_disbursement'])
            ->sum('outstanding_balance');
    }

    public function monthlyLoanDeductions(): float
    {
        return (float) $this->staffLoans()
            ->whereIn('status', ['active', 'overdue'])
            ->sum('approved_monthly_deduction_amount');
    }

    public function maxEligibleLoanAmount($policyOrMultiplier = null): float
    {
        if (!$this->loan_eligible) {
            return 0.0;
        }
        $multiplier = 3.0;
        $policyCap = null;
        if ($policyOrMultiplier instanceof TenantHrLoanPolicy) {
            $multiplier = (float) ($policyOrMultiplier->max_loan_multiplier ?: 3.0);
            $policyCap = (float) ($policyOrMultiplier->max_loan_cap ?: 500000);
        } elseif (is_numeric($policyOrMultiplier)) {
            $multiplier = (float) $policyOrMultiplier;
        } else {
            $multiplier = (float) ($this->max_loan_multiplier ?: 3.0);
        }

        $grossCap = (float) $this->basic_salary * $multiplier;
        if (!empty($this->max_loan_limit) && (float) $this->max_loan_limit > 0) {
            $grossCap = min($grossCap, (float) $this->max_loan_limit);
        }
        if ($policyCap && $policyCap > 0) {
            $grossCap = min($grossCap, $policyCap);
        }

        return max(0.0, round($grossCap - $this->activeLoanBalance(), 2));
    }
}
