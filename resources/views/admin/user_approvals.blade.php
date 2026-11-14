@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    selectedRole: 'technician',
    roleTitles: {
        technician: 'Field Network Technician',
        field_installer: 'Field Fiber Drop Installer',
        customer_support: 'Customer Care & Support Representative',
        noc_engineer: 'NOC Operations Engineer',
        network_admin: 'Senior Network Administrator',
        billing_officer: 'Billing & Revenue Officer',
        sales_officer: 'Sales & Subscriber Onboarding Officer',
        finance_officer: 'Finance & Accounts Officer',
        storekeeper: 'Warehouse & Inventory Storekeeper',
        department_manager: 'Field & Operations Supervisor',
        hr_officer: 'HR & Administration Officer',
        custom: 'ISP Staff Member'
    },
    roleDepts: {
        technician: 'Field Operations & Fiber Engineering',
        field_installer: 'Field Operations & Fiber Engineering',
        customer_support: 'Customer Care & Subscriber Support',
        noc_engineer: 'Network Operations Center (NOC)',
        network_admin: 'Network Operations Center (NOC)',
        billing_officer: 'Billing, Revenue & Finance',
        sales_officer: 'Sales, Marketing & Onboarding',
        finance_officer: 'Billing, Revenue & Finance',
        storekeeper: 'Warehouse & Hardware Inventory',
        department_manager: 'Operations Supervision & Dispatch',
        hr_officer: 'Human Resources & Administration',
        custom: 'ISP Operations'
    },
    jobTitle: 'Field Network Technician',
    deptName: 'Field Operations & Fiber Engineering',
    onRoleChange() {
        this.jobTitle = this.roleTitles[this.selectedRole] || 'ISP Staff Member';
        this.deptName = this.roleDepts[this.selectedRole] || 'ISP Operations';
    }
}">

    <!-- Header -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm">
        <div>
            <div class="flex items-center space-x-2">
                <span class="text-xs font-semibold text-cyan-600 dark:text-cyan-400 uppercase tracking-wider font-mono">ISP Workforce &amp; Role Management</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 border border-blue-200 dark:border-blue-800 font-mono">Dedicated Role Portals</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white mt-0.5">Employed Staff &amp; Role Portal Provisioning</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Register staff employed by your ISP, assign their operational role (Field Staff, Customer Care, NOC, Billing, etc.), and launch their dedicated Staff Portal.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.hr-loans.index', ['tab' => 'employees']) }}" class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 transition">
                HR, Leave &amp; Staff Loan Center
            </a>
            <a href="{{ route('staff.login') }}" target="_blank" class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-xs font-bold text-white shadow-sm transition">
                Standalone Staff Login &rarr;
            </a>
        </div>
    </div>

    <!-- Section 1 (Full Width): Create / Add Employed Staff & Role Selection Dropdown -->
    <div class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-5 shadow-sm space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-800 pb-3">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">Auto-Provisions Staff Portal</span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Add New ISP Staff &amp; Assign Role</h2>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                    Each created staff member (Field Staff, Customer Care, NOC, Billing, etc.) automatically receives their own dedicated role portal once created.
                </p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.user.store-staff') }}" class="space-y-4 text-xs">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Staff Full Name *</label>
                    <input type="text" name="name" required placeholder="e.g. Mary Wanjiku / Peter Kiprono" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Select Staff Role (Dropdown) *</label>
                    <select name="employee_role" x-model="selectedRole" @change="onRoleChange()" required class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-blue-500/50 px-3 py-2 text-blue-600 dark:text-cyan-300 font-bold">
                        @foreach(\App\Models\Technician::EMPLOYEE_ROLES as $roleKey => $roleLabel)
                            <option value="{{ $roleKey }}">{{ $roleLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Phone Number *</label>
                    <input type="text" name="phone" required placeholder="+2547..." class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Work / Login Email</label>
                    <input type="email" name="email" placeholder="Auto-generated if blank" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Designation / Job Title</label>
                    <input type="text" name="job_title" x-model="jobTitle" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Department</label>
                    <input type="text" name="department_name" x-model="deptName" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Assigned Zone / Desk &amp; Salary (KES)</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="assigned_zone" placeholder="Zone / Desk" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
                        <input type="number" step="500" name="basic_salary" value="45000" title="Basic Salary (KES)" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white font-bold">
                    </div>
                </div>

                <div class="flex items-end gap-2">
                    <div class="flex-1">
                        <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Initial Password</label>
                        <input type="text" name="initial_password" placeholder="Auto if blank" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white font-mono">
                    </div>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold shadow-lg shadow-blue-600/20 transition whitespace-nowrap">
                        + Create Staff &amp; Portal
                    </button>
                </div>
            </div>

            <div x-show="selectedRole === 'custom'" x-cloak class="pt-1">
                <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Custom Role Title</label>
                <input type="text" name="custom_role_title" placeholder="e.g. Wayleave Coordinator" class="w-full max-w-md rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-3 py-2 text-slate-900 dark:text-white">
            </div>
        </form>
    </div>

    <!-- Section 2 (Full Width): Employed Staff Directory, Role Assignment & Dedicated Portal Launcher -->
    <div class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white text-sm">Staff Employed by Your ISP ({{ $staffMembers->count() }})</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                    View employed staff members, update their assigned role, and open each staff member's dedicated role portal.
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-950/60 border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 uppercase font-mono tracking-wider">
                        <th class="p-4">Staff # &amp; Employee Name</th>
                        <th class="p-4">Department &amp; Contact</th>
                        <th class="p-4">Assigned Role &amp; Portal Type</th>
                        <th class="p-4">Clearance</th>
                        <th class="p-4 text-right">Dedicated Staff Portal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse($staffMembers as $staff)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                            <td class="p-4">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-blue-600 to-cyan-600 text-white font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($staff->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <div class="font-bold text-slate-900 dark:text-white">{{ $staff->name }}</div>
                                        <div class="text-[11px] font-mono text-cyan-600 dark:text-cyan-400 font-semibold">{{ $staff->staff_number }}</div>
                                    </div>
                                </div>
                            </td>

                            <td class="p-4">
                                <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $staff->job_title ?: $staff->roleLabel() }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $staff->department_name ?: 'ISP Operations' }}</div>
                                <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $staff->phone }} &bull; {{ $staff->email }}</div>
                            </td>

                            <td class="p-4">
                                <form method="POST" action="{{ route('admin.user.update-role', $staff->id) }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-1.5">
                                    @csrf
                                    <select name="employee_role" class="rounded-lg bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 px-2.5 py-1.5 text-xs font-semibold text-blue-600 dark:text-cyan-300">
                                        @foreach(\App\Models\Technician::EMPLOYEE_ROLES as $rKey => $rLabel)
                                            <option value="{{ $rKey }}" {{ ($staff->employee_role ?: 'technician') === $rKey ? 'selected' : '' }}>
                                                {{ $rLabel }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="hidden" name="portal_status" value="active">
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold">
                                        Save Role
                                    </button>
                                </form>
                                <div class="text-[10px] text-indigo-500 dark:text-indigo-400 font-semibold mt-1">
                                    &#10003; {{ $staff->portalName() }}
                                </div>
                            </td>

                            <td class="p-4">
                                @if(($staff->portal_status ?? 'active') === 'active')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 uppercase font-mono">
                                        Active &amp; Cleared
                                    </span>
                                @elseif($staff->portal_status === 'invited')
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 border border-amber-200 dark:border-amber-800 uppercase font-mono">
                                        Invited
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-800 uppercase font-mono">
                                        Suspended
                                    </span>
                                @endif
                            </td>

                            <td class="p-4 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <a href="{{ route('technician.portal', ['preview_employee_id' => $staff->id]) }}"
                                       class="px-3 py-1.5 rounded-xl bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-500 hover:to-blue-500 text-white text-xs font-bold shadow-sm transition whitespace-nowrap">
                                        Open {{ $staff->isCustomerCareRole() ? 'Customer Care' : ($staff->isFieldTechnicianRole() ? 'Field Staff' : 'Staff') }} Portal &rarr;
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-8 text-center text-slate-500">
                                No staff members registered yet. Use the form above to add Field Staff, Customer Care, or other ISP employees.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
