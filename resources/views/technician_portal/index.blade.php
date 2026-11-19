@extends('layouts.staff_portal')

@section('title', ($tenant->name ?? 'Smartoh ISP') . ' — Standalone Staff Portal')

@section('portal_body')
@php
    $allowedRates = $policy->allowedDeductionRates();
    $basicSalary = (float) ($technician->basic_salary ?? 0);
    $grossSalary = $technician->grossSalary();
    $maxEligibleLoan = $technician->maxEligibleLoanAmount($policy);
    $brandColor = $tenant->brand_color ?: '#0891b2';
    $accentColor = $tenant->accent_color ?: '#4f46e5';
    $isFieldRole = $technician->isFieldTechnicianRole();
    $workbenchLabel = $isFieldRole ? 'Technician Workbench' : ($technician->roleLabel() . ' Workbench');
    $navItems = [
        ['id' => 'dashboard', 'label' => 'Employee Dashboard', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 'badge' => null],
        ['id' => 'jobs', 'label' => $workbenchLabel, 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', 'badge' => $jobStats['pending'] ?: null],
        ['id' => 'attendance', 'label' => 'Attendance & Shifts', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z', 'badge' => null],
        ['id' => 'leaves', 'label' => 'Leave Management', 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', 'badge' => $leaves->where('status', 'pending')->count() ?: null],
        ['id' => 'apply_leave', 'label' => 'Apply for Leave', 'icon' => 'M12 4v16m8-8H4', 'badge' => null],
        ['id' => 'loans', 'label' => 'Loans & Salary Advances', 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z', 'badge' => $loans->whereIn('status', ['active', 'pending_review', 'pending_approval'])->count() ?: null],
        ['id' => 'calculator', 'label' => 'Loan Interest Calculator', 'icon' => 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z', 'badge' => null],
        ['id' => 'repayments', 'label' => 'My Repayments Ledger', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'badge' => null],
        ['id' => 'documents', 'label' => 'Employment Documents', 'icon' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z', 'badge' => null],
        ['id' => 'notifications', 'label' => 'Notification Center', 'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9', 'badge' => $notifications->where('is_read', false)->count() ?: null],
        ['id' => 'profile', 'label' => 'My Employee Profile', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', 'badge' => null],
    ];
@endphp

<div x-data="techPortalApp()" class="min-h-screen flex flex-col lg:flex-row bg-[#060b16]">

    <!-- ===================================================================== -->
    <!-- STANDALONE STAFF PORTAL SIDEBAR (DESKTOP & MOBILE DRAWER) -->
    <!-- ===================================================================== -->
    <aside class="w-full lg:w-72 lg:fixed lg:inset-y-0 lg:left-0 z-30 bg-[#091122] border-b lg:border-b-0 lg:border-r border-slate-800/80 flex flex-col justify-between">
        <div>
            <!-- ISP Employer Brand Header -->
            <div class="p-5 border-b border-slate-800/80 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    @if($tenant->logo_url)
                        <img src="{{ $tenant->logo_url }}" alt="{{ $tenant->name }}" class="h-10 w-10 rounded-xl object-contain bg-slate-900 p-1 border border-slate-700">
                    @else
                        <div class="h-10 w-10 rounded-xl flex items-center justify-center text-white font-extrabold text-sm shadow-lg" style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                            {{ strtoupper(substr($tenant->name ?? 'SM', 0, 2)) }}
                        </div>
                    @endif
                    <div class="min-w-0">
                        <div class="text-sm font-extrabold text-white truncate">{{ $tenant->name ?? 'Smartoh ISP' }}</div>
                        <div class="text-[11px] font-semibold text-cyan-400 tracking-wide uppercase">{{ $technician->portalName() }}</div>
                    </div>
                </div>

                <button type="button" @click="mobileNavOpen = !mobileNavOpen" class="lg:hidden p-2 rounded-lg bg-slate-800 text-slate-300">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>

            <!-- Employee Card Inside Sidebar -->
            <div class="p-4 mx-3 my-3 rounded-2xl bg-slate-900/90 border border-slate-800/90 flex items-center gap-3">
                @if($technician->photo_path)
                    <img src="{{ asset('storage/' . $technician->photo_path) }}" alt="{{ $technician->name }}" class="h-11 w-11 rounded-xl object-cover border border-cyan-500/40 shrink-0">
                @else
                    <div class="h-11 w-11 rounded-xl flex items-center justify-center text-white font-bold text-sm shrink-0" style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                        {{ strtoupper(substr($technician->name, 0, 2)) }}
                    </div>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-bold text-white truncate">{{ $technician->name }}</div>
                    <div class="text-[11px] font-mono text-cyan-400">{{ $technician->staff_number }}</div>
                    <div class="text-[10px] text-slate-400 truncate">{{ $technician->roleLabel() }}</div>
                </div>
            </div>

            <!-- Navigation Links -->
            <nav :class="mobileNavOpen ? 'block' : 'hidden lg:block'" class="px-3 py-2 space-y-1 max-h-[calc(100vh-260px)] overflow-y-auto no-scrollbar">
                @foreach($navItems as $item)
                    <button type="button"
                            @click="switchTab('{{ $item['id'] }}'); mobileNavOpen = false"
                            :class="tab === '{{ $item['id'] }}'
                                ? 'bg-cyan-500/15 text-cyan-300 border-cyan-500/40 font-bold shadow-sm'
                                : 'text-slate-400 border-transparent hover:text-white hover:bg-slate-800/60 font-medium'"
                            class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs border transition">
                        <span class="flex items-center gap-2.5">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                            </svg>
                            <span>{{ $item['label'] }}</span>
                        </span>
                        @if($item['badge'])
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-cyan-500/25 text-cyan-200">{{ $item['badge'] }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        </div>

        <!-- Sidebar Footer: Employer Contact & Standalone Logout -->
        <div class="hidden lg:block p-4 border-t border-slate-800/80 space-y-3 text-xs">
            <div class="text-[11px] text-slate-400 space-y-0.5">
                <div class="font-semibold text-slate-300">Employer HR Desk</div>
                <div class="truncate">{{ $tenant->company_email ?: 'hr@' . ($tenant->subdomain ?: 'smartoh') . '.com' }}</div>
                <div>{{ $tenant->company_phone ?: '+254 700 000 000' }}</div>
            </div>

            <div class="flex items-center gap-2">
                @if(auth()->user()?->isIspAdmin())
                    <a href="{{ route('admin.hr-loans.index') }}" class="flex-1 text-center py-2 px-2.5 rounded-xl bg-indigo-600/20 border border-indigo-500/40 text-indigo-300 font-semibold text-[11px] hover:bg-indigo-600/30 transition">
                        ISP Admin Console
                    </a>
                @endif
                <form method="POST" action="{{ route('staff.logout') }}" class="flex-1">
                    @csrf
                    <button type="submit" class="w-full py-2 px-2.5 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 border border-rose-500/30 text-rose-300 font-semibold text-[11px] transition">
                        Sign Out
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- ===================================================================== -->
    <!-- MAIN PORTAL CONTENT AREA -->
    <!-- ===================================================================== -->
    <div class="flex-1 lg:pl-72 flex flex-col min-h-screen">

        <!-- Standalone Top Bar -->
        <header class="sticky top-0 z-20 bg-[#060b16]/90 backdrop-blur-md border-b border-slate-800/80 px-4 sm:px-8 py-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg sm:text-xl font-extrabold text-white tracking-tight">
                            Welcome back, {{ explode(' ', $technician->name)[0] }}
                        </h1>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                            {{ $technician->staff_number }}
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $technician->employment_status === 'active' ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' : 'bg-amber-500/15 text-amber-300 border border-amber-500/30' }}">
                            {{ strtoupper(str_replace('_', ' ', $technician->employment_status ?? 'active')) }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-400 mt-0.5">
                        {{ $technician->job_title }} &bull; {{ $technician->department_name ?? 'Operations' }}
                        @if($technician->supervisor)
                            &bull; Reports to: <strong class="text-slate-200">{{ $technician->supervisor->name }}</strong>
                        @endif
                    </p>
                </div>

                <!-- Shift Clock Action & Quick Links -->
                <div class="flex flex-wrap items-center gap-2.5">
                    @if(auth()->user()?->isIspAdmin() && isset($tenantStaffList) && $tenantStaffList->count() > 0)
                        <form method="GET" action="{{ route('technician.portal') }}" class="flex items-center gap-1.5 bg-slate-900 border border-slate-700 rounded-xl px-2.5 py-1">
                            <span class="text-[10px] font-bold uppercase text-cyan-400 whitespace-nowrap">Staff Portal:</span>
                            <select name="preview_employee_id" onchange="this.form.submit()" class="bg-transparent text-xs font-bold text-white focus:outline-none">
                                @foreach($tenantStaffList as $stItem)
                                    <option value="{{ $stItem->id }}" class="bg-slate-900 text-white" {{ $stItem->id === $technician->id ? 'selected' : '' }}>
                                        {{ $stItem->name }} ({{ $stItem->roleLabel() }})
                                    </option>
                                @endforeach
                            </select>
                            <a href="{{ route('admin.user-approvals') }}" class="ml-1 px-2 py-0.5 rounded bg-indigo-600/30 text-indigo-300 hover:bg-indigo-600/50 text-[10px] font-bold whitespace-nowrap">
                                + Add Staff
                            </a>
                        </form>
                    @endif

                    @if(!$todayAttendance || !$todayAttendance->clock_in_at)
                        <form method="POST" action="{{ route('technician.attendance.clock') }}">
                            @csrf
                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                            <input type="hidden" name="action" value="clock_in">
                            <input type="hidden" name="work_mode" value="{{ $isFieldRole ? 'field' : 'office' }}">
                            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-lg shadow-emerald-600/25 transition">
                                <span class="h-2 w-2 rounded-full bg-white animate-ping"></span>
                                Clock In Shift
                            </button>
                        </form>
                    @elseif(!$todayAttendance->clock_out_at)
                        <form method="POST" action="{{ route('technician.attendance.clock') }}">
                            @csrf
                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                            <input type="hidden" name="action" value="clock_out">
                            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold shadow-lg shadow-amber-600/25 transition">
                                Clock Out (In since {{ \Carbon\Carbon::parse($todayAttendance->clock_in_at)->format('H:i') }})
                            </button>
                        </form>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-900 border border-slate-800 text-xs text-emerald-400 font-semibold">
                            &#10003; Shift Logged ({{ $todayAttendance->hours_worked }} hrs)
                        </span>
                    @endif

                    <button type="button" @click="switchTab('notifications')" class="relative p-2 rounded-xl bg-slate-900 hover:bg-slate-800 border border-slate-800 text-slate-300">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        @if($notifications->where('is_read', false)->count() > 0)
                            <span class="absolute -top-1 -right-1 h-4 w-4 rounded-full bg-cyan-500 text-[10px] font-bold text-slate-950 flex items-center justify-center">
                                {{ $notifications->where('is_read', false)->count() }}
                            </span>
                        @endif
                    </button>
                </div>
            </div>
        </header>

        <!-- Portal Main Body -->
        <main class="flex-1 p-4 sm:p-8 space-y-6 max-w-7xl w-full mx-auto">

            <!-- Flash Alerts -->
            @if(session('success'))
                <div class="rounded-xl border border-emerald-500/40 bg-emerald-950/50 px-4 py-3 text-sm text-emerald-200 flex items-center justify-between">
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="rounded-xl border border-rose-500/40 bg-rose-950/50 px-4 py-3 text-sm text-rose-200 flex items-center justify-between">
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="rounded-xl border border-rose-500/40 bg-rose-950/50 px-4 py-3 text-xs text-rose-200 space-y-1">
                    @foreach($errors->all() as $err)
                        <div>&bull; {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            <!-- ========================================================================= -->
            <!-- 1. EMPLOYEE PORTAL DASHBOARD TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'dashboard'" x-cloak class="space-y-6">
                <!-- Employer Branded Welcome Banner -->
                <div class="rounded-2xl border border-slate-800 p-6 shadow-xl relative overflow-hidden" style="background: linear-gradient(135deg, rgba(15,23,42,0.95), rgba(15,23,42,0.88));">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                        <div class="flex items-center gap-4">
                            @if($technician->photo_path)
                                <img src="{{ asset('storage/' . $technician->photo_path) }}" alt="{{ $technician->name }}" class="h-16 w-16 rounded-2xl object-cover border-2 border-cyan-400/50 shadow-lg">
                            @else
                                <div class="h-16 w-16 rounded-2xl flex items-center justify-center text-white font-extrabold text-xl shadow-lg" style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                                    {{ strtoupper(substr($technician->name, 0, 2)) }}
                                </div>
                            @endif
                            <div>
                                <div class="text-xs font-bold uppercase tracking-wider text-cyan-400">{{ $tenant->name ?? 'Smartoh ISP' }} &bull; Employee Self-Service</div>
                                <h2 class="text-xl font-extrabold text-white mt-0.5">{{ $technician->name }} ({{ $technician->staff_number }})</h2>
                                <p class="text-xs text-slate-300 mt-0.5">
                                    Role: <strong>{{ $technician->roleLabel() }}</strong>
                                    &bull; Department: <strong>{{ $technician->department_name ?? 'Operations' }}</strong>
                                    &bull; Supervisor: <strong>{{ $technician->supervisor?->name ?? 'ISP Operations Director' }}</strong>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="switchTab('apply_leave')" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-semibold text-white transition">
                                Request Leave
                            </button>
                            <button type="button" @click="switchTab('loans')" class="px-3.5 py-2 rounded-xl text-white text-xs font-bold shadow-lg transition" style="background: linear-gradient(135deg, {{ $brandColor }}, {{ $accentColor }});">
                                Apply for Loan / Advance
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Top 4 KPI Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- Role-Adaptive Tasks / Workbench Summary -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">{{ $workbenchLabel }}</span>
                            <button type="button" @click="switchTab('jobs')" class="text-[11px] font-semibold text-cyan-400 hover:underline">Open &rarr;</button>
                        </div>
                        @if($isFieldRole)
                            <div class="mt-3 text-2xl font-bold text-white">{{ $jobStats['pending'] }} <span class="text-sm font-normal text-slate-400">Active / Pending</span></div>
                            <div class="mt-3 flex items-center justify-between text-xs text-slate-400 border-t border-slate-800/80 pt-2.5">
                                <span class="text-emerald-400 font-medium">{{ $jobStats['completed'] }} Completed</span>
                                <span class="{{ $jobStats['overdue'] > 0 ? 'text-rose-400 font-semibold' : 'text-slate-400' }}">{{ $jobStats['overdue'] }} Overdue</span>
                            </div>
                        @else
                            <div class="mt-3 text-2xl font-bold text-white">{{ $roleWorkbench['metrics'][0]['value'] ?? 'Active' }}</div>
                            <div class="mt-3 flex items-center justify-between text-xs text-slate-400 border-t border-slate-800/80 pt-2.5">
                                <span>{{ $roleWorkbench['metrics'][0]['label'] ?? 'Assigned Role Queue' }}</span>
                                <span class="text-emerald-400 font-semibold">{{ $technician->roleLabel() }}</span>
                            </div>
                        @endif
                    </div>

                    <!-- Leave Balance Card -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Annual Leave Balance</span>
                            <button type="button" @click="switchTab('apply_leave')" class="text-[11px] font-semibold text-cyan-400 hover:underline">+ Apply</button>
                        </div>
                        <div class="mt-3 text-2xl font-bold text-white">
                            {{ $technician->availableAnnualLeave() }} <span class="text-sm font-normal text-slate-400">/ {{ $technician->annual_leave_entitlement ?? 21 }} Days</span>
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-400 border-t border-slate-800/80 pt-2.5">
                            <span>Sick Leave: <strong class="text-slate-200">{{ $technician->availableSickLeave() }}d</strong></span>
                            <span>Pending Approval: <strong class="text-amber-300">{{ $leaves->where('status', 'pending')->count() }}</strong></span>
                        </div>
                    </div>

                    <!-- Outstanding Loan Balance Card -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Outstanding Loan Balance</span>
                            <button type="button" @click="switchTab('loans')" class="text-[11px] font-semibold text-cyan-400 hover:underline">Manage</button>
                        </div>
                        <div class="mt-3 text-2xl font-bold text-white">
                            KES {{ number_format($technician->activeLoanBalance(), 2) }}
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-400 border-t border-slate-800/80 pt-2.5">
                            <span>Upcoming Deduction:</span>
                            <strong class="text-amber-300">KES {{ number_format($technician->monthlyLoanDeductions(), 2) }}/mo</strong>
                        </div>
                    </div>

                    <!-- Loan Eligibility & Attendance -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">Available Loan Limit</span>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $technician->loan_eligible ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                {{ $technician->loan_eligible ? 'Eligible' : 'Restricted' }}
                            </span>
                        </div>
                        <div class="mt-3 text-2xl font-bold text-emerald-400">
                            KES {{ number_format($maxEligibleLoan, 2) }}
                        </div>
                        <div class="mt-3 flex items-center justify-between text-xs text-slate-400 border-t border-slate-800/80 pt-2.5">
                            <span>Max Deduction Cap: {{ $policy->max_deduction_percent }}%</span>
                            <button type="button" @click="switchTab('calculator')" class="text-cyan-400 hover:underline font-medium">Calculator &rarr;</button>
                        </div>
                    </div>
                </div>

                <!-- 3-Column Overview Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Employment Details -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                            <h3 class="text-xs font-bold text-white uppercase tracking-wider">Employment &amp; Payroll Summary</h3>
                            <button type="button" @click="switchTab('profile')" class="text-xs text-cyan-400 hover:underline">My Profile</button>
                        </div>
                        <dl class="space-y-2.5 text-xs">
                            <div class="flex justify-between py-1 border-b border-slate-800/50">
                                <dt class="text-slate-400">Employer ISP</dt>
                                <dd class="font-bold text-white">{{ $tenant->name }}</dd>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-800/50">
                                <dt class="text-slate-400">Staff Number / Role</dt>
                                <dd class="font-semibold text-cyan-300">{{ $technician->staff_number }} &bull; {{ $technician->roleLabel() }}</dd>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-800/50">
                                <dt class="text-slate-400">Employment Type / Start</dt>
                                <dd class="text-slate-200">{{ ucfirst(str_replace('_', ' ', $technician->employment_type ?? 'full_time')) }} ({{ $technician->hire_date ? $technician->hire_date->format('d M Y') : 'Active' }})</dd>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-800/50">
                                <dt class="text-slate-400">Configured Basic Salary</dt>
                                <dd class="font-semibold text-white">KES {{ number_format($basicSalary, 2) }}</dd>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-800/50">
                                <dt class="text-slate-400">Gross Monthly Pay</dt>
                                <dd class="font-semibold text-emerald-400">KES {{ number_format($grossSalary, 2) }}</dd>
                            </div>
                            <div class="flex justify-between py-1">
                                <dt class="text-slate-400">Attendance Logs (30d)</dt>
                                <dd class="font-bold text-white">{{ $attendances->count() }} Shifts</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Company Announcements & Notifications -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                            <h3 class="text-xs font-bold text-white uppercase tracking-wider">Company Announcements &amp; My Alerts</h3>
                            <div class="flex items-center gap-2">
                                @if($notifications->where('is_read', false)->count() > 0)
                                    <form method="POST" action="{{ route('technician.notifications.read-all') }}">
                                        @csrf
                                        <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                        <input type="hidden" name="return_tab" value="dashboard">
                                        <button type="submit" class="px-2 py-0.5 rounded bg-cyan-500/15 hover:bg-cyan-500/25 border border-cyan-500/30 text-[10px] font-bold text-cyan-300">
                                            Mark All Read
                                        </button>
                                    </form>
                                @endif
                                <button type="button" @click="switchTab('notifications')" class="text-xs text-cyan-400 hover:underline">All Alerts</button>
                            </div>
                        </div>

                        <div class="space-y-3 max-h-64 overflow-y-auto pr-1">
                            @foreach($announcements as $ann)
                                <div class="p-3 rounded-xl bg-indigo-950/40 border border-indigo-500/30">
                                    <div class="flex items-center justify-between text-[10px] text-indigo-300 font-bold uppercase">
                                        <span>Employer Announcement</span>
                                        <span>{{ $ann->created_at->diffForHumans() }}</span>
                                    </div>
                                    <div class="text-xs font-bold text-white mt-1">{{ $ann->title }}</div>
                                    <p class="text-xs text-slate-300 mt-1">{{ $ann->description }}</p>
                                </div>
                            @endforeach

                            @foreach($notifications->take(4) as $note)
                                <div class="p-3 rounded-xl border {{ $note->is_read ? 'bg-slate-900/50 border-slate-800' : 'bg-cyan-950/30 border-cyan-500/30' }}">
                                    <div class="flex items-center justify-between gap-2 text-[11px] text-slate-400">
                                        <span class="font-semibold text-cyan-300">{{ $note->title }}</span>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <span>{{ $note->created_at->diffForHumans() }}</span>
                                            @if(!$note->is_read)
                                                <form method="POST" action="{{ route('technician.notifications.read', $note->id) }}">
                                                    @csrf
                                                    <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                    <input type="hidden" name="return_tab" value="dashboard">
                                                    <button type="submit" class="px-2 py-0.5 rounded bg-cyan-600/25 hover:bg-cyan-600/40 border border-cyan-500/40 text-[10px] font-bold text-cyan-200 transition">
                                                        Mark as Read
                                                    </button>
                                                </form>
                                            @else
                                                <span class="px-1.5 py-0.5 rounded bg-slate-800 text-[10px] text-emerald-400 font-semibold">&#10003; Read</span>
                                            @endif
                                        </div>
                                    </div>
                                    <p class="text-xs text-slate-300 mt-1">{{ $note->message }}</p>
                                </div>
                            @endforeach

                            @if($announcements->isEmpty() && $notifications->isEmpty())
                                <p class="text-xs text-slate-500 py-6 text-center">No recent company announcements or personal notifications for {{ $technician->name }}.</p>
                            @endif
                        </div>
                    </div>

                    <!-- Recent Leave & Loan Applications -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/75 p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                            <h3 class="text-xs font-bold text-white uppercase tracking-wider">Recent Applications &amp; Deductions</h3>
                            <button type="button" @click="switchTab('loans')" class="text-xs text-cyan-400 hover:underline">View All</button>
                        </div>

                        <div class="space-y-3 max-h-64 overflow-y-auto pr-1">
                            @foreach($loans->take(2) as $ln)
                                <div class="p-3 rounded-xl bg-slate-950/80 border border-slate-800 flex items-center justify-between">
                                    <div>
                                        <div class="text-xs font-bold text-white">{{ $ln->loan_number }} &bull; {{ $ln->categoryLabel() }}</div>
                                        <div class="text-[11px] text-slate-400">
                                            Principal: KES {{ number_format((float)($ln->approved_amount ?: $ln->requested_amount), 2) }}
                                            &bull; Bal: KES {{ number_format((float)$ln->outstanding_balance, 2) }}
                                        </div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase
                                        {{ $ln->status === 'active' ? 'bg-emerald-500/20 text-emerald-300' : (in_array($ln->status, ['pending_review', 'pending_approval']) ? 'bg-amber-500/20 text-amber-300' : 'bg-slate-800 text-slate-300') }}">
                                        {{ str_replace('_', ' ', $ln->status) }}
                                    </span>
                                </div>
                            @endforeach

                            @foreach($leaves->take(3) as $lv)
                                <div class="p-3 rounded-xl bg-slate-950/80 border border-slate-800 flex items-center justify-between">
                                    <div>
                                        <div class="text-xs font-bold text-white">{{ $lv->categoryLabel() }} ({{ $lv->working_days }}d)</div>
                                        <div class="text-[11px] text-slate-400">{{ $lv->start_date->format('d M Y') }} &rarr; {{ $lv->return_date->format('d M Y') }}</div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase
                                        {{ $lv->status === 'approved' ? 'bg-emerald-500/20 text-emerald-300' : ($lv->status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300') }}">
                                        {{ $lv->status }}
                                    </span>
                                </div>
                            @endforeach

                            @if($loans->isEmpty() && $leaves->isEmpty())
                                <p class="text-xs text-slate-500 py-6 text-center">No recent leave or loan applications for {{ $technician->name }}.</p>
                            @endif
                        </div>
                    </div>
                </div>

                @if($technician->isCustomerCareRole())
                    <!-- Customer Care Quick Staff Availability Overview on Dashboard -->
                    <div class="rounded-2xl border border-cyan-500/30 bg-slate-900/85 p-5 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-3">
                            <div>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-500/20 text-emerald-300">Customer Care Dispatch Overview</span>
                                <h3 class="text-sm font-bold text-white mt-1">Live Staff Availability — Free Staff vs. Engaged Staff</h3>
                            </div>
                            <button type="button" @click="switchTab('jobs')" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow-lg shadow-cyan-600/20">
                                Open Task Assignment Desk &rarr;
                            </button>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                            <div class="p-3.5 rounded-xl bg-emerald-950/25 border border-emerald-500/30">
                                <div class="font-bold text-emerald-300 uppercase text-[11px] mb-2">
                                    &#9679; Free / Available Staff ({{ ($roleWorkbench['free_staff'] ?? collect())->count() }}) — Ready for Task Assignment
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    @forelse(($roleWorkbench['free_staff'] ?? collect()) as $freeSt)
                                        <button type="button"
                                                @click="selectStaffForTask({{ $freeSt->id }}, '{{ addslashes($freeSt->name) }}')"
                                                class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-emerald-900/40 border border-emerald-500/40 text-white font-semibold flex items-center gap-1.5 transition">
                                            <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                                            <span>{{ $freeSt->name }}</span>
                                            <span class="text-[10px] text-slate-400">({{ $freeSt->roleLabel() }})</span>
                                            <span class="text-[10px] text-cyan-300 font-bold ml-1">+ Assign</span>
                                        </button>
                                    @empty
                                        <span class="text-slate-400">All active staff are currently engaged on tasks.</span>
                                    @endforelse
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-amber-950/25 border border-amber-500/30">
                                <div class="font-bold text-amber-300 uppercase text-[11px] mb-2">
                                    &#9679; Engaged / On-Task Staff ({{ ($roleWorkbench['engaged_staff'] ?? collect())->count() }}) — Currently Handling Tasks
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    @forelse(($roleWorkbench['engaged_staff'] ?? collect()) as $engSt)
                                        <div class="px-2.5 py-1.5 rounded-lg bg-slate-900 border border-amber-500/40 text-white flex items-center gap-1.5">
                                            <span class="h-2 w-2 rounded-full bg-amber-400"></span>
                                            <span class="font-semibold">{{ $engSt->name }}</span>
                                            <span class="text-[10px] text-amber-300 font-bold">({{ $engSt->active_tasks_count }} active)</span>
                                        </div>
                                    @empty
                                        <span class="text-slate-400">No staff currently engaged on active tasks.</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            <!-- ========================================================================= -->
            <!-- 2. ROLE-ADAPTIVE WORKBENCH TAB (TECHNICIAN WORKBENCH OR ROLE WORKBENCH) -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'jobs'" x-cloak class="space-y-6">
                @if($isFieldRole)
                    <!-- Technician Workbench: Installations, Maintenance, GPS Check-in, Equipment & Customer Signatures -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-5">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-800 pb-4">
                            <div>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-cyan-500/15 text-cyan-300">Technician Field Workbench</span>
                                <h2 class="text-lg font-bold text-white mt-1">Assigned Installations, Maintenance, GPS Check-In &amp; Service Reports</h2>
                                <p class="text-xs text-slate-400">Update job progress, record fiber drop meters, optical RX power, equipment serials, GPS coordinates, and customer sign-off.</p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            @forelse($jobs as $job)
                                <div class="rounded-xl border border-slate-800 bg-slate-950/80 p-5 space-y-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono font-bold text-cyan-300 text-sm">{{ $job->job_number }}</span>
                                            <span class="ml-2 font-bold text-white text-sm">{{ $job->client?->name ?? 'Field Subscriber Installation' }}</span>
                                            <span class="ml-2 text-xs text-slate-400">{{ $job->client?->phone }} &bull; {{ $job->client?->address ?? 'Field Site' }}</span>
                                        </div>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $job->status === 'completed' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-amber-500/20 text-amber-300' }}">
                                            {{ str_replace('_', ' ', $job->status) }}
                                        </span>
                                    </div>

                                    <form method="POST" action="{{ route('technician.workbench.job.update', $job->id) }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs pt-2 border-t border-slate-800/80">
                                        @csrf
                                        <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                        <div>
                                            <label class="block text-slate-400 mb-1">Job Progress Status</label>
                                            <select name="status" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                                <option value="scheduled" {{ $job->status === 'scheduled' ? 'selected' : '' }}>Scheduled</option>
                                                <option value="in_progress" {{ $job->status === 'in_progress' ? 'selected' : '' }}>In Progress (On-Site)</option>
                                                <option value="completed" {{ $job->status === 'completed' ? 'selected' : '' }}>Completed &amp; Verified</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">Fiber Drop Cable (Meters)</label>
                                            <input type="number" step="0.5" name="fiber_cable_meters" value="{{ $job->fiber_cable_meters }}" placeholder="e.g. 85" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">Optical RX Power (dBm)</label>
                                            <input type="number" step="0.01" name="optical_power_rx_dbm" value="{{ $job->optical_power_rx_dbm }}" placeholder="-18.40" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-emerald-300 font-mono">
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">ONU / CPE Serial Number</label>
                                            <input type="text" name="installed_ont_serial" value="{{ $job->installed_ont_serial ?: $job->installed_cpe_serial }}" placeholder="HWTC-928374" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white font-mono">
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">Equipment &amp; Materials Used</label>
                                            <input type="text" name="equipment_used" value="{{ is_array($job->equipment_used_json) ? implode(', ', $job->equipment_used_json) : '' }}" placeholder="1x Dual-Band ONT, 2x Fast Connectors" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">GPS Check-In Coordinates</label>
                                            <div class="flex gap-1.5">
                                                <input type="text" name="gps_checkin_lat" id="lat-{{ $job->id }}" value="{{ $job->gps_checkin_lat ?? $job->latitude }}" placeholder="Lat" class="w-1/2 rounded-lg bg-slate-900 border border-slate-700 px-2 py-2 text-white font-mono text-[11px]">
                                                <input type="text" name="gps_checkin_lng" id="lng-{{ $job->id }}" value="{{ $job->gps_checkin_lng ?? $job->longitude }}" placeholder="Lng" class="w-1/2 rounded-lg bg-slate-900 border border-slate-700 px-2 py-2 text-white font-mono text-[11px]">
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">Customer Sign-Off Name</label>
                                            <input type="text" name="customer_signature_name" value="{{ $job->customer_signature_name }}" placeholder="Signed by Customer" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                        </div>
                                        <div>
                                            <label class="block text-slate-400 mb-1">Service Completion Notes</label>
                                            <input type="text" name="technician_notes" value="{{ $job->technician_notes }}" placeholder="Splice loss 0.02dB..." class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                        </div>
                                        <div class="sm:col-span-2 lg:col-span-4 flex items-center justify-end gap-2 pt-1">
                                            <button type="submit" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold">
                                                Save Workbench Update &amp; Service Report
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            @empty
                                <p class="text-xs text-slate-500 py-8 text-center">No installation or maintenance jobs currently assigned to your workbench.</p>
                            @endforelse
                        </div>

                        <!-- Integrated Assigned Network Devices & Field Intelligence (Shared Device Registry) -->
                        @if(isset($assignedDevices))
                        <div class="pt-6 border-t border-slate-800 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-bold text-white">Assigned Network Devices &amp; Verified Field Capabilities</h3>
                                    <p class="text-xs text-slate-400">Tenant-isolated devices from Smartoh's central registry: inspect model/firmware, run discovery, report misidentifications, or upload field photos.</p>
                                </div>
                                <a href="{{ route('router-unlock.index') }}" class="px-3 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold transition">
                                    Open Router Recovery Workbench &rarr;
                                </a>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                @forelse($assignedDevices as $dev)
                                @php
                                    $recCompat = $dev->getAttribute('recovery_compat') ?? [];
                                    $hsCompat = $dev->getAttribute('hotspot_compat') ?? [];
                                @endphp
                                <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3 text-xs">
                                    <div class="flex items-start gap-3">
                                        <div class="w-14 h-14 rounded-xl bg-slate-900 border border-slate-700 p-1.5 flex items-center justify-center shrink-0">
                                            <img src="{{ $dev->resolved_thumbnail_url }}" alt="{{ $dev->display_name }}" class="w-full h-full object-contain">
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center flex-wrap gap-1.5">
                                                <strong class="text-white text-sm truncate">{{ $dev->display_name }}</strong>
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-blue-500/15 text-blue-300">{{ $dev->role_category_label }}</span>
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono {{ ($recCompat['compatible'] ?? false) ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                                                    {{ ($recCompat['compatible'] ?? false) ? 'Recovery Supported' : ($recCompat['code'] ?? 'Check Caps') }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] font-mono text-slate-400 mt-1">
                                                IP: {{ $dev->ip_address ?? 'N/A' }} • MAC: {{ $dev->mac_address ?? 'N/A' }} • SN: {{ $dev->serial_number ?? 'N/A' }}
                                            </div>
                                            <div class="text-[10px] font-mono text-slate-500">
                                                HW: {{ $dev->hardware_version ?: 'Unreported' }} • FW: {{ $dev->firmware_version ?: 'Unreported' }} • Confidence: {{ round((float) $dev->confidence_score, 1) }}%
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Permitted Technician Device Actions -->
                                    <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-800">
                                        <form method="POST" action="{{ route('technician.devices.reidentify', $dev) }}">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-cyan-300 font-semibold text-[11px]">Run Discovery</button>
                                        </form>
                                        <form method="POST" action="{{ route('technician.devices.upload-photo', $dev) }}" enctype="multipart/form-data" class="flex items-center gap-1.5">
                                            @csrf
                                            <input type="file" name="device_photo" accept="image/*" required class="w-36 text-[10px] text-slate-400">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-indigo-600/30 hover:bg-indigo-600 text-indigo-200 font-semibold text-[11px]">Upload Photo</button>
                                        </form>
                                    </div>

                                    <!-- Report Incorrect Identification Inline Form -->
                                    <form method="POST" action="{{ route('technician.devices.report-mismatch', $dev) }}" class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-2 border-t border-slate-800/70">
                                        @csrf
                                        <input type="text" name="suggested_model" required placeholder="Actual Model (e.g. ZTE F670L)" class="px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-700 text-white text-[11px]">
                                        <input type="text" name="notes" required minlength="5" placeholder="Field observation notes..." class="px-2.5 py-1 rounded-lg bg-slate-900 border border-slate-700 text-white text-[11px]">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-600/20 hover:bg-amber-600 text-amber-300 hover:text-white border border-amber-500/30 font-semibold text-[11px]">Report Wrong ID</button>
                                    </form>
                                </div>
                                @empty
                                <div class="col-span-full text-center text-xs text-slate-500 py-4">No tenant network devices synced yet.</div>
                                @endforelse
                            </div>

                            @if(isset($deviceOperationHistory) && $deviceOperationHistory->isNotEmpty())
                            <div class="pt-3 border-t border-slate-800 space-y-2">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Recent Device Operation History</div>
                                <div class="space-y-1.5 text-[11px] font-mono">
                                    @foreach($deviceOperationHistory->take(5) as $op)
                                    <div class="p-2.5 rounded-lg bg-slate-950 border border-slate-800 flex items-center justify-between gap-2">
                                        <span class="text-cyan-400 font-bold">{{ $op->operation_id }}</span>
                                        <span class="text-slate-300 truncate">{{ $op->operation_label }} ({{ $op->router_serial_number ?? $op->mac_address }})</span>
                                        <span class="px-2 py-0.5 rounded text-[10px] uppercase {{ $op->status === 'succeeded' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">{{ $op->status }}</span>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                            @endif
                        </div>
                        @endif
                    </div>
                @else
                    <!-- Non-Technician Role Workbench (Customer Care, Billing, Sales, Storekeeper, HR, etc.) -->
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-6">
                        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800 pb-4">
                            <div>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-indigo-500/20 text-indigo-300">{{ $technician->portalName() }}</span>
                                <h2 class="text-lg font-bold text-white mt-1">{{ $workbenchLabel }}</h2>
                                <p class="text-xs text-slate-400">Dedicated operational portal workspace for {{ $technician->name }} ({{ $technician->roleLabel() }}) at {{ $tenant->name }}.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            @foreach($roleWorkbench['metrics'] as $metric)
                                <div class="p-4 rounded-xl bg-slate-950 border border-slate-800">
                                    <div class="text-xs text-slate-400">{{ $metric['label'] }}</div>
                                    <div class="text-xl font-bold text-white mt-1">{{ $metric['value'] }}</div>
                                </div>
                            @endforeach
                        </div>

                        @if($technician->isCustomerCareRole())
                            <!-- ================================================================================= -->
                            <!-- CUSTOMER CARE LIVE STAFF AVAILABILITY BOARD (FREE STAFF VS. ENGAGED STAFF)        -->
                            <!-- ================================================================================= -->
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 pt-2 border-t border-slate-800">
                                <!-- Column 1: FREE / AVAILABLE STAFF (Ready for Immediate Task Assignment) -->
                                <div class="rounded-xl bg-emerald-950/20 border border-emerald-500/35 p-4 space-y-3">
                                    <div class="flex items-center justify-between border-b border-emerald-500/20 pb-2.5">
                                        <div class="flex items-center gap-2">
                                            <span class="h-2.5 w-2.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                            <h3 class="text-xs font-extrabold uppercase tracking-wider text-emerald-300">
                                                Free / Available Staff ({{ ($roleWorkbench['free_staff'] ?? collect())->count() }})
                                            </h3>
                                        </div>
                                        <span class="text-[11px] text-emerald-200/80">Ready for Immediate Task Assignment</span>
                                    </div>

                                    <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                                        @forelse(($roleWorkbench['free_staff'] ?? collect()) as $freeStaff)
                                            <div class="p-3 rounded-xl bg-slate-950/90 border border-emerald-500/30 flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <div class="flex items-center gap-2">
                                                        <span class="text-xs font-bold text-white">{{ $freeStaff->name }}</span>
                                                        <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-cyan-500/15 text-cyan-300">{{ $freeStaff->staff_number }}</span>
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 uppercase">FREE</span>
                                                    </div>
                                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                                        {{ $freeStaff->roleLabel() }} &bull; Zone: <strong class="text-slate-200">{{ $freeStaff->assigned_zone ?: 'All Zones' }}</strong> &bull; {{ $freeStaff->phone }}
                                                    </div>
                                                </div>

                                                <div class="flex items-center gap-1.5">
                                                    <button type="button"
                                                            @click="selectStaffForTask({{ $freeStaff->id }}, '{{ addslashes($freeStaff->name) }}')"
                                                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow transition">
                                                        + Assign Task
                                                    </button>
                                                    <form method="POST" action="{{ route('technician.customer-care.staff.availability', $freeStaff->id) }}">
                                                        @csrf
                                                        <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                        <input type="hidden" name="is_available" value="0">
                                                        <button type="submit" title="Mark as Engaged" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[11px] font-semibold">
                                                            Set Busy
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        @empty
                                            <div class="p-6 rounded-xl bg-slate-950/60 border border-slate-800 text-center text-xs text-slate-400">
                                                No staff members are currently idle/free. Check Engaged Staff on the right.
                                            </div>
                                        @endforelse
                                    </div>
                                </div>

                                <!-- Column 2: ENGAGED / ON-TASK STAFF (Currently Handling Field Jobs or Support Tickets) -->
                                <div class="rounded-xl bg-amber-950/20 border border-amber-500/35 p-4 space-y-3">
                                    <div class="flex items-center justify-between border-b border-amber-500/20 pb-2.5">
                                        <div class="flex items-center gap-2">
                                            <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                                            <h3 class="text-xs font-extrabold uppercase tracking-wider text-amber-300">
                                                Engaged / On-Task Staff ({{ ($roleWorkbench['engaged_staff'] ?? collect())->count() }})
                                            </h3>
                                        </div>
                                        <span class="text-[11px] text-amber-200/80">Currently Assigned Active Tasks</span>
                                    </div>

                                    <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                                        @forelse(($roleWorkbench['engaged_staff'] ?? collect()) as $engStaff)
                                            <div class="p-3 rounded-xl bg-slate-950/90 border border-amber-500/30 space-y-2">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <div class="flex items-center gap-2">
                                                            <span class="text-xs font-bold text-white">{{ $engStaff->name }}</span>
                                                            <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-cyan-500/15 text-cyan-300">{{ $engStaff->staff_number }}</span>
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 text-amber-300 uppercase">
                                                                ENGAGED ({{ $engStaff->active_tasks_count }} Task{{ $engStaff->active_tasks_count === 1 ? '' : 's' }})
                                                            </span>
                                                        </div>
                                                        <div class="text-[11px] text-slate-400 mt-0.5">
                                                            {{ $engStaff->roleLabel() }} &bull; Zone: <strong class="text-slate-200">{{ $engStaff->assigned_zone ?: 'All Zones' }}</strong> &bull; {{ $engStaff->phone }}
                                                        </div>
                                                    </div>

                                                    <div class="flex items-center gap-1.5">
                                                        <button type="button"
                                                                @click="selectStaffForTask({{ $engStaff->id }}, '{{ addslashes($engStaff->name) }}')"
                                                                class="px-2.5 py-1.5 rounded-lg bg-cyan-600/30 hover:bg-cyan-600/50 border border-cyan-500/40 text-cyan-200 text-[11px] font-bold">
                                                            + Assign Task
                                                        </button>
                                                        <form method="POST" action="{{ route('technician.customer-care.staff.availability', $engStaff->id) }}">
                                                            @csrf
                                                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                            <input type="hidden" name="is_available" value="1">
                                                            <button type="submit" title="Release / Mark Free" class="px-2 py-1.5 rounded-lg bg-emerald-600/25 hover:bg-emerald-600/40 border border-emerald-500/40 text-emerald-300 text-[11px] font-semibold">
                                                                Mark Free
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>

                                                @if(($engStaff->active_jobs_list ?? collect())->isNotEmpty() || ($engStaff->active_tickets_list ?? collect())->isNotEmpty())
                                                    <div class="pt-1.5 border-t border-slate-800/80 space-y-1 text-[11px]">
                                                        @foreach(($engStaff->active_jobs_list ?? collect()) as $aJob)
                                                            <div class="flex items-center justify-between text-slate-300 bg-slate-900/80 px-2.5 py-1 rounded">
                                                                <span><strong class="text-cyan-300 font-mono">{{ $aJob->job_number }}</strong> &bull; {{ $aJob->client?->name ?? 'Field Job' }}</span>
                                                                <span class="uppercase text-[10px] font-bold text-amber-300">{{ str_replace('_', ' ', $aJob->status) }}</span>
                                                            </div>
                                                        @endforeach
                                                        @foreach(($engStaff->active_tickets_list ?? collect()) as $aTkt)
                                                            <div class="flex items-center justify-between text-slate-300 bg-slate-900/80 px-2.5 py-1 rounded">
                                                                <span><strong class="text-indigo-300 font-mono">{{ $aTkt->ticket_number }}</strong> &bull; {{ \Illuminate\Support\Str::limit($aTkt->subject, 38) }}</span>
                                                                <span class="uppercase text-[10px] font-bold text-cyan-300">{{ str_replace('_', ' ', $aTkt->status) }}</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </div>
                                        @empty
                                            <div class="p-6 rounded-xl bg-slate-950/60 border border-slate-800 text-center text-xs text-slate-400">
                                                No staff members are currently engaged on active tasks. All active staff are free!
                                            </div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            <!-- ================================================================================= -->
                            <!-- EASY TASK ASSIGNMENT & SUBSCRIBER SUPPORT TICKETS DESK                            -->
                            <!-- ================================================================================= -->
                            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 pt-2 border-t border-slate-800" id="customer-care-task-desk">
                                <!-- Left 5 Cols: Assign Task to Staff / Log Subscriber Ticket -->
                                <div class="lg:col-span-5 rounded-xl bg-slate-950 border border-cyan-500/30 p-5 space-y-3.5 text-xs">
                                    <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                                        <div>
                                            <div class="font-bold text-cyan-300 uppercase tracking-wider text-[11px]">Easy Staff Task Assignment &amp; Ticket Dispatch</div>
                                            <p class="text-[11px] text-slate-400 mt-0.5">Select a Free or Engaged staff member and dispatch a Field Job or Support Ticket.</p>
                                        </div>
                                        <span x-show="selectedTaskStaffName" x-cloak class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300" x-text="'Assigning: ' + selectedTaskStaffName"></span>
                                    </div>

                                    <form method="POST" action="{{ route('technician.customer-care.task.assign') }}" class="space-y-3">
                                        @csrf
                                        <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">

                                        <div>
                                            <label class="block text-slate-300 font-semibold mb-1">Assign To Staff Member (Free Staff Listed First) *</label>
                                            <select name="assigned_technician_id" x-model="selectedTaskStaffId" required class="w-full rounded-lg bg-slate-900 border border-cyan-500/40 px-3 py-2 text-white font-semibold">
                                                @if(($roleWorkbench['free_staff'] ?? collect())->isNotEmpty())
                                                    <optgroup label="✓ FREE / AVAILABLE STAFF (Recommended)">
                                                        @foreach(($roleWorkbench['free_staff'] ?? collect()) as $stOpt)
                                                            <option value="{{ $stOpt->id }}">
                                                                [FREE] {{ $stOpt->name }} ({{ $stOpt->staff_number }} — {{ $stOpt->roleLabel() }})
                                                            </option>
                                                        @endforeach
                                                    </optgroup>
                                                @endif
                                                @if(($roleWorkbench['engaged_staff'] ?? collect())->isNotEmpty())
                                                    <optgroup label="● ENGAGED / ON-TASK STAFF">
                                                        @foreach(($roleWorkbench['engaged_staff'] ?? collect()) as $stOpt)
                                                            <option value="{{ $stOpt->id }}">
                                                                [ENGAGED - {{ $stOpt->active_tasks_count }} task(s)] {{ $stOpt->name }} ({{ $stOpt->staff_number }} — {{ $stOpt->roleLabel() }})
                                                            </option>
                                                        @endforeach
                                                    </optgroup>
                                                @endif
                                            </select>
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <div>
                                                <label class="block text-slate-400 mb-1">Task / Dispatch Type *</label>
                                                <select name="task_type" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-2 text-white">
                                                    <option value="both">Field Job + Support Ticket</option>
                                                    <option value="field_job">Field Installation / Repair Job</option>
                                                    <option value="support_ticket">Support Ticket Only</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-slate-400 mb-1">Subscriber / Client</label>
                                                <select name="client_id" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-2 text-white">
                                                    <option value="">Walk-in / General Subscriber</option>
                                                    @foreach(($roleWorkbench['clients'] ?? []) as $cl)
                                                        <option value="{{ $cl->id }}">{{ $cl->name }} ({{ $cl->phone ?? $cl->account_number }})</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-slate-400 mb-1">Task / Issue Subject *</label>
                                            <input type="text" name="subject" id="task-subject-input" required placeholder="e.g. Fiber drop splice & ONT LOS check at client premises" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                        </div>

                                        <div class="grid grid-cols-2 gap-2.5">
                                            <div>
                                                <label class="block text-slate-400 mb-1">Category</label>
                                                <select name="category" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-2 text-white">
                                                    <option value="Connectivity / LOS">Connectivity / LOS</option>
                                                    <option value="New Installation">New Installation</option>
                                                    <option value="Wi-Fi / Router Config">Wi-Fi / Router</option>
                                                    <option value="Speed / Bandwidth">Speed / Bandwidth</option>
                                                    <option value="Billing / M-Pesa">Billing / M-Pesa</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-slate-400 mb-1">Priority</label>
                                                <select name="priority" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-2 text-white">
                                                    <option value="high">High</option>
                                                    <option value="urgent">Urgent / Critical</option>
                                                    <option value="medium">Medium</option>
                                                    <option value="low">Low</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-slate-400 mb-1">Task Instructions &amp; Issue Details *</label>
                                            <textarea name="description" rows="3" required placeholder="Provide location details, subscriber phone, and task instructions for the assigned staff member..." class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2 text-white"></textarea>
                                        </div>

                                        <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold shadow-lg shadow-cyan-600/25 transition">
                                            Assign Task &amp; Notify Selected Staff
                                        </button>
                                    </form>
                                </div>

                                <!-- Right 7 Cols: Active Subscriber Support Queue & Staff Reassignment -->
                                <div class="lg:col-span-7 space-y-3">
                                    <div class="flex items-center justify-between">
                                        <div class="font-bold text-white text-sm">Subscriber Support Tickets Queue &amp; Staff Assignment Desk</div>
                                        <span class="text-[11px] text-slate-400">{{ ($roleWorkbench['items'] ?? collect())->count() }} Ticket(s)</span>
                                    </div>
                                    <div class="space-y-3 max-h-[540px] overflow-y-auto pr-1">
                                        @forelse(($roleWorkbench['items'] ?? []) as $tkt)
                                            <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-2.5 text-xs">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <span class="font-mono font-bold text-cyan-300">{{ $tkt->ticket_number ?? ('TKT-' . $tkt->id) }}</span>
                                                        <span class="ml-2 font-bold text-white">{{ $tkt->subject }}</span>
                                                        <span class="ml-2 text-slate-400">&bull; {{ $tkt->client?->name ?? 'General Subscriber' }}</span>
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-900 border border-slate-700 text-cyan-300">
                                                            Assigned: {{ $tkt->assignedUser?->name ?? 'Unassigned' }}
                                                        </span>
                                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                                                            {{ in_array($tkt->status, ['resolved', 'closed']) ? 'bg-emerald-500/20 text-emerald-300' : ($tkt->status === 'in_progress' ? 'bg-cyan-500/20 text-cyan-300' : 'bg-amber-500/20 text-amber-300') }}">
                                                            {{ str_replace('_', ' ', $tkt->status) }}
                                                        </span>
                                                    </div>
                                                </div>
                                                <p class="text-slate-300 whitespace-pre-line text-[11px]">{{ $tkt->description }}</p>
                                                <form method="POST" action="{{ route('technician.customer-care.ticket.update', $tkt->id) }}" class="pt-2 border-t border-slate-800/80 grid grid-cols-1 sm:grid-cols-12 gap-2">
                                                    @csrf
                                                    <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                    <div class="sm:col-span-3">
                                                        <select name="status" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2 py-1.5 text-white">
                                                            <option value="open" {{ $tkt->status === 'open' ? 'selected' : '' }}>Open</option>
                                                            <option value="in_progress" {{ $tkt->status === 'in_progress' ? 'selected' : '' }}>In Progress</option>
                                                            <option value="resolved" {{ $tkt->status === 'resolved' ? 'selected' : '' }}>Resolved</option>
                                                            <option value="closed" {{ $tkt->status === 'closed' ? 'selected' : '' }}>Closed</option>
                                                        </select>
                                                    </div>
                                                    <div class="sm:col-span-4">
                                                        <select name="assigned_technician_id" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2 py-1.5 text-cyan-300">
                                                            <option value="">— Keep Current Staff —</option>
                                                            @foreach(($roleWorkbench['all_staff'] ?? collect()) as $stItem)
                                                                <option value="{{ $stItem->id }}">
                                                                    [{{ strtoupper($stItem->availability_state ?? 'free') }}] {{ $stItem->name }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="sm:col-span-3">
                                                        <input type="text" name="resolution_notes" placeholder="Resolution / dispatch note..." class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-1.5 text-white">
                                                    </div>
                                                    <div class="sm:col-span-2">
                                                        <button type="submit" class="w-full px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold">
                                                            Update
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        @empty
                                            <div class="p-8 rounded-xl bg-slate-950 border border-slate-800 text-center text-xs text-slate-500">
                                                No subscriber support tickets in queue. Use the Task Assignment Desk on the left to assign a task or log a ticket.
                                            </div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <!-- ========================================================================= -->
            <!-- 3. ATTENDANCE & SUPERVISOR CORRECTIONS TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'attendance'" x-cloak class="space-y-6">
                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-5">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-4">
                        <div>
                            <h2 class="text-lg font-bold text-white">Attendance History, Working Hours &amp; Supervisor Corrections</h2>
                            <p class="text-xs text-slate-400">Clock in/out of shifts and submit attendance correction requests if a punch was missed.</p>
                        </div>

                        <form method="POST" action="{{ route('technician.attendance.clock') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                            <select name="work_mode" class="rounded-xl bg-slate-950 border border-slate-700 text-xs text-white px-3 py-2">
                                <option value="field">Field Dispatch</option>
                                <option value="office">Office / NOC</option>
                                <option value="on_call">On-Call Duty</option>
                                <option value="remote">Remote Shift</option>
                            </select>
                            <input type="text" name="location_note" placeholder="Site / POP location..." class="rounded-xl bg-slate-950 border border-slate-700 text-xs text-white px-3 py-2">
                            <input type="hidden" name="action" value="{{ (!$todayAttendance || !$todayAttendance->clock_in_at) ? 'clock_in' : 'clock_out' }}">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold">
                                {{ (!$todayAttendance || !$todayAttendance->clock_in_at) ? 'Clock In Now' : 'Clock Out Shift' }}
                            </button>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-800 text-slate-400 uppercase">
                                    <th class="py-3 px-3">Date</th>
                                    <th class="py-3 px-3">Mode</th>
                                    <th class="py-3 px-3">Clock In</th>
                                    <th class="py-3 px-3">Clock Out</th>
                                    <th class="py-3 px-3">Hours</th>
                                    <th class="py-3 px-3">Location / Notes</th>
                                    <th class="py-3 px-3">Correction Status</th>
                                    <th class="py-3 px-3 text-right">Request Correction</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70">
                                @forelse($attendances as $att)
                                    <tr class="hover:bg-slate-800/40" x-data="{ openCorr: false }">
                                        <td class="py-3 px-3 font-semibold text-white">{{ $att->work_date->format('D, d M Y') }}</td>
                                        <td class="py-3 px-3 uppercase text-slate-300">{{ $att->work_mode ?? 'field' }}</td>
                                        <td class="py-3 px-3 text-slate-200">{{ $att->clock_in_at ? $att->clock_in_at->format('H:i') : '—' }}</td>
                                        <td class="py-3 px-3 text-slate-200">{{ $att->clock_out_at ? $att->clock_out_at->format('H:i') : 'Active Shift' }}</td>
                                        <td class="py-3 px-3 font-bold text-cyan-300">{{ number_format((float)$att->hours_worked, 2) }} hrs</td>
                                        <td class="py-3 px-3 text-slate-400">{{ $att->check_in_location ?? '—' }}</td>
                                        <td class="py-3 px-3">
                                            @if($att->correction_status)
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase
                                                    {{ $att->correction_status === 'approved' ? 'bg-emerald-500/20 text-emerald-300' : ($att->correction_status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300') }}">
                                                    Correction {{ $att->correction_status }}
                                                </span>
                                            @else
                                                <span class="text-slate-500">Verified</span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-3 text-right">
                                            <form method="POST" action="{{ route('technician.attendance.correction', $att->id) }}" class="inline-flex items-center gap-1.5">
                                                @csrf
                                                <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                <input type="time" name="requested_clock_in" value="{{ $att->clock_in_at ? $att->clock_in_at->format('H:i') : '08:00' }}" required class="rounded bg-slate-950 border border-slate-700 px-1.5 py-1 text-[11px] text-white">
                                                <input type="time" name="requested_clock_out" value="{{ $att->clock_out_at ? $att->clock_out_at->format('H:i') : '17:00' }}" required class="rounded bg-slate-950 border border-slate-700 px-1.5 py-1 text-[11px] text-white">
                                                <input type="text" name="correction_reason" placeholder="Reason..." required class="w-28 rounded bg-slate-950 border border-slate-700 px-2 py-1 text-[11px] text-white">
                                                <button type="submit" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-cyan-300 font-semibold text-[11px]">
                                                    Submit
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="py-8 text-center text-slate-500">No attendance records logged yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 4. MY PROFILE TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'profile'" x-cloak class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                        <h2 class="text-base font-bold text-white border-b border-slate-800 pb-3">Official Employment &amp; Salary Record</h2>
                        <p class="text-xs text-slate-400">Sensitive employment and salary fields require ISP Employer authorization to change.</p>
                        <div class="space-y-2.5 text-xs">
                            <div class="flex justify-between py-1.5 border-b border-slate-800/60">
                                <span class="text-slate-400">Employer ISP:</span>
                                <span class="font-bold text-white">{{ $tenant->name }}</span>
                            </div>
                            <div class="flex justify-between py-1.5 border-b border-slate-800/60">
                                <span class="text-slate-400">Staff Number:</span>
                                <span class="font-mono font-bold text-cyan-300">{{ $technician->staff_number }}</span>
                            </div>
                            <div class="flex justify-between py-1.5 border-b border-slate-800/60">
                                <span class="text-slate-400">Role / Designation:</span>
                                <span class="text-white font-semibold">{{ $technician->roleLabel() }} ({{ $technician->job_title }})</span>
                            </div>
                            <div class="flex justify-between py-1.5 border-b border-slate-800/60">
                                <span class="text-slate-400">Department:</span>
                                <span class="text-slate-200">{{ $technician->department_name }}</span>
                            </div>
                            <div class="flex justify-between py-1.5 border-b border-slate-800/60">
                                <span class="text-slate-400">Basic Salary:</span>
                                <span class="font-semibold text-white">KES {{ number_format($basicSalary, 2) }}</span>
                            </div>
                            <div class="flex justify-between py-1.5 border-b border-slate-800/60">
                                <span class="text-slate-400">House &amp; Transport Allow:</span>
                                <span class="text-slate-200">KES {{ number_format((float)$technician->house_allowance + (float)$technician->transport_allowance, 2) }}</span>
                            </div>
                            <div class="flex justify-between py-1.5">
                                <span class="text-slate-400">Gross Monthly Salary:</span>
                                <span class="font-bold text-emerald-400">KES {{ number_format($grossSalary, 2) }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="lg:col-span-2 rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                        <h2 class="text-base font-bold text-white border-b border-slate-800 pb-3">Update Permitted Personal Contact, Bank &amp; Security Settings</h2>
                        <form method="POST" action="{{ route('technician.profile.update') }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            @csrf
                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                            <div>
                                <label class="block text-slate-400 mb-1 font-medium">Phone Number *</label>
                                <input type="text" name="phone" value="{{ old('phone', $technician->phone) }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-1 font-medium">Work / Personal Email</label>
                                <input type="email" name="email" value="{{ old('email', $technician->email) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-1 font-medium">Emergency Contact Name</label>
                                <input type="text" name="emergency_contact_name" value="{{ old('emergency_contact_name', $technician->emergency_contact_name) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-1 font-medium">Emergency Contact Phone</label>
                                <input type="text" name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $technician->emergency_contact_phone) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-1 font-medium">Bank Name (For Payroll / Loan Disbursement)</label>
                                <input type="text" name="bank_name" value="{{ old('bank_name', $technician->bank_name) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-400 mb-1 font-medium">Bank Account / M-Pesa Number</label>
                                <input type="text" name="bank_account_number" value="{{ old('bank_account_number', $technician->bank_account_number) }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div class="sm:col-span-2 pt-1">
                                <label class="inline-flex items-center gap-2 text-slate-300 cursor-pointer">
                                    <input type="checkbox" name="mfa_enabled" value="1" {{ $technician->mfa_enabled ? 'checked' : '' }} class="rounded border-slate-700 bg-slate-950 text-cyan-500">
                                    <span>Enable Multi-Factor Authentication (MFA) on my Staff Portal login</span>
                                </label>
                            </div>
                            <div class="sm:col-span-2 flex justify-end pt-2">
                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-semibold shadow-lg shadow-cyan-600/20">
                                    Save Profile Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 5. LEAVE APPLICATIONS & HISTORY TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'leaves'" x-cloak class="space-y-6">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div class="rounded-xl border border-slate-800 bg-slate-900/80 p-4">
                        <div class="text-xs text-slate-400">Annual Leave Available</div>
                        <div class="text-xl font-bold text-white mt-1">{{ $technician->availableAnnualLeave() }} <span class="text-xs font-normal text-slate-400">/ {{ $technician->annual_leave_entitlement }} days</span></div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-900/80 p-4">
                        <div class="text-xs text-slate-400">Sick Leave Available</div>
                        <div class="text-xl font-bold text-emerald-400 mt-1">{{ $technician->availableSickLeave() }} <span class="text-xs font-normal text-slate-400">/ {{ $technician->sick_leave_entitlement }} days</span></div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-900/80 p-4">
                        <div class="text-xs text-slate-400">Compassionate Leave</div>
                        <div class="text-xl font-bold text-cyan-300 mt-1">{{ $technician->availableCompassionateLeave() }} <span class="text-xs font-normal text-slate-400">/ {{ $technician->compassionate_leave_entitlement }} days</span></div>
                    </div>
                    <div class="rounded-xl border border-slate-800 bg-slate-900/80 p-4">
                        <div class="text-xs text-slate-400">Maternity / Paternity</div>
                        <div class="text-xl font-bold text-indigo-300 mt-1">{{ $technician->availableParentalLeave() }} <span class="text-xs font-normal text-slate-400">/ {{ $technician->paternity_maternity_entitlement }} days</span></div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                        <div>
                            <h2 class="text-lg font-bold text-white">My Leave Applications &amp; Approval Status</h2>
                            <p class="text-xs text-slate-400">Routed to your authorized employer approver at {{ $tenant->name }}.</p>
                        </div>
                        <button type="button" @click="switchTab('apply_leave')" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold">
                            + Apply for Leave
                        </button>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-800 text-slate-400 uppercase">
                                    <th class="py-3 px-3">Ref #</th>
                                    <th class="py-3 px-3">Category</th>
                                    <th class="py-3 px-3">Start Date</th>
                                    <th class="py-3 px-3">Return Date</th>
                                    <th class="py-3 px-3">Working Days</th>
                                    <th class="py-3 px-3">Document</th>
                                    <th class="py-3 px-3">Status &amp; Approver Note</th>
                                    <th class="py-3 px-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70">
                                @forelse($leaves as $lv)
                                    <tr class="hover:bg-slate-800/40">
                                        <td class="py-3 px-3 font-mono font-semibold text-cyan-300">{{ $lv->reference_number }}</td>
                                        <td class="py-3 px-3 font-semibold text-white">{{ $lv->categoryLabel() }}</td>
                                        <td class="py-3 px-3 text-slate-200">{{ $lv->start_date->format('d M Y') }}</td>
                                        <td class="py-3 px-3 text-emerald-300">{{ $lv->return_date->format('d M Y') }}</td>
                                        <td class="py-3 px-3 font-bold text-white">{{ $lv->working_days }} days</td>
                                        <td class="py-3 px-3">
                                            @if($lv->attachment_path)
                                                <a href="{{ route('hr.attachment.leave', $lv->id) }}" target="_blank" class="text-cyan-400 hover:underline">
                                                    {{ \Illuminate\Support\Str::limit($lv->attachment_name ?? 'View File', 18) }}
                                                </a>
                                            @else
                                                <span class="text-slate-500">—</span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-3">
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                                                {{ $lv->status === 'approved' ? 'bg-emerald-500/20 text-emerald-300' : ($lv->status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300') }}">
                                                {{ $lv->status }}
                                            </span>
                                            @if($lv->admin_comments)
                                                <div class="text-[11px] text-slate-400 mt-1">{{ $lv->admin_comments }}</div>
                                            @endif
                                        </td>
                                        <td class="py-3 px-3 text-right">
                                            @if($lv->status === 'pending')
                                                <form method="POST" action="{{ route('technician.leave.withdraw', $lv->id) }}" onsubmit="return confirm('Withdraw this pending leave request?')">
                                                    @csrf
                                                    <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 text-[11px] font-semibold">
                                                        Withdraw
                                                    </button>
                                                </form>
                                            @else
                                                <span class="text-slate-500">Locked</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="py-8 text-center text-slate-500">No leave applications submitted yet for {{ $technician->name }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 6. APPLY FOR LEAVE TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'apply_leave'" x-cloak class="space-y-6">
                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 max-w-3xl">
                    <h2 class="text-lg font-bold text-white border-b border-slate-800 pb-3">Submit New Leave Application ({{ $technician->name }})</h2>
                    <p class="text-xs text-slate-400 mt-1">Select your leave category, start date, and return date. Working days are calculated automatically.</p>

                    <form method="POST" action="{{ route('technician.leave.submit') }}" enctype="multipart/form-data" class="mt-5 space-y-4 text-xs">
                        @csrf
                        <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Leave Category *</label>
                                <select name="leave_category" x-model="leaveCategory" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                                    @foreach(\App\Models\LeaveApplication::CATEGORIES as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div x-show="leaveCategory === 'other'">
                                <label class="block text-slate-300 font-semibold mb-1">Specify Other Leave Category *</label>
                                <input type="text" name="other_category_specify" placeholder="e.g. Study / Exam Leave" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Leave Start Date *</label>
                                <input type="date" name="start_date" x-model="leaveStart" @change="computeLeaveDays()" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Expected Return Date *</label>
                                <input type="date" name="return_date" x-model="leaveReturn" @change="computeLeaveDays()" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div class="rounded-xl bg-cyan-950/30 border border-cyan-500/30 p-3 flex flex-col justify-center">
                                <span class="text-[11px] text-cyan-300 font-semibold uppercase">Calculated Working Days</span>
                                <span class="text-xl font-bold text-white mt-0.5" x-text="leaveWorkingDays + ' Working Day(s)'"></span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Reason for Leave *</label>
                            <textarea name="reason" rows="3" required placeholder="Provide details for your leave request..." class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white"></textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Duties Handover Notes</label>
                                <input type="text" name="handover_notes" placeholder="Who is covering your active duties?" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white">
                            </div>
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Supporting Document (Medical note, etc.)</label>
                                <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-slate-300">
                            </div>
                        </div>

                        <div class="pt-3 flex items-center justify-end gap-3">
                            <button type="button" @click="switchTab('leaves')" class="px-4 py-2.5 rounded-xl bg-slate-800 text-slate-300 font-semibold">Cancel</button>
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-semibold shadow-lg shadow-cyan-600/25">
                                Submit Leave Application
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 7. STAFF LOANS & SALARY ADVANCES TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'loans'" x-cloak class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <!-- Left 5 Cols: Apply for a Staff Loan or Salary Advance -->
                    <div class="lg:col-span-5 rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                            <div>
                                <h2 class="text-base font-bold text-white">Request Staff Loan or Salary Advance</h2>
                                <p class="text-[11px] text-slate-400">Select preferred salary deduction rate &amp; preview schedule before submitting.</p>
                            </div>
                            <button type="button" @click="switchTab('calculator')" class="text-xs text-cyan-400 hover:underline font-semibold">Full Calculator &rarr;</button>
                        </div>

                        <form method="POST" action="{{ route('technician.loan.submit') }}" enctype="multipart/form-data" class="space-y-3.5 text-xs">
                            @csrf
                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Loan / Advance Category *</label>
                                    <select name="loan_category" x-model="calc.category" @change="updateCategoryRate()" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                        @foreach(\App\Models\StaffLoan::CATEGORIES as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div x-show="calc.category === 'other'">
                                    <label class="block text-slate-300 font-semibold mb-1">Specify Category *</label>
                                    <input type="text" name="other_category_specify" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Requested Amount (KES) *</label>
                                    <input type="number" step="100" min="500" max="{{ max(50000, $maxEligibleLoan) }}" name="requested_amount" x-model.number="calc.amount" @input="recalculateLoan()" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white font-bold">
                                    <span class="text-[10px] text-slate-400">Available Limit: KES {{ number_format($maxEligibleLoan, 0) }}</span>
                                </div>
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Repayment Period (Months) *</label>
                                    <input type="number" min="1" max="{{ $policy->max_repayment_months }}" name="requested_duration_months" x-model.number="calc.duration" @input="recalculateLoan()" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white font-bold">
                                    <span class="text-[10px] text-slate-400">Max Permitted: {{ $policy->max_repayment_months }} Months</span>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-950/90 border border-cyan-500/30 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <label class="text-cyan-300 font-bold">Preferred Monthly Salary Deduction Rate *</label>
                                    <span class="text-[10px] text-slate-400">Basic Salary: KES {{ number_format($basicSalary, 0) }}</span>
                                </div>

                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($allowedRates as $r)
                                        <button type="button"
                                                @click="selectDeductionRate({{ (float)$r }}, false)"
                                                :class="(!calc.useCustomRate && Number(calc.deductionPercent) === {{ (float)$r }}) ? 'bg-cyan-600 text-white border-cyan-400' : 'bg-slate-900 text-slate-300 border-slate-700 hover:bg-slate-800'"
                                                class="px-2.5 py-1.5 rounded-lg border text-xs font-bold transition">
                                            {{ rtrim(rtrim(number_format((float)$r, 2), '0'), '.') }}%
                                        </button>
                                    @endforeach
                                    @if($policy->allow_custom_deduction_rate)
                                        <button type="button"
                                                @click="calc.useCustomRate = true; recalculateLoan()"
                                                :class="calc.useCustomRate ? 'bg-indigo-600 text-white border-indigo-400' : 'bg-slate-900 text-slate-300 border-slate-700'"
                                                class="px-2.5 py-1.5 rounded-lg border text-xs font-bold transition">
                                            Custom %
                                        </button>
                                    @endif
                                </div>

                                <div x-show="calc.useCustomRate" class="pt-1">
                                    <label class="block text-[11px] text-slate-400 mb-1">Enter Custom Percentage ({{ $policy->min_deduction_percent }}% – {{ $policy->max_deduction_percent }}%)</label>
                                    <input type="number" step="0.5" min="{{ $policy->min_deduction_percent }}" max="{{ $policy->max_deduction_percent }}" x-model.number="calc.deductionPercent" @input="recalculateLoan()" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-1.5 text-white">
                                </div>

                                <input type="hidden" name="preferred_deduction_percent" :value="calc.deductionPercent">
                                <input type="hidden" name="interest_method" :value="calc.method">

                                <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-800 text-[11px]">
                                    <div>
                                        <span class="text-slate-400">Selected Monthly Deduction:</span>
                                        <div class="font-bold text-emerald-400 text-sm" x-text="'KES ' + formatMoney(calc.result.preferred_monthly_deduction)"></div>
                                    </div>
                                    <div>
                                        <span class="text-slate-400">Est. Duration at Selected Rate:</span>
                                        <div class="font-bold text-white text-sm" x-text="calc.result.estimated_months_at_preferred_rate + ' Month(s)'"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800 space-y-1.5">
                                <div class="flex items-center justify-between text-[11px] text-amber-300 font-semibold">
                                    <span>ESTIMATED LOAN TERMS PREVIEW</span>
                                    <span x-text="calc.rate + '% p.a. (' + (calc.method === 'flat_rate' ? 'Flat Rate' : 'Reducing Balance') + ')'"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-2 pt-1">
                                    <div>
                                        <div class="text-[10px] text-slate-400">Expected Interest</div>
                                        <div class="font-bold text-white" x-text="'KES ' + formatMoney(calc.result.total_interest)"></div>
                                    </div>
                                    <div>
                                        <div class="text-[10px] text-slate-400">Total Repayment</div>
                                        <div class="font-bold text-cyan-300" x-text="'KES ' + formatMoney(calc.result.total_repayment)"></div>
                                    </div>
                                    <div>
                                        <div class="text-[10px] text-slate-400">Monthly Installment</div>
                                        <div class="font-bold text-emerald-400" x-text="'KES ' + formatMoney(calc.result.monthly_installment)"></div>
                                    </div>
                                </div>
                                <p class="text-[10px] text-slate-400 pt-1 italic">
                                    * Selected deduction rate is a preference. Final terms must be approved by {{ $tenant->name }} Administration.
                                </p>
                            </div>

                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Purpose / Justification *</label>
                                <textarea name="purpose" rows="2" required placeholder="Explain the purpose of this request..." class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white"></textarea>
                            </div>

                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Supporting Document (Optional)</label>
                                <input type="file" name="supporting_document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-1.5 text-slate-300">
                            </div>

                            <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold shadow-lg shadow-cyan-600/25 transition">
                                Submit Loan / Advance Application
                            </button>
                        </form>
                    </div>

                    <!-- Right 7 Cols: My Loan Applications & Statements -->
                    <div class="lg:col-span-7 rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                        <div class="border-b border-slate-800 pb-3">
                            <h2 class="text-base font-bold text-white">My Staff Loans, Salary Advances &amp; Agreements</h2>
                            <p class="text-[11px] text-slate-400">Track approval status, view approved loan agreements, and download official repayment statements.</p>
                        </div>

                        <div class="space-y-4">
                            @forelse($loans as $ln)
                                <div class="rounded-xl border border-slate-800 bg-slate-950/80 p-4 space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span class="font-mono font-bold text-cyan-300 text-sm">{{ $ln->loan_number }}</span>
                                            <span class="ml-2 text-xs font-semibold text-white">{{ $ln->categoryLabel() }}</span>
                                            @if($ln->agreement_number)
                                                <span class="ml-2 px-2 py-0.5 rounded text-[10px] bg-indigo-500/20 text-indigo-300 font-mono">
                                                    {{ $ln->agreement_number }}
                                                </span>
                                            @endif
                                        </div>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                                            {{ $ln->status === 'active' ? 'bg-emerald-500/20 text-emerald-300' : (in_array($ln->status, ['pending_review', 'pending_approval']) ? 'bg-amber-500/20 text-amber-300' : ($ln->status === 'rejected' ? 'bg-rose-500/20 text-rose-300' : 'bg-cyan-500/20 text-cyan-300')) }}">
                                            {{ str_replace('_', ' ', $ln->status) }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs pt-2 border-t border-slate-800/80">
                                        <div>
                                            <div class="text-slate-400 text-[11px]">Principal Amount</div>
                                            <div class="font-bold text-white">KES {{ number_format((float)($ln->approved_amount ?: $ln->requested_amount), 2) }}</div>
                                        </div>
                                        <div>
                                            <div class="text-slate-400 text-[11px]">Interest ({{ $ln->annual_interest_rate }}%)</div>
                                            <div class="font-semibold text-slate-200">KES {{ number_format((float)$ln->total_interest, 2) }}</div>
                                        </div>
                                        <div>
                                            <div class="text-slate-400 text-[11px]">Monthly Deduction ({{ $ln->approved_deduction_percent ?: $ln->preferred_deduction_percent }}%)</div>
                                            <div class="font-bold text-amber-300">KES {{ number_format((float)($ln->approved_monthly_deduction ?: $ln->monthly_installment), 2) }}</div>
                                        </div>
                                        <div>
                                            <div class="text-slate-400 text-[11px]">Outstanding Balance</div>
                                            <div class="font-bold text-emerald-400">KES {{ number_format((float)$ln->outstanding_balance, 2) }}</div>
                                        </div>
                                    </div>

                                    @if($ln->admin_comments)
                                        <div class="text-[11px] text-slate-300 bg-slate-900/90 px-3 py-2 rounded-lg border border-slate-800">
                                            <strong class="text-cyan-300">Employer Decision Note:</strong> {{ $ln->admin_comments }}
                                        </div>
                                    @endif

                                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-800/60 text-xs">
                                        <div class="text-slate-400 text-[11px]">
                                            Submitted: {{ $ln->created_at->format('d M Y') }}
                                            @if($ln->next_deduction_date)
                                                &bull; Next Payroll Deduction: <strong class="text-white">{{ $ln->next_deduction_date->format('d M Y') }}</strong>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('technician.loan.statement', $ln->id) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-cyan-300 font-semibold text-[11px]">
                                                Statement &amp; Agreement
                                            </a>
                                            @if(in_array($ln->status, ['pending_review', 'pending_approval']))
                                                <form method="POST" action="{{ route('technician.loan.withdraw', $ln->id) }}" onsubmit="return confirm('Withdraw this pending loan request?')">
                                                    @csrf
                                                    <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 font-semibold text-[11px]">
                                                        Withdraw
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <p class="text-xs text-slate-500 py-8 text-center">No staff loan or salary advance applications found.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 8. INTERACTIVE LOAN INTEREST CALCULATOR TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'calculator'" x-cloak class="space-y-6">
                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-b border-slate-800 pb-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-lg font-bold text-white">Interactive Staff Loan Interest &amp; Amortization Calculator</h2>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-500/20 text-amber-300 border border-amber-500/30">
                                    Scenario Simulator
                                </span>
                            </div>
                            <p class="text-xs text-slate-400 mt-1">
                                Compare Flat-Rate vs. Reducing-Balance interest and test different salary deduction percentages before submitting an application.
                            </p>
                        </div>
                        <button type="button" @click="switchTab('loans')" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold">
                            Apply with These Terms &rarr;
                        </button>
                    </div>

                    <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 text-xs">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Loan Amount (KES)</label>
                            <input type="number" step="500" min="500" x-model.number="calc.amount" @input="recalculateLoan()" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white font-bold">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Annual Interest (% p.a.)</label>
                            <input type="number" step="0.5" min="0" max="60" x-model.number="calc.rate" @input="recalculateLoan()" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white font-bold">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Duration (Months)</label>
                            <input type="number" min="1" max="60" x-model.number="calc.duration" @input="recalculateLoan()" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white font-bold">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Interest Method</label>
                            <select x-model="calc.method" @change="recalculateLoan()" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-white font-semibold">
                                <option value="reducing_balance">Reducing-Balance Interest</option>
                                <option value="flat_rate">Flat-Rate Interest</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Preferred Salary Deduction (%)</label>
                            <input type="number" step="1" min="1" max="{{ $policy->max_deduction_percent }}" x-model.number="calc.deductionPercent" @input="recalculateLoan()" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2.5 text-cyan-300 font-bold">
                        </div>
                    </div>

                    <div class="mt-5 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                        <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-[11px] text-slate-400">Principal Amount</div>
                            <div class="text-sm font-bold text-white mt-1" x-text="'KES ' + formatMoney(calc.result.principal)"></div>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-[11px] text-slate-400">Total Interest</div>
                            <div class="text-sm font-bold text-amber-300 mt-1" x-text="'KES ' + formatMoney(calc.result.total_interest)"></div>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-[11px] text-slate-400">Total Repayment</div>
                            <div class="text-sm font-bold text-cyan-300 mt-1" x-text="'KES ' + formatMoney(calc.result.total_repayment)"></div>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-[11px] text-slate-400">Monthly Installment</div>
                            <div class="text-sm font-bold text-emerald-400 mt-1" x-text="'KES ' + formatMoney(calc.result.monthly_installment)"></div>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-[11px] text-slate-400">Selected Salary Deduction</div>
                            <div class="text-sm font-bold text-indigo-300 mt-1" x-text="'KES ' + formatMoney(calc.result.preferred_monthly_deduction)"></div>
                        </div>
                        <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-[11px] text-slate-400">Payoff at Selected %</div>
                            <div class="text-sm font-bold text-white mt-1" x-text="calc.result.estimated_months_at_preferred_rate + ' Months'"></div>
                        </div>
                    </div>

                    <div class="mt-6">
                        <h3 class="text-sm font-bold text-white mb-3">Estimated Month-by-Month Repayment Schedule</h3>
                        <div class="overflow-x-auto max-h-96 border border-slate-800 rounded-xl">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-950 sticky top-0">
                                    <tr class="border-b border-slate-800 text-slate-400 uppercase">
                                        <th class="py-2.5 px-3">Month #</th>
                                        <th class="py-2.5 px-3">Est. Deduction Date</th>
                                        <th class="py-2.5 px-3">Opening Balance</th>
                                        <th class="py-2.5 px-3">Principal</th>
                                        <th class="py-2.5 px-3">Interest</th>
                                        <th class="py-2.5 px-3">Installment</th>
                                        <th class="py-2.5 px-3">Closing Balance</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/70">
                                    <template x-for="row in calc.result.schedule" :key="row.installment_number">
                                        <tr class="hover:bg-slate-800/40">
                                            <td class="py-2 px-3 font-mono font-bold text-cyan-300" x-text="'#' + row.installment_number"></td>
                                            <td class="py-2 px-3 text-slate-300" x-text="row.due_date"></td>
                                            <td class="py-2 px-3 text-slate-200" x-text="'KES ' + formatMoney(row.opening_balance)"></td>
                                            <td class="py-2 px-3 text-emerald-300" x-text="'KES ' + formatMoney(row.principal_component)"></td>
                                            <td class="py-2 px-3 text-amber-300" x-text="'KES ' + formatMoney(row.interest_component)"></td>
                                            <td class="py-2 px-3 font-bold text-white" x-text="'KES ' + formatMoney(row.installment_amount)"></td>
                                            <td class="py-2 px-3 font-semibold text-cyan-300" x-text="'KES ' + formatMoney(row.closing_balance)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 9. MY REPAYMENTS LEDGER TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'repayments'" x-cloak class="space-y-6">
                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                    <div class="border-b border-slate-800 pb-4">
                        <h2 class="text-lg font-bold text-white">My Loan Repayment History &amp; Payroll Deductions</h2>
                        <p class="text-xs text-slate-400">Immutable ledger of monthly salary deductions, manual repayments, principal/interest split, and running loan balances.</p>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-slate-800 text-slate-400 uppercase">
                                    <th class="py-3 px-3">Transaction #</th>
                                    <th class="py-3 px-3">Date</th>
                                    <th class="py-3 px-3">Loan #</th>
                                    <th class="py-3 px-3">Type / Period</th>
                                    <th class="py-3 px-3">Principal Paid</th>
                                    <th class="py-3 px-3">Interest Paid</th>
                                    <th class="py-3 px-3">Total Deducted</th>
                                    <th class="py-3 px-3">Balance After</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70">
                                @forelse($repayments as $rep)
                                    <tr class="hover:bg-slate-800/40">
                                        <td class="py-3 px-3 font-mono font-semibold text-cyan-300">{{ $rep->transaction_number }}</td>
                                        <td class="py-3 px-3 text-slate-200">{{ $rep->payment_date->format('d M Y') }}</td>
                                        <td class="py-3 px-3 font-mono text-white">{{ $rep->loan?->loan_number ?? '—' }}</td>
                                        <td class="py-3 px-3">
                                            <span class="uppercase font-semibold text-slate-200">{{ str_replace('_', ' ', $rep->payment_type) }}</span>
                                            @if($rep->payroll_period)
                                                <span class="ml-1 text-slate-400">({{ $rep->payroll_period }})</span>
                                            @endif
                                        </td>
                                        <td class="py-3 px-3 text-emerald-300">KES {{ number_format((float)$rep->principal_portion, 2) }}</td>
                                        <td class="py-3 px-3 text-amber-300">KES {{ number_format((float)$rep->interest_portion, 2) }}</td>
                                        <td class="py-3 px-3 font-bold text-white">KES {{ number_format((float)$rep->amount, 2) }}</td>
                                        <td class="py-3 px-3 font-bold text-cyan-300">KES {{ number_format((float)$rep->balance_after, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="py-8 text-center text-slate-500">No loan repayment transactions recorded yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 10. NOTIFICATIONS TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'notifications'" x-cloak class="space-y-6">
                <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-slate-800 pb-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="text-lg font-bold text-white">Employee Notification Center ({{ $technician->name }})</h2>
                                @if($notifications->where('is_read', false)->count() > 0)
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-cyan-500/25 text-cyan-200">
                                        {{ $notifications->where('is_read', false)->count() }} Unread
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-400 mt-0.5">Personal notifications for your leave requests, staff loans, attendance updates, and assigned tasks.</p>
                        </div>

                        @if($notifications->where('is_read', false)->count() > 0)
                            <form method="POST" action="{{ route('technician.notifications.read-all') }}">
                                @csrf
                                <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                <input type="hidden" name="return_tab" value="notifications">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold shadow-lg shadow-cyan-600/20 transition">
                                    &#10003; Mark All as Read
                                </button>
                            </form>
                        @endif
                    </div>

                    <div class="mt-4 space-y-3">
                        @forelse($notifications as $n)
                            <div class="p-4 rounded-xl border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 {{ $n->is_read ? 'bg-slate-950/60 border-slate-800' : 'bg-cyan-950/30 border-cyan-500/40' }}">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-bold text-white">{{ $n->title }}</span>
                                        @if(!$n->is_read)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-cyan-500/30 text-cyan-200">UNREAD</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/15 text-emerald-300">&#10003; READ</span>
                                        @endif
                                        <span class="text-[11px] text-slate-400">{{ $n->created_at->diffForHumans() }}</span>
                                    </div>
                                    <p class="text-xs text-slate-300 mt-1">{{ $n->message }}</p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if(!$n->is_read)
                                        <form method="POST" action="{{ route('technician.notifications.read', $n->id) }}">
                                            @csrf
                                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                                            <input type="hidden" name="return_tab" value="notifications">
                                            <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-500 text-xs text-white font-bold whitespace-nowrap shadow transition">
                                                Mark as Read
                                            </button>
                                        </form>
                                    @else
                                        <span class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-800 text-[11px] text-slate-400 whitespace-nowrap">
                                            Read {{ $n->read_at ? $n->read_at->diffForHumans() : '' }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 py-8 text-center">No notifications found for {{ $technician->name }}.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <!-- ========================================================================= -->
            <!-- 11. DOCUMENTS & REQUESTS TAB -->
            <!-- ========================================================================= -->
            <div x-show="tab === 'documents'" x-cloak class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div class="lg:col-span-8 rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                        <h2 class="text-lg font-bold text-white border-b border-slate-800 pb-3">Authorized Employment Documents, Payslips &amp; Loan Agreements</h2>

                        <div class="space-y-3">
                            @foreach($loans as $ln)
                                <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between">
                                    <div>
                                        <div class="text-xs font-bold text-white">Official Loan Statement &amp; Agreement: {{ $ln->loan_number }}</div>
                                        <div class="text-[11px] text-slate-400">
                                            {{ $ln->categoryLabel() }} &bull; Status: {{ strtoupper(str_replace('_', ' ', $ln->status)) }}
                                            @if($ln->agreement_number) &bull; Agreement #{{ $ln->agreement_number }} @endif
                                        </div>
                                    </div>
                                    <a href="{{ route('technician.loan.statement', $ln->id) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-cyan-600/20 border border-cyan-500/40 text-cyan-300 text-xs font-semibold hover:bg-cyan-600/30">
                                        Open / Print PDF
                                    </a>
                                </div>
                            @endforeach

                            @foreach($documents as $doc)
                                <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between">
                                    <div>
                                        <div class="text-xs font-bold text-white">{{ $doc->title }}</div>
                                        <div class="text-[11px] text-slate-400">{{ strtoupper(str_replace('_', ' ', $doc->record_type)) }} &bull; {{ $doc->created_at->format('d M Y') }}</div>
                                        <p class="text-xs text-slate-300 mt-1">{{ $doc->description }}</p>
                                    </div>
                                    @if($doc->file_path)
                                        <a href="{{ route('hr.attachment.record', $doc->id) }}" target="_blank" class="px-3 py-1.5 rounded-lg bg-slate-800 text-cyan-300 text-xs font-semibold">
                                            Download
                                        </a>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="lg:col-span-4 rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
                        <h3 class="text-base font-bold text-white border-b border-slate-800 pb-3">Request Official HR Document</h3>
                        <form method="POST" action="{{ route('technician.documents.request') }}" class="space-y-3 text-xs">
                            @csrf
                            <input type="hidden" name="preview_employee_id" value="{{ $technician->id }}">
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Document Type *</label>
                                <select name="document_type" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2.5 text-white">
                                    <option value="Certified Payslip">Certified Monthly Payslip</option>
                                    <option value="Employment Confirmation Letter">Employment Confirmation Letter</option>
                                    <option value="Staff ID Card Replacement">Staff Identification Card</option>
                                    <option value="Tax / P9 Certificate">Tax / P9 Certificate</option>
                                    <option value="Employment Contract Copy">Employment Contract Copy</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Period / Additional Notes *</label>
                                <textarea name="notes" rows="3" required placeholder="Specify month/year or purpose..." class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white"></textarea>
                            </div>
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold">
                                Submit Document Request
                            </button>
                        </form>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<script>
function techPortalApp() {
    return {
        tab: @json($activeTab ?? 'dashboard'),
        mobileNavOpen: false,
        selectedTaskStaffId: '{{ (($roleWorkbench['free_staff'] ?? collect())->first()?->id) ?? (($roleWorkbench['all_staff'] ?? collect())->first()?->id) ?? $technician->id }}',
        selectedTaskStaffName: '',
        basicSalary: {{ (float) ($technician->basic_salary ?? 0) }},
        maxDeductionPercent: {{ (float) ($policy->max_deduction_percent ?? 33.33) }},
        leaveCategory: 'annual',
        leaveStart: '{{ now()->addDays(1)->toDateString() }}',
        leaveReturn: '{{ now()->addDays(4)->toDateString() }}',
        leaveWorkingDays: 3,

        calc: {
            category: 'personal',
            amount: 30000,
            rate: {{ (float) ($policy->default_annual_interest_rate ?? 12.0) }},
            duration: 6,
            method: @json($policy->default_interest_method ?? 'reducing_balance'),
            deductionPercent: 15,
            useCustomRate: false,
            result: {
                principal: 30000,
                total_interest: 0,
                total_repayment: 30000,
                monthly_installment: 5000,
                preferred_monthly_deduction: 0,
                estimated_months_at_preferred_rate: 6,
                can_repay_within_duration: true,
                feasibility_message: '',
                schedule: []
            }
        },

        init() {
            this.computeLeaveDays();
            this.recalculateLoan();
        },

        switchTab(newTab) {
            this.tab = newTab;
            const url = new URL(window.location);
            url.searchParams.set('tab', newTab);
            @if(auth()->user()?->isIspAdmin())
            url.searchParams.set('preview_employee_id', '{{ $technician->id }}');
            @endif
            window.history.replaceState({}, '', url);
        },

        selectStaffForTask(staffId, staffName) {
            this.selectedTaskStaffId = String(staffId);
            this.selectedTaskStaffName = staffName;
            this.switchTab('jobs');
            setTimeout(() => {
                const desk = document.getElementById('customer-care-task-desk');
                if (desk) {
                    desk.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                const subj = document.getElementById('task-subject-input');
                if (subj) {
                    subj.focus();
                }
            }, 80);
        },

        computeLeaveDays() {
            if (!this.leaveStart || !this.leaveReturn) {
                this.leaveWorkingDays = 0;
                return;
            }
            const start = new Date(this.leaveStart);
            const ret = new Date(this.leaveReturn);
            if (ret <= start) {
                this.leaveWorkingDays = 0;
                return;
            }
            let days = 0;
            const cur = new Date(start);
            while (cur < ret) {
                if (cur.getDay() !== 0) {
                    days++;
                }
                cur.setDate(cur.getDate() + 1);
            }
            this.leaveWorkingDays = days;
        },

        updateCategoryRate() {
            const categoryRates = {
                salary_advance: 0,
                emergency: 6,
                personal: {{ (float) ($policy->default_annual_interest_rate ?? 12.0) }},
                development: 10,
                other: {{ (float) ($policy->default_annual_interest_rate ?? 12.0) }}
            };
            if (categoryRates[this.calc.category] !== undefined) {
                this.calc.rate = categoryRates[this.calc.category];
            }
            this.recalculateLoan();
        },

        selectDeductionRate(rate, isCustom) {
            this.calc.useCustomRate = isCustom;
            this.calc.deductionPercent = rate;
            this.recalculateLoan();
        },

        recalculateLoan() {
            const P = Math.max(0, Number(this.calc.amount) || 0);
            const annualRate = Math.max(0, Number(this.calc.rate) || 0);
            const n = Math.max(1, Math.min(60, parseInt(this.calc.duration) || 1));
            const method = this.calc.method || 'reducing_balance';
            const r = (annualRate / 100) / 12;

            let totalInterest = 0;
            let totalRepayment = 0;
            let monthlyInstallment = 0;
            const schedule = [];
            let opening = P;
            const now = new Date();

            if (method === 'flat_rate' || r === 0) {
                totalInterest = P * (annualRate / 100) * (n / 12);
                totalRepayment = P + totalInterest;
                monthlyInstallment = totalRepayment / n;
                const principalPerMonth = P / n;
                const interestPerMonth = totalInterest / n;

                for (let i = 1; i <= n; i++) {
                    const due = new Date(now.getFullYear(), now.getMonth() + i + 1, 0);
                    const pComp = (i === n) ? opening : principalPerMonth;
                    const closing = Math.max(0, opening - pComp);
                    schedule.push({
                        installment_number: i,
                        due_date: due.toISOString().slice(0, 10),
                        opening_balance: opening,
                        principal_component: pComp,
                        interest_component: interestPerMonth,
                        installment_amount: pComp + interestPerMonth,
                        closing_balance: closing
                    });
                    opening = closing;
                }
            } else {
                const factor = Math.pow(1 + r, n);
                const emi = P * (r * factor) / (factor - 1);
                monthlyInstallment = emi;

                for (let i = 1; i <= n; i++) {
                    const due = new Date(now.getFullYear(), now.getMonth() + i + 1, 0);
                    const iComp = opening * r;
                    let pComp = emi - iComp;
                    if (i === n || pComp > opening) {
                        pComp = opening;
                    }
                    const inst = pComp + iComp;
                    const closing = Math.max(0, opening - pComp);
                    totalInterest += iComp;
                    totalRepayment += inst;
                    schedule.push({
                        installment_number: i,
                        due_date: due.toISOString().slice(0, 10),
                        opening_balance: opening,
                        principal_component: pComp,
                        interest_component: iComp,
                        installment_amount: inst,
                        closing_balance: closing
                    });
                    opening = closing;
                }
            }

            const prefDeduction = this.basicSalary > 0
                ? (this.basicSalary * (Number(this.calc.deductionPercent) || 0) / 100)
                : monthlyInstallment;

            const estMonths = prefDeduction > 0
                ? Math.ceil(totalRepayment / prefDeduction)
                : n;

            const canRepay = this.basicSalary <= 0 || (prefDeduction + 1 >= monthlyInstallment);
            let msg = '';
            if (!canRepay) {
                msg = `At ${this.calc.deductionPercent}% salary deduction (KES ${this.formatMoney(prefDeduction)}/mo), repayment takes ~${estMonths} months instead of ${n} months.`;
            }

            this.calc.result = {
                principal: P,
                total_interest: totalInterest,
                total_repayment: totalRepayment,
                monthly_installment: monthlyInstallment,
                preferred_monthly_deduction: prefDeduction,
                estimated_months_at_preferred_rate: estMonths,
                can_repay_within_duration: canRepay,
                feasibility_message: msg,
                schedule: schedule
            };
        },

        formatMoney(val) {
            return Number(val || 0).toLocaleString('en-KE', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }
    };
}
</script>
@endsection
