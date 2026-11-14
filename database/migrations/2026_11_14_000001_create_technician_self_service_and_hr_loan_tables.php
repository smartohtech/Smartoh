<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Upgrade technicians table with comprehensive HR, salary, leave & loan eligibility fields
        Schema::table('technicians', function (Blueprint $table) {
            if (!Schema::hasColumn('technicians', 'department_id')) {
                $table->foreignId('department_id')->nullable()->after('site_id')->constrained('departments')->nullOnDelete();
            }
            if (!Schema::hasColumn('technicians', 'job_title')) {
                $table->string('job_title')->default('Field Fiber & Network Technician')->after('specialization');
            }
            if (!Schema::hasColumn('technicians', 'employment_type')) {
                $table->string('employment_type', 40)->default('full_time')->after('job_title');
            }
            if (!Schema::hasColumn('technicians', 'employment_status')) {
                $table->string('employment_status', 40)->default('active')->after('employment_type');
            }
            if (!Schema::hasColumn('technicians', 'hire_date')) {
                $table->date('hire_date')->nullable()->after('employment_status');
            }
            if (!Schema::hasColumn('technicians', 'national_id')) {
                $table->string('national_id', 60)->nullable()->after('hire_date');
            }
            if (!Schema::hasColumn('technicians', 'emergency_contact_name')) {
                $table->string('emergency_contact_name')->nullable()->after('national_id');
            }
            if (!Schema::hasColumn('technicians', 'emergency_contact_phone')) {
                $table->string('emergency_contact_phone', 60)->nullable()->after('emergency_contact_name');
            }
            if (!Schema::hasColumn('technicians', 'basic_salary')) {
                $table->decimal('basic_salary', 14, 2)->default(45000.00)->after('emergency_contact_phone');
            }
            if (!Schema::hasColumn('technicians', 'house_allowance')) {
                $table->decimal('house_allowance', 14, 2)->default(5000.00)->after('basic_salary');
            }
            if (!Schema::hasColumn('technicians', 'transport_allowance')) {
                $table->decimal('transport_allowance', 14, 2)->default(3000.00)->after('house_allowance');
            }
            if (!Schema::hasColumn('technicians', 'currency')) {
                $table->string('currency', 10)->default('KES')->after('transport_allowance');
            }
            if (!Schema::hasColumn('technicians', 'bank_name')) {
                $table->string('bank_name')->nullable()->after('currency');
            }
            if (!Schema::hasColumn('technicians', 'bank_account_number')) {
                $table->string('bank_account_number')->nullable()->after('bank_name');
            }
            if (!Schema::hasColumn('technicians', 'mpesa_payroll_phone')) {
                $table->string('mpesa_payroll_phone', 50)->nullable()->after('bank_account_number');
            }
            if (!Schema::hasColumn('technicians', 'annual_leave_entitlement')) {
                $table->integer('annual_leave_entitlement')->default(21);
                $table->integer('annual_leave_used')->default(0);
                $table->integer('sick_leave_entitlement')->default(14);
                $table->integer('sick_leave_used')->default(0);
                $table->integer('compassionate_leave_entitlement')->default(7);
                $table->integer('compassionate_leave_used')->default(0);
                $table->integer('paternity_maternity_entitlement')->default(14);
                $table->integer('paternity_maternity_used')->default(0);
            }
            if (!Schema::hasColumn('technicians', 'loan_eligible')) {
                $table->boolean('loan_eligible')->default(true);
                $table->decimal('max_loan_multiplier', 5, 2)->default(3.00);
                $table->decimal('performance_rating', 4, 2)->default(4.80);
            }
        });

        // 2. Tenant HR & Staff Loan Policy Table
        if (!Schema::hasTable('tenant_hr_loan_policies')) {
            Schema::create('tenant_hr_loan_policies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
                $table->decimal('default_annual_interest_rate', 5, 2)->default(12.00);
                $table->string('default_interest_method', 30)->default('reducing_balance'); // flat_rate | reducing_balance
                $table->integer('max_repayment_months')->default(24);
                $table->decimal('max_salary_deduction_pct', 5, 2)->default(33.33);
                $table->json('allowed_deduction_rates_json')->nullable(); // [5, 10, 15, 20, 25, 30]
                $table->boolean('allow_custom_deduction_rate')->default(true);
                $table->decimal('max_loan_multiplier', 5, 2)->default(3.00);
                $table->json('category_interest_rates_json')->nullable();
                $table->timestamps();
            });
        }

        // 3. Staff Attendance & Working History Table
        if (!Schema::hasTable('staff_attendances')) {
            Schema::create('staff_attendances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('site_id')->nullable()->constrained('sites')->nullOnDelete();
                $table->date('work_date');
                $table->timestamp('clock_in_at')->nullable();
                $table->timestamp('clock_out_at')->nullable();
                $table->decimal('hours_worked', 5, 2)->default(0.00);
                $table->string('status', 30)->default('present'); // present, field_dispatch, late, on_leave, absent, off_duty
                $table->string('check_in_location')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        // 4. Leave Applications Table
        if (!Schema::hasTable('leave_applications')) {
            Schema::create('leave_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('reference_number')->unique();
                $table->string('leave_category', 40); // annual, sick, emergency, compassionate, maternity, paternity, unpaid, other
                $table->string('other_category_specify')->nullable();
                $table->date('start_date');
                $table->date('return_date');
                $table->integer('requested_working_days')->default(1);
                $table->text('reason');
                $table->text('handover_notes')->nullable();
                $table->string('supporting_document_path')->nullable();
                $table->string('supporting_document_name')->nullable();
                $table->string('status', 30)->default('pending'); // pending, approved, rejected, withdrawn
                $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('admin_comments')->nullable();
                $table->timestamps();
            });
        }

        // 5. Staff Loans Table
        if (!Schema::hasTable('staff_loans')) {
            Schema::create('staff_loans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('loan_number')->unique();
                $table->string('loan_category', 40); // emergency, salary_advance, personal, development, other
                $table->string('other_category_specify')->nullable();
                $table->text('purpose');
                $table->string('supporting_document_path')->nullable();
                $table->string('supporting_document_name')->nullable();

                // Technician Requested & Estimated Terms
                $table->decimal('requested_amount', 14, 2);
                $table->integer('requested_duration_months');
                $table->decimal('requested_interest_rate', 5, 2);
                $table->string('requested_interest_method', 30)->default('reducing_balance'); // flat_rate | reducing_balance
                $table->decimal('preferred_deduction_pct', 5, 2);
                $table->decimal('preferred_monthly_deduction_amount', 14, 2);
                $table->decimal('estimated_total_interest', 14, 2);
                $table->decimal('estimated_total_repayment', 14, 2);
                $table->decimal('estimated_monthly_installment', 14, 2);

                // ISP Admin Approved Final Terms
                $table->decimal('approved_amount', 14, 2)->nullable();
                $table->integer('approved_duration_months')->nullable();
                $table->decimal('approved_interest_rate', 5, 2)->nullable();
                $table->string('approved_interest_method', 30)->nullable();
                $table->decimal('approved_deduction_pct', 5, 2)->nullable();
                $table->decimal('approved_monthly_deduction_amount', 14, 2)->nullable();
                $table->decimal('approved_total_interest', 14, 2)->nullable();
                $table->decimal('approved_total_repayment', 14, 2)->nullable();
                $table->decimal('approved_monthly_installment', 14, 2)->nullable();

                // Running Balances (Principal & Interest Tracked Separately)
                $table->decimal('principal_paid', 14, 2)->default(0.00);
                $table->decimal('interest_paid', 14, 2)->default(0.00);
                $table->decimal('total_paid', 14, 2)->default(0.00);
                $table->decimal('outstanding_principal', 14, 2)->default(0.00);
                $table->decimal('outstanding_interest', 14, 2)->default(0.00);
                $table->decimal('outstanding_balance', 14, 2)->default(0.00);

                // Lifecycle Status & Governance
                $table->string('status', 45)->default('pending_review');
                // pending_review, approved_pending_disbursement, active, overdue, completed, rejected, withdrawn
                $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('admin_comments')->nullable();

                $table->foreignId('disbursed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('disbursed_at')->nullable();
                $table->string('disbursement_method', 60)->nullable();
                $table->string('disbursement_reference', 100)->nullable();
                $table->string('agreement_number', 80)->nullable();
                $table->boolean('agreement_locked')->default(false);
                $table->date('next_deduction_date')->nullable();
                $table->timestamps();
            });
        }

        // 6. Staff Loan Amortization Schedules Table
        if (!Schema::hasTable('staff_loan_schedules')) {
            Schema::create('staff_loan_schedules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('staff_loan_id')->constrained('staff_loans')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->integer('installment_number');
                $table->date('due_date');
                $table->decimal('opening_balance', 14, 2);
                $table->decimal('principal_component', 14, 2);
                $table->decimal('interest_component', 14, 2);
                $table->decimal('scheduled_installment', 14, 2);
                $table->decimal('amount_paid', 14, 2)->default(0.00);
                $table->decimal('closing_balance', 14, 2);
                $table->string('status', 30)->default('scheduled'); // scheduled, paid, partial, overdue, waived
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        // 7. Immutable Staff Loan Repayments & Payroll Deduction Ledger
        if (!Schema::hasTable('staff_loan_repayments')) {
            Schema::create('staff_loan_repayments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('staff_loan_id')->constrained('staff_loans')->cascadeOnDelete();
                $table->foreignId('technician_id')->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('schedule_id')->nullable()->constrained('staff_loan_schedules')->nullOnDelete();
                $table->string('transaction_reference')->unique();
                $table->date('payment_date');
                $table->string('repayment_type', 40)->default('payroll_deduction');
                // payroll_deduction, manual_repayment, early_settlement, adjustment_credit, adjustment_debit
                $table->string('payroll_period', 40)->nullable();
                $table->decimal('amount', 14, 2);
                $table->decimal('principal_portion', 14, 2);
                $table->decimal('interest_portion', 14, 2);
                $table->decimal('balance_before', 14, 2);
                $table->decimal('balance_after', 14, 2);
                $table->string('payment_channel', 80)->nullable();
                $table->string('external_reference', 100)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_immutable')->default(true);
                $table->timestamps();
            });
        }

        // 8. Staff Records (Documents, Announcements, Performance & Restricted Disciplinary Records)
        if (!Schema::hasTable('staff_records')) {
            Schema::create('staff_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('technician_id')->nullable()->constrained('technicians')->cascadeOnDelete();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('record_type', 45); // document, announcement, performance_review, disciplinary, payroll_record
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('file_path')->nullable();
                $table->string('file_name')->nullable();
                $table->string('severity_or_rating', 50)->nullable();
                $table->boolean('is_confidential_admin_only')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_records');
        Schema::dropIfExists('staff_loan_repayments');
        Schema::dropIfExists('staff_loan_schedules');
        Schema::dropIfExists('staff_loans');
        Schema::dropIfExists('leave_applications');
        Schema::dropIfExists('staff_attendances');
        Schema::dropIfExists('tenant_hr_loan_policies');
    }
};
