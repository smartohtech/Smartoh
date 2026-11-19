<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Device;
use App\Models\FiberInfrastructure;
use App\Models\InstallationJob;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\LeaveApplication;
use App\Models\MikroTikDevice;
use App\Models\RouterUnlockOperation;
use App\Models\StaffAttendance;
use App\Models\StaffLoan;
use App\Models\StaffLoanRepayment;
use App\Models\StaffRecord;
use App\Models\SupportTicket;
use App\Models\SystemNotification;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\TenantHrLoanPolicy;
use App\Models\TicketReply;
use App\Models\User;
use App\Services\Hr\StaffLoanCalculatorService;
use App\Services\UDIE\CapabilityEngine;
use App\Services\UDIE\DeviceIntelligenceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TechnicianPortalController extends Controller
{
    public function __construct(protected StaffLoanCalculatorService $calculator)
    {
    }

    /**
     * Ensure every employee (Technician) has their own dedicated, unique User account.
     * Prevents notifications, leave applications, or loan records from ever being shared
     * between two employees or mixed with the ISP Admin's user_id.
     */
    protected function ensureDedicatedStaffUser(Technician $technician, int $tenantId): User
    {
        $existingUser = $technician->user_id ? User::withoutGlobalScopes()->find($technician->user_id) : null;

        $sharedWithOtherStaff = $technician->user_id
            ? Technician::withoutGlobalScopes()
                ->where('user_id', $technician->user_id)
                ->where('id', '!=', $technician->id)
                ->exists()
            : false;

        $isAdminOrClientUser = $existingUser && in_array($existingUser->role, ['super_admin', 'isp_admin', 'tenant_admin', 'client'], true);

        if (!$existingUser || $isAdminOrClientUser || $sharedWithOtherStaff) {
            $staffCode = $technician->staff_id_number ?: ('STF-' . $tenantId . '-' . $technician->id);
            $email = $technician->getRawOriginal('email') ?: (strtolower($staffCode) . '@staff.smartoh.local');

            if (User::withoutGlobalScopes()->where('email', $email)->exists()) {
                $email = strtolower($staffCode) . '.' . $technician->id . '@staff.smartoh.local';
            }

            $userRole = in_array($technician->employee_role, ['billing_officer', 'finance_officer'], true)
                ? 'billing_officer'
                : 'technician';

            $existingUser = User::withoutGlobalScopes()->create([
                'name' => $technician->getRawOriginal('name') ?: ('Staff ' . $staffCode),
                'email' => $email,
                'phone' => $technician->phone ?: '+254700000000',
                'password' => Hash::make('Smartoh@' . random_int(1000, 9999)),
                'tenant_id' => $tenantId,
                'role' => $userRole,
                'is_approved' => true,
            ]);

            $technician->update([
                'user_id' => $existingUser->id,
                'email' => $technician->getRawOriginal('email') ?: $email,
            ]);
            $technician->setRelation('user', $existingUser);
        }

        // Keep employee's leave & loan user_id strictly bound to their own dedicated user_id
        LeaveApplication::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->where('user_id', '!=', $existingUser->id)
            ->update(['user_id' => $existingUser->id]);

        StaffLoan::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->where('user_id', '!=', $existingUser->id)
            ->update(['user_id' => $existingUser->id]);

        return $existingUser;
    }

    /**
     * Build a redirect back to the Staff Portal that preserves the exact individual employee context.
     */
    protected function portalRedirect(array $ctx, string $tab = 'dashboard')
    {
        $params = ['tab' => $tab];
        if ($ctx['user']->isIspAdmin()) {
            $params['preview_employee_id'] = $ctx['technician']->id;
        }
        return redirect()->route('technician.portal', $params);
    }

    /**
     * Resolve and isolate the current Employee (Technician / Staff) profile and ISP Tenant context.
     * Enforces:
     * - Super Admin is strictly prevented from automatically accessing private employee salary & loan records (403).
     * - Subscribers (clients) are blocked (403).
     * - Cross-ISP access is prevented.
     * - Every employee's data is strictly isolated to their own individual Technician & User identity.
     */
    protected function resolveTechnicianContext(Request $request): array
    {
        $user = Auth::user();
        if (!$user) {
            abort(401);
        }

        if ($user->isSuperAdmin()) {
            abort(403, 'Strict Privacy Isolation: Super Administrators do not have automatic access to private employee salary, loan, or personal records.');
        }

        if ($user->isClient()) {
            abort(403, 'Subscribers cannot access the Smartoh Staff Portal.');
        }

        $tenantId = (int) $user->tenant_id;
        if (!$tenantId) {
            abort(403, 'Your employee account is not bound to an active ISP tenant.');
        }

        $tenant = Tenant::findOrFail($tenantId);

        // Locate employee profile for authenticated user
        $technician = Technician::withoutGlobalScopes()
            ->with(['supervisor', 'department', 'site'])
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->first();

        // Allow ISP Admin to preview an employee's portal within their own ISP tenant if requested
        if ($user->isIspAdmin()) {
            $requestedPreviewId = $request->input('preview_employee_id');
            if (!empty($requestedPreviewId)) {
                $previewId = (int) $requestedPreviewId;
                session(['active_preview_employee_id' => $previewId]);
                Cookie::queue('active_preview_employee_id', (string) $previewId, 60 * 24 * 7);
            } else {
                $previewId = (int) (session('active_preview_employee_id') ?: $request->cookie('active_preview_employee_id', 0));
                if ($previewId > 0) {
                    session(['active_preview_employee_id' => $previewId]);
                }
            }

            if ($previewId > 0) {
                $preview = Technician::withoutGlobalScopes()
                    ->with(['supervisor', 'department', 'site'])
                    ->where('tenant_id', $tenantId)
                    ->where('id', $previewId)
                    ->first();
                if ($preview) {
                    $technician = $preview;
                }
            }

            // Prefer showing an employed staff member rather than the ISP Admin owner if no preview was selected
            if (!$technician || !$previewId) {
                $firstEmployedStaff = Technician::withoutGlobalScopes()
                    ->with(['supervisor', 'department', 'site'])
                    ->where('tenant_id', $tenantId)
                    ->whereHas('user', fn($q) => $q->whereNotIn('role', ['isp_admin', 'super_admin', 'client']))
                    ->first();
                if (!$firstEmployedStaff) {
                    $firstEmployedStaff = Technician::withoutGlobalScopes()
                        ->with(['supervisor', 'department', 'site'])
                        ->where('tenant_id', $tenantId)
                        ->first();
                }
                if ($firstEmployedStaff) {
                    $technician = $firstEmployedStaff;
                    session(['active_preview_employee_id' => $technician->id]);
                    Cookie::queue('active_preview_employee_id', (string) $technician->id, 60 * 24 * 7);
                }
            }
        }

        if (!$technician) {
            $staffCode = 'STF-' . $tenantId . '-' . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
            if (Technician::withoutGlobalScopes()->where('staff_id_number', $staffCode)->exists()) {
                $staffCode = 'STF-' . $tenantId . '-' . $user->id . '-' . strtoupper(Str::random(3));
            }

            $mappedRole = in_array($user->role, array_keys(Technician::EMPLOYEE_ROLES), true)
                ? $user->role
                : 'technician';

            $technician = Technician::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'staff_id_number' => $staffCode,
                'phone' => $user->phone ?: '+254700000000',
                'employee_role' => $mappedRole,
                'department_name' => 'Field Operations & Network Engineering',
                'specialization' => 'Fiber FTTH, GPON & MikroTik Operations',
                'job_title' => Technician::EMPLOYEE_ROLES[$mappedRole] ?? 'Field Network Engineer',
                'assigned_zone' => 'Metro Core & FTTH Zones',
                'employment_type' => 'full_time',
                'employment_status' => 'active',
                'portal_status' => 'active',
                'activated_at' => now(),
                'hire_date' => now()->subMonths(12)->toDateString(),
                'basic_salary' => 55000.00,
                'house_allowance' => 8000.00,
                'transport_allowance' => 5000.00,
                'currency' => 'KES',
                'bank_name' => 'Equity Bank Kenya',
                'bank_account_number' => '0180293847102',
                'mpesa_payroll_phone' => $user->phone ?: '+254700000000',
                'annual_leave_entitlement' => 21,
                'annual_leave_used' => 3,
                'sick_leave_entitlement' => 14,
                'sick_leave_used' => 1,
                'compassionate_leave_entitlement' => 7,
                'compassionate_leave_used' => 0,
                'paternity_maternity_entitlement' => 14,
                'paternity_maternity_used' => 0,
                'loan_eligible' => true,
                'max_loan_multiplier' => 3.00,
                'performance_rating' => 4.85,
                'is_available' => true,
                'last_active_at' => now(),
            ]);
        }

        if (in_array($technician->portal_status, ['suspended', 'deactivated'], true)) {
            abort(403, 'Your Staff Portal account has been ' . $technician->portal_status . ' by your ISP Employer.');
        }

        // Guarantee every employee has their own dedicated User account so notifications & records never bleed across staff
        $this->ensureDedicatedStaffUser($technician, $tenantId);

        $policy = TenantHrLoanPolicy::forTenant($tenantId);

        return [
            'user' => $user,
            'tenant' => $tenant,
            'tenant_id' => $tenantId,
            'technician' => $technician,
            'policy' => $policy,
        ];
    }

    /**
     * Render the Standalone Smartoh Staff Portal (Employee Self-Service Portal).
     */
    public function index(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        /** @var Technician $technician */
        $technician = $ctx['technician'];
        /** @var Tenant $tenant */
        $tenant = $ctx['tenant'];
        /** @var TenantHrLoanPolicy $policy */
        $policy = $ctx['policy'];
        $tenantId = $ctx['tenant_id'];

        $activeTab = $request->query('tab', 'dashboard');

        // 1. Assigned Installation & Maintenance Jobs (Strictly Individual to $technician->id)
        $jobs = InstallationJob::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->with(['client'])
            ->orderByDesc('scheduled_at')
            ->get();

        $jobStats = [
            'total' => $jobs->count(),
            'pending' => $jobs->whereIn('status', ['scheduled', 'in_progress', 'pending'])->count(),
            'completed' => $jobs->where('status', 'completed')->count(),
            'overdue' => $jobs->filter(function ($j) {
                return in_array($j->status, ['scheduled', 'in_progress', 'pending'], true)
                    && $j->scheduled_at
                    && $j->scheduled_at->isPast();
            })->count(),
        ];

        // 2. Role-Adaptive Workbench Metrics for Non-Technician Roles (Customer Care Staff Availability & Task Assignment, NOC, Billing, etc.)
        $roleWorkbench = $this->buildRoleWorkbenchData($technician, $tenantId);

        // 3. Attendance & Working History (Strictly Individual to $technician->id)
        $todayAttendance = StaffAttendance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->whereDate('work_date', now()->toDateString())
            ->first();

        $attendances = StaffAttendance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->with('approver')
            ->orderByDesc('work_date')
            ->limit(45)
            ->get();

        // 4. Leave Applications & Balances (Strictly Individual to $technician->id)
        $leaves = LeaveApplication::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->with('reviewer')
            ->orderByDesc('created_at')
            ->get();

        // 5. Staff Loans, Schedules & Repayments (Strictly Individual to $technician->id)
        $loans = StaffLoan::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->with(['schedules', 'repayments', 'reviewer', 'disburser'])
            ->orderByDesc('created_at')
            ->get();

        $repayments = StaffLoanRepayment::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->with('loan')
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get();

        // 6. Announcements, Personal Documents & Individual Notifications
        $announcements = StaffRecord::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('record_type', 'announcement')
            ->where('is_confidential_admin_only', false)
            ->where(function ($q) use ($technician) {
                $q->whereNull('technician_id')->orWhere('technician_id', $technician->id);
            })
            ->latest()
            ->limit(12)
            ->get();

        // Personal employment documents, payslips, reviews & loan agreements strictly isolated to $technician->id
        $documents = StaffRecord::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_confidential_admin_only', false)
            ->where('technician_id', $technician->id)
            ->whereIn('record_type', ['document', 'payroll_record', 'performance_review', 'loan_agreement', 'award'])
            ->latest()
            ->get();

        // Notifications strictly isolated to this individual employee's dedicated user_id (never mixed with ISP Admin or other staff)
        $ownLeaveRefs = $leaves->pluck('reference_number')->filter()->all();
        $ownLoanNums = $loans->pluck('loan_number')->filter()->all();

        $notifications = SystemNotification::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $technician->user_id)
            ->latest()
            ->limit(40)
            ->get()
            ->filter(function ($notif) use ($ownLeaveRefs, $ownLoanNums, $technician) {
                $haystack = ($notif->title ?? '') . ' ' . ($notif->message ?? '');
                if (preg_match('/\b(LV-\d{6}-[A-Z0-9]+)\b/', $haystack, $m)) {
                    return in_array($m[1], $ownLeaveRefs, true);
                }
                if (preg_match('/\b(LN-\d{6}-[A-Z0-9]+)\b/', $haystack, $m)) {
                    return in_array($m[1], $ownLoanNums, true);
                }
                if (preg_match('/\b((?:STF|FLD|CC|NOC|BIL|SLS|STR)-[A-Z0-9-]+)\b/', $haystack, $m)) {
                    return strcasecmp($m[1], (string) $technician->staff_id_number) === 0;
                }
                return true;
            })
            ->values();

        $tenantStaffList = $ctx['user']->isIspAdmin()
            ? Technician::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->orderBy('name')
                ->get()
            : collect([$technician]);

        // Assigned & site-relevant tenant devices from the shared Device Registry (strictly tenant-isolated)
        $assignedDevices = collect();
        $deviceOperationHistory = collect();
        try {
            $intelligence = app(DeviceIntelligenceService::class);
            $capEngine = app(CapabilityEngine::class);
            $intelligence->syncTenantHardwareIntoRegistry($tenantId);

            $clientIds = $jobs->pluck('client_id')->filter()->unique()->all();
            $devQuery = Device::withoutGlobalScopes()
                ->with(['deviceModel', 'tenantDeviceModel', 'parentDevice', 'childDevices', 'customer', 'networkSegment'])
                ->where('tenant_id', $tenantId);

            if (!empty($clientIds)) {
                $devQuery->orderByRaw('CASE WHEN customer_id IN (' . implode(',', array_map('intval', $clientIds)) . ') THEN 0 ELSE 1 END');
            }

            $assignedDevices = $devQuery->latest('last_seen')->limit(15)->get()->map(function (Device $dev) use ($capEngine) {
                $dev->setAttribute('recovery_compat', $capEngine->evaluateRecoveryCompatibility($dev, RouterUnlockOperation::OP_ROUTER_UNLOCK));
                $dev->setAttribute('hotspot_compat', $capEngine->evaluateHotspotCapabilities($dev));
                return $dev;
            });

            $deviceOperationHistory = RouterUnlockOperation::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->latest('id')
                ->limit(10)
                ->get();
        } catch (\Throwable) {
            // Safe fallback if optional tables not yet populated
        }

        return view('technician_portal.index', compact(
            'tenant',
            'technician',
            'policy',
            'activeTab',
            'jobs',
            'jobStats',
            'roleWorkbench',
            'todayAttendance',
            'attendances',
            'leaves',
            'loans',
            'repayments',
            'announcements',
            'documents',
            'notifications',
            'tenantStaffList',
            'assignedDevices',
            'deviceOperationHistory'
        ));
    }

    /**
     * Build dynamic role-specific workbench data so each employee role gets relevant tools.
     * Customer Care role gets full visibility into all Engaged Staff and Free Staff for easy task assignment.
     */
    protected function buildRoleWorkbenchData(Technician $technician, int $tenantId): array
    {
        $role = $technician->employee_role ?: 'technician';

        $data = [
            'role' => $role,
            'role_label' => $technician->roleLabel(),
            'is_field_role' => $technician->isFieldTechnicianRole(),
            'metrics' => [],
            'items' => [],
            'free_staff' => collect(),
            'engaged_staff' => collect(),
            'on_leave_staff' => collect(),
            'all_staff' => collect(),
            'active_field_jobs' => collect(),
        ];

        try {
            if (in_array($role, ['noc_engineer', 'network_admin'], true)) {
                $routers = class_exists(MikroTikDevice::class)
                    ? MikroTikDevice::withoutGlobalScopes()->where('tenant_id', $tenantId)->limit(10)->get()
                    : collect();
                $data['metrics'] = [
                    ['label' => 'Monitored BNG / Routers', 'value' => $routers->count()],
                    ['label' => 'Online Nodes', 'value' => $routers->where('status', 'online')->count()],
                    ['label' => 'Assigned NOC Zone', 'value' => $technician->assigned_zone ?: 'Core NOC'],
                ];
                $data['items'] = $routers;
            } elseif (in_array($role, ['billing_officer', 'finance_officer'], true)) {
                $invoices = class_exists(Invoice::class)
                    ? Invoice::withoutGlobalScopes()->where('tenant_id', $tenantId)->latest()->limit(10)->get()
                    : collect();
                $data['metrics'] = [
                    ['label' => 'Recent Invoices', 'value' => $invoices->count()],
                    ['label' => 'Unpaid Invoices', 'value' => $invoices->where('status', 'unpaid')->count()],
                    ['label' => 'Finance Queue', 'value' => 'Active'],
                ];
                $data['items'] = $invoices;
            } elseif (in_array($role, ['customer_support', 'sales_officer'], true)) {
                $tickets = class_exists(SupportTicket::class)
                    ? SupportTicket::withoutGlobalScopes()
                        ->with(['client', 'assignedUser', 'replies'])
                        ->where('tenant_id', $tenantId)
                        ->latest()
                        ->limit(35)
                        ->get()
                    : collect();

                $clients = class_exists(Client::class)
                    ? Client::withoutGlobalScopes()->where('tenant_id', $tenantId)->orderBy('name')->limit(100)->get()
                    : collect();

                // Fetch all active/scheduled installation & maintenance jobs across the tenant
                $activeFieldJobs = InstallationJob::withoutGlobalScopes()
                    ->with(['client', 'technician'])
                    ->where('tenant_id', $tenantId)
                    ->whereIn('status', ['scheduled', 'in_progress'])
                    ->orderBy('scheduled_at')
                    ->get();

                // Fetch today's approved leaves to know who is on leave
                $today = now()->toDateString();
                $onLeaveTechIds = LeaveApplication::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $today)
                    ->whereDate('return_date', '>', $today)
                    ->pluck('technician_id')
                    ->all();

                // Fetch all ISP staff to classify into Engaged Staff vs Free Staff for easy task assignment
                $allStaffMembers = Technician::withoutGlobalScopes()
                    ->with(['user', 'supervisor'])
                    ->where('tenant_id', $tenantId)
                    ->orderBy('name')
                    ->get()
                    ->map(function (Technician $st) use ($activeFieldJobs, $tickets, $onLeaveTechIds) {
                        $staffJobs = $activeFieldJobs->where('technician_id', $st->id)->values();
                        $staffTickets = $st->user_id
                            ? $tickets->where('assigned_user_id', $st->user_id)
                                ->whereIn('status', ['open', 'in_progress'])
                                ->values()
                            : collect();

                        $activeTaskCount = $staffJobs->count() + $staffTickets->count();
                        $isOnLeave = $st->employment_status !== 'active' || in_array($st->id, $onLeaveTechIds, true);

                        if ($isOnLeave) {
                            $availabilityState = 'on_leave';
                        } elseif ($activeTaskCount > 0 || !$st->is_available) {
                            $availabilityState = 'engaged';
                        } else {
                            $availabilityState = 'free';
                        }

                        $st->setAttribute('active_jobs_list', $staffJobs);
                        $st->setAttribute('active_tickets_list', $staffTickets);
                        $st->setAttribute('active_tasks_count', $activeTaskCount);
                        $st->setAttribute('availability_state', $availabilityState);

                        return $st;
                    });

                $freeStaff = $allStaffMembers->where('availability_state', 'free')->values();
                $engagedStaff = $allStaffMembers->where('availability_state', 'engaged')->values();
                $onLeaveStaff = $allStaffMembers->where('availability_state', 'on_leave')->values();

                // Sort assignable staff with Free Staff first for easy task assignment
                $assignableStaff = $freeStaff->concat($engagedStaff)->values();

                $data['metrics'] = [
                    ['label' => 'Free / Available Staff', 'value' => $freeStaff->count()],
                    ['label' => 'Engaged / On-Task Staff', 'value' => $engagedStaff->count()],
                    ['label' => 'Open / In-Progress Tickets', 'value' => $tickets->whereIn('status', ['open', 'in_progress'])->count()],
                    ['label' => 'Active Field Dispatch Jobs', 'value' => $activeFieldJobs->count()],
                ];
                $data['items'] = $tickets;
                $data['clients'] = $clients;
                $data['free_staff'] = $freeStaff;
                $data['engaged_staff'] = $engagedStaff;
                $data['on_leave_staff'] = $onLeaveStaff;
                $data['all_staff'] = $assignableStaff;
                $data['active_field_jobs'] = $activeFieldJobs;
            } elseif ($role === 'storekeeper') {
                $inventory = class_exists(InventoryItem::class)
                    ? InventoryItem::withoutGlobalScopes()->where('tenant_id', $tenantId)->limit(10)->get()
                    : collect();
                $data['metrics'] = [
                    ['label' => 'SKU Categories', 'value' => $inventory->count()],
                    ['label' => 'Warehouse Site', 'value' => $technician->assigned_zone ?: 'Central Store'],
                ];
                $data['items'] = $inventory;
            } else {
                $subordinates = Technician::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('supervisor_id', $technician->id)
                    ->get();
                $data['metrics'] = [
                    ['label' => 'Direct Reports', 'value' => $subordinates->count()],
                    ['label' => 'Department', 'value' => $technician->department_name ?: 'Operations'],
                ];
                $data['items'] = $subordinates;
            }
        } catch (\Throwable $e) {
            // Safe fallback if optional table is empty
        }

        return $data;
    }

    /**
     * Resolve or auto-create a fallback Subscriber Client when Customer Care logs a walk-in task/ticket.
     */
    protected function resolveClientForCustomerCare(int $tenantId, ?int $clientId): Client
    {
        if ($clientId) {
            $client = Client::withoutGlobalScopes()->where('tenant_id', $tenantId)->find($clientId);
            if ($client) {
                return $client;
            }
        }

        $firstClient = Client::withoutGlobalScopes()->where('tenant_id', $tenantId)->first();
        if ($firstClient) {
            return $firstClient;
        }

        return Client::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'account_number' => 'SUB-' . $tenantId . '-' . random_int(1000, 9999),
            'name' => 'Walk-In / General Subscriber',
            'phone' => '+254700000000',
            'email' => 'subscriber@smartoh.local',
            'connection_type' => 'pppoe',
            'status' => 'active',
        ]);
    }

    /**
     * Recompute a staff member's is_available flag based on whether they have any active field jobs or open tickets.
     */
    protected function syncStaffAvailabilityStatus(Technician $staff, int $tenantId): void
    {
        $activeJobsCount = InstallationJob::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $staff->id)
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->count();

        $activeTicketsCount = $staff->user_id
            ? SupportTicket::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('assigned_user_id', $staff->user_id)
                ->whereIn('status', ['open', 'in_progress'])
                ->count()
            : 0;

        $staff->update([
            'is_available' => ($activeJobsCount + $activeTicketsCount) === 0 && $staff->employment_status === 'active',
        ]);
    }

    /**
     * Clock-In or Clock-Out Attendance.
     */
    public function clockAttendance(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];
        $tenantId = $ctx['tenant_id'];

        $action = $request->input('action') ?: $request->input('action_type', 'clock_in');
        $workMode = $request->input('work_mode', 'field');
        $location = $request->input('location_note') ?: $request->input('check_in_location', 'Main POP / Field Dispatch');

        $today = now()->toDateString();
        $attendance = StaffAttendance::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('technician_id', $technician->id)
            ->whereDate('work_date', $today)
            ->first();

        if ($action === 'clock_in') {
            if (!$attendance) {
                $attendance = StaffAttendance::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'technician_id' => $technician->id,
                    'site_id' => $technician->site_id,
                    'work_date' => $today,
                    'clock_in_at' => now(),
                    'status' => 'present',
                    'work_mode' => $workMode,
                    'check_in_location' => $location,
                    'notes' => $request->input('notes'),
                ]);
            }
            $this->syncStaffAvailabilityStatus($technician, $tenantId);
            $technician->update(['last_active_at' => now()]);
            $msg = 'Shift clock-in recorded at ' . now()->format('H:i') . '.';
        } else {
            if (!$attendance) {
                return back()->with('error', 'Please clock in first before clocking out.');
            }
            $clockIn = $attendance->clock_in_at ?: now()->subHours(8);
            $hours = round(max(0.1, $clockIn->diffInMinutes(now()) / 60.0), 2);
            $attendance->update([
                'clock_out_at' => now(),
                'hours_worked' => $hours,
                'notes' => $request->input('notes') ?: $attendance->notes,
            ]);
            $msg = "Shift clock-out recorded at " . now()->format('H:i') . " ({$hours} hrs worked).";
        }

        AuditLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $technician->user_id ?: $ctx['user']->id,
            'event' => 'staff_portal.attendance.' . $action,
            'auditable_type' => StaffAttendance::class,
            'auditable_id' => $attendance->id,
            'new_values' => ['work_date' => $today, 'action' => $action, 'work_mode' => $workMode],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'attendance')->with('success', $msg);
    }

    /**
     * Submit an Attendance Correction Request for Supervisor / ISP Admin approval (Requirement 6B & 7).
     */
    public function requestAttendanceCorrection(Request $request, $attendanceId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $attendance = StaffAttendance::withoutGlobalScopes()
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('technician_id', $ctx['technician']->id)
            ->findOrFail((int) $attendanceId);

        $validated = $request->validate([
            'requested_clock_in'  => 'required|string|max:30',
            'requested_clock_out' => 'required|string|max:30',
            'correction_reason'   => 'required|string|max:500',
        ]);

        $dateStr = $attendance->work_date->toDateString();
        $reqIn = Carbon::parse($dateStr . ' ' . $validated['requested_clock_in']);
        $reqOut = Carbon::parse($dateStr . ' ' . $validated['requested_clock_out']);

        $attendance->update([
            'correction_requested' => true,
            'requested_clock_in_at' => $reqIn,
            'requested_clock_out_at' => $reqOut,
            'correction_reason' => $validated['correction_reason'],
            'correction_status' => 'pending',
        ]);

        AuditLog::create([
            'tenant_id' => $ctx['tenant_id'],
            'user_id' => $ctx['technician']->user_id ?: $ctx['user']->id,
            'event' => 'staff_portal.attendance.correction_requested',
            'auditable_type' => StaffAttendance::class,
            'auditable_id' => $attendance->id,
            'new_values' => [
                'work_date' => $dateStr,
                'requested_clock_in_at' => $reqIn->toDateTimeString(),
                'requested_clock_out_at' => $reqOut->toDateTimeString(),
                'reason' => $validated['correction_reason'],
            ],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'attendance')
            ->with('success', 'Attendance correction request submitted to your supervisor / ISP Admin for approval.');
    }

    /**
     * Technician Workbench: Update Installation / Maintenance Job Progress, GPS Check-in, Equipment Used & Customer Signature (Requirement 6G).
     */
    public function updateWorkbenchJob(Request $request, $jobId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $job = InstallationJob::withoutGlobalScopes()
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('technician_id', $ctx['technician']->id)
            ->findOrFail((int) $jobId);

        $validated = $request->validate([
            'status'                  => 'required|in:scheduled,in_progress,completed',
            'fiber_cable_meters'      => 'nullable|numeric|min:0|max:10000',
            'optical_power_rx_dbm'    => 'nullable|numeric|min:-50|max:10',
            'installed_cpe_serial'    => 'nullable|string|max:100',
            'installed_ont_serial'    => 'nullable|string|max:100',
            'equipment_used'          => 'nullable|string|max:500',
            'gps_checkin_lat'         => 'nullable|numeric',
            'gps_checkin_lng'         => 'nullable|numeric',
            'customer_signature_name' => 'nullable|string|max:120',
            'technician_notes'        => 'nullable|string|max:1500',
        ]);

        $equipmentList = !empty($validated['equipment_used'])
            ? array_values(array_filter(array_map('trim', explode(',', $validated['equipment_used']))))
            : ($job->equipment_used_json ?? []);

        $job->update([
            'status' => $validated['status'],
            'fiber_cable_meters' => $validated['fiber_cable_meters'] ?? $job->fiber_cable_meters,
            'optical_power_rx_dbm' => $validated['optical_power_rx_dbm'] ?? $job->optical_power_rx_dbm,
            'installed_cpe_serial' => $validated['installed_cpe_serial'] ?? $job->installed_cpe_serial,
            'installed_ont_serial' => $validated['installed_ont_serial'] ?? $job->installed_ont_serial,
            'equipment_used_json' => $equipmentList,
            'gps_checkin_lat' => $validated['gps_checkin_lat'] ?? $job->gps_checkin_lat,
            'gps_checkin_lng' => $validated['gps_checkin_lng'] ?? $job->gps_checkin_lng,
            'gps_checked_in_at' => (!empty($validated['gps_checkin_lat']) && !$job->gps_checked_in_at) ? now() : $job->gps_checked_in_at,
            'customer_signature_name' => $validated['customer_signature_name'] ?? $job->customer_signature_name,
            'technician_notes' => $validated['technician_notes'] ?? $job->technician_notes,
            'completed_at' => $validated['status'] === 'completed' ? ($job->completed_at ?: now()) : null,
        ]);

        // Automatically update staff Free / Engaged status based on remaining active jobs
        $this->syncStaffAvailabilityStatus($ctx['technician'], $ctx['tenant_id']);

        AuditLog::create([
            'tenant_id' => $ctx['tenant_id'],
            'user_id' => $ctx['technician']->user_id ?: $ctx['user']->id,
            'event' => 'staff_portal.workbench_job.updated',
            'auditable_type' => InstallationJob::class,
            'auditable_id' => $job->id,
            'new_values' => [
                'job_number' => $job->job_number,
                'status' => $job->status,
                'optical_power_rx_dbm' => $job->optical_power_rx_dbm,
                'customer_signature_name' => $job->customer_signature_name,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'jobs')
            ->with('success', "Job {$job->job_number} updated ({$job->status}).");
    }

    /**
     * Customer Care Portal: Assign a Field Installation/Maintenance Task OR Support Ticket to any Free/Engaged Staff Member.
     */
    public function assignCustomerCareTask(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $tenantId = $ctx['tenant_id'];
        $dispatcher = $ctx['technician'];

        $validated = $request->validate([
            'assigned_technician_id' => 'required|integer',
            'task_type'              => 'required|in:field_job,support_ticket,both',
            'client_id'              => 'nullable|integer',
            'subject'                => 'required|string|max:180',
            'category'               => 'nullable|string|max:80',
            'priority'               => 'required|in:low,medium,high,critical,urgent',
            'scheduled_at'           => 'nullable|date',
            'description'            => 'required|string|max:2000',
        ]);

        $targetStaff = Technician::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $validated['assigned_technician_id']);

        $this->ensureDedicatedStaffUser($targetStaff, $tenantId);

        $client = $this->resolveClientForCustomerCare($tenantId, !empty($validated['client_id']) ? (int) $validated['client_id'] : null);
        $createdRefs = [];

        // 1. Create Field Installation / Maintenance Job if requested
        if (in_array($validated['task_type'], ['field_job', 'both'], true)) {
            $jobNumber = 'JOB-' . now()->format('Ym') . '-' . strtoupper(Str::random(4));
            $scheduledAt = !empty($validated['scheduled_at']) ? Carbon::parse($validated['scheduled_at']) : now()->addHour();

            $job = InstallationJob::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'site_id' => $targetStaff->site_id,
                'client_id' => $client->id,
                'technician_id' => $targetStaff->id,
                'job_number' => $jobNumber,
                'scheduled_at' => $scheduledAt,
                'status' => 'scheduled',
                'technician_notes' => "[Assigned by {$dispatcher->name} ({$dispatcher->staff_id_number})] {$validated['subject']}: {$validated['description']}",
            ]);

            $createdRefs[] = $jobNumber;

            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $targetStaff->user_id,
                'title' => "New Field Task Assigned ({$jobNumber})",
                'message' => "Customer Care ({$dispatcher->name}) assigned field job {$jobNumber} for subscriber {$client->name}: {$validated['subject']}.",
                'type' => 'info',
                'action_url' => route('technician.portal', ['tab' => 'jobs']),
            ]);
        }

        // 2. Create Subscriber Support Ticket if requested
        if (in_array($validated['task_type'], ['support_ticket', 'both'], true)) {
            $ticketNumber = 'TKT-' . now()->format('Ym') . '-' . strtoupper(Str::random(4));
            $mappedCategory = $this->mapTicketCategory($validated['category'] ?? 'no_internet');
            $mappedPriority = $validated['priority'] === 'critical' ? 'urgent' : $validated['priority'];

            $ticket = SupportTicket::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'client_id' => $client->id,
                'assigned_user_id' => $targetStaff->user_id,
                'ticket_number' => $ticketNumber,
                'subject' => $validated['subject'],
                'category' => $mappedCategory,
                'priority' => $mappedPriority,
                'status' => 'in_progress',
                'sla_due_at' => now()->addHours($mappedPriority === 'urgent' ? 4 : 12),
            ]);

            TicketReply::create([
                'support_ticket_id' => $ticket->id,
                'user_id' => $dispatcher->user_id ?: $ctx['user']->id,
                'is_client_reply' => false,
                'message' => "[Assigned to {$targetStaff->name} ({$targetStaff->staff_id_number}) by {$dispatcher->name}]: " . $validated['description'],
            ]);

            $createdRefs[] = $ticketNumber;

            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $targetStaff->user_id,
                'title' => "Support Ticket Assigned ({$ticketNumber})",
                'message' => "Customer Care ({$dispatcher->name}) assigned ticket {$ticketNumber} ({$validated['subject']}) for {$client->name} to your queue.",
                'type' => 'info',
                'action_url' => route('technician.portal', ['tab' => 'jobs']),
            ]);
        }

        // Mark target staff as Engaged
        $targetStaff->update(['is_available' => false]);

        AuditLog::log('customer_care.task_assigned', $targetStaff, null, [
            'assigned_to_staff' => $targetStaff->staff_id_number,
            'assigned_to_name' => $targetStaff->name,
            'dispatched_by' => $dispatcher->staff_id_number,
            'references' => $createdRefs,
        ]);

        return $this->portalRedirect($ctx, 'jobs')
            ->with('success', 'Task (' . implode(' & ', $createdRefs) . ") assigned to {$targetStaff->name} ({$targetStaff->staff_id_number}). {$targetStaff->name} is now marked as Engaged and notified.");
    }

    /**
     * Customer Care Portal: Toggle a staff member's Free / Engaged availability status.
     */
    public function toggleStaffAvailability(Request $request, $staffId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $tenantId = $ctx['tenant_id'];

        $staff = Technician::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $staffId);

        $newAvailable = $request->has('is_available')
            ? $request->boolean('is_available')
            : !$staff->is_available;

        $staff->update(['is_available' => $newAvailable]);

        return $this->portalRedirect($ctx, 'jobs')
            ->with('success', "{$staff->name} ({$staff->staff_id_number}) marked as " . ($newAvailable ? 'FREE / Available for Task Assignment' : 'ENGAGED / Busy') . '.');
    }

    /**
     * Map human-readable category strings to the support_tickets enum values.
     */
    protected function mapTicketCategory(string $raw): string
    {
        $lower = strtolower($raw);
        if (str_contains($lower, 'connectivity') || str_contains($lower, 'los') || str_contains($lower, 'no_internet')) {
            return 'no_internet';
        }
        if (str_contains($lower, 'speed') || str_contains($lower, 'slow')) {
            return 'slow_speeds';
        }
        if (str_contains($lower, 'billing') || str_contains($lower, 'mpesa')) {
            return 'billing';
        }
        if (str_contains($lower, 'relocat') || str_contains($lower, 'install')) {
            return 'relocation';
        }
        if (str_contains($lower, 'router') || str_contains($lower, 'wi-fi') || str_contains($lower, 'ont')) {
            return 'router_replacement';
        }
        return in_array($raw, ['no_internet', 'slow_speeds', 'billing', 'relocation', 'router_replacement', 'other'], true)
            ? $raw
            : 'other';
    }

    /**
     * Customer Care Portal: Log a new Subscriber Support Ticket directly from the Customer Care Workbench (with optional staff assignment).
     */
    public function storeCustomerCareTicket(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $tenantId = $ctx['tenant_id'];
        $technician = $ctx['technician'];

        $validated = $request->validate([
            'client_id' => 'nullable|integer',
            'assigned_technician_id' => 'nullable|integer',
            'subject' => 'required|string|max:180',
            'category' => 'nullable|string|max:80',
            'priority' => 'required|in:low,medium,high,critical,urgent',
            'description' => 'required|string|max:2000',
        ]);

        $targetStaff = $technician;
        if (!empty($validated['assigned_technician_id'])) {
            $foundStaff = Technician::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->find((int) $validated['assigned_technician_id']);
            if ($foundStaff) {
                $targetStaff = $foundStaff;
                $this->ensureDedicatedStaffUser($targetStaff, $tenantId);
            }
        }

        $client = $this->resolveClientForCustomerCare($tenantId, !empty($validated['client_id']) ? (int) $validated['client_id'] : null);
        $ticketNumber = 'TKT-' . now()->format('Ym') . '-' . strtoupper(Str::random(4));
        $mappedCategory = $this->mapTicketCategory($validated['category'] ?? 'no_internet');
        $mappedPriority = $validated['priority'] === 'critical' ? 'urgent' : $validated['priority'];

        $ticket = SupportTicket::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'client_id' => $client->id,
            'assigned_user_id' => $targetStaff->user_id ?: $ctx['user']->id,
            'ticket_number' => $ticketNumber,
            'subject' => $validated['subject'],
            'category' => $mappedCategory,
            'priority' => $mappedPriority,
            'status' => 'open',
            'sla_due_at' => now()->addHours($mappedPriority === 'urgent' ? 4 : 12),
        ]);

        TicketReply::create([
            'support_ticket_id' => $ticket->id,
            'user_id' => $technician->user_id ?: $ctx['user']->id,
            'is_client_reply' => false,
            'message' => "[Logged by {$technician->name} ({$technician->staff_id_number}) — Assigned to {$targetStaff->name} ({$targetStaff->staff_id_number})]: " . $validated['description'],
        ]);

        if ($targetStaff->id !== $technician->id) {
            $targetStaff->update(['is_available' => false]);
            SystemNotification::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'user_id' => $targetStaff->user_id,
                'title' => "Support Ticket Assigned ({$ticketNumber})",
                'message' => "Customer Care ({$technician->name}) assigned support ticket {$ticketNumber} ({$validated['subject']}) to you.",
                'type' => 'info',
                'action_url' => route('technician.portal', ['tab' => 'jobs']),
            ]);
        }

        AuditLog::log('customer_care.ticket_created', $ticket, null, [
            'ticket_number' => $ticketNumber,
            'subject' => $ticket->subject,
            'created_by_staff' => $technician->staff_id_number,
            'assigned_to_staff' => $targetStaff->staff_id_number,
        ]);

        return $this->portalRedirect($ctx, 'jobs')
            ->with('success', "Support Ticket {$ticketNumber} logged and assigned to {$targetStaff->name} ({$targetStaff->staff_id_number}).");
    }

    /**
     * Customer Care Portal: Update Subscriber Ticket Status, Reassign Staff & Add Resolution Notes from the Customer Care Workbench.
     */
    public function updateCustomerCareTicket(Request $request, $ticketId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $tenantId = $ctx['tenant_id'];
        $technician = $ctx['technician'];

        $ticket = SupportTicket::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $ticketId);

        $validated = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
            'assigned_technician_id' => 'nullable|integer',
            'resolution_notes' => 'nullable|string|max:1500',
        ]);

        $assignedUserId = $ticket->assigned_user_id;
        $reassignedStaff = null;

        if (!empty($validated['assigned_technician_id'])) {
            $reassignedStaff = Technician::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->find((int) $validated['assigned_technician_id']);
            if ($reassignedStaff) {
                $this->ensureDedicatedStaffUser($reassignedStaff, $tenantId);
                $assignedUserId = $reassignedStaff->user_id;
            }
        }

        $ticket->update([
            'status' => $validated['status'],
            'assigned_user_id' => $assignedUserId,
        ]);

        if (!empty($validated['resolution_notes']) || $reassignedStaff) {
            $notePrefix = "[" . now()->format('d M H:i') . " - {$technician->name} ({$technician->staff_id_number})";
            if ($reassignedStaff) {
                $notePrefix .= " -> Assigned to {$reassignedStaff->name} ({$reassignedStaff->staff_id_number})";
            }
            $notePrefix .= "]: ";

            TicketReply::create([
                'support_ticket_id' => $ticket->id,
                'user_id' => $technician->user_id ?: $ctx['user']->id,
                'is_client_reply' => false,
                'message' => $notePrefix . (trim((string) ($validated['resolution_notes'] ?? '')) ?: "Status updated to {$validated['status']}."),
            ]);
        }

        if ($reassignedStaff) {
            $this->syncStaffAvailabilityStatus($reassignedStaff, $tenantId);
            if (in_array($validated['status'], ['open', 'in_progress'], true) && $reassignedStaff->id !== $technician->id) {
                SystemNotification::withoutGlobalScopes()->create([
                    'tenant_id' => $tenantId,
                    'user_id' => $reassignedStaff->user_id,
                    'title' => "Ticket Assigned to You ({$ticket->ticket_number})",
                    'message' => "Customer Care ({$technician->name}) assigned ticket {$ticket->ticket_number} ({$ticket->subject}) to you.",
                    'type' => 'info',
                    'action_url' => route('technician.portal', ['tab' => 'jobs']),
                ]);
            }
        } elseif ($ticket->assigned_user_id) {
            $currentAssignedTech = Technician::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $ticket->assigned_user_id)
                ->first();
            if ($currentAssignedTech) {
                $this->syncStaffAvailabilityStatus($currentAssignedTech, $tenantId);
            }
        }

        AuditLog::log('customer_care.ticket_updated', $ticket, null, [
            'ticket_number' => $ticket->ticket_number ?? $ticket->id,
            'status' => $validated['status'],
            'updated_by_staff' => $technician->staff_id_number,
        ]);

        return $this->portalRedirect($ctx, 'jobs')
            ->with('success', "Support Ticket {$ticket->ticket_number} updated to '{$validated['status']}'" . ($reassignedStaff ? " (Assigned to {$reassignedStaff->name})" : '') . '.');
    }

    /**
     * Update Employee personal contact & emergency details (Sensitive HR/Salary fields require employer authorization).
     */
    public function updateProfile(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];

        $validated = $request->validate([
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:150',
            'national_id' => 'nullable|string|max:60',
            'emergency_contact_name' => 'nullable|string|max:160',
            'emergency_contact_phone' => 'nullable|string|max:60',
            'bank_name' => 'nullable|string|max:120',
            'bank_account_number' => 'nullable|string|max:80',
            'mpesa_payroll_phone' => 'nullable|string|max:50',
            'mfa_enabled' => 'nullable|boolean',
        ]);

        $technician->update([
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? $technician->email,
            'national_id' => $validated['national_id'] ?? $technician->national_id,
            'emergency_contact_name' => $validated['emergency_contact_name'] ?? $technician->emergency_contact_name,
            'emergency_contact_phone' => $validated['emergency_contact_phone'] ?? $technician->emergency_contact_phone,
            'bank_name' => $validated['bank_name'] ?? $technician->bank_name,
            'bank_account_number' => $validated['bank_account_number'] ?? $technician->bank_account_number,
            'mpesa_payroll_phone' => $validated['mpesa_payroll_phone'] ?? $technician->mpesa_payroll_phone,
            'mfa_enabled' => $request->boolean('mfa_enabled', $technician->mfa_enabled),
        ]);

        if ($technician->user) {
            $technician->user->update(['phone' => $validated['phone']]);
        }

        AuditLog::create([
            'tenant_id' => $ctx['tenant_id'],
            'user_id' => $technician->user_id ?: $ctx['user']->id,
            'event' => 'staff_portal.profile.updated',
            'auditable_type' => Technician::class,
            'auditable_id' => $technician->id,
            'new_values' => $validated,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'profile')
            ->with('success', 'Your personal contact, bank disbursement, and security preferences have been updated.');
    }

    /**
     * Submit a new Leave Application from the Staff Portal (Strictly tied to the individual staff member).
     */
    public function submitLeave(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];
        $tenantId = $ctx['tenant_id'];

        $allowedCategories = implode(',', array_keys(LeaveApplication::CATEGORIES));
        $validated = $request->validate([
            'leave_category' => "required|string|in:{$allowedCategories}",
            'other_category_specify' => 'nullable|string|max:120',
            'start_date' => 'required|date',
            'return_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:2000',
            'handover_notes' => 'nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
            'supporting_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
        ]);

        $workingDays = $this->calculator->calculateWorkingDays($validated['start_date'], $validated['return_date']);

        if ($validated['leave_category'] === 'annual' && $workingDays > $technician->availableAnnualLeave()) {
            return back()->withInput()->with('error', "Requested {$workingDays} working days exceeds your available Annual Leave balance ({$technician->availableAnnualLeave()} days).");
        }
        if ($validated['leave_category'] === 'sick' && $workingDays > $technician->availableSickLeave()) {
            return back()->withInput()->with('error', "Requested {$workingDays} working days exceeds your available Sick Leave balance ({$technician->availableSickLeave()} days).");
        }
        if ($validated['leave_category'] === 'compassionate' && $workingDays > $technician->availableCompassionateLeave()) {
            return back()->withInput()->with('error', "Requested {$workingDays} working days exceeds your available Compassionate Leave balance ({$technician->availableCompassionateLeave()} days).");
        }

        $docPath = null;
        $docName = null;
        $uploadedFile = $request->file('attachment') ?: $request->file('supporting_document');
        if ($uploadedFile) {
            $docName = $uploadedFile->getClientOriginalName();
            $docPath = $uploadedFile->store("tenants/{$tenantId}/hr_leaves", 'public');
        }

        $ref = 'LV-' . now()->format('Ym') . '-' . strtoupper(Str::random(4));

        $leave = LeaveApplication::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'technician_id' => $technician->id,
            'user_id' => $technician->user_id,
            'reference_number' => $ref,
            'leave_category' => $validated['leave_category'],
            'other_category_specify' => $validated['other_category_specify'] ?? null,
            'start_date' => $validated['start_date'],
            'return_date' => $validated['return_date'],
            'requested_working_days' => $workingDays,
            'reason' => $validated['reason'],
            'handover_notes' => $validated['handover_notes'] ?? null,
            'supporting_document_path' => $docPath,
            'supporting_document_name' => $docName,
            'status' => 'pending',
        ]);

        // Notification strictly addressed to this individual employee ($technician->user_id)
        SystemNotification::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'user_id' => $technician->user_id,
            'title' => "Leave Application Submitted ({$ref})",
            'message' => "Your {$leave->categoryLabel()} request for {$workingDays} working day(s) ({$validated['start_date']} to {$validated['return_date']}) has been routed to ISP Admin for approval.",
            'type' => 'info',
            'action_url' => route('technician.portal', ['tab' => 'leaves']),
        ]);

        AuditLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $technician->user_id,
            'event' => 'hr.leave.submitted',
            'auditable_type' => LeaveApplication::class,
            'auditable_id' => $leave->id,
            'new_values' => [
                'reference_number' => $ref,
                'staff_number' => $technician->staff_id_number,
                'category' => $leave->leave_category,
                'start_date' => $validated['start_date'],
                'return_date' => $validated['return_date'],
                'requested_working_days' => $workingDays,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'leaves')
            ->with('success', "Leave application {$ref} ({$workingDays} working days) submitted for {$technician->name}.");
    }

    /**
     * Withdraw a pending Leave Application.
     */
    public function withdrawLeave(Request $request, $leaveId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $leave = LeaveApplication::withoutGlobalScopes()
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('technician_id', $ctx['technician']->id)
            ->findOrFail((int) $leaveId);

        if ($leave->status !== 'pending') {
            return back()->with('error', 'Only pending leave applications can be withdrawn.');
        }

        $leave->update(['status' => 'withdrawn']);

        AuditLog::create([
            'tenant_id' => $ctx['tenant_id'],
            'user_id' => $ctx['technician']->user_id ?: $ctx['user']->id,
            'event' => 'hr.leave.withdrawn',
            'auditable_type' => LeaveApplication::class,
            'auditable_id' => $leave->id,
            'new_values' => ['status' => 'withdrawn'],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'leaves')
            ->with('success', "Leave application {$leave->reference_number} has been withdrawn.");
    }

    /**
     * Authoritative Backend Loan Interest & Amortization Preview Endpoint.
     */
    public function calculateLoanPreview(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];
        $policy = $ctx['policy'];

        $validated = $request->validate([
            'principal' => 'required|numeric|min:500|max:10000000',
            'annual_interest_rate' => 'required|numeric|min:0|max:100',
            'duration_months' => 'required|integer|min:1|max:60',
            'method' => 'required|in:flat_rate,reducing_balance',
            'preferred_deduction_pct' => 'required|numeric|min:1|max:100',
        ]);

        $result = $this->calculator->calculate(
            principal: (float) $validated['principal'],
            annualInterestRate: (float) $validated['annual_interest_rate'],
            durationMonths: (int) $validated['duration_months'],
            method: $validated['method'],
            basicSalary: (float) $technician->basic_salary,
            preferredDeductionPct: (float) $validated['preferred_deduction_pct'],
            maxPolicyDeductionPct: (float) $policy->max_salary_deduction_pct,
            maxPolicyMonths: (int) $policy->max_repayment_months
        );

        return response()->json($result);
    }

    /**
     * Submit a Staff Loan or Salary Advance Application from the Staff Portal (Strictly tied to the individual staff member).
     */
    public function submitLoan(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];
        $policy = $ctx['policy'];
        $tenantId = $ctx['tenant_id'];

        if (!$technician->loan_eligible) {
            return back()->with('error', 'Your employment profile is not currently eligible for staff loans. Please contact ISP HR Administration.');
        }

        $allowedCategories = implode(',', array_keys(StaffLoan::CATEGORIES));
        $validated = $request->validate([
            'loan_category' => "required|string|in:{$allowedCategories}",
            'other_category_specify' => 'nullable|string|max:120',
            'requested_amount' => 'required|numeric|min:500',
            'requested_duration_months' => 'required|integer|min:1|max:' . (int) $policy->max_repayment_months,
            'interest_method' => 'nullable|in:flat_rate,reducing_balance',
            'requested_interest_method' => 'nullable|in:flat_rate,reducing_balance',
            'preferred_deduction_percent' => 'nullable|numeric|min:1|max:100',
            'preferred_deduction_pct' => 'nullable|numeric|min:1|max:100',
            'purpose' => 'required|string|max:2000',
            'supporting_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,doc,docx|max:5120',
        ]);

        $interestMethod = $validated['interest_method'] ?? $validated['requested_interest_method'] ?? $policy->default_interest_method;
        $preferredPct = (float) ($validated['preferred_deduction_percent'] ?? $validated['preferred_deduction_pct'] ?? 15.0);
        $allowedRates = $policy->allowedDeductionRates();

        if ($preferredPct > (float) $policy->max_salary_deduction_pct) {
            return back()->withInput()->with('error', "Selected salary deduction rate ({$preferredPct}%) exceeds the maximum permitted ISP policy limit ({$policy->max_salary_deduction_pct}%).");
        }
        if (!$policy->allow_custom_deduction_rate && !in_array($preferredPct, $allowedRates, false)) {
            return back()->withInput()->with('error', 'Please select one of the permitted salary deduction percentages (' . implode('%, ', $allowedRates) . '%).');
        }

        $maxEligible = $technician->maxEligibleLoanAmount($policy);
        if ((float) $validated['requested_amount'] > $maxEligible && $maxEligible > 0) {
            return back()->withInput()->with('error', 'Requested amount (' . $technician->currency . ' ' . number_format((float) $validated['requested_amount'], 2) . ') exceeds your available loan eligibility limit of ' . $technician->currency . ' ' . number_format($maxEligible, 2) . '.');
        }

        $applicableInterestRate = $policy->interestRateForCategory($validated['loan_category']);

        $calc = $this->calculator->calculate(
            principal: (float) $validated['requested_amount'],
            annualInterestRate: $applicableInterestRate,
            durationMonths: (int) $validated['requested_duration_months'],
            method: $interestMethod,
            basicSalary: (float) $technician->basic_salary,
            preferredDeductionPct: $preferredPct,
            maxPolicyDeductionPct: (float) $policy->max_salary_deduction_pct,
            maxPolicyMonths: (int) $policy->max_repayment_months
        );

        $docPath = null;
        $docName = null;
        if ($request->hasFile('supporting_document')) {
            $file = $request->file('supporting_document');
            $docName = $file->getClientOriginalName();
            $docPath = $file->store("tenants/{$tenantId}/hr_loans", 'public');
        }

        $loanNumber = 'LN-' . now()->format('Ym') . '-' . strtoupper(Str::random(4));

        $loan = StaffLoan::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'technician_id' => $technician->id,
            'user_id' => $technician->user_id,
            'loan_number' => $loanNumber,
            'loan_category' => $validated['loan_category'],
            'other_category_specify' => $validated['other_category_specify'] ?? null,
            'purpose' => $validated['purpose'],
            'supporting_document_path' => $docPath,
            'supporting_document_name' => $docName,
            'requested_amount' => $calc['principal'],
            'requested_duration_months' => $calc['duration_months'],
            'requested_interest_rate' => $calc['annual_interest_rate'],
            'requested_interest_method' => $calc['method'],
            'preferred_deduction_pct' => $calc['preferred_deduction_pct'],
            'preferred_monthly_deduction_amount' => $calc['preferred_monthly_deduction_amount'],
            'estimated_total_interest' => $calc['total_interest'],
            'estimated_total_repayment' => $calc['total_repayment'],
            'estimated_monthly_installment' => $calc['monthly_installment'],
            'status' => 'pending_review',
        ]);

        // Notification strictly addressed to this individual employee ($technician->user_id)
        SystemNotification::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'user_id' => $technician->user_id,
            'title' => "Staff Loan Application Submitted ({$loanNumber})",
            'message' => "Your {$loan->categoryLabel()} application for {$technician->currency} " . number_format($calc['principal'], 2) . " ({$calc['duration_months']} months, preferred deduction {$calc['preferred_deduction_pct']}%) is pending ISP Admin review.",
            'type' => 'info',
            'action_url' => route('technician.portal', ['tab' => 'loans']),
        ]);

        AuditLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $technician->user_id,
            'event' => 'hr.loan.submitted',
            'auditable_type' => StaffLoan::class,
            'auditable_id' => $loan->id,
            'new_values' => [
                'loan_number' => $loanNumber,
                'staff_number' => $technician->staff_id_number,
                'category' => $loan->loan_category,
                'requested_amount' => $calc['principal'],
                'duration_months' => $calc['duration_months'],
                'interest_rate' => $calc['annual_interest_rate'],
                'interest_method' => $calc['method'],
                'preferred_deduction_pct' => $calc['preferred_deduction_pct'],
                'preferred_monthly_deduction_amount' => $calc['preferred_monthly_deduction_amount'],
                'estimated_total_repayment' => $calc['total_repayment'],
            ],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'loans')
            ->with('success', "Staff loan application {$loanNumber} submitted for {$technician->name}! Final loan terms and salary deduction rate are subject to ISP Admin approval.");
    }

    /**
     * Withdraw a pending Staff Loan Application.
     */
    public function withdrawLoan(Request $request, $loanId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $loan = StaffLoan::withoutGlobalScopes()
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('technician_id', $ctx['technician']->id)
            ->findOrFail((int) $loanId);

        if (!in_array($loan->status, ['pending_review', 'pending_approval'], true)) {
            return back()->with('error', 'Only pending loan applications can be withdrawn.');
        }

        $loan->update(['status' => 'withdrawn']);

        AuditLog::create([
            'tenant_id' => $ctx['tenant_id'],
            'user_id' => $ctx['technician']->user_id ?: $ctx['user']->id,
            'event' => 'hr.loan.withdrawn',
            'auditable_type' => StaffLoan::class,
            'auditable_id' => $loan->id,
            'new_values' => ['status' => 'withdrawn'],
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'loans')
            ->with('success', "Loan application {$loan->loan_number} has been withdrawn.");
    }

    /**
     * Download / View Printable Staff Loan Statement & Signed Loan Agreement.
     */
    public function downloadLoanStatement(Request $request, $loanId)
    {
        $user = Auth::user();
        if (!$user || $user->isSuperAdmin()) {
            abort(403, 'Strict Privacy Isolation: Unauthorized access to private staff loan statement.');
        }

        $loan = StaffLoan::withoutGlobalScopes()
            ->where('tenant_id', (int) $user->tenant_id)
            ->findOrFail((int) $loanId);

        if (!$user->isIspAdmin()) {
            $tech = Technician::withoutGlobalScopes()
                ->where('tenant_id', $user->tenant_id)
                ->where('user_id', $user->id)
                ->first();
            if (!$tech || (int) $loan->technician_id !== (int) $tech->id) {
                abort(403, 'You are only authorized to access your own staff loan statements.');
            }
        }

        $loan->load(['technician.user', 'schedules', 'repayments.recordedBy', 'reviewer', 'disburser']);
        $technician = $loan->technician;
        $policy = TenantHrLoanPolicy::forTenant((int) $loan->tenant_id);

        $previewSchedule = [];
        if ($loan->schedules->isEmpty()) {
            $calc = $this->calculator->calculate(
                principal: (float) ($loan->approved_amount ?? $loan->requested_amount),
                annualInterestRate: (float) ($loan->approved_interest_rate ?? $loan->requested_interest_rate),
                durationMonths: (int) ($loan->approved_duration_months ?? $loan->requested_duration_months),
                method: (string) ($loan->approved_interest_method ?? $loan->requested_interest_method),
                basicSalary: (float) ($loan->technician?->basic_salary ?? 0),
                preferredDeductionPct: (float) ($loan->approved_deduction_pct ?? $loan->preferred_deduction_pct),
                maxPolicyDeductionPct: (float) $policy->max_salary_deduction_pct,
                maxPolicyMonths: (int) $policy->max_repayment_months
            );
            $previewSchedule = $calc['schedule'];
        }

        return view('technician_portal.loan_statement', compact('loan', 'technician', 'previewSchedule'));
    }

    /**
     * Stream / View Supporting Document for a Leave Application (Tenant-Isolated for Employee & ISP Admin).
     */
    public function downloadLeaveAttachment(Request $request, $leaveId)
    {
        $user = Auth::user();
        if (!$user || $user->isSuperAdmin()) {
            abort(403, 'Strict Privacy Isolation: Unauthorized access to private employee leave document.');
        }

        $leave = LeaveApplication::withoutGlobalScopes()
            ->where('tenant_id', (int) $user->tenant_id)
            ->findOrFail((int) $leaveId);

        if (!in_array($user->role, ['isp_admin', 'tenant_admin'], true)) {
            $tech = Technician::withoutGlobalScopes()
                ->where('tenant_id', $user->tenant_id)
                ->where('user_id', $user->id)
                ->first();
            if (!$tech || (int) $leave->technician_id !== (int) $tech->id) {
                abort(403, 'You are only authorized to view your own leave supporting documents.');
            }
        }

        $path = $leave->supporting_document_path ?: $leave->attachment_path;
        if (!$path) {
            abort(404, 'No supporting document attached to this leave application.');
        }

        return $this->streamStoredDocument($path, $leave->supporting_document_name ?: basename($path));
    }

    /**
     * Stream / View Supporting Document for a Staff Loan Application (Tenant-Isolated for Employee & ISP Admin).
     */
    public function downloadLoanAttachment(Request $request, $loanId)
    {
        $user = Auth::user();
        if (!$user || $user->isSuperAdmin()) {
            abort(403, 'Strict Privacy Isolation: Unauthorized access to private employee loan document.');
        }

        $loan = StaffLoan::withoutGlobalScopes()
            ->where('tenant_id', (int) $user->tenant_id)
            ->findOrFail((int) $loanId);

        if (!in_array($user->role, ['isp_admin', 'tenant_admin'], true)) {
            $tech = Technician::withoutGlobalScopes()
                ->where('tenant_id', $user->tenant_id)
                ->where('user_id', $user->id)
                ->first();
            if (!$tech || (int) $loan->technician_id !== (int) $tech->id) {
                abort(403, 'You are only authorized to view your own loan supporting documents.');
            }
        }

        if (!$loan->supporting_document_path) {
            abort(404, 'No supporting document attached to this loan application.');
        }

        return $this->streamStoredDocument($loan->supporting_document_path, $loan->supporting_document_name ?: basename($loan->supporting_document_path));
    }

    /**
     * Stream / View HR Document / Staff Record Attachment (Tenant-Isolated).
     */
    public function downloadStaffRecordAttachment(Request $request, $recordId)
    {
        $user = Auth::user();
        if (!$user || $user->isSuperAdmin()) {
            abort(403, 'Strict Privacy Isolation: Unauthorized access to private staff record.');
        }

        $record = StaffRecord::withoutGlobalScopes()
            ->where('tenant_id', (int) $user->tenant_id)
            ->findOrFail((int) $recordId);

        if (!in_array($user->role, ['isp_admin', 'tenant_admin'], true)) {
            if ($record->is_confidential_admin_only) {
                abort(403, 'This record is restricted to ISP Administration.');
            }
            $tech = Technician::withoutGlobalScopes()
                ->where('tenant_id', $user->tenant_id)
                ->where('user_id', $user->id)
                ->first();
            if ($record->technician_id && (!$tech || (int) $record->technician_id !== (int) $tech->id)) {
                abort(403, 'Unauthorized access to another employee\'s document.');
            }
        }

        if (!$record->file_path) {
            abort(404, 'No file attached to this HR record.');
        }

        return $this->streamStoredDocument($record->file_path, $record->file_name ?: basename($record->file_path));
    }

    /**
     * Fallback route for /storage/{path} when Windows public/storage symlink is unavailable.
     */
    public function serveStorageFile(Request $request, string $path)
    {
        $cleanPath = ltrim(str_replace(['..', '\\'], ['', '/'], $path), '/');
        return $this->streamStoredDocument($cleanPath, basename($cleanPath));
    }

    /**
     * Locate a stored document across public and local storage disks and stream it inline to the browser.
     */
    protected function streamStoredDocument(string $relativePath, string $downloadName)
    {
        $cleanPath = ltrim(str_replace(['..', '\\'], ['', '/'], $relativePath), '/');

        $candidates = [
            storage_path('app/public/' . $cleanPath),
            storage_path('app/private/' . $cleanPath),
            storage_path('app/' . $cleanPath),
            public_path('storage/' . $cleanPath),
        ];

        foreach ($candidates as $fullPath) {
            if (is_file($fullPath) && is_readable($fullPath)) {
                return response()->file($fullPath, [
                    'Content-Disposition' => 'inline; filename="' . addslashes($downloadName) . '"',
                ]);
            }
        }

        abort(404, 'Requested supporting document could not be found on storage.');
    }

    /**
     * Submit an Employee Document Request (e.g. Payslip, Employment Verification Letter, Tax Card).
     */
    public function requestDocument(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];
        $tenantId = $ctx['tenant_id'];

        $validated = $request->validate([
            'document_type' => 'required|string|max:80',
            'notes' => 'required|string|max:500',
        ]);

        $record = StaffRecord::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'technician_id' => $technician->id,
            'created_by_user_id' => $technician->user_id ?: $ctx['user']->id,
            'record_type' => 'document',
            'title' => 'Document Request: ' . $validated['document_type'],
            'description' => $validated['notes'],
            'severity_or_rating' => 'pending_request',
            'is_confidential_admin_only' => false,
        ]);

        AuditLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $technician->user_id ?: $ctx['user']->id,
            'event' => 'staff_portal.document.requested',
            'auditable_type' => StaffRecord::class,
            'auditable_id' => $record->id,
            'new_values' => $validated,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->portalRedirect($ctx, 'documents')
            ->with('success', 'Your HR document request has been submitted to ISP Administration.');
    }

    /**
     * Mark an individual in-app notification as read.
     */
    public function markNotificationRead(Request $request, $notificationId)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];

        $notification = SystemNotification::withoutGlobalScopes()
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('user_id', $technician->user_id)
            ->findOrFail((int) $notificationId);

        $notification->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        $returnTab = $request->input('return_tab', 'notifications');
        return $this->portalRedirect($ctx, $returnTab)
            ->with('success', 'Notification marked as read.');
    }

    /**
     * Mark all unread notifications for this individual employee as read.
     */
    public function markAllNotificationsRead(Request $request)
    {
        $ctx = $this->resolveTechnicianContext($request);
        $technician = $ctx['technician'];

        SystemNotification::withoutGlobalScopes()
            ->where('tenant_id', $ctx['tenant_id'])
            ->where('user_id', $technician->user_id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        $returnTab = $request->input('return_tab', 'notifications');
        return $this->portalRedirect($ctx, $returnTab)
            ->with('success', 'All notifications marked as read.');
    }

    /**
     * Technician workflow: run authorized discovery / re-identification on a tenant device.
     */
    public function reidentifyAssignedDevice(Request $request, Device $device, DeviceIntelligenceService $intelligence)
    {
        $ctx = $this->resolveTechnicianContext($request);
        if ((int) $device->tenant_id !== (int) $ctx['tenant_id']) {
            abort(403, 'Cross-tenant device access denied.');
        }

        $intelligence->runAuthorizedSegmentDiscovery($ctx['tenant_id'], $device->network_segment_id, 'all', $ctx['user']);

        return $this->portalRedirect($ctx, 'workbench')
            ->with('success', "Authorized discovery & re-identification completed for {$device->display_name}.");
    }

    /**
     * Technician workflow: report an incorrect automatic device identification for NOC/Admin review.
     */
    public function reportDeviceMismatch(Request $request, Device $device, DeviceIntelligenceService $intelligence)
    {
        $ctx = $this->resolveTechnicianContext($request);
        if ((int) $device->tenant_id !== (int) $ctx['tenant_id']) {
            abort(403, 'Cross-tenant device access denied.');
        }

        $validated = $request->validate([
            'suggested_model' => 'required|string|max:150',
            'notes'           => 'required|string|min:5|max:500',
        ]);

        $intelligence->reportIncorrectIdentification(
            $device,
            $ctx['user'],
            trim($validated['suggested_model']),
            trim($validated['notes'])
        );

        return $this->portalRedirect($ctx, 'workbench')
            ->with('success', "Incorrect identification report submitted for {$device->display_name}. NOC & Admin have been alerted.");
    }

    /**
     * Technician workflow: upload a field photograph of a tenant device (stored in tenant-isolated private vault).
     */
    public function uploadDevicePhoto(Request $request, Device $device, DeviceIntelligenceService $intelligence)
    {
        $ctx = $this->resolveTechnicianContext($request);
        if ((int) $device->tenant_id !== (int) $ctx['tenant_id']) {
            abort(403, 'Cross-tenant device photo upload denied.');
        }

        $request->validate([
            'device_photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        $intelligence->storeDevicePhoto($device, $request->file('device_photo'), $ctx['user']);

        return $this->portalRedirect($ctx, 'workbench')
            ->with('success', "Field photograph uploaded for {$device->display_name}.");
    }
}
