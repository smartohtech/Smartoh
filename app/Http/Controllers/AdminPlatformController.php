<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BillingPlan;
use App\Models\Client;
use App\Models\SystemNotification;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminPlatformController extends Controller
{
    /**
     * Platform-level ISP Approvals (Super Admin Only).
     */
    public function ispApprovals()
    {
        if (!auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized. ISP approval review is restricted to Platform Super Administrators.');
        }

        $pendingTenants = Tenant::where('status', 'pending')->get();
        $activeTenants = Tenant::where('status', 'active')->get();

        return view('admin.isp_approvals', compact('pendingTenants', 'activeTenants'));
    }

    /**
     * Platform-level ISP Approval Action (Super Admin Only).
     */
    public function approveIsp(Request $request, Tenant $tenant)
    {
        if (!auth()->user()->isSuperAdmin()) {
            abort(403, 'Unauthorized. ISP approval is restricted to Platform Super Administrators.');
        }

        $tenant->update(['status' => 'active']);
        return back()->with('success', "ISP Tenant '{$tenant->name}' has been approved and activated!");
    }

    /**
     * Staff & Role Management Window: Displays only the Staff Employed by the ISP (not the ISP Admin/ISP Name),
     * allows creating new staff with Role Selection (Field Staff, Customer Care, NOC, Billing, etc.),
     * and provisions each staff member's own dedicated Staff Portal.
     */
    public function userApprovals()
    {
        $user = auth()->user();
        $tenantId = (int) (app()->bound('current_tenant_id') ? app('current_tenant_id') : ($user->tenant_id ?: 1));

        // Sync any existing non-admin staff users in this ISP tenant into Technician (Employee) portal records
        $existingStaffUsers = User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotIn('role', ['super_admin', 'isp_admin', 'tenant_admin', 'client'])
            ->get();

        foreach ($existingStaffUsers as $su) {
            $exists = Technician::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $su->id)
                ->exists();

            if (!$exists) {
                $empRole = in_array($su->role, array_keys(Technician::EMPLOYEE_ROLES), true) ? $su->role : 'technician';
                $staffCode = $this->generateStaffCode($tenantId, $empRole);
                Technician::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $su->id,
                    'name' => $su->name,
                    'email' => $su->email,
                    'phone' => $su->phone ?: '+254700000000',
                    'staff_id_number' => $staffCode,
                    'employee_role' => $empRole,
                    'job_title' => Technician::EMPLOYEE_ROLES[$empRole] ?? 'ISP Staff',
                    'department_name' => $this->defaultDepartmentForRole($empRole),
                    'assigned_zone' => 'All ISP Zones',
                    'employment_type' => 'full_time',
                    'employment_status' => 'active',
                    'portal_status' => $su->is_approved ? 'active' : 'invited',
                    'activation_token' => Str::random(40),
                    'hire_date' => now()->toDateString(),
                    'basic_salary' => 45000,
                    'house_allowance' => 6000,
                    'transport_allowance' => 4000,
                    'currency' => 'KES',
                    'annual_leave_entitlement' => 21,
                    'sick_leave_entitlement' => 14,
                    'loan_eligible' => true,
                ]);
            }
        }

        // Fetch Staff Employed by this ISP (exclude the ISP Owner/Admin user if they were auto-bound)
        $staffMembers = Technician::withoutGlobalScopes()
            ->with(['user', 'supervisor'])
            ->where('tenant_id', $tenantId)
            ->whereHas('user', function ($q) {
                $q->whereNotIn('role', ['super_admin', 'isp_admin', 'tenant_admin', 'client']);
            })
            ->orderByDesc('id')
            ->get();

        // Also include any Technician rows that don't have an isp_admin user attached
        if ($staffMembers->isEmpty()) {
            $staffMembers = Technician::withoutGlobalScopes()
                ->with(['user', 'supervisor'])
                ->where('tenant_id', $tenantId)
                ->orderByDesc('id')
                ->get();
        }

        return view('admin.user_approvals', compact('staffMembers'));
    }

    /**
     * Create a new ISP Staff Member (Field Staff, Customer Care, NOC Engineer, Billing Officer, etc.)
     * and automatically provision their dedicated role-based Staff Portal.
     */
    public function storeStaffMember(Request $request)
    {
        $authUser = auth()->user();
        $tenantId = (int) (app()->bound('current_tenant_id') ? app('current_tenant_id') : ($authUser->tenant_id ?: 1));

        $allowedRoles = implode(',', array_keys(Technician::EMPLOYEE_ROLES));
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:150',
            'employee_role' => "required|string|in:{$allowedRoles}",
            'custom_role_title' => 'nullable|string|max:100',
            'job_title' => 'nullable|string|max:100',
            'department_name' => 'nullable|string|max:100',
            'assigned_zone' => 'nullable|string|max:100',
            'basic_salary' => 'nullable|numeric|min:0|max:10000000',
            'initial_password' => 'nullable|string|min:6|max:80',
        ]);

        $employeeRole = $validated['employee_role'];
        $staffNumber = $this->generateStaffCode($tenantId, $employeeRole);

        $email = !empty($validated['email'])
            ? strtolower(trim($validated['email']))
            : (strtolower($staffNumber) . '@staff.smartoh.local');

        if (User::withoutGlobalScopes()->where('email', $email)->exists()) {
            $email = strtolower($staffNumber) . '.' . strtolower(Str::random(3)) . '@staff.smartoh.local';
        }

        $initialPassword = !empty($validated['initial_password'])
            ? $validated['initial_password']
            : ('Smartoh@' . random_int(1000, 9999));

        $jobTitle = !empty($validated['job_title'])
            ? $validated['job_title']
            : (Technician::EMPLOYEE_ROLES[$employeeRole] ?? 'ISP Staff Member');

        $departmentName = !empty($validated['department_name'])
            ? $validated['department_name']
            : $this->defaultDepartmentForRole($employeeRole);

        $userSystemRole = in_array($employeeRole, ['billing_officer', 'finance_officer'], true)
            ? 'billing_officer'
            : 'technician';

        $activationToken = Str::random(40);

        $staff = DB::transaction(function () use (
            $tenantId,
            $validated,
            $employeeRole,
            $staffNumber,
            $email,
            $initialPassword,
            $jobTitle,
            $departmentName,
            $userSystemRole,
            $activationToken
        ) {
            $staffUser = User::withoutGlobalScopes()->create([
                'name' => $validated['name'],
                'email' => $email,
                'phone' => $validated['phone'],
                'password' => Hash::make($initialPassword),
                'tenant_id' => $tenantId,
                'role' => $userSystemRole,
                'is_approved' => true,
            ]);

            $staff = Technician::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $staffUser->id,
                'name' => $validated['name'],
                'email' => $email,
                'phone' => $validated['phone'],
                'staff_id_number' => $staffNumber,
                'employee_role' => $employeeRole,
                'custom_role_title' => $validated['custom_role_title'] ?? null,
                'job_title' => $jobTitle,
                'department_name' => $departmentName,
                'assigned_zone' => $validated['assigned_zone'] ?: ($employeeRole === 'customer_support' ? 'Customer Care Desk' : 'All Field Zones'),
                'specialization' => $jobTitle,
                'employment_type' => 'full_time',
                'employment_status' => 'active',
                'portal_status' => 'active',
                'activation_token' => $activationToken,
                'activation_sent_at' => now(),
                'activated_at' => now(),
                'hire_date' => now()->toDateString(),
                'basic_salary' => (float) ($validated['basic_salary'] ?? 45000),
                'house_allowance' => 6000,
                'transport_allowance' => 4000,
                'currency' => 'KES',
                'annual_leave_entitlement' => 21,
                'sick_leave_entitlement' => 14,
                'loan_eligible' => true,
                'performance_rating' => 4.85,
                'is_available' => true,
            ]);

            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $staffUser->id,
                'title' => "Welcome to {$staff->portalName()} ({$staffNumber})",
                'message' => "Your account as {$staff->roleLabel()} has been created and approved. Sign in with Staff Number {$staffNumber} or email {$email}.",
                'type' => 'success',
                'action_url' => route('technician.portal'),
            ]);

            AuditLog::log('hr.staff_role_created', $staff, null, [
                'staff_number' => $staffNumber,
                'name' => $staff->name,
                'employee_role' => $employeeRole,
                'portal' => $staff->portalName(),
            ]);

            return $staff;
        });

        return redirect()->route('admin.user-approvals')
            ->with('success', "Staff member '{$staff->name}' ({$staff->staff_id_number}) created as {$staff->roleLabel()}! Login Email: {$staff->email} | Temp Password: {$initialPassword} — Dedicated {$staff->portalName()} is live.");
    }

    /**
     * Update an existing ISP Staff Member's Role, Clearance Status, or Portal Access.
     */
    public function updateStaffRole(Request $request, $staffId)
    {
        $authUser = auth()->user();
        $tenantId = (int) (app()->bound('current_tenant_id') ? app('current_tenant_id') : ($authUser->tenant_id ?: 1));

        $staff = Technician::withoutGlobalScopes()
            ->with('user')
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $staffId);

        $allowedRoles = implode(',', array_keys(Technician::EMPLOYEE_ROLES));
        $validated = $request->validate([
            'employee_role' => "required|string|in:{$allowedRoles}",
            'job_title' => 'nullable|string|max:100',
            'portal_status' => 'nullable|in:active,invited,suspended',
        ]);

        $newRole = $validated['employee_role'];
        $newJobTitle = !empty($validated['job_title'])
            ? $validated['job_title']
            : (Technician::EMPLOYEE_ROLES[$newRole] ?? $staff->job_title);

        $portalStatus = $validated['portal_status'] ?? 'active';

        $staff->update([
            'employee_role' => $newRole,
            'job_title' => $newJobTitle,
            'department_name' => $this->defaultDepartmentForRole($newRole),
            'portal_status' => $portalStatus,
            'employment_status' => $portalStatus === 'suspended' ? 'suspended' : 'active',
        ]);

        if ($staff->user) {
            $userSystemRole = in_array($newRole, ['billing_officer', 'finance_officer'], true)
                ? 'billing_officer'
                : 'technician';
            $staff->user->update([
                'role' => $staff->user->role === 'isp_admin' ? 'isp_admin' : $userSystemRole,
                'is_approved' => $portalStatus !== 'suspended',
            ]);
        }

        AuditLog::log('hr.staff_role_updated', $staff, null, [
            'staff_number' => $staff->staff_id_number,
            'employee_role' => $newRole,
            'portal_status' => $portalStatus,
        ]);

        return redirect()->route('admin.user-approvals')
            ->with('success', "Updated role for {$staff->name} ({$staff->staff_id_number}) to {$staff->roleLabel()} ({$staff->portalName()}).");
    }

    /**
     * Staff Role Approval Action: Validates tenant ownership.
     */
    public function approveUser(Request $request, $userId)
    {
        $authUser = auth()->user();
        $user = User::withoutGlobalScopes()->findOrFail((int) $userId);
        if (!$authUser->isSuperAdmin() && (int) $user->tenant_id !== (int) $authUser->tenant_id) {
            abort(403, 'Unauthorized. You may only approve staff members within your organization.');
        }

        $user->update(['is_approved' => true]);

        Technician::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->update(['portal_status' => 'active', 'employment_status' => 'active']);

        return back()->with('success', "Staff member '{$user->name}' cleared and portal activated.");
    }

    protected function generateStaffCode(int $tenantId, string $role): string
    {
        $prefix = match ($role) {
            'technician', 'field_installer' => 'FLD',
            'customer_support'              => 'CC',
            'noc_engineer', 'network_admin' => 'NOC',
            'billing_officer', 'finance_officer' => 'BIL',
            'sales_officer'                 => 'SLS',
            'storekeeper'                   => 'STR',
            default                         => 'STF',
        };

        $count = Technician::withoutGlobalScopes()->where('tenant_id', $tenantId)->count() + 1;
        $code = sprintf('%s-%04d', $prefix, $count);
        if (Technician::withoutGlobalScopes()->where('staff_id_number', $code)->exists()) {
            $code = $prefix . '-' . $tenantId . '-' . strtoupper(Str::random(4));
        }

        return $code;
    }

    protected function defaultDepartmentForRole(string $role): string
    {
        return match ($role) {
            'technician', 'field_installer' => 'Field Operations & Fiber Engineering',
            'customer_support'              => 'Customer Care & Subscriber Support',
            'noc_engineer', 'network_admin' => 'Network Operations Center (NOC)',
            'billing_officer', 'finance_officer' => 'Billing, Revenue & Finance',
            'sales_officer'                 => 'Sales, Marketing & Onboarding',
            'storekeeper'                   => 'Warehouse & Hardware Inventory',
            'department_manager'            => 'Operations Supervision & Dispatch',
            'hr_officer'                    => 'Human Resources & Administration',
            default                         => 'ISP Operations',
        };
    }

    /**
     * Company Branding & White-Label: Scoped to the authenticated ISP's tenant.
     */
    public function tenantBranding()
    {
        $tenantId = app()->bound('current_tenant_id') ? app('current_tenant_id') : auth()->user()?->tenant_id;
        $tenant = ($tenantId ? Tenant::find($tenantId) : null)
            ?? auth()->user()?->tenant
            ?? Tenant::first()
            ?? Tenant::create(['name' => 'Smartoh Technologies', 'status' => 'active']);

        return view('admin.tenant_branding', compact('tenant'));
    }

    /**
     * System Settings: ISP-specific operational settings.
     */
    public function systemSettings()
    {
        return view('admin.system_settings');
    }

    /**
     * Audit Trail Logs: Strictly scoped to actions taken by staff within this ISP tenant.
     */
    public function auditLogs()
    {
        $user = auth()->user();
        $tenantId = app()->bound('current_tenant_id') ? app('current_tenant_id') : $user->tenant_id;

        $query = AuditLog::with('user');
        if (!$user->isSuperAdmin()) {
            $query->where('tenant_id', $tenantId);
        }

        $logs = $query->latest()->paginate(20);
        return view('admin.audit_logs', compact('logs'));
    }

    /**
     * Mid-Cycle Proration: Under Billing & Invoicing Settings.
     */
    public function proration(BillingEngine $engine)
    {
        $tenantId = app()->bound('current_tenant_id') ? app('current_tenant_id') : auth()->user()->tenant_id;

        $plans = BillingPlan::where('tenant_id', $tenantId)->where('is_active', true)->get();
        if ($plans->isEmpty() && auth()->user()->isSuperAdmin()) {
            $plans = BillingPlan::where('is_active', true)->get();
        }

        $sampleClient = Client::where('tenant_id', $tenantId)->with('billingPlan')->first();

        return view('admin.proration', compact('plans', 'sampleClient'));
    }

    public function calculateProration(Request $request, BillingEngine $engine)
    {
        $request->validate([
            'client_id' => 'required|exists:clients,id',
            'new_plan_id' => 'required|exists:billing_plans,id',
        ]);

        $client = Client::with('billingPlan')->findOrFail($request->client_id);
        $newPlan = BillingPlan::findOrFail($request->new_plan_id);
        $oldPlan = $client->billingPlan ?? $newPlan;

        // Tenant ownership check
        $user = auth()->user();
        if (!$user->isSuperAdmin() && $client->tenant_id !== $user->tenant_id) {
            abort(403, 'Unauthorized cross-tenant client proration request.');
        }

        $calculation = $engine->calculateProration($oldPlan, $newPlan, $client);
        $netAdjustment = $calculation['new_charge'] - $calculation['unused_credit'];
        $calculation['net_adjustment'] = $netAdjustment;

        return back()->with('proration_result', $calculation)->with('success', "Prorated calculation complete: Net Adjustment KES {$netAdjustment}");
    }

    /**
     * Subscription & System Quotas (Parity view for /admin/system-plan & /SystemPlan)
     */
    public function systemPlan(\App\Services\SaaS\SubscriptionLifecycleService $lifecycle)
    {
        \App\Models\SaasPlan::ensureDefaultPlansExist();

        $tenantId = app()->bound('current_tenant_id') ? app('current_tenant_id') : auth()->user()?->tenant_id;
        $tenant = ($tenantId ? Tenant::find($tenantId) : null)
            ?? auth()->user()?->tenant
            ?? Tenant::first()
            ?? Tenant::create(['name' => 'Smartoh Technologies', 'status' => 'active']);

        $subscription = $lifecycle->ensureTenantHasSubscription($tenant);
        $plans = \App\Models\SaasPlan::where('is_active', true)->with('currentVersion')->orderBy('sort_order')->get();
        $changeRequests = $tenant->planChangeRequests()->with(['currentPlan', 'targetPlan', 'invoice'])->take(10)->get();

        $prorationPreviews = [];
        foreach ($plans as $plan) {
            $prorationPreviews[$plan->id] = $lifecycle->calculateTierProration($tenant, $plan);
        }

        return view('admin.system_plan', compact(
            'tenant',
            'subscription',
            'plans',
            'changeRequests',
            'prorationPreviews'
        ));
    }

    public function previewSystemPlanProration(Request $request, \App\Services\SaaS\SubscriptionLifecycleService $lifecycle)
    {
        return app(BillingController::class)->previewTierProration($request, $lifecycle);
    }

    public function requestSystemPlanChange(Request $request, \App\Services\SaaS\SubscriptionLifecycleService $lifecycle)
    {
        return app(BillingController::class)->requestTierChange($request, $lifecycle);
    }
}
