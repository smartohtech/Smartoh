<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Staff Loan Statement &amp; Agreement — {{ $loan->loan_number }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; color: #000 !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 p-4 sm:p-8">
    <div class="max-w-4xl mx-auto bg-white rounded-2xl shadow-lg border border-slate-200 p-6 sm:p-10 space-y-6">
        <!-- Print / Action Bar -->
        <div class="no-print flex items-center justify-between border-b border-slate-200 pb-4">
            <a href="{{ route('technician.portal', ['tab' => 'loans']) }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900">
                &larr; Back to Technician Portal
            </a>
            <button onclick="window.print()" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow">
                Print / Save as PDF
            </button>
        </div>

        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 border-b border-slate-200 pb-6">
            <div>
                <div class="text-xs font-bold uppercase tracking-widest text-indigo-600">Smartoh Technologies ISP HR &amp; Payroll</div>
                <h1 class="text-2xl font-extrabold text-slate-900 mt-1">STAFF LOAN AGREEMENT &amp; ACCOUNT STATEMENT</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Loan Ref: <strong>{{ $loan->loan_number }}</strong>
                    @if($loan->agreement_number) &bull; Agreement Ref: <strong>{{ $loan->agreement_number }}</strong> @endif
                </p>
            </div>
            <div class="text-right text-xs">
                <span class="inline-block px-3 py-1 rounded-full font-bold uppercase text-xs
                    {{ $loan->status === 'active' ? 'bg-emerald-100 text-emerald-800' : ($loan->status === 'completed' ? 'bg-indigo-100 text-indigo-800' : 'bg-amber-100 text-amber-800') }}">
                    {{ str_replace('_', ' ', $loan->status) }}
                </span>
                <div class="text-slate-500 mt-2">Generated: {{ now()->format('d M Y, H:i') }}</div>
            </div>
        </div>

        <!-- Employee & Loan Summary Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                <div class="font-bold uppercase text-slate-500 text-[11px] mb-2">Employee / Borrower Details</div>
                <div class="flex justify-between"><span class="text-slate-500">Full Name:</span> <strong>{{ $technician->name }}</strong></div>
                <div class="flex justify-between"><span class="text-slate-500">Staff Number:</span> <strong>{{ $technician->staff_number }}</strong></div>
                <div class="flex justify-between"><span class="text-slate-500">Designation:</span> <span>{{ $technician->job_title }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Department:</span> <span>{{ $technician->department_name }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Configured Basic Salary:</span> <strong>KES {{ number_format((float)$technician->basic_salary, 2) }}</strong></div>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                <div class="font-bold uppercase text-slate-500 text-[11px] mb-2">Approved Loan &amp; Deduction Terms</div>
                <div class="flex justify-between"><span class="text-slate-500">Loan Category:</span> <strong>{{ $loan->categoryLabel() }}</strong></div>
                <div class="flex justify-between"><span class="text-slate-500">Principal Amount:</span> <strong>KES {{ number_format((float)($loan->approved_amount ?: $loan->requested_amount), 2) }}</strong></div>
                <div class="flex justify-between"><span class="text-slate-500">Interest Rate &amp; Method:</span> <span>{{ $loan->annual_interest_rate }}% p.a. ({{ ucwords(str_replace('_', ' ', $loan->interest_method)) }})</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Total Interest:</span> <span>KES {{ number_format((float)$loan->total_interest, 2) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Total Repayment:</span> <strong>KES {{ number_format((float)$loan->total_repayment, 2) }}</strong></div>
                <div class="flex justify-between"><span class="text-slate-500">Authorized Salary Deduction Rate:</span> <strong>{{ $loan->approved_deduction_percent ?: $loan->preferred_deduction_percent }}% (KES {{ number_format((float)($loan->approved_monthly_deduction ?: $loan->monthly_installment), 2) }}/mo)</strong></div>
            </div>
        </div>

        <!-- Running Balance Summary -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50">
                <div class="text-slate-500">Total Repaid to Date</div>
                <div class="text-base font-extrabold text-emerald-700 mt-0.5">KES {{ number_format((float)$loan->total_repaid, 2) }}</div>
            </div>
            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50">
                <div class="text-slate-500">Principal Repaid</div>
                <div class="text-base font-bold text-slate-800 mt-0.5">KES {{ number_format((float)$loan->principal_repaid, 2) }}</div>
            </div>
            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50">
                <div class="text-slate-500">Interest Repaid</div>
                <div class="text-base font-bold text-slate-800 mt-0.5">KES {{ number_format((float)$loan->interest_repaid, 2) }}</div>
            </div>
            <div class="p-3.5 rounded-xl border border-indigo-200 bg-indigo-50">
                <div class="text-indigo-700 font-semibold">Outstanding Balance</div>
                <div class="text-base font-extrabold text-indigo-900 mt-0.5">KES {{ number_format((float)$loan->outstanding_balance, 2) }}</div>
            </div>
        </div>

        <!-- Repayment Schedule -->
        <div>
            <h2 class="text-sm font-bold uppercase text-slate-700 mb-2">Amortization &amp; Installment Schedule</h2>
            <table class="w-full text-left border border-slate-200 text-xs">
                <thead class="bg-slate-100">
                    <tr class="border-b border-slate-200 text-slate-600">
                        <th class="py-2 px-3">#</th>
                        <th class="py-2 px-3">Due Date</th>
                        <th class="py-2 px-3">Opening Bal</th>
                        <th class="py-2 px-3">Principal</th>
                        <th class="py-2 px-3">Interest</th>
                        <th class="py-2 px-3">Installment</th>
                        <th class="py-2 px-3">Paid</th>
                        <th class="py-2 px-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @if($loan->schedules->isNotEmpty())
                        @foreach($loan->schedules as $sch)
                            <tr>
                                <td class="py-2 px-3 font-mono font-bold">{{ $sch->installment_number }}</td>
                                <td class="py-2 px-3">{{ $sch->due_date->format('d M Y') }}</td>
                                <td class="py-2 px-3">KES {{ number_format((float)$sch->opening_balance, 2) }}</td>
                                <td class="py-2 px-3">KES {{ number_format((float)$sch->principal_component, 2) }}</td>
                                <td class="py-2 px-3">KES {{ number_format((float)$sch->interest_component, 2) }}</td>
                                <td class="py-2 px-3 font-bold">KES {{ number_format((float)$sch->installment_amount, 2) }}</td>
                                <td class="py-2 px-3 text-emerald-700 font-semibold">KES {{ number_format((float)$sch->amount_paid, 2) }}</td>
                                <td class="py-2 px-3 uppercase font-bold text-[10px]">{{ $sch->status }}</td>
                            </tr>
                        @endforeach
                    @else
                        @foreach($previewSchedule ?? [] as $row)
                            <tr>
                                <td class="py-2 px-3 font-mono font-bold">{{ $row['installment_number'] }}</td>
                                <td class="py-2 px-3">{{ $row['due_date'] }}</td>
                                <td class="py-2 px-3">KES {{ number_format((float)$row['opening_balance'], 2) }}</td>
                                <td class="py-2 px-3">KES {{ number_format((float)$row['principal_component'], 2) }}</td>
                                <td class="py-2 px-3">KES {{ number_format((float)$row['interest_component'], 2) }}</td>
                                <td class="py-2 px-3 font-bold">KES {{ number_format((float)$row['scheduled_installment'], 2) }}</td>
                                <td class="py-2 px-3 text-slate-400">KES 0.00</td>
                                <td class="py-2 px-3 uppercase font-bold text-[10px] text-amber-700">PROJECTED</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>

        <!-- Immutable Repayment Transaction History -->
        <div>
            <h2 class="text-sm font-bold uppercase text-slate-700 mb-2">Immutable Repayment &amp; Payroll Deduction Ledger</h2>
            <table class="w-full text-left border border-slate-200 text-xs">
                <thead class="bg-slate-100">
                    <tr class="border-b border-slate-200 text-slate-600">
                        <th class="py-2 px-3">Txn #</th>
                        <th class="py-2 px-3">Date</th>
                        <th class="py-2 px-3">Type</th>
                        <th class="py-2 px-3">Principal</th>
                        <th class="py-2 px-3">Interest</th>
                        <th class="py-2 px-3">Amount</th>
                        <th class="py-2 px-3">Balance After</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($loan->repayments as $rep)
                        <tr>
                            <td class="py-2 px-3 font-mono">{{ $rep->transaction_number }}</td>
                            <td class="py-2 px-3">{{ $rep->payment_date->format('d M Y') }}</td>
                            <td class="py-2 px-3 uppercase">{{ str_replace('_', ' ', $rep->payment_type) }}</td>
                            <td class="py-2 px-3">KES {{ number_format((float)$rep->principal_portion, 2) }}</td>
                            <td class="py-2 px-3">KES {{ number_format((float)$rep->interest_portion, 2) }}</td>
                            <td class="py-2 px-3 font-bold">KES {{ number_format((float)$rep->amount, 2) }}</td>
                            <td class="py-2 px-3 font-bold">KES {{ number_format((float)$rep->balance_after, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-4 text-center text-slate-500">No repayments recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Payroll Deduction Authorization Clause -->
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700 space-y-2">
            <div class="font-bold uppercase text-slate-900">Payroll Deduction Authorization &amp; Immutable Agreement Terms</div>
            <p>
                By submitting and accepting this Staff Loan ({{ $loan->loan_number }}), the Employee (<strong>{{ $technician->name }}</strong>, Staff #<strong>{{ $technician->staff_number }}</strong>)
                authorizes the ISP Employer to deduct <strong>KES {{ number_format((float)($loan->approved_monthly_deduction ?: $loan->monthly_installment), 2) }}</strong>
                ({{ $loan->approved_deduction_percent ?: $loan->preferred_deduction_percent }}% of Basic Salary) per month through internal payroll processing until the total loan obligation is settled.
                @if($loan->agreement_locked)
                    This agreement was locked upon disbursement on <strong>{{ $loan->disbursed_at?->format('d M Y H:i') }}</strong> (Disbursement Ref: <strong>{{ $loan->disbursement_reference }}</strong>) and cannot be altered without a separate audited adjustment.
                @endif
            </p>
        </div>
    </div>
</body>
</html>
