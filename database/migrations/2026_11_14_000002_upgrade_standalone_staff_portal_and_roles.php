<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Expand technicians (Employee Self-Service Profile) with full multi-role HR, provisioning, activation & technician workbench fields
        Schema::table('technicians', function (Blueprint $table) {
            if (!Schema::hasColumn('technicians', 'name')) {
                $table->string('name')->nullable()->after('user_id');
            }
            if (!Schema::hasColumn('technicians', 'email')) {
                $table->string('email')->nullable()->after('name');
            }
            if (!Schema::hasColumn('technicians', 'employee_role')) {
                $table->string('employee_role', 60)->default('technician')->after('specialization');
                // technician, noc_engineer, network_admin, billing_officer, customer_support, sales_officer, field_installer, finance_officer, storekeeper, hr_officer, department_manager, custom
            }
            if (!Schema::hasColumn('technicians', 'custom_role_title')) {
                $table->string('custom_role_title', 100)->nullable()->after('employee_role');
            }
            if (!Schema::hasColumn('technicians', 'department_name')) {
                $table->string('department_name', 120)->default('Field Operations & Engineering')->after('department_id');
            }
            if (!Schema::hasColumn('technicians', 'supervisor_id')) {
                $table->foreignId('supervisor_id')->nullable()->after('department_id')->constrained('technicians')->nullOnDelete();
            }
            if (!Schema::hasColumn('technicians', 'assigned_zone')) {
                $table->string('assigned_zone', 120)->default('All Zones')->after('job_title');
            }
            if (!Schema::hasColumn('technicians', 'photo_path')) {
                $table->string('photo_path')->nullable()->after('mpesa_payroll_phone');
            }
            if (!Schema::hasColumn('technicians', 'skills_json')) {
                $table->json('skills_json')->nullable()->after('photo_path');
            }
            if (!Schema::hasColumn('technicians', 'assigned_equipment_json')) {
                $table->json('assigned_equipment_json')->nullable()->after('skills_json');
            }
            if (!Schema::hasColumn('technicians', 'permissions_json')) {
                $table->json('permissions_json')->nullable()->after('assigned_equipment_json');
            }
            if (!Schema::hasColumn('technicians', 'portal_status')) {
                $table->string('portal_status', 40)->default('active')->after('employment_status');
                // invited, active, suspended, deactivated
            }
            if (!Schema::hasColumn('technicians', 'activation_token')) {
                $table->string('activation_token', 100)->nullable()->index()->after('portal_status');
                $table->timestamp('activation_sent_at')->nullable()->after('activation_token');
                $table->timestamp('activated_at')->nullable()->after('activation_sent_at');
            }
            if (!Schema::hasColumn('technicians', 'password_reset_token')) {
                $table->string('password_reset_token', 100)->nullable()->index()->after('activated_at');
                $table->timestamp('password_reset_expires_at')->nullable()->after('password_reset_token');
            }
            if (!Schema::hasColumn('technicians', 'mfa_enabled')) {
                $table->boolean('mfa_enabled')->default(false)->after('password_reset_expires_at');
                $table->string('mfa_code', 20)->nullable()->after('mfa_enabled');
                $table->timestamp('mfa_expires_at')->nullable()->after('mfa_code');
            }
            if (!Schema::hasColumn('technicians', 'max_loan_limit')) {
                $table->decimal('max_loan_limit', 14, 2)->nullable()->after('max_loan_multiplier');
            }
        });

        // 2. Expand staff_attendances with work_mode, supervisor corrections & approval workflow
        Schema::table('staff_attendances', function (Blueprint $table) {
            if (!Schema::hasColumn('staff_attendances', 'work_mode')) {
                $table->string('work_mode', 40)->default('field')->after('status');
            }
            if (!Schema::hasColumn('staff_attendances', 'correction_requested')) {
                $table->boolean('correction_requested')->default(false)->after('notes');
                $table->timestamp('requested_clock_in_at')->nullable()->after('correction_requested');
                $table->timestamp('requested_clock_out_at')->nullable()->after('requested_clock_in_at');
                $table->text('correction_reason')->nullable()->after('requested_clock_out_at');
                $table->string('correction_status', 30)->nullable()->after('correction_reason'); // pending, approved, rejected
                $table->foreignId('approved_by_user_id')->nullable()->after('correction_status')->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable()->after('approved_by_user_id');
                $table->text('supervisor_comments')->nullable()->after('approved_at');
            }
        });

        // 3. Expand installation_jobs for Technician Workbench (customer signature, GPS check-in, equipment usage, progress)
        if (Schema::hasTable('installation_jobs')) {
            Schema::table('installation_jobs', function (Blueprint $table) {
                if (!Schema::hasColumn('installation_jobs', 'customer_signature_name')) {
                    $table->string('customer_signature_name')->nullable()->after('technician_notes');
                }
                if (!Schema::hasColumn('installation_jobs', 'customer_signature_data')) {
                    $table->text('customer_signature_data')->nullable()->after('customer_signature_name');
                }
                if (!Schema::hasColumn('installation_jobs', 'gps_checkin_lat')) {
                    $table->decimal('gps_checkin_lat', 10, 7)->nullable()->after('longitude');
                    $table->decimal('gps_checkin_lng', 10, 7)->nullable()->after('gps_checkin_lat');
                    $table->timestamp('gps_checked_in_at')->nullable()->after('gps_checkin_lng');
                }
                if (!Schema::hasColumn('installation_jobs', 'equipment_used_json')) {
                    $table->json('equipment_used_json')->nullable()->after('installed_ont_serial');
                }
            });
        }

        // 4. Expand tenant_hr_loan_policies with min_deduction_pct, max_loan_cap, policy_notes
        if (Schema::hasTable('tenant_hr_loan_policies')) {
            Schema::table('tenant_hr_loan_policies', function (Blueprint $table) {
                if (!Schema::hasColumn('tenant_hr_loan_policies', 'min_salary_deduction_pct')) {
                    $table->decimal('min_salary_deduction_pct', 5, 2)->default(5.00)->after('max_repayment_months');
                }
                if (!Schema::hasColumn('tenant_hr_loan_policies', 'max_loan_cap')) {
                    $table->decimal('max_loan_cap', 14, 2)->default(500000.00)->after('max_loan_multiplier');
                }
                if (!Schema::hasColumn('tenant_hr_loan_policies', 'policy_notes')) {
                    $table->text('policy_notes')->nullable()->after('category_interest_rates_json');
                }
            });
        }
    }

    public function down(): void
    {
        // Safe additive migration
    }
};
