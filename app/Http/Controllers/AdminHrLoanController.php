<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LeaveApplication;
use App\Models\StaffAttendance;
use App\Models\StaffLoan;
use App\Models\StaffLoanRepayment;
use App\Models\StaffLoanSchedule;
use App\Models\StaffRecord;
use App\Models\SystemNotification;
use App\Models\Technician;
use App\Models\TenantHrLoanPolicy;
use App\Models\User;
use App\Services\Hr\StaffLoanCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminHrLoanController extends Controller
{
    protected StaffLoanCalculatorService $calculator;

    public function __construct(StaffLoanCalculatorService $calculator)
    {
        $this->calculator = $calculator;
    }

    /**
     * Enforce ISP Admin role & strict multi-tenant isolation.
     * Requirement 10:
     * - ISP Admins can only access employees belonging to their ISP tenant.
     * - Super Admin must NOT automatically have access to private employee loan and salary records.
     */
    protected function authorizeIspAdmin(): array
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        if ($user->role === 'super_admin' || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin() && $user->role !== 'isp_admin')) {
            abort(403, 'Security Policy: Super Admin does not have automatic access to private tenant employee salary, loan, or disciplinary records.');
        }

        if (! in_array($user->role, ['isp_admin', 'tenant_admin'], true)) {
            abort(403, 'Access denied. Only authorized ISP Administrators can manage employee HR, leave, and staff loan workflows.');
        }

        if (! $user->tenant_id) {
            abort(403, 'Tenant context required for Employee & Loan Management.');
        }

        return [$user, (int) $user->tenant_id];
    }

    /**
     * Unified ISP Admin Employee Management, Account Provisioning, Leave Approval & Staff Loan Approval Center.
     */
    public function index(Request $request)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $activeTab = $request->query('tab', 'loan_approvals');
        $policy = TenantHrLoanPolicy::forTenant($tenantId);
        $departments = Department::withoutGlobalScopes()->where('tenant_id', $tenantId)->orderBy('name')->get();

        // Employees in this ISP tenant
        $employees = Technician::withoutGlobalScopes()
            ->with(['user', 'department', 'supervisor'])
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'desc')
            ->get();

        // Filter parameters for Loan Approval Center
        $loanQuery = StaffLoan::withoutGlobalScopes()
            ->with(['technician.user', 'schedules', 'repayments', 'reviewer', 'disburser'])
            ->where('tenant_id', $tenantId);

        if ($request->filled('loan_technician_id')) {
            $loanQuery->where('technician_id', (int) $request->input('loan_technician_id'));
        }
        if ($request->filled('loan_status')) {
            $statusFilter = $request->input('loan_status');
            if ($statusFilter === 'pending_approval') {
                $loanQuery->whereIn('status', ['pending_approval', 'pending_review']);
            } else {
                $loanQuery->where('status', $statusFilter);
            }
        }
        if ($request->filled('loan_min_amount')) {
            $loanQuery->where('requested_amount', '>=', (float) $request->input('loan_min_amount'));
        }
        if ($request->filled('loan_max_amount')) {
            $loanQuery->where('requested_amount', '<=', (float) $request->input('loan_max_amount'));
        }
        if ($request->filled('loan_date_from')) {
            $loanQuery->whereDate('created_at', '>=', $request->input('loan_date_from'));
        }
        if ($request->filled('loan_date_to')) {
            $loanQuery->whereDate('created_at', '<=', $request->input('loan_date_to'));
        }

        $loans = $loanQuery->latest()->get();

        // Filter parameters for Leave Approval Queue
        $leaveQuery = LeaveApplication::withoutGlobalScopes()
            ->with(['technician.user', 'reviewer'])
            ->where('tenant_id', $tenantId);

        if ($request->filled('leave_status')) {
            $leaveQuery->where('status', $request->input('leave_status'));
        }
        if ($request->filled('leave_technician_id')) {
            $leaveQuery->where('technician_id', (int) $request->input('leave_technician_id'));
        }
        if ($request->filled('leave_category')) {
            $leaveQuery->where('leave_category', $request->input('leave_category'));
        }

        $leaves = $leaveQuery->latest()->get();

        // Active / Upcoming Leave Calendar for availability check
        $activeOrUpcomingLeaves = LeaveApplication::withoutGlobalScopes()
            ->with('technician')
            ->where('tenant_id', $tenantId)
            ->where('status', 'approved')
            ->whereDate('return_date', '>=', now()->toDateString())
            ->orderBy('start_date')
            ->get();

        // Recent Repayments Ledger
        $repayments = StaffLoanRepayment::withoutGlobalScopes()
            ->with(['loan', 'technician', 'recordedBy'])
            ->where('tenant_id', $tenantId)
            ->latest('payment_date')
            ->limit(60)
            ->get();

        // Attendance Records & Pending Corrections
        $attendances = StaffAttendance::withoutGlobalScopes()
            ->with(['technician', 'approver'])
            ->where('tenant_id', $tenantId)
            ->latest('work_date')
            ->limit(60)
            ->get();

        // Staff Records (Announcements, Documents, Performance, Disciplinary)
        $staffRecords = StaffRecord::withoutGlobalScopes()
            ->with(['technician', 'author'])
            ->where('tenant_id', $tenantId)
            ->latest()
            ->limit(50)
            ->get();

        // Audit Trail for HR & Loan Actions
        $auditLogs = AuditLog::with('user')
            ->where('tenant_id', $tenantId)
            ->where(function ($q) {
                $q->where('event', 'like', 'hr.%')
                    ->orWhere('event', 'like', 'leave.%')
                    ->orWhere('event', 'like', 'loan.%')
                    ->orWhere('event', 'like', 'staff_portal.%');
            })
            ->latest()
            ->limit(50)
            ->get();

        // Summary KPIs
        $stats = [
            'total_staff' => $employees->count(),
            'active_staff' => $employees->where('employment_status', 'active')->count(),
            'on_leave_today' => $activeOrUpcomingLeaves->filter(function ($l) {
                $today = now()->toDateString();
                return $l->start_date->toDateString() <= $today && $l->return_date->toDateString() > $today;
            })->count(),
            'pending_leaves' => $leaves->where('status', 'pending')->count(),
            'pending_loans' => $loans->whereIn('status', ['pending_approval', 'pending_review'])->count(),
            'approved_awaiting_disbursement' => $loans->where('status', 'approved_pending_disbursement')->count(),
            'active_loans_count' => $loans->whereIn('status', ['active', 'overdue'])->count(),
            'overdue_loans_count' => $loans->where('status', 'overdue')->count(),
            'completed_loans_count' => $loans->where('status', 'completed')->count(),
            'total_outstanding_portfolio' => round((float) $loans->whereIn('status', ['active', 'overdue'])->sum('outstanding_balance'), 2),
            'expected_monthly_deductions' => round((float) $loans->whereIn('status', ['active', 'overdue'])->sum(function ($l) {
                return (float) ($l->approved_monthly_deduction ?: $l->monthly_installment);
            }), 2),
            'pending_attendance_corrections' => $attendances->where('correction_status', 'pending')->count(),
        ];

        return view('admin.hr_loans', compact(
            'user',
            'activeTab',
            'policy',
            'departments',
            'employees',
            'loans',
            'leaves',
            'activeOrUpcomingLeaves',
            'repayments',
            'attendances',
            'staffRecords',
            'auditLogs',
            'stats'
        ));
    }

    /**
     * Create a new Employee & Automatically Provision their Standalone Smartoh Staff Portal Account (Requirement 1 & 3).
     * Generates unique Staff Number, User credentials, Activation Token, and stores Photo if uploaded.
     */
    public function storeEmployee(Request $request)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $allowedRoles = implode(',', array_keys(Technician::EMPLOYEE_ROLES));
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:150',
            'staff_number' => 'nullable|string|max:50',
            'employee_role' => "nullable|string|in:{$allowedRoles}",
            'custom_role_title' => 'nullable|string|max:100',
            'job_title' => 'required|string|max:100',
            'department_name' => 'nullable|string|max:100',
            'supervisor_id' => 'nullable|integer',
            'employment_type' => 'required|in:full_time,contract,part_time,probation',
            'employment_status' => 'required|in:active,on_leave,suspended,terminated',
            'hire_date' => 'nullable|date',
            'national_id' => 'nullable|string|max:50',
            'basic_salary' => 'required|numeric|min:0|max:10000000',
            'house_allowance' => 'nullable|numeric|min:0|max:5000000',
            'transport_allowance' => 'nullable|numeric|min:0|max:5000000',
            'annual_leave_entitlement' => 'required|integer|min:0|max:90',
            'sick_leave_entitlement' => 'required|integer|min:0|max:90',
            'loan_eligible' => 'nullable|boolean',
            'max_loan_limit' => 'nullable|numeric|min:0|max:50000000',
            'skills' => 'nullable|string|max:255',
            'assigned_zone' => 'nullable|string|max:100',
            'initial_password' => 'nullable|string|min:6|max:80',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:3072',
        ]);

        $staffNumber = !empty($validated['staff_number'])
            ? strtoupper(trim($validated['staff_number']))
            : ('STF-' . $tenantId . '-' . strtoupper(Str::random(4)));

        if (Technician::withoutGlobalScopes()->where('staff_id_number', $staffNumber)->exists()) {
            $staffNumber = 'STF-' . $tenantId . '-' . strtoupper(Str::random(5));
        }

        $email = !empty($validated['email'])
            ? strtolower(trim($validated['email']))
            : (strtolower($staffNumber) . '@staff.smartoh.local');

        if (User::where('email', $email)->exists()) {
            $email = strtolower($staffNumber) . '.' . strtolower(Str::random(3)) . '@staff.smartoh.local';
        }

        $initialPassword = !empty($validated['initial_password'])
            ? $validated['initial_password']
            : ('Smartoh@' . random_int(1000, 9999));

        $activationToken = Str::random(40);
        $employeeRole = $validated['employee_role'] ?? 'technician';

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store("tenants/{$tenantId}/staff_photos", 'public');
        }

        $skills = ! empty($validated['skills'])
            ? array_values(array_filter(array_map('trim', explode(',', $validated['skills']))))
            : ['Fiber Splicing', 'ONU Provisioning'];

        $tech = DB::transaction(function () use ($validated, $tenantId, $staffNumber, $email, $initialPassword, $activationToken, $employeeRole, $photoPath, $skills, $request) {
            // 1. Provision Dedicated Staff User Account linked to this ISP Tenant
            $staffUser = User::create([
                'name' => $validated['name'],
                'email' => $email,
                'phone' => $validated['phone'],
                'password' => Hash::make($initialPassword),
                'tenant_id' => $tenantId,
                'role' => in_array($employeeRole, ['billing_officer'], true) ? 'billing_officer' : 'technician',
                'is_approved' => true,
                'avatar_url' => $photoPath ? asset('storage/' . $photoPath) : null,
            ]);

            // 2. Create Employee Self-Service Profile linked to the User & Tenant
            $tech = Technician::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $staffUser->id,
                'supervisor_id' => !empty($validated['supervisor_id']) ? (int) $validated['supervisor_id'] : null,
                'name' => $validated['name'],
                'email' => $email,
                'staff_id_number' => $staffNumber,
                'phone' => $validated['phone'],
                'employee_role' => $employeeRole,
                'custom_role_title' => $validated['custom_role_title'] ?? null,
                'specialization' => implode(', ', $skills),
                'job_title' => $validated['job_title'],
                'department_name' => $validated['department_name'] ?? 'Field Operations & Network Engineering',
                'assigned_zone' => $validated['assigned_zone'] ?? 'All Zones',
                'employment_type' => $validated['employment_type'],
                'employment_status' => $validated['employment_status'],
                'portal_status' => 'invited',
                'activation_token' => $activationToken,
                'activation_sent_at' => now(),
                'hire_date' => $validated['hire_date'] ?? now()->toDateString(),
                'national_id' => $validated['national_id'] ?? null,
                'basic_salary' => (float) $validated['basic_salary'],
                'house_allowance' => (float) ($validated['house_allowance'] ?? 0),
                'transport_allowance' => (float) ($validated['transport_allowance'] ?? 0),
                'currency' => 'KES',
                'photo_path' => $photoPath,
                'skills_json' => $skills,
                'annual_leave_entitlement' => (int) $validated['annual_leave_entitlement'],
                'sick_leave_entitlement' => (int) $validated['sick_leave_entitlement'],
                'loan_eligible' => $request->boolean('loan_eligible', true),
                'max_loan_limit' => ! empty($validated['max_loan_limit']) ? (float) $validated['max_loan_limit'] : null,
                'performance_rating' => 4.80,
                'is_available' => $validated['employment_status'] === 'active',
            ]);

            // 3. Create Welcome Notification & Activation Invitation Record
            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $staffUser->id,
                'title' => "Welcome to Smartoh Staff Portal ({$staffNumber})",
                'message' => "Your employer has provisioned your Staff Portal account as {$tech->roleLabel()}. You can sign in using Staff Number {$staffNumber} or complete activation.",
                'type' => 'success',
                'action_url' => route('technician.portal'),
            ]);

            return $tech;
        });

        AuditLog::log('hr.employee_provisioned', $tech, null, [
            'staff_number' => $tech->staff_id_number,
            'name' => $tech->name,
            'email' => $tech->email,
            'employee_role' => $tech->employee_role,
            'basic_salary' => $tech->basic_salary,
            'portal_status' => $tech->portal_status,
        ]);

        $activationUrl = route('staff.activate', ['token' => $activationToken]);

        return redirect()->route('admin.hr-loans.index', ['tab' => 'employees'])
            ->with('success', "Employee {$tech->name} provisioned! Staff Number: {$tech->staff_id_number} | Login Email: {$tech->email} | Temp Password: {$initialPassword} | Activation Link: {$activationUrl}");
    }

    /**
     * Update an existing Employee's role, department, supervisor, salary, leave balance, or loan eligibility.
     */
    public function updateEmployee(Request $request, $technicianId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $technician = Technician::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $technicianId);

        $allowedRoles = implode(',', array_keys(Technician::EMPLOYEE_ROLES));
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:150',
            'employee_role' => "nullable|string|in:{$allowedRoles}",
            'job_title' => 'required|string|max:100',
            'department_name' => 'nullable|string|max:100',
            'supervisor_id' => 'nullable|integer',
            'employment_type' => 'nullable|in:full_time,contract,part_time,probation',
            'employment_status' => 'required|in:active,on_leave,suspended,terminated',
            'portal_status' => 'nullable|in:invited,active,suspended,deactivated',
            'basic_salary' => 'required|numeric|min:0|max:10000000',
            'house_allowance' => 'nullable|numeric|min:0|max:5000000',
            'transport_allowance' => 'nullable|numeric|min:0|max:5000000',
            'annual_leave_entitlement' => 'nullable|integer|min:0|max:90',
            'sick_leave_entitlement' => 'nullable|integer|min:0|max:90',
            'loan_eligible' => 'nullable|boolean',
            'max_loan_limit' => 'nullable|numeric|min:0|max:50000000',
            'assigned_zone' => 'nullable|string|max:100',
        ]);

        $oldValues = $technician->only([
            'employee_role',
            'employment_status',
            'portal_status',
            'basic_salary',
            'loan_eligible',
        ]);

        $technician->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? $technician->email,
            'employee_role' => $validated['employee_role'] ?? $technician->employee_role,
            'job_title' => $validated['job_title'],
            'department_name' => $validated['department_name'] ?? $technician->department_name,
            'supervisor_id' => !empty($validated['supervisor_id']) ? (int) $validated['supervisor_id'] : $technician->supervisor_id,
            'employment_type' => $validated['employment_type'] ?? $technician->employment_type,
            'employment_status' => $validated['employment_status'],
            'portal_status' => $validated['portal_status'] ?? ($validated['employment_status'] === 'active' ? 'active' : 'suspended'),
            'basic_salary' => (float) $validated['basic_salary'],
            'house_allowance' => isset($validated['house_allowance']) ? (float) $validated['house_allowance'] : $technician->house_allowance,
            'transport_allowance' => isset($validated['transport_allowance']) ? (float) $validated['transport_allowance'] : $technician->transport_allowance,
            'annual_leave_entitlement' => isset($validated['annual_leave_entitlement']) ? (int) $validated['annual_leave_entitlement'] : $technician->annual_leave_entitlement,
            'sick_leave_entitlement' => isset($validated['sick_leave_entitlement']) ? (int) $validated['sick_leave_entitlement'] : $technician->sick_leave_entitlement,
            'loan_eligible' => $request->has('loan_eligible') ? $request->boolean('loan_eligible') : $technician->loan_eligible,
            'max_loan_limit' => ! empty($validated['max_loan_limit']) ? (float) $validated['max_loan_limit'] : $technician->max_loan_limit,
            'assigned_zone' => $validated['assigned_zone'] ?? $technician->assigned_zone,
        ]);

        if ($technician->user) {
            $technician->user->update([
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'is_approved' => !in_array($technician->portal_status, ['suspended', 'deactivated'], true),
            ]);
        }

        AuditLog::log('hr.employee_updated', $technician, $oldValues, $technician->only(array_keys($oldValues)));

        return redirect()->route('admin.hr-loans.index', ['tab' => 'employees'])
            ->with('success', "Updated employment & portal access record for {$technician->name} ({$technician->staff_id_number}).");
    }

    /**
     * Manage Employee Portal Access: Send Activation Invitation, Reset Access Password, Suspend, or Activate (Requirement 3).
     */
    public function manageEmployeeAccess(Request $request, $technicianId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $technician = Technician::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $technicianId);

        $validated = $request->validate([
            'access_action' => 'required|in:send_invitation,reset_password,suspend,activate',
            'new_password'  => 'nullable|string|min:6|max:80',
        ]);

        $action = $validated['access_action'];
        $message = '';

        if ($action === 'send_invitation') {
            $token = Str::random(40);
            $technician->update([
                'portal_status' => 'invited',
                'activation_token' => $token,
                'activation_sent_at' => now(),
            ]);
            $url = route('staff.activate', ['token' => $token]);
            $message = "Fresh account activation invitation generated for {$technician->name} ({$technician->staff_id_number}): {$url}";
        } elseif ($action === 'reset_password') {
            $tempPassword = !empty($validated['new_password'])
                ? $validated['new_password']
                : ('Smartoh@' . random_int(1000, 9999));

            if ($technician->user) {
                $technician->user->update(['password' => Hash::make($tempPassword)]);
            }
            $technician->update(['portal_status' => 'active']);
            $message = "Portal password reset for {$technician->name} ({$technician->staff_id_number}). Temporary password: {$tempPassword}";
        } elseif ($action === 'suspend') {
            $technician->update([
                'portal_status' => 'suspended',
                'employment_status' => 'suspended',
                'is_available' => false,
            ]);
            $message = "Suspended Staff Portal access for {$technician->name} ({$technician->staff_id_number}).";
        } elseif ($action === 'activate') {
            $technician->update([
                'portal_status' => 'active',
                'employment_status' => 'active',
                'activated_at' => $technician->activated_at ?: now(),
                'is_available' => true,
            ]);
            $message = "Re-activated Staff Portal access for {$technician->name} ({$technician->staff_id_number}).";
        }

        AuditLog::log('hr.employee_access.' . $action, $technician, null, [
            'staff_number' => $technician->staff_id_number,
            'portal_status' => $technician->portal_status,
            'action' => $action,
        ]);

        return redirect()->route('admin.hr-loans.index', ['tab' => 'employees'])
            ->with('success', $message);
    }

    /**
     * Review (Approve or Reject) an Attendance Correction Request (Requirement 6B & 7).
     */
    public function reviewAttendanceCorrection(Request $request, $attendanceId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $attendance = StaffAttendance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $attendanceId);

        $validated = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'supervisor_comments' => 'nullable|string|max:500',
        ]);

        if ($validated['decision'] === 'approved') {
            $in = $attendance->requested_clock_in_at ?: $attendance->clock_in_at;
            $out = $attendance->requested_clock_out_at ?: $attendance->clock_out_at;
            $hours = ($in && $out) ? round(max(0.1, $in->diffInMinutes($out) / 60.0), 2) : $attendance->hours_worked;

            $attendance->update([
                'clock_in_at' => $in,
                'clock_out_at' => $out,
                'hours_worked' => $hours,
                'correction_status' => 'approved',
                'approved_by_user_id' => $user->id,
                'approved_at' => now(),
                'supervisor_comments' => $validated['supervisor_comments'] ?? 'Correction verified and approved.',
            ]);
        } else {
            $attendance->update([
                'correction_status' => 'rejected',
                'approved_by_user_id' => $user->id,
                'approved_at' => now(),
                'supervisor_comments' => $validated['supervisor_comments'] ?? 'Correction request declined.',
            ]);
        }

        if ($attendance->technician?->user_id) {
            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $attendance->technician->user_id,
                'title' => 'Attendance Correction ' . ucfirst($validated['decision']),
                'message' => "Your attendance correction request for {$attendance->work_date->format('d M Y')} was {$validated['decision']}.",
                'type' => $validated['decision'] === 'approved' ? 'success' : 'warning',
                'action_url' => route('technician.portal', ['tab' => 'attendance']),
            ]);
        }

        AuditLog::log('hr.attendance_correction_' . $validated['decision'], $attendance, null, [
            'decision' => $validated['decision'],
            'reviewed_by' => $user->id,
        ]);

        return redirect()->route('admin.hr-loans.index', ['tab' => 'attendance_performance'])
            ->with('success', "Attendance correction request {$validated['decision']}.");
    }

    /**
     * Review (Approve or Reject) a Technician Leave Application.
     */
    public function reviewLeave(Request $request, $leaveId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $leave = LeaveApplication::withoutGlobalScopes()
            ->with('technician')
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $leaveId);

        if ($leave->status !== 'pending') {
            return redirect()->route('admin.hr-loans.index', ['tab' => 'leave_approvals'])
                ->with('error', "Leave application {$leave->reference_number} has already been {$leave->status}.");
        }

        $validated = $request->validate([
            'decision' => 'required|in:approved,rejected,approve,reject',
            'admin_comments' => 'nullable|string|max:1000',
        ]);

        $decision = in_array($validated['decision'], ['approved', 'approve'], true) ? 'approved' : 'rejected';
        $adminComments = trim((string) ($validated['admin_comments'] ?? ''));
        if ($decision === 'rejected' && $adminComments === '') {
            $adminComments = 'Declined by ISP Administrator.';
        } elseif ($decision === 'approved' && $adminComments === '') {
            $adminComments = 'Approved by ISP Administrator.';
        }

        $technician = $leave->technician;

        DB::transaction(function () use ($leave, $technician, $decision, $adminComments, $user, $tenantId) {
            $leave->update([
                'status' => $decision,
                'reviewed_by_user_id' => $user->id,
                'reviewed_at' => now(),
                'admin_comments' => $adminComments,
            ]);

            if ($decision === 'approved' && $technician) {
                $days = (int) round((float) $leave->requested_working_days);

                switch ($leave->leave_category) {
                    case 'annual':
                        $technician->increment('annual_leave_used', $days);
                        break;
                    case 'sick':
                        $technician->increment('sick_leave_used', $days);
                        break;
                    case 'compassionate':
                    case 'emergency':
                        $technician->increment('compassionate_leave_used', $days);
                        break;
                    case 'maternity':
                    case 'paternity':
                        $technician->increment('paternity_maternity_used', $days);
                        break;
                }

                $today = now()->toDateString();
                if ($leave->start_date->toDateString() <= $today && $leave->return_date->toDateString() > $today) {
                    $technician->update(['employment_status' => 'on_leave', 'is_available' => false]);
                }
            }

            if ($technician && $technician->user_id) {
                $statusLabel = strtoupper($decision);
                SystemNotification::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $technician->user_id,
                    'title' => "Leave Application {$statusLabel}: {$leave->reference_number}",
                    'message' => "Your {$leave->categoryLabel()} request ({$leave->start_date->format('d M Y')} - {$leave->return_date->format('d M Y')}, {$leave->requested_working_days} working days) was {$decision} by ISP Admin."
                        . ($adminComments ? " Note: {$adminComments}" : ''),
                    'type' => $decision === 'approved' ? 'success' : 'warning',
                    'action_url' => route('technician.portal', ['tab' => 'leaves']),
                ]);
            }

            AuditLog::log('leave.application_' . $decision, $leave, ['status' => 'pending'], [
                'status' => $decision,
                'reviewed_by' => $user->id,
                'admin_comments' => $adminComments,
            ]);
        });

        return redirect()->route('admin.hr-loans.index', ['tab' => 'leave_approvals'])
            ->with('success', "Leave application {$leave->reference_number} has been {$decision}. Employee notified.");
    }

    /**
     * ISP Admin Loan Approval Center: Approve (with ability to modify amount, rate, duration, deduction %) or Reject.
     */
    public function reviewLoan(Request $request, $loanId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $loan = StaffLoan::withoutGlobalScopes()
            ->with('technician')
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $loanId);

        if (!in_array($loan->status, ['pending_approval', 'pending_review'], true)) {
            return redirect()->route('admin.hr-loans.index', ['tab' => 'loan_approvals'])
                ->with('error', 'Only loan applications pending approval can be reviewed.');
        }

        $validated = $request->validate([
            'decision' => 'required|in:approve,reject,approved,rejected',
            'approved_amount' => 'nullable|numeric|min:500|max:50000000',
            'approved_interest_rate' => 'nullable|numeric|min:0|max:100',
            'interest_method' => 'nullable|in:flat_rate,reducing_balance',
            'approved_duration_months' => 'nullable|integer|min:1|max:60',
            'approved_deduction_percent' => 'nullable|numeric|min:1|max:65',
            'admin_comments' => 'nullable|string|max:1000',
            'rejection_reason' => 'nullable|string|max:1000',
        ]);

        $technician = $loan->technician;
        $policy = TenantHrLoanPolicy::forTenant($tenantId);

        if (in_array($validated['decision'], ['reject', 'rejected'], true)) {
            $reason = trim((string) (($validated['rejection_reason'] ?? '') ?: ($validated['admin_comments'] ?? '')));
            if ($reason === '') {
                $reason = 'Declined by ISP Administrator.';
            }

            $loan->update([
                'status' => 'rejected',
                'reviewed_by_user_id' => $user->id,
                'reviewed_at' => now(),
                'admin_comments' => $reason,
            ]);

            if ($technician && $technician->user_id) {
                SystemNotification::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $technician->user_id,
                    'title' => "Staff Loan Rejected: {$loan->loan_number}",
                    'message' => "Your staff loan application ({$loan->loan_number}) for KES " . number_format((float) $loan->requested_amount, 2) . " was not approved. Reason: {$reason}",
                    'type' => 'warning',
                    'action_url' => route('technician.portal', ['tab' => 'loans']),
                ]);
            }

            AuditLog::log('loan.application_rejected', $loan, ['status' => $loan->status], [
                'status' => 'rejected',
                'reviewed_by' => $user->id,
                'rejection_reason' => $reason,
            ]);

            return redirect()->route('admin.hr-loans.index', ['tab' => 'loan_approvals'])
                ->with('success', "Loan application {$loan->loan_number} rejected and employee notified.");
        }

        // Approval branch: recalculate authoritative schedule using ISP Admin approved terms
        $approvedAmount = (float) ($validated['approved_amount'] ?: $loan->requested_amount);
        $approvedRate = isset($validated['approved_interest_rate']) && $validated['approved_interest_rate'] !== ''
            ? (float) $validated['approved_interest_rate']
            : (float) $loan->annual_interest_rate;
        $interestMethod = $validated['interest_method'] ?: $loan->interest_method;
        $approvedDuration = (int) ($validated['approved_duration_months'] ?: $loan->requested_duration_months);
        $approvedDeductionPercent = (float) ($validated['approved_deduction_percent'] ?: $loan->preferred_deduction_percent);

        if ($approvedDeductionPercent > (float) $policy->max_deduction_percent) {
            return back()->with('error', "Approved deduction rate ({$approvedDeductionPercent}%) cannot exceed tenant policy cap ({$policy->max_deduction_percent}%).");
        }

        $calc = $this->calculator->calculate(
            principal: $approvedAmount,
            annualInterestRate: $approvedRate,
            durationMonths: $approvedDuration,
            method: $interestMethod,
            basicSalary: (float) ($technician->basic_salary ?? 0),
            preferredDeductionPct: $approvedDeductionPercent,
            maxPolicyDeductionPct: (float) $policy->max_deduction_percent,
            maxPolicyMonths: (int) $policy->max_repayment_months
        );

        $agreementNumber = 'AGR-' . $tenantId . '-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));

        $oldValues = $loan->only([
            'status',
            'requested_amount',
            'requested_interest_rate',
            'requested_duration_months',
            'preferred_deduction_pct',
        ]);

        $loan->update([
            'status' => 'approved_pending_disbursement',
            'approved_amount' => $calc['principal'],
            'approved_interest_rate' => $calc['annual_interest_rate'],
            'approved_interest_method' => $calc['method'],
            'approved_duration_months' => $calc['duration_months'],
            'approved_deduction_pct' => $calc['preferred_deduction_pct'],
            'approved_monthly_deduction_amount' => $calc['preferred_monthly_deduction_amount'] > 0
                ? $calc['preferred_monthly_deduction_amount']
                : $calc['monthly_installment'],
            'approved_total_interest' => $calc['total_interest'],
            'approved_total_repayment' => $calc['total_repayment'],
            'approved_monthly_installment' => $calc['monthly_installment'],
            'agreement_number' => $agreementNumber,
            'reviewed_by_user_id' => $user->id,
            'reviewed_at' => now(),
            'admin_comments' => $validated['admin_comments'] ?? 'Approved by ISP Admin. Pending disbursement.',
        ]);

        if ($technician && $technician->user_id) {
            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $technician->user_id,
                'title' => "Staff Loan Approved: {$loan->loan_number}",
                'message' => "Your loan application ({$loan->loan_number}) has been approved for KES " . number_format($calc['principal'], 2)
                    . " at {$calc['annual_interest_rate']}% p.a. over {$calc['duration_months']} months (Authorized Salary Deduction: {$calc['preferred_deduction_pct']}% / KES "
                    . number_format((float) $loan->approved_monthly_deduction_amount, 2) . " per month). Agreement #{$agreementNumber} is ready pending disbursement.",
                'type' => 'success',
                'action_url' => route('technician.portal', ['tab' => 'loans']),
            ]);
        }

        AuditLog::log('loan.application_approved', $loan, $oldValues, [
            'status' => 'approved_pending_disbursement',
            'approved_amount' => $loan->approved_amount,
            'approved_interest_rate' => $loan->approved_interest_rate,
            'approved_duration_months' => $loan->approved_duration_months,
            'approved_deduction_pct' => $loan->approved_deduction_pct,
            'approved_monthly_deduction_amount' => $loan->approved_monthly_deduction_amount,
            'agreement_number' => $agreementNumber,
        ]);

        return redirect()->route('admin.hr-loans.index', ['tab' => 'loan_approvals'])
            ->with('success', "Loan {$loan->loan_number} approved (Agreement #{$agreementNumber}). Record disbursement to activate repayment schedule.");
    }

    /**
     * Record Loan Disbursement: activates the loan, locks the loan agreement, and generates the repayment schedule.
     */
    public function disburseLoan(Request $request, $loanId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $loan = StaffLoan::withoutGlobalScopes()
            ->with('technician')
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $loanId);

        if ($loan->status !== 'approved_pending_disbursement') {
            return redirect()->route('admin.hr-loans.index', ['tab' => 'loan_approvals'])
                ->with('error', 'Only approved loans awaiting disbursement can be disbursed.');
        }

        $validated = $request->validate([
            'disbursement_method' => 'required|in:bank_transfer,mpesa_b2c,payroll_credit,cheque',
            'disbursement_reference' => 'required|string|max:100',
            'first_deduction_date' => 'nullable|date',
        ]);

        $technician = $loan->technician;
        $policy = TenantHrLoanPolicy::forTenant($tenantId);

        $principal = (float) ($loan->approved_amount ?: $loan->requested_amount);
        $duration = (int) ($loan->approved_duration_months ?: $loan->requested_duration_months);
        $rate = (float) $loan->annual_interest_rate;
        $method = $loan->interest_method ?: 'reducing_balance';
        $deductionPercent = (float) ($loan->approved_deduction_percent ?: $loan->preferred_deduction_percent);

        $startDate = ! empty($validated['first_deduction_date'])
            ? Carbon::parse($validated['first_deduction_date'])->subMonth()
            : now();

        $calc = $this->calculator->calculate(
            principal: $principal,
            annualInterestRate: $rate,
            durationMonths: $duration,
            method: $method,
            basicSalary: (float) ($technician->basic_salary ?? 0),
            preferredDeductionPct: $deductionPercent,
            maxPolicyDeductionPct: (float) $policy->max_deduction_percent,
            maxPolicyMonths: (int) $policy->max_repayment_months,
            startDate: $startDate
        );

        DB::transaction(function () use ($loan, $technician, $validated, $calc, $user, $tenantId) {
            $loan->schedules()->delete();

            foreach ($calc['schedule'] as $row) {
                StaffLoanSchedule::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'staff_loan_id' => $loan->id,
                    'technician_id' => $loan->technician_id,
                    'installment_number' => $row['installment_number'],
                    'due_date' => $row['due_date'],
                    'opening_balance' => $row['opening_balance'],
                    'principal_component' => $row['principal_component'],
                    'interest_component' => $row['interest_component'],
                    'scheduled_installment' => $row['scheduled_installment'],
                    'amount_paid' => 0,
                    'closing_balance' => $row['closing_balance'],
                    'status' => 'scheduled',
                ]);
            }

            $firstDueDate = $calc['schedule'][0]['due_date'] ?? now()->addMonth()->endOfMonth()->toDateString();

            $loan->update([
                'status' => 'active',
                'disbursement_method' => $validated['disbursement_method'],
                'disbursement_reference' => $validated['disbursement_reference'],
                'disbursed_by_user_id' => $user->id,
                'disbursed_at' => now(),
                'next_deduction_date' => $firstDueDate,
                'outstanding_principal' => $calc['principal'],
                'outstanding_interest' => $calc['total_interest'],
                'outstanding_balance' => $calc['total_repayment'],
                'agreement_locked' => true,
            ]);

            if ($technician && $technician->user_id) {
                SystemNotification::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $technician->user_id,
                    'title' => "Loan Disbursed & Active: {$loan->loan_number}",
                    'message' => "KES " . number_format($calc['principal'], 2) . " has been disbursed via " . strtoupper(str_replace('_', ' ', $validated['disbursement_method']))
                        . " (Ref: {$validated['disbursement_reference']}). Your first payroll deduction of KES " . number_format($calc['monthly_installment'], 2)
                        . " is scheduled for {$firstDueDate}.",
                    'type' => 'success',
                    'action_url' => route('technician.portal', ['tab' => 'repayments']),
                ]);
            }

            AuditLog::log('loan.disbursed', $loan, ['status' => 'approved_pending_disbursement'], [
                'status' => 'active',
                'disbursement_method' => $validated['disbursement_method'],
                'disbursement_reference' => $validated['disbursement_reference'],
                'outstanding_balance' => $calc['total_repayment'],
                'agreement_locked' => true,
            ]);
        });

        return redirect()->route('admin.hr-loans.index', ['tab' => 'active_loans'])
            ->with('success', "Loan {$loan->loan_number} disbursed and activated. Repayment schedule generated and agreement locked.");
    }

    /**
     * Record a loan repayment (Payroll Deduction, Manual Repayment, Early Settlement, or Immutable Adjustment).
     */
    public function recordRepayment(Request $request, $loanId)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $loan = StaffLoan::withoutGlobalScopes()
            ->with('technician')
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $loanId);

        if (! in_array($loan->status, ['active', 'overdue', 'completed'], true)) {
            return redirect()->route('admin.hr-loans.index', ['tab' => 'payroll_repayments'])
                ->with('error', 'Repayments can only be recorded on active or overdue loans.');
        }

        $validated = $request->validate([
            'payment_type' => 'required|in:payroll_deduction,manual_repayment,early_settlement,adjustment_credit,adjustment_debit',
            'amount' => 'required|numeric|min:1|max:50000000',
            'payment_date' => 'required|date',
            'payroll_period' => 'nullable|string|max:30',
            'reference_code' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->processSingleLoanRepayment(
            $loan,
            (float) $validated['amount'],
            $validated['payment_type'],
            $validated['payment_date'],
            $validated['payroll_period'] ?? Carbon::parse($validated['payment_date'])->format('Y-m'),
            $validated['reference_code'] ?? ('PAY-' . strtoupper(Str::random(6))),
            $validated['notes'] ?? null,
            $user->id
        );

        return redirect()->route('admin.hr-loans.index', ['tab' => 'payroll_repayments'])
            ->with('success', "Recorded immutable {$validated['payment_type']} of KES " . number_format((float) $validated['amount'], 2) . " for loan {$loan->loan_number}.");
    }

    /**
     * Batch-execute authorized monthly salary deductions for active loans in the ISP's payroll workflow.
     */
    public function runPayrollDeductions(Request $request)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $validated = $request->validate([
            'payroll_period' => 'required|string|max:20',
            'payment_date' => 'required|date',
        ]);

        $period = $validated['payroll_period'];
        $paymentDate = $validated['payment_date'];

        $activeLoans = StaffLoan::withoutGlobalScopes()
            ->with('technician')
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['active', 'overdue'])
            ->where('outstanding_balance', '>', 0)
            ->get();

        $processedCount = 0;
        $totalDeducted = 0.0;

        foreach ($activeLoans as $loan) {
            $alreadyDeducted = StaffLoanRepayment::withoutGlobalScopes()
                ->where('staff_loan_id', $loan->id)
                ->where('repayment_type', 'payroll_deduction')
                ->where('payroll_period', $period)
                ->exists();

            if ($alreadyDeducted) {
                continue;
            }

            $deductionAmount = min(
                (float) $loan->outstanding_balance,
                (float) ($loan->approved_monthly_deduction ?: $loan->monthly_installment)
            );

            if ($deductionAmount <= 0) {
                continue;
            }

            $this->processSingleLoanRepayment(
                $loan,
                $deductionAmount,
                'payroll_deduction',
                $paymentDate,
                $period,
                'PRL-' . $period . '-' . $loan->id,
                "Authorized monthly payroll deduction ({$period})",
                $user->id
            );

            $processedCount++;
            $totalDeducted += $deductionAmount;
        }

        AuditLog::log('loan.payroll_batch_executed', null, null, [
            'payroll_period' => $period,
            'loans_processed' => $processedCount,
            'total_deducted' => round($totalDeducted, 2),
            'authorized_by' => $user->id,
        ]);

        if ($processedCount === 0) {
            return redirect()->route('admin.hr-loans.index', ['tab' => 'payroll_repayments'])
                ->with('error', "No eligible active loans required deduction for payroll period {$period} (or already processed).");
        }

        return redirect()->route('admin.hr-loans.index', ['tab' => 'payroll_repayments'])
            ->with('success', "Payroll batch {$period} completed: {$processedCount} loan deduction(s) totaling KES " . number_format($totalDeducted, 2) . " recorded in internal payroll ledger.");
    }

    /**
     * Internal helper to split principal/interest, update schedules, create an immutable StaffLoanRepayment row, and notify employee.
     */
    protected function processSingleLoanRepayment(
        StaffLoan $loan,
        float $amount,
        string $paymentType,
        string $paymentDate,
        string $payrollPeriod,
        string $referenceCode,
        ?string $notes,
        int $recordedByUserId
    ): void {
        DB::transaction(function () use ($loan, $amount, $paymentType, $paymentDate, $payrollPeriod, $referenceCode, $notes, $recordedByUserId) {
            $balanceBefore = (float) $loan->outstanding_balance;
            $outstandingInterest = (float) $loan->outstanding_interest;
            $outstandingPrincipal = (float) $loan->outstanding_principal;

            if ($paymentType === 'adjustment_debit') {
                $interestPortion = 0.0;
                $principalPortion = round($amount, 2);
                $balanceAfter = round($balanceBefore + $amount, 2);
                $newPrincipal = round($outstandingPrincipal + $principalPortion, 2);
                $newInterest = $outstandingInterest;
                $newTotalRepaid = max(0, round((float) $loan->total_paid - $amount, 2));
                $newPrincipalRepaid = max(0, round((float) $loan->principal_paid - $principalPortion, 2));
                $newInterestRepaid = (float) $loan->interest_paid;
            } else {
                $nextSchedule = $loan->schedules()
                    ->whereIn('status', ['scheduled', 'pending', 'partial', 'overdue'])
                    ->orderBy('installment_number')
                    ->first();

                if ($nextSchedule) {
                    $schedRemainingInterest = max(0, (float) $nextSchedule->interest_component - (float) ($nextSchedule->amount_paid * ($nextSchedule->interest_component / max(1, $nextSchedule->scheduled_installment))));
                    $interestPortion = min($amount, $outstandingInterest, round($schedRemainingInterest, 2));
                } else {
                    $interestRatio = $balanceBefore > 0 ? ($outstandingInterest / $balanceBefore) : 0;
                    $interestPortion = min($outstandingInterest, round($amount * $interestRatio, 2));
                }

                $principalPortion = max(0, round($amount - $interestPortion, 2));
                if ($principalPortion > $outstandingPrincipal) {
                    $principalPortion = $outstandingPrincipal;
                }

                $balanceAfter = max(0, round($balanceBefore - $amount, 2));
                $newInterest = max(0, round($outstandingInterest - $interestPortion, 2));
                $newPrincipal = max(0, round($outstandingPrincipal - $principalPortion, 2));
                $newTotalRepaid = round((float) $loan->total_paid + $amount, 2);
                $newPrincipalRepaid = round((float) $loan->principal_paid + $principalPortion, 2);
                $newInterestRepaid = round((float) $loan->interest_paid + $interestPortion, 2);

                $remainingToAllocate = $amount;
                $unpaidSchedules = $loan->schedules()
                    ->whereIn('status', ['scheduled', 'pending', 'partial', 'overdue'])
                    ->orderBy('installment_number')
                    ->get();

                foreach ($unpaidSchedules as $sched) {
                    if ($remainingToAllocate <= 0) {
                        break;
                    }
                    $needed = max(0, round((float) $sched->scheduled_installment - (float) $sched->amount_paid, 2));
                    if ($needed <= 0) {
                        $sched->update(['status' => 'paid', 'paid_at' => $paymentDate]);
                        continue;
                    }
                    $allocated = min($remainingToAllocate, $needed);
                    $newSchedPaid = round((float) $sched->amount_paid + $allocated, 2);
                    $schedStatus = ($newSchedPaid + 0.05 >= (float) $sched->scheduled_installment) ? 'paid' : 'partial';

                    $sched->update([
                        'amount_paid' => $newSchedPaid,
                        'status' => $schedStatus,
                        'paid_at' => $schedStatus === 'paid' ? $paymentDate : null,
                    ]);

                    $remainingToAllocate = round($remainingToAllocate - $allocated, 2);
                }
            }

            $nextPendingSchedule = $loan->schedules()
                ->whereIn('status', ['scheduled', 'pending', 'partial', 'overdue'])
                ->orderBy('installment_number')
                ->first();

            $newStatus = $balanceAfter <= 0.05 ? 'completed' : $loan->status;

            $repayment = StaffLoanRepayment::withoutGlobalScopes()->create([
                'tenant_id' => $loan->tenant_id,
                'staff_loan_id' => $loan->id,
                'technician_id' => $loan->technician_id,
                'schedule_id' => $nextPendingSchedule?->id,
                'transaction_reference' => 'LRP-' . $loan->tenant_id . '-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
                'repayment_type' => $paymentType,
                'amount' => round($amount, 2),
                'principal_portion' => $principalPortion,
                'interest_portion' => $interestPortion,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'payment_date' => $paymentDate,
                'payroll_period' => $payrollPeriod,
                'external_reference' => $referenceCode,
                'recorded_by_user_id' => $recordedByUserId,
                'is_immutable' => true,
                'notes' => $notes,
            ]);

            $loan->update([
                'principal_paid' => $newPrincipalRepaid,
                'interest_paid' => $newInterestRepaid,
                'total_paid' => $newTotalRepaid,
                'outstanding_principal' => $newPrincipal,
                'outstanding_interest' => $newInterest,
                'outstanding_balance' => $balanceAfter,
                'next_deduction_date' => $nextPendingSchedule?->due_date,
                'status' => $newStatus,
            ]);

            $technician = $loan->technician;
            if ($technician && $technician->user_id) {
                $title = $newStatus === 'completed'
                    ? "Loan Fully Repaid: {$loan->loan_number}"
                    : "Loan Repayment Recorded: {$loan->loan_number}";

                $msg = "A {$paymentType} of KES " . number_format($amount, 2)
                    . " (Principal: KES " . number_format($principalPortion, 2) . ", Interest: KES " . number_format($interestPortion, 2) . ") was recorded on {$paymentDate}. "
                    . ($newStatus === 'completed'
                        ? "Congratulations! Your staff loan is now fully settled."
                        : "Remaining Loan Balance: KES " . number_format($balanceAfter, 2) . ".");

                SystemNotification::withoutGlobalScopes()->create([
                    'tenant_id' => $loan->tenant_id,
                    'user_id' => $technician->user_id,
                    'title' => $title,
                    'message' => $msg,
                    'type' => 'success',
                    'action_url' => route('technician.portal', ['tab' => 'repayments']),
                ]);
            }

            AuditLog::log('loan.repayment_recorded', $repayment, ['balance_before' => $balanceBefore], [
                'transaction_reference' => $repayment->transaction_reference,
                'repayment_type' => $paymentType,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
                'loan_status' => $newStatus,
            ]);
        });
    }

    /**
     * Store an ISP Admin Announcement, Employee Document, Payslip, Performance Review, or Confidential Disciplinary Record.
     */
    public function storeStaffRecord(Request $request)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $validated = $request->validate([
            'technician_id' => 'nullable|integer',
            'record_type' => 'required|in:announcement,document,payroll_record,performance_review,disciplinary,award',
            'title' => 'required|string|max:160',
            'description' => 'required|string|max:2000',
            'severity' => 'nullable|string|max:50',
            'rating' => 'nullable|numeric|min:0|max:100',
            'is_confidential_admin_only' => 'nullable|boolean',
            'file' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
        ]);

        if (! empty($validated['technician_id'])) {
            $tech = Technician::withoutGlobalScopes()->where('tenant_id', $tenantId)->findOrFail((int) $validated['technician_id']);
        } else {
            $tech = null;
        }

        $filePath = null;
        $fileName = null;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileName = $file->getClientOriginalName();
            $filePath = $file->store("tenants/{$tenantId}/staff_records", 'public');
        }

        $isConfidential = $validated['record_type'] === 'disciplinary'
            ? $request->boolean('is_confidential_admin_only', true)
            : $request->boolean('is_confidential_admin_only', false);

        $record = StaffRecord::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'technician_id' => $tech?->id,
            'created_by_user_id' => $user->id,
            'record_type' => $validated['record_type'],
            'title' => $validated['title'],
            'description' => $validated['description'],
            'file_path' => $filePath,
            'file_name' => $fileName,
            'severity_or_rating' => $validated['rating'] ?? $validated['severity'] ?? 'info',
            'is_confidential_admin_only' => $isConfidential,
        ]);

        if ($tech && isset($validated['rating']) && $validated['record_type'] === 'performance_review') {
            $tech->update(['performance_rating' => round(((float) $validated['rating']) / 20.0, 2)]);
        }

        if (! $isConfidential && $tech && $tech->user_id) {
            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $tech->user_id,
                'title' => 'New HR Notice / Document: ' . $record->title,
                'message' => Str::limit($record->description, 140),
                'type' => 'info',
                'action_url' => route('technician.portal', ['tab' => 'documents']),
            ]);
        }

        AuditLog::log('hr.staff_record_created', $record, null, [
            'record_type' => $record->record_type,
            'technician_id' => $record->technician_id,
            'is_confidential_admin_only' => $record->is_confidential_admin_only,
        ]);

        return redirect()->route('admin.hr-loans.index', ['tab' => 'records_policies'])
            ->with('success', 'HR / Staff record saved.');
    }

    /**
     * Update Tenant HR & Staff Loan Policy (Allowable deduction rates, interest rates, caps).
     */
    public function updatePolicy(Request $request)
    {
        [$user, $tenantId] = $this->authorizeIspAdmin();

        $validated = $request->validate([
            'allowed_deduction_rates' => 'required|string|max:120',
            'allow_custom_deduction_rate' => 'nullable|boolean',
            'min_deduction_percent' => 'required|numeric|min:1|max:50',
            'max_deduction_percent' => 'required|numeric|min:5|max:65',
            'default_annual_interest_rate' => 'required|numeric|min:0|max:60',
            'default_interest_method' => 'required|in:flat_rate,reducing_balance',
            'max_repayment_months' => 'required|integer|min:1|max:60',
            'max_salary_multiplier' => 'required|numeric|min:0.5|max:12',
            'max_loan_cap' => 'required|numeric|min:5000|max:50000000',
            'policy_notes' => 'nullable|string|max:1000',
        ]);

        $rates = array_values(array_filter(array_map(function ($val) {
            $num = (float) trim($val);
            return ($num > 0 && $num <= 65) ? $num : null;
        }, explode(',', $validated['allowed_deduction_rates']))));

        if (empty($rates)) {
            $rates = [5, 10, 15, 20, 25];
        }
        sort($rates);

        $policy = TenantHrLoanPolicy::forTenant($tenantId);
        $oldValues = $policy->toArray();

        $policy->update([
            'allowed_deduction_rates_json' => $rates,
            'allow_custom_deduction_rate' => $request->boolean('allow_custom_deduction_rate'),
            'min_salary_deduction_pct' => (float) $validated['min_deduction_percent'],
            'max_salary_deduction_pct' => (float) $validated['max_deduction_percent'],
            'default_annual_interest_rate' => (float) $validated['default_annual_interest_rate'],
            'default_interest_method' => $validated['default_interest_method'],
            'max_repayment_months' => (int) $validated['max_repayment_months'],
            'max_loan_multiplier' => (float) $validated['max_salary_multiplier'],
            'max_loan_cap' => (float) $validated['max_loan_cap'],
            'policy_notes' => $validated['policy_notes'] ?? $policy->policy_notes,
        ]);

        AuditLog::log('hr.policy_updated', $policy, $oldValues, $policy->toArray());

        return redirect()->route('admin.hr-loans.index', ['tab' => 'records_policies'])
            ->with('success', 'ISP Staff Loan & HR Policy updated.');
    }
}
