@extends('layouts.app')

@section('title', 'ISP Admin — Employee, Leave & Staff Loan Approval Center')

@section('content')
<div x-data="{
        tab: @js($activeTab ?? 'loan_approvals'),
        switchTab(t) {
            this.tab = t;
            const url = new URL(window.location);
            url.searchParams.set('tab', t);
            window.history.replaceState({}, '', url);
        }
    }" class="space-y-6">

    <!-- Header & Quick Navigation -->
    <div class="rounded-2xl border border-slate-800 bg-gradient-to-r from-slate-900 via-slate-900 to-indigo-950/70 p-6 shadow-xl">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                        ISP Tenant HR &amp; Financial Governance
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                        Tenant Isolated &bull; Audit-Logged
                    </span>
                </div>
                <h1 class="text-xl sm:text-2xl font-bold text-white mt-2">Employee Management, Leave &amp; Staff Loan Approval Center</h1>
                <p class="text-xs text-slate-400 mt-1">
                    Review staff loan applications, verify salary deduction caps, record disbursements, run internal payroll deductions, manage leave calendars, and maintain confidential staff records.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('technician.portal') }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-semibold text-cyan-300 transition">
                    View Technician Self-Service Portal
                </a>
                <a href="{{ route('gis.jobs') }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-semibold text-slate-200 transition">
                    Field Work Orders
                </a>
            </div>
        </div>

        <!-- KPI Summary Strip -->
        <div class="mt-6 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3.5">
                <div class="text-[11px] text-slate-400">Active Employees</div>
                <div class="text-lg font-bold text-white mt-0.5">{{ $stats['active_staff'] }} <span class="text-xs font-normal text-slate-400">/ {{ $stats['total_staff'] }}</span></div>
            </div>
            <div class="rounded-xl bg-slate-950/80 border border-amber-500/30 p-3.5">
                <div class="text-[11px] text-amber-300">Pending Loan Approvals</div>
                <div class="text-lg font-bold text-amber-300 mt-0.5">{{ $stats['pending_loans'] }}</div>
            </div>
            <div class="rounded-xl bg-slate-950/80 border border-cyan-500/30 p-3.5">
                <div class="text-[11px] text-cyan-300">Pending Leave Requests</div>
                <div class="text-lg font-bold text-cyan-300 mt-0.5">{{ $stats['pending_leaves'] }} <span class="text-xs font-normal text-slate-400">({{ $stats['on_leave_today'] }} on leave)</span></div>
            </div>
            <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3.5">
                <div class="text-[11px] text-slate-400">Active / Overdue Loans</div>
                <div class="text-lg font-bold text-emerald-400 mt-0.5">{{ $stats['active_loans_count'] }} <span class="text-xs font-normal text-rose-400">({{ $stats['overdue_loans_count'] }} overdue)</span></div>
            </div>
            <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3.5">
                <div class="text-[11px] text-slate-400">Active Loan Portfolio</div>
                <div class="text-lg font-bold text-white mt-0.5">KES {{ number_format($stats['total_outstanding_portfolio'], 0) }}</div>
            </div>
            <div class="rounded-xl bg-slate-950/80 border border-slate-800 p-3.5">
                <div class="text-[11px] text-slate-400">Monthly Payroll Deductions</div>
                <div class="text-lg font-bold text-indigo-300 mt-0.5">KES {{ number_format($stats['expected_monthly_deductions'], 0) }}/mo</div>
            </div>
        </div>

        <!-- Admin Navigation Tabs -->
        <div class="mt-5 pt-4 border-t border-slate-800/80 flex items-center gap-1.5 overflow-x-auto pb-1 no-scrollbar">
            @php
                $adminTabs = [
                    ['id' => 'loan_approvals', 'label' => 'Loan Approval Queue', 'badge' => ($stats['pending_loans'] + $stats['approved_awaiting_disbursement']) ?: null],
                    ['id' => 'active_loans', 'label' => 'Active, Overdue & Repaid Loans', 'badge' => $stats['active_loans_count'] ?: null],
                    ['id' => 'payroll_repayments', 'label' => 'Payroll Deductions & Ledger', 'badge' => null],
                    ['id' => 'leave_approvals', 'label' => 'Leave Approval Queue & Calendar', 'badge' => $stats['pending_leaves'] ?: null],
                    ['id' => 'employees', 'label' => 'Staff Directory & Payroll Info', 'badge' => $stats['total_staff']],
                    ['id' => 'attendance_performance', 'label' => 'Attendance & Performance', 'badge' => null],
                    ['id' => 'records_policies', 'label' => 'Disciplinary, Docs & Loan Policy', 'badge' => null],
                    ['id' => 'audit_trail', 'label' => 'Immutable Audit Trail', 'badge' => null],
                ];
            @endphp
            @foreach($adminTabs as $at)
                <button type="button"
                        @click="switchTab('{{ $at['id'] }}')"
                        :class="tab === '{{ $at['id'] }}'
                            ? 'bg-indigo-600 text-white border-indigo-400 shadow'
                            : 'bg-slate-900/70 text-slate-400 border-slate-800 hover:text-white hover:bg-slate-800'"
                        class="px-3.5 py-2 rounded-xl text-xs font-semibold border whitespace-nowrap transition flex items-center gap-1.5">
                    <span>{{ $at['label'] }}</span>
                    @if($at['badge'])
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-white/20 text-white font-bold">{{ $at['badge'] }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    <!-- Flash Alerts -->
    @if(session('success'))
        <div class="rounded-xl border border-emerald-500/40 bg-emerald-950/50 px-4 py-3 text-sm text-emerald-200">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border border-rose-500/40 bg-rose-950/50 px-4 py-3 text-sm text-rose-200">
            {{ session('error') }}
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
    <!-- TAB 1: ISP ADMIN LOAN APPROVAL CENTER -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'loan_approvals'" x-cloak class="space-y-6">
        <!-- Filter Bar -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-5">
            <form method="GET" action="{{ route('admin.hr-loans.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs">
                <input type="hidden" name="tab" value="loan_approvals">
                <div>
                    <label class="block text-slate-400 mb-1">Technician / Staff</label>
                    <select name="loan_technician_id" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        <option value="">All Staff</option>
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}" {{ request('loan_technician_id') == $emp->id ? 'selected' : '' }}>
                                {{ $emp->name }} ({{ $emp->staff_number }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Application Status</label>
                    <select name="loan_status" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        <option value="">All Statuses</option>
                        <option value="pending_approval" {{ request('loan_status') === 'pending_approval' ? 'selected' : '' }}>Pending Approval</option>
                        <option value="approved_pending_disbursement" {{ request('loan_status') === 'approved_pending_disbursement' ? 'selected' : '' }}>Approved (Pending Disbursement)</option>
                        <option value="active" {{ request('loan_status') === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="overdue" {{ request('loan_status') === 'overdue' ? 'selected' : '' }}>Overdue</option>
                        <option value="completed" {{ request('loan_status') === 'completed' ? 'selected' : '' }}>Completed</option>
                        <option value="rejected" {{ request('loan_status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                    </select>
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Min Amount (KES)</label>
                    <input type="number" name="loan_min_amount" value="{{ request('loan_min_amount') }}" placeholder="0" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">Max Amount (KES)</label>
                    <input type="number" name="loan_max_amount" value="{{ request('loan_max_amount') }}" placeholder="500,000" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                </div>
                <div>
                    <label class="block text-slate-400 mb-1">From Date</label>
                    <input type="date" name="loan_date_from" value="{{ request('loan_date_from') }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                </div>
                <div class="flex items-end gap-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold">Filter</button>
                    <a href="{{ route('admin.hr-loans.index', ['tab' => 'loan_approvals']) }}" class="px-3 py-2 rounded-xl bg-slate-800 text-slate-300">Reset</a>
                </div>
            </form>
        </div>

        <!-- Loan Applications Review Cards -->
        <div class="space-y-4">
            @forelse($loans as $ln)
                @php
                    $emp = $ln->technician;
                    $empBasic = (float) ($emp->basic_salary ?? 0);
                @endphp
                <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-800 pb-4">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono font-bold text-cyan-300 text-base">{{ $ln->loan_number }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-800 text-white">{{ $ln->categoryLabel() }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                                    {{ in_array($ln->status, ['pending_approval', 'pending_review']) ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40' : ($ln->status === 'approved_pending_disbursement' ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/40' : ($ln->status === 'active' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-800 text-slate-300')) }}">
                                    {{ str_replace('_', ' ', $ln->status) }}
                                </span>
                            </div>
                            <div class="text-xs text-slate-300 mt-1">
                                Applicant: <strong class="text-white">{{ $emp?->name ?? 'Unknown' }}</strong> ({{ $emp?->staff_number }})
                                &bull; Job Title: {{ $emp?->job_title }}
                                &bull; Basic Salary: <strong class="text-emerald-300">KES {{ number_format($empBasic, 2) }}</strong>
                                &bull; Existing Active Loan Bal: <strong class="text-amber-300">KES {{ number_format($emp ? $emp->activeLoanBalance() : 0, 2) }}</strong>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            @if($ln->supporting_document_path)
                                <a href="{{ route('hr.attachment.loan', $ln->id) }}" target="_blank" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs text-cyan-300 font-semibold">
                                    View Supporting Doc
                                </a>
                            @endif
                            <a href="{{ route('technician.loan.statement', $ln->id) }}" target="_blank" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs text-slate-200 font-semibold">
                                Loan Agreement / Statement
                            </a>
                        </div>
                    </div>

                    <!-- Requested vs Approved Terms Grid -->
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
                        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-slate-400 text-[11px]">Requested Amount</div>
                            <div class="font-bold text-white text-sm mt-0.5">KES {{ number_format((float)$ln->requested_amount, 2) }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-slate-400 text-[11px]">Approved Amount</div>
                            <div class="font-bold text-emerald-400 text-sm mt-0.5">
                                {{ $ln->approved_amount ? ('KES ' . number_format((float)$ln->approved_amount, 2)) : 'Pending Review' }}
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-slate-400 text-[11px]">Interest Rate &amp; Method</div>
                            <div class="font-bold text-white text-sm mt-0.5">{{ $ln->annual_interest_rate }}% ({{ $ln->interest_method === 'flat_rate' ? 'Flat' : 'Reducing' }})</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-slate-400 text-[11px]">Total Interest &amp; Repay</div>
                            <div class="font-bold text-cyan-300 text-sm mt-0.5">KES {{ number_format((float)$ln->total_repayment, 2) }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-slate-400 text-[11px]">Proposed Deduction %</div>
                            <div class="font-bold text-amber-300 text-sm mt-0.5">
                                {{ $ln->preferred_deduction_percent }}% (KES {{ number_format((float)$ln->preferred_monthly_deduction, 0) }}/mo)
                            </div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-950 border border-slate-800">
                            <div class="text-slate-400 text-[11px]">Duration / Installment</div>
                            <div class="font-bold text-white text-sm mt-0.5">
                                {{ $ln->approved_duration_months ?: $ln->requested_duration_months }}m @ KES {{ number_format((float)$ln->monthly_installment, 0) }}
                            </div>
                        </div>
                    </div>

                    <div class="text-xs text-slate-300 bg-slate-950/60 px-3.5 py-2.5 rounded-xl border border-slate-800/80">
                        <strong class="text-slate-400">Loan Purpose:</strong> {{ $ln->purpose }}
                    </div>

                    <!-- ACTION 1: If status is pending -> Show ISP Admin Approval / Modification Form -->
                    @if(in_array($ln->status, ['pending_approval', 'pending_review']))
                        <form method="POST" action="{{ route('admin.hr-loans.loans.review', $ln->id) }}" class="p-4 rounded-xl bg-indigo-950/25 border border-indigo-500/30 space-y-3 text-xs">
                            @csrf
                            <div class="font-bold text-indigo-300 uppercase tracking-wider text-[11px]">
                                ISP Admin Review &amp; Terms Modification (Approve as requested, modify terms, or reject)
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                                <div>
                                    <label class="block text-slate-300 mb-1">Approved Amount (KES)</label>
                                    <input type="number" step="100" name="approved_amount" value="{{ (float)$ln->requested_amount }}" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white font-bold">
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">Annual Interest Rate (%)</label>
                                    <input type="number" step="0.25" name="approved_interest_rate" value="{{ (float)$ln->annual_interest_rate }}" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white font-bold">
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">Interest Method</label>
                                    <select name="interest_method" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                        <option value="reducing_balance" {{ $ln->interest_method === 'reducing_balance' ? 'selected' : '' }}>Reducing Balance</option>
                                        <option value="flat_rate" {{ $ln->interest_method === 'flat_rate' ? 'selected' : '' }}>Flat Rate</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">Approved Duration (Months)</label>
                                    <input type="number" min="1" max="60" name="approved_duration_months" value="{{ (int)$ln->requested_duration_months }}" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white font-bold">
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">Authorized Deduction % (Max {{ $policy->max_deduction_percent }}%)</label>
                                    <input type="number" step="0.5" min="1" max="{{ $policy->max_deduction_percent }}" name="approved_deduction_percent" value="{{ (float)$ln->preferred_deduction_percent }}" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-cyan-300 font-bold">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-slate-300 mb-1">Approval Comments / Special Conditions</label>
                                    <input type="text" name="admin_comments" placeholder="e.g. Approved per HR policy..." class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">Rejection Reason (Required if rejecting)</label>
                                    <input type="text" name="rejection_reason" placeholder="Reason if rejecting..." class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                            </div>

                            <div class="flex items-center justify-end gap-3 pt-1">
                                <button type="submit" name="decision" value="reject" class="px-4 py-2 rounded-xl bg-rose-600/20 hover:bg-rose-600/30 border border-rose-500/40 text-rose-300 font-bold">
                                    Reject Application
                                </button>
                                <button type="submit" name="decision" value="approve" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-lg shadow-emerald-600/25">
                                    Approve Loan &amp; Generate Agreement
                                </button>
                            </div>
                        </form>
                    @endif

                    <!-- ACTION 2: If status === approved_pending_disbursement -> Record Disbursement to Activate Loan -->
                    @if($ln->status === 'approved_pending_disbursement')
                        <form method="POST" action="{{ route('admin.hr-loans.loans.disburse', $ln->id) }}" class="p-4 rounded-xl bg-emerald-950/25 border border-emerald-500/30 space-y-3 text-xs">
                            @csrf
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-emerald-300 uppercase tracking-wider text-[11px]">
                                    Record Loan Disbursement (Activates Repayment Schedule &amp; Locks Agreement #{{ $ln->agreement_number }})
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                                <div>
                                    <label class="block text-slate-300 mb-1">Disbursement Channel *</label>
                                    <select name="disbursement_method" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                        <option value="bank_transfer">Bank Transfer (EFT / RTGS)</option>
                                        <option value="mpesa_b2c">M-Pesa B2C Payout</option>
                                        <option value="payroll_credit">Payroll Credit Advance</option>
                                        <option value="cheque">Company Cheque</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">Transaction / Reference Code *</label>
                                    <input type="text" name="disbursement_reference" required placeholder="e.g. EFT-9023841 / MPESA-REF" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                                <div>
                                    <label class="block text-slate-300 mb-1">First Payroll Deduction Date</label>
                                    <input type="date" name="first_deduction_date" value="{{ now()->endOfMonth()->toDateString() }}" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                                <div class="flex items-end">
                                    <button type="submit" class="w-full py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shadow-lg shadow-emerald-600/20">
                                        Confirm Disbursement &amp; Activate
                                    </button>
                                </div>
                            </div>
                        </form>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl border border-slate-800 bg-slate-900/70 p-10 text-center text-xs text-slate-500">
                    No staff loan applications match the current filters.
                </div>
            @endforelse
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 2: ACTIVE, OVERDUE & REPAID LOANS MONITOR + MANUAL REPAYMENT -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'active_loans'" x-cloak class="space-y-6">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/80 p-6 space-y-4">
            <h2 class="text-lg font-bold text-white border-b border-slate-800 pb-3">Active, Overdue &amp; Settled Staff Loans Portfolio</h2>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-slate-400 uppercase">
                            <th class="py-3 px-3">Loan # / Agreement</th>
                            <th class="py-3 px-3">Employee</th>
                            <th class="py-3 px-3">Approved Principal</th>
                            <th class="py-3 px-3">Total Repayable</th>
                            <th class="py-3 px-3">Total Repaid</th>
                            <th class="py-3 px-3">Outstanding Bal</th>
                            <th class="py-3 px-3">Monthly Deduction</th>
                            <th class="py-3 px-3">Status</th>
                            <th class="py-3 px-3 text-right">Record Payment / Statement</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @forelse($loans->whereIn('status', ['active', 'overdue', 'completed']) as $ln)
                            <tr class="hover:bg-slate-800/40">
                                <td class="py-3 px-3">
                                    <div class="font-mono font-bold text-cyan-300">{{ $ln->loan_number }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $ln->agreement_number }}</div>
                                </td>
                                <td class="py-3 px-3">
                                    <div class="font-semibold text-white">{{ $ln->technician?->name }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $ln->technician?->staff_number }}</div>
                                </td>
                                <td class="py-3 px-3 text-slate-200">KES {{ number_format((float)$ln->approved_amount, 2) }}</td>
                                <td class="py-3 px-3 text-slate-200">KES {{ number_format((float)$ln->total_repayment, 2) }}</td>
                                <td class="py-3 px-3 text-emerald-400 font-semibold">KES {{ number_format((float)$ln->total_repaid, 2) }}</td>
                                <td class="py-3 px-3 font-bold text-white">KES {{ number_format((float)$ln->outstanding_balance, 2) }}</td>
                                <td class="py-3 px-3 text-amber-300 font-semibold">
                                    KES {{ number_format((float)($ln->approved_monthly_deduction ?: $ln->monthly_installment), 2) }}
                                    <span class="text-[10px] text-slate-400">({{ $ln->approved_deduction_percent }}%)</span>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                                        {{ $ln->status === 'active' ? 'bg-emerald-500/20 text-emerald-300' : ($ln->status === 'overdue' ? 'bg-rose-500/20 text-rose-300' : 'bg-indigo-500/20 text-indigo-300') }}">
                                        {{ $ln->status }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-right">
                                    <a href="{{ route('technician.loan.statement', $ln->id) }}" target="_blank" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-cyan-300 font-semibold">
                                        Statement
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-8 text-center text-slate-500">No active, overdue, or completed loans yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 3: PAYROLL DEDUCTIONS RUNNER & IMMUTABLE REPAYMENT LEDGER -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'payroll_repayments'" x-cloak class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Left 5 Cols: Batch Monthly Payroll Deduction Runner & Manual Repayment Form -->
            <div class="lg:col-span-5 space-y-6">
                <!-- Batch Payroll Deduction Runner -->
                <div class="rounded-2xl border border-indigo-500/30 bg-slate-900/85 p-6 space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-white">Execute Monthly Payroll Loan Deductions</h3>
                        <p class="text-xs text-slate-400 mt-1">
                            Processes authorized monthly salary deductions for all active staff loans in this ISP tenant and records immutable principal/interest split entries.
                            <strong class="text-amber-300 block mt-1">&#9888; Internal Payroll Integration Only: Never auto-debits external bank/M-Pesa accounts.</strong>
                        </p>
                    </div>

                    <form method="POST" action="{{ route('admin.hr-loans.payroll.run') }}" class="space-y-3 text-xs">
                        @csrf
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Payroll Period (YYYY-MM) *</label>
                                <input type="text" name="payroll_period" value="{{ now()->format('Y-m') }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white font-mono">
                            </div>
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Payroll Posting Date *</label>
                                <input type="date" name="payment_date" value="{{ now()->toDateString() }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                            </div>
                        </div>
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold shadow-lg shadow-indigo-600/25">
                            Authorize &amp; Run Monthly Payroll Deductions
                        </button>
                    </form>
                </div>

                <!-- Individual Manual Repayment / Early Settlement / Immutable Adjustment -->
                <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
                    <h3 class="text-base font-bold text-white">Record Individual Repayment, Early Settlement or Adjustment</h3>
                    @php
                        $repayableLoans = $loans->whereIn('status', ['active', 'overdue', 'completed']);
                    @endphp
                    @if($repayableLoans->isNotEmpty())
                        <form method="POST"
                              x-data="{ selectedLoanId: '{{ $repayableLoans->first()->id }}' }"
                              :action="'{{ url('/admin/hr-loans/loans') }}/' + selectedLoanId + '/repayments'"
                              class="space-y-3 text-xs">
                            @csrf
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Select Active Loan *</label>
                                <select x-model="selectedLoanId" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                    @foreach($repayableLoans as $rl)
                                        <option value="{{ $rl->id }}">
                                            {{ $rl->loan_number }} — {{ $rl->technician?->name }} (Bal: KES {{ number_format((float)$rl->outstanding_balance, 2) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Transaction Type *</label>
                                    <select name="payment_type" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                        <option value="payroll_deduction">Payroll Deduction</option>
                                        <option value="manual_repayment">Manual / Partial Repayment</option>
                                        <option value="early_settlement">Early Loan Settlement</option>
                                        <option value="adjustment_credit">Adjustment Credit (Reduce Bal)</option>
                                        <option value="adjustment_debit">Adjustment Debit (Correction)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Amount (KES) *</label>
                                    <input type="number" step="0.01" min="1" name="amount" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white font-bold">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Payment Date *</label>
                                    <input type="date" name="payment_date" value="{{ now()->toDateString() }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                                <div>
                                    <label class="block text-slate-300 font-semibold mb-1">Reference Code</label>
                                    <input type="text" name="reference_code" placeholder="Receipt / Payroll Ref" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                </div>
                            </div>
                            <div>
                                <label class="block text-slate-300 font-semibold mb-1">Audit Notes</label>
                                <input type="text" name="notes" placeholder="Optional explanation..." class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                            </div>
                            <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">
                                Post Immutable Transaction
                            </button>
                        </form>
                    @else
                        <p class="text-xs text-slate-500">Disburse an approved loan first to record repayments.</p>
                    @endif
                </div>
            </div>

            <!-- Right 7 Cols: Immutable Repayment Ledger -->
            <div class="lg:col-span-7 rounded-2xl border border-slate-800 bg-slate-900/85 p-6">
                <h3 class="text-base font-bold text-white border-b border-slate-800 pb-3">Immutable Loan Repayment &amp; Payroll Deduction Ledger</h3>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-800 text-slate-400 uppercase">
                                <th class="py-2.5 px-2.5">Txn #</th>
                                <th class="py-2.5 px-2.5">Date</th>
                                <th class="py-2.5 px-2.5">Employee / Loan</th>
                                <th class="py-2.5 px-2.5">Type</th>
                                <th class="py-2.5 px-2.5">Principal</th>
                                <th class="py-2.5 px-2.5">Interest</th>
                                <th class="py-2.5 px-2.5">Total</th>
                                <th class="py-2.5 px-2.5">Bal After</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/70">
                            @forelse($repayments as $rep)
                                <tr class="hover:bg-slate-800/40">
                                    <td class="py-2.5 px-2.5 font-mono text-cyan-300">{{ $rep->transaction_number }}</td>
                                    <td class="py-2.5 px-2.5 text-slate-300">{{ $rep->payment_date->format('d M Y') }}</td>
                                    <td class="py-2.5 px-2.5">
                                        <div class="font-semibold text-white">{{ $rep->technician?->name }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $rep->loan?->loan_number }}</div>
                                    </td>
                                    <td class="py-2.5 px-2.5 uppercase text-[10px] font-bold text-slate-200">
                                        {{ str_replace('_', ' ', $rep->payment_type) }}
                                    </td>
                                    <td class="py-2.5 px-2.5 text-emerald-300">KES {{ number_format((float)$rep->principal_portion, 2) }}</td>
                                    <td class="py-2.5 px-2.5 text-amber-300">KES {{ number_format((float)$rep->interest_portion, 2) }}</td>
                                    <td class="py-2.5 px-2.5 font-bold text-white">KES {{ number_format((float)$rep->amount, 2) }}</td>
                                    <td class="py-2.5 px-2.5 font-bold text-cyan-300">KES {{ number_format((float)$rep->balance_after, 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="py-8 text-center text-slate-500">No repayment transactions recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 4: LEAVE APPROVAL QUEUE & STAFF AVAILABILITY CALENDAR -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'leave_approvals'" x-cloak class="space-y-6">
        <!-- Staff Availability & Approved Leave Calendar Banner -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-white uppercase tracking-wider">Approved Leave Calendar &amp; Field Staff Availability Check</h3>
                <span class="text-xs text-emerald-400 font-semibold">{{ $stats['active_staff'] - $stats['on_leave_today'] }} of {{ $stats['total_staff'] }} Staff Available Today</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                @forelse($activeOrUpcomingLeaves as $calLeave)
                    <div class="p-3 rounded-xl bg-slate-950 border border-cyan-500/30">
                        <div class="font-bold text-white">{{ $calLeave->technician?->name }} ({{ $calLeave->technician?->staff_number }})</div>
                        <div class="text-cyan-300 font-semibold mt-0.5">{{ $calLeave->categoryLabel() }} ({{ $calLeave->working_days }}d)</div>
                        <div class="text-[11px] text-slate-400 mt-1">
                            Away: {{ $calLeave->start_date->format('d M') }} &ndash; {{ $calLeave->end_date->format('d M Y') }}
                            &bull; Returns: <strong class="text-emerald-300">{{ $calLeave->return_date->format('d M Y') }}</strong>
                        </div>
                    </div>
                @empty
                    <div class="sm:col-span-4 text-slate-500 text-xs py-2">All technicians are currently available; no overlapping approved leaves.</div>
                @endforelse
            </div>
        </div>

        <!-- Leave Applications Approval Queue -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
            <h2 class="text-lg font-bold text-white border-b border-slate-800 pb-3">Leave Applications Approval Queue</h2>

            <div class="space-y-4">
                @forelse($leaves as $lv)
                    <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-mono font-bold text-cyan-300">{{ $lv->reference_number }}</span>
                                <span class="ml-2 font-bold text-white">{{ $lv->technician?->name }} ({{ $lv->technician?->staff_number }})</span>
                                <span class="ml-2 px-2 py-0.5 rounded bg-slate-800 text-slate-200">{{ $lv->categoryLabel() }}</span>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase
                                {{ $lv->status === 'approved' ? 'bg-emerald-500/20 text-emerald-300' : ($lv->status === 'pending' ? 'bg-amber-500/20 text-amber-300' : 'bg-rose-500/20 text-rose-300') }}">
                                {{ $lv->status }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 pt-2 border-t border-slate-800/70">
                            <div><span class="text-slate-400 block">Start Date:</span> <strong class="text-white">{{ $lv->start_date->format('d M Y') }}</strong></div>
                            <div><span class="text-slate-400 block">Last Leave Day:</span> <strong class="text-white">{{ $lv->end_date->format('d M Y') }}</strong></div>
                            <div><span class="text-slate-400 block">Return Date:</span> <strong class="text-emerald-300">{{ $lv->return_date->format('d M Y') }}</strong></div>
                            <div><span class="text-slate-400 block">Working Days:</span> <strong class="text-cyan-300">{{ $lv->working_days }} Days</strong></div>
                            <div>
                                <span class="text-slate-400 block">Rem. Annual Bal:</span>
                                <strong class="text-white">{{ $lv->technician ? $lv->technician->availableAnnualLeave() : '—' }} Days</strong>
                            </div>
                        </div>

                        <div class="text-slate-300">
                            <strong class="text-slate-400">Reason:</strong> {{ $lv->reason }}
                            @if($lv->handover_notes)
                                &bull; <strong class="text-slate-400">Handover:</strong> {{ $lv->handover_notes }}
                            @endif
                            @if($lv->attachment_path)
                                &bull; <a href="{{ route('hr.attachment.leave', $lv->id) }}" target="_blank" class="text-cyan-400 hover:underline font-semibold">Review Supporting Document ({{ $lv->attachment_name ?: 'View File' }})</a>
                            @endif
                        </div>

                        @if($lv->status === 'pending')
                            <form method="POST" action="{{ route('admin.hr-loans.leaves.review', $lv->id) }}" class="pt-2 border-t border-slate-800 flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                                @csrf
                                <input type="text" name="admin_comments" placeholder="Add approval comment or rejection reason (optional)..." class="flex-1 rounded-xl bg-slate-900 border border-slate-700 px-3 py-2 text-white">
                                <button type="submit" name="decision" value="rejected" class="px-4 py-2 rounded-xl bg-rose-600/20 hover:bg-rose-600/30 border border-rose-500/40 text-rose-300 font-bold">
                                    Reject Leave
                                </button>
                                <button type="submit" name="decision" value="approved" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">
                                    Approve Leave
                                </button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500 py-8 text-center">No leave applications found.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 5: STAFF DIRECTORY, ACCOUNT PROVISIONING & PAYROLL INFO -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'employees'" x-cloak class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Add New Employee & Provision Portal Account Form -->
            <div class="lg:col-span-4 rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-indigo-500/20 text-indigo-300">Auto-Provisioning</span>
                    <h3 class="text-base font-bold text-white mt-1">Register Employee &amp; Provision Portal Account</h3>
                    <p class="text-[11px] text-slate-400">Automatically generates a unique Staff Number, login credentials, and an account activation invitation.</p>
                </div>
                <form method="POST" action="{{ route('admin.hr-loans.employees.store') }}" enctype="multipart/form-data" class="space-y-3 text-xs pt-2 border-t border-slate-800">
                    @csrf
                    <div>
                        <label class="block text-slate-400 mb-1">Full Name *</label>
                        <input type="text" name="name" required placeholder="e.g. Kelvin Mwangi" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Work Email</label>
                            <input type="email" name="email" placeholder="kelvin@isp.co.ke" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Phone *</label>
                            <input type="text" name="phone" required placeholder="+2547..." class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Employee Role Category *</label>
                            <select name="employee_role" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-cyan-300 font-semibold">
                                @foreach(\App\Models\Technician::EMPLOYEE_ROLES as $roleKey => $roleName)
                                    <option value="{{ $roleKey }}">{{ $roleName }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Staff Number</label>
                            <input type="text" name="staff_number" placeholder="Auto-generated if blank" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white font-mono">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Designation / Job Title *</label>
                            <input type="text" name="job_title" value="Field Network Engineer" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Department</label>
                            <input type="text" name="department_name" value="Field Operations & Engineering" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Reporting Supervisor</label>
                            <select name="supervisor_id" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                <option value="">ISP Operations Director</option>
                                @foreach($employees as $sup)
                                    <option value="{{ $sup->id }}">{{ $sup->name }} ({{ $sup->staff_number }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Employment Start Date</label>
                            <input type="date" name="hire_date" value="{{ now()->toDateString() }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Employment Type</label>
                            <select name="employment_type" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                <option value="full_time">Full-Time</option>
                                <option value="contract">Contract</option>
                                <option value="probation">Probation</option>
                                <option value="part_time">Part-Time</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Employment Status</label>
                            <select name="employment_status" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                <option value="active">Active</option>
                                <option value="on_leave">On Leave</option>
                                <option value="suspended">Suspended</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-slate-400 mb-1">Basic Salary *</label>
                            <input type="number" step="500" name="basic_salary" value="45000" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-2.5 py-2 text-white font-bold">
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">House Allow.</label>
                            <input type="number" step="500" name="house_allowance" value="8000" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-2.5 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Trans. Allow.</label>
                            <input type="number" step="500" name="transport_allowance" value="5000" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-2.5 py-2 text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Annual Leave Days</label>
                            <input type="number" name="annual_leave_entitlement" value="21" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Sick Leave Days</label>
                            <input type="number" name="sick_leave_entitlement" value="14" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-400 mb-1">Employee Photograph</label>
                            <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-2 py-1.5 text-slate-300 text-[11px]">
                        </div>
                        <div>
                            <label class="block text-slate-400 mb-1">Initial Portal Password</label>
                            <input type="text" name="initial_password" placeholder="Auto-generated if blank" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white font-mono">
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-slate-300 pt-1">
                        <input type="checkbox" name="loan_eligible" value="1" checked class="rounded border-slate-700 bg-slate-950 text-indigo-600">
                        <span>Eligible for Staff Loans &amp; Salary Advances</span>
                    </label>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold shadow-lg shadow-indigo-600/20">
                        Provision Employee &amp; Portal Account
                    </button>
                </form>
            </div>

            <!-- Staff Directory Table & Portal Access Controls -->
            <div class="lg:col-span-8 rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-white">ISP Staff Directory, Portal Provisioning &amp; Authorized Payroll Records</h3>
                        <p class="text-[11px] text-slate-400">Manage roles, salaries, activation invitations, password resets, and portal access suspension.</p>
                    </div>
                    <a href="{{ route('staff.login') }}" target="_blank" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-cyan-300 text-xs font-semibold">
                        Open Standalone Staff Login &rarr;
                    </a>
                </div>
                <div class="space-y-4">
                    @foreach($employees as $emp)
                        <div class="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-3 text-xs">
                            <form method="POST" action="{{ route('admin.hr-loans.employees.update', $emp->id) }}" class="space-y-3">
                                @csrf
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2.5">
                                        @if($emp->photo_path)
                                            <img src="{{ asset('storage/' . $emp->photo_path) }}" class="h-8 w-8 rounded-lg object-cover border border-cyan-500/40">
                                        @endif
                                        <div>
                                            <span class="font-mono font-bold text-cyan-300">{{ $emp->staff_number }}</span>
                                            <span class="ml-2 font-bold text-white text-sm">{{ $emp->name }}</span>
                                            <span class="ml-1.5 px-2 py-0.5 rounded bg-slate-800 text-indigo-300 font-semibold text-[10px]">{{ $emp->roleLabel() }}</span>
                                            <span class="ml-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $emp->portal_status === 'active' ? 'bg-emerald-500/15 text-emerald-300' : ($emp->portal_status === 'invited' ? 'bg-amber-500/15 text-amber-300' : 'bg-rose-500/15 text-rose-300') }}">
                                                Portal: {{ $emp->portal_status ?? 'active' }}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-slate-400">Leave Rem: <strong class="text-emerald-300">{{ $emp->availableAnnualLeave() }}d</strong></span>
                                        <span class="text-slate-400">&bull; Loan Bal: <strong class="text-amber-300">KES {{ number_format($emp->activeLoanBalance(), 0) }}</strong></span>
                                        <a href="{{ route('technician.portal', ['preview_employee_id' => $emp->id]) }}" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-cyan-300 font-semibold text-[11px]">
                                            Preview Portal
                                        </a>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-6 gap-2.5">
                                    <div>
                                        <label class="block text-[10px] text-slate-400">Name</label>
                                        <input type="text" name="name" value="{{ $emp->name }}" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-1.5 text-white">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-400">Role Category</label>
                                        <select name="employee_role" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2 py-1.5 text-cyan-300">
                                            @foreach(\App\Models\Technician::EMPLOYEE_ROLES as $rKey => $rLabel)
                                                <option value="{{ $rKey }}" {{ ($emp->employee_role ?: 'technician') === $rKey ? 'selected' : '' }}>{{ $rLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-400">Job Title</label>
                                        <input type="text" name="job_title" value="{{ $emp->job_title }}" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-1.5 text-white">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-400">Basic Salary (KES)</label>
                                        <input type="number" step="500" name="basic_salary" value="{{ (float)$emp->basic_salary }}" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2.5 py-1.5 text-emerald-300 font-bold">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] text-slate-400">Status</label>
                                        <select name="employment_status" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-2 py-1.5 text-white">
                                            @foreach(['active', 'on_leave', 'suspended', 'terminated'] as $st)
                                                <option value="{{ $st }}" {{ $emp->employment_status === $st ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="flex items-end">
                                        <input type="hidden" name="phone" value="{{ $emp->phone }}">
                                        <input type="hidden" name="employment_type" value="{{ $emp->employment_type ?? 'full_time' }}">
                                        <input type="hidden" name="annual_leave_entitlement" value="{{ $emp->annual_leave_entitlement ?? 21 }}">
                                        <input type="hidden" name="sick_leave_entitlement" value="{{ $emp->sick_leave_entitlement ?? 14 }}">
                                        <input type="hidden" name="loan_eligible" value="1">
                                        <button type="submit" class="w-full py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-semibold">
                                            Save Record
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <!-- Portal Account Lifecycle Actions (Send Invitation, Reset Password, Suspend / Activate) -->
                            <div class="pt-2 border-t border-slate-900 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                <div class="text-slate-400">
                                    Login Email: <span class="text-slate-200 font-mono">{{ $emp->email }}</span>
                                    @if($emp->activation_token)
                                        &bull; <a href="{{ route('staff.activate', ['token' => $emp->activation_token]) }}" target="_blank" class="text-amber-300 hover:underline font-semibold">Activation Invite Link</a>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <form method="POST" action="{{ route('admin.hr-loans.employees.access', $emp->id) }}">
                                        @csrf
                                        <input type="hidden" name="access_action" value="send_invitation">
                                        <button type="submit" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-cyan-300 font-semibold">
                                            Resend Activation Invite
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.hr-loans.employees.access', $emp->id) }}">
                                        @csrf
                                        <input type="hidden" name="access_action" value="reset_password">
                                        <button type="submit" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-amber-300 font-semibold">
                                            Reset Portal Password
                                        </button>
                                    </form>
                                    @if($emp->portal_status !== 'suspended')
                                        <form method="POST" action="{{ route('admin.hr-loans.employees.access', $emp->id) }}">
                                            @csrf
                                            <input type="hidden" name="access_action" value="suspend">
                                            <button type="submit" class="px-2.5 py-1 rounded bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 font-semibold">
                                                Suspend Access
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.hr-loans.employees.access', $emp->id) }}">
                                            @csrf
                                            <input type="hidden" name="access_action" value="activate">
                                            <button type="submit" class="px-2.5 py-1 rounded bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 font-semibold">
                                                Activate Access
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 6: ATTENDANCE, SUPERVISOR CORRECTIONS & STAFF PERFORMANCE -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'attendance_performance'" x-cloak class="space-y-6">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6">
            <h2 class="text-lg font-bold text-white border-b border-slate-800 pb-3">Employee Attendance Logs, Supervisor Corrections &amp; SLA Performance</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-slate-400 uppercase">
                            <th class="py-3 px-3">Date</th>
                            <th class="py-3 px-3">Employee</th>
                            <th class="py-3 px-3">Mode</th>
                            <th class="py-3 px-3">Clock In / Out</th>
                            <th class="py-3 px-3">Hours</th>
                            <th class="py-3 px-3">Correction Request</th>
                            <th class="py-3 px-3 text-right">Supervisor Approval</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @forelse($attendances as $att)
                            <tr>
                                <td class="py-2.5 px-3 font-semibold text-white">{{ $att->attendance_date->format('d M Y') }}</td>
                                <td class="py-2.5 px-3 text-slate-200">{{ $att->technician?->name }} ({{ $att->technician?->staff_number }})</td>
                                <td class="py-2.5 px-3 uppercase text-slate-300">{{ $att->work_mode }}</td>
                                <td class="py-2.5 px-3 text-slate-300">
                                    {{ $att->clock_in_at ? $att->clock_in_at->format('H:i') : '—' }} &rarr; {{ $att->clock_out_at ? $att->clock_out_at->format('H:i') : 'Active' }}
                                </td>
                                <td class="py-2.5 px-3 font-bold text-cyan-300">{{ $att->hours_worked }} hrs</td>
                                <td class="py-2.5 px-3">
                                    @if($att->correction_requested)
                                        <div class="text-amber-300 font-semibold">
                                            Req: {{ $att->requested_clock_in_at?->format('H:i') }} - {{ $att->requested_clock_out_at?->format('H:i') }}
                                            ({{ strtoupper($att->correction_status ?? 'pending') }})
                                        </div>
                                        <div class="text-[11px] text-slate-400">{{ $att->correction_reason }}</div>
                                    @else
                                        <span class="text-slate-500">Standard Log</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right">
                                    @if($att->correction_status === 'pending')
                                        <form method="POST" action="{{ route('admin.hr-loans.attendance.review', $att->id) }}" class="inline-flex items-center gap-1.5">
                                            @csrf
                                            <button type="submit" name="decision" value="approved" class="px-2.5 py-1 rounded bg-emerald-600 text-white font-bold text-[11px]">Approve</button>
                                            <button type="submit" name="decision" value="rejected" class="px-2.5 py-1 rounded bg-rose-600/30 text-rose-300 font-bold text-[11px]">Reject</button>
                                        </form>
                                    @else
                                        <span class="font-bold text-emerald-400">{{ $att->technician?->performance_score ?? 95 }}% SLA</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-500">No attendance logs recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 7: DISCIPLINARY RECORDS, ANNOUNCEMENTS & LOAN POLICY CONFIGURATION -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'records_policies'" x-cloak class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- ISP Loan & Salary Deduction Policy Configuration -->
            <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
                <h3 class="text-base font-bold text-white border-b border-slate-800 pb-3">Configure ISP Staff Loan &amp; Salary Deduction Policy</h3>
                <form method="POST" action="{{ route('admin.hr-loans.policy.update') }}" class="space-y-3 text-xs">
                    @csrf
                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">Permitted Salary Deduction Percentages (Comma-separated) *</label>
                        <input type="text" name="allowed_deduction_rates" value="{{ implode(', ', $policy->allowedDeductionRates()) }}" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3.5 py-2 text-cyan-300 font-bold">
                        <span class="text-[11px] text-slate-400">Technicians choose from these preset rates (e.g., 5, 10, 15, 20, 25).</span>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Min Deduction Rate (%)</label>
                            <input type="number" step="0.5" name="min_deduction_percent" value="{{ (float)$policy->min_deduction_percent }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Max Deduction Cap (% of Basic Salary)</label>
                            <input type="number" step="0.5" name="max_deduction_percent" value="{{ (float)$policy->max_deduction_percent }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-amber-300 font-bold">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Default Annual Interest (%)</label>
                            <input type="number" step="0.5" name="default_annual_interest_rate" value="{{ (float)$policy->default_annual_interest_rate }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Default Interest Method</label>
                            <select name="default_interest_method" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                <option value="reducing_balance" {{ $policy->default_interest_method === 'reducing_balance' ? 'selected' : '' }}>Reducing Balance</option>
                                <option value="flat_rate" {{ $policy->default_interest_method === 'flat_rate' ? 'selected' : '' }}>Flat Rate</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Max Repayment Months</label>
                            <input type="number" name="max_repayment_months" value="{{ (int)$policy->max_repayment_months }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Max Salary Multiplier (e.g. 3x Basic)</label>
                            <input type="number" step="0.5" name="max_salary_multiplier" value="{{ (float)$policy->max_salary_multiplier }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Absolute Max Loan Cap (KES)</label>
                            <input type="number" step="5000" name="max_loan_cap" value="{{ (float)$policy->max_loan_cap }}" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-slate-300 pt-1">
                        <input type="checkbox" name="allow_custom_deduction_rate" value="1" {{ $policy->allow_custom_deduction_rate ? 'checked' : '' }} class="rounded border-slate-700 bg-slate-950 text-indigo-600">
                        <span>Allow Technicians to enter a custom deduction % within policy min/max limits</span>
                    </label>

                    <button type="submit" class="w-full py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold">
                        Save ISP Loan &amp; HR Policy
                    </button>
                </form>
            </div>

            <!-- Create Announcement / Performance Review / Confidential Disciplinary Record -->
            <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6 space-y-4">
                <h3 class="text-base font-bold text-white border-b border-slate-800 pb-3">Post Announcement, Performance Review or Restricted Disciplinary Record</h3>
                <form method="POST" action="{{ route('admin.hr-loans.records.store') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Record Type *</label>
                            <select name="record_type" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                <option value="announcement">ISP Admin Portal Announcement</option>
                                <option value="performance_review">Staff Performance Evaluation</option>
                                <option value="document">HR / Policy Document</option>
                                <option value="disciplinary">Disciplinary / Administrative Record (Restricted)</option>
                                <option value="award">Commendation / Award</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Target Employee (Blank = All Technicians)</label>
                            <select name="technician_id" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                                <option value="">All Technicians (Broadcast)</option>
                                @foreach($employees as $emp)
                                    <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->staff_number }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">Title / Subject *</label>
                        <input type="text" name="title" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                    </div>

                    <div>
                        <label class="block text-slate-300 font-semibold mb-1">Details / Findings *</label>
                        <textarea name="description" rows="3" required class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white"></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Performance Score (0-100, if review)</label>
                            <input type="number" min="0" max="100" name="rating" placeholder="e.g. 96" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block text-slate-300 font-semibold mb-1">Attach File (Optional)</label>
                            <input type="file" name="file" class="w-full rounded-xl bg-slate-950 border border-slate-700 px-3 py-1.5 text-slate-300">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-amber-300 pt-1">
                        <input type="checkbox" name="is_confidential_admin_only" value="1" class="rounded border-slate-700 bg-slate-950 text-amber-600">
                        <span>Restrict to ISP Admin Only (Confidential Disciplinary / Administrative Record)</span>
                    </label>

                    <button type="submit" class="w-full py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold">
                        Save Record
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- TAB 8: IMMUTABLE AUDIT TRAIL -->
    <!-- ========================================================================= -->
    <div x-show="tab === 'audit_trail'" x-cloak class="space-y-6">
        <div class="rounded-2xl border border-slate-800 bg-slate-900/85 p-6">
            <h2 class="text-lg font-bold text-white border-b border-slate-800 pb-3">Permanent Cryptographic Audit Trail (HR, Leave &amp; Loan Actions)</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-800 text-slate-400 uppercase">
                            <th class="py-3 px-3">Timestamp</th>
                            <th class="py-3 px-3">Actor</th>
                            <th class="py-3 px-3">Event</th>
                            <th class="py-3 px-3">Changes / Payload</th>
                            <th class="py-3 px-3">SHA-256 Integrity Hash</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70">
                        @forelse($auditLogs as $log)
                            <tr>
                                <td class="py-2.5 px-3 text-slate-300 whitespace-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                                <td class="py-2.5 px-3 font-semibold text-white">{{ $log->user?->name ?? 'System' }}</td>
                                <td class="py-2.5 px-3 font-mono text-cyan-300">{{ $log->event }}</td>
                                <td class="py-2.5 px-3 text-slate-300 font-mono text-[11px]">
                                    {{ json_encode($log->new_values) }}
                                </td>
                                <td class="py-2.5 px-3 font-mono text-[10px] text-emerald-400">
                                    {{ \Illuminate\Support\Str::limit($log->integrity_hash, 20) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-slate-500">No HR or Staff Loan audit events logged yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
