<?php

namespace App\Services\Hr;

use Carbon\Carbon;

class StaffLoanCalculatorService
{
    /**
     * Calculate complete loan terms, salary deduction feasibility, and month-by-month repayment schedule.
     *
     * Supports:
     * - Flat-rate interest
     * - Reducing-balance interest (standard amortization)
     */
    public function calculate(
        float $principal,
        float $annualInterestRate,
        int $durationMonths,
        string $method = 'reducing_balance',
        float $basicSalary = 0.0,
        float $preferredDeductionPct = 15.0,
        float $maxPolicyDeductionPct = 33.33,
        int $maxPolicyMonths = 24,
        ?Carbon $startDate = null
    ): array {
        $principal = max(0.0, round($principal, 2));
        $annualInterestRate = max(0.0, round($annualInterestRate, 2));
        $durationMonths = max(1, $durationMonths);
        $method = in_array($method, ['flat_rate', 'reducing_balance'], true) ? $method : 'reducing_balance';
        $start = ($startDate ? $startDate->copy() : now())->startOfMonth()->addMonth();

        $monthlyRate = ($annualInterestRate / 100.0) / 12.0;
        $schedule = [];
        $totalInterest = 0.0;
        $totalRepayment = 0.0;
        $monthlyInstallment = 0.0;

        if ($principal <= 0) {
            return [
                'principal' => 0.0,
                'annual_interest_rate' => $annualInterestRate,
                'duration_months' => $durationMonths,
                'method' => $method,
                'total_interest' => 0.0,
                'total_repayment' => 0.0,
                'monthly_installment' => 0.0,
                'preferred_deduction_pct' => $preferredDeductionPct,
                'preferred_monthly_deduction_amount' => 0.0,
                'estimated_months_at_preferred_deduction' => 0,
                'can_repay_within_permitted_period' => true,
                'exceeds_policy_deduction_limit' => false,
                'schedule' => [],
            ];
        }

        if ($method === 'flat_rate' || $monthlyRate <= 0.0) {
            // Flat-rate interest: Interest = P * r * (months / 12)
            $totalInterest = round($principal * ($annualInterestRate / 100.0) * ($durationMonths / 12.0), 2);
            $totalRepayment = round($principal + $totalInterest, 2);
            $monthlyInstallment = round($totalRepayment / $durationMonths, 2);

            $monthlyPrincipal = round($principal / $durationMonths, 2);
            $monthlyInterest = round($totalInterest / $durationMonths, 2);
            $runningBalance = $totalRepayment;

            for ($i = 1; $i <= $durationMonths; $i++) {
                $opening = $runningBalance;
                if ($i === $durationMonths) {
                    $installment = round($opening, 2);
                    $pComp = round($principal - ($monthlyPrincipal * ($durationMonths - 1)), 2);
                    $iComp = round($installment - $pComp, 2);
                } else {
                    $pComp = $monthlyPrincipal;
                    $iComp = $monthlyInterest;
                    $installment = round($pComp + $iComp, 2);
                }
                $closing = max(0.0, round($opening - $installment, 2));
                $runningBalance = $closing;

                $schedule[] = [
                    'installment_number' => $i,
                    'due_date' => $start->copy()->addMonths($i - 1)->endOfMonth()->toDateString(),
                    'opening_balance' => $opening,
                    'principal_component' => $pComp,
                    'interest_component' => $iComp,
                    'scheduled_installment' => $installment,
                    'closing_balance' => $closing,
                ];
            }
        } else {
            // Reducing-balance interest (Standard EMI formula)
            $factor = pow(1 + $monthlyRate, $durationMonths);
            $emi = $principal * ($monthlyRate * $factor) / ($factor - 1);
            $monthlyInstallment = round($emi, 2);

            $remainingPrincipal = $principal;
            for ($i = 1; $i <= $durationMonths; $i++) {
                $openingPrincipal = $remainingPrincipal;
                $iComp = round($openingPrincipal * $monthlyRate, 2);

                if ($i === $durationMonths) {
                    $pComp = round($openingPrincipal, 2);
                    $installment = round($pComp + $iComp, 2);
                } else {
                    $pComp = round($monthlyInstallment - $iComp, 2);
                    if ($pComp > $openingPrincipal) {
                        $pComp = $openingPrincipal;
                    }
                    $installment = round($pComp + $iComp, 2);
                }

                $closingPrincipal = max(0.0, round($openingPrincipal - $pComp, 2));
                $remainingPrincipal = $closingPrincipal;
                $totalInterest = round($totalInterest + $iComp, 2);

                $schedule[] = [
                    'installment_number' => $i,
                    'due_date' => $start->copy()->addMonths($i - 1)->endOfMonth()->toDateString(),
                    'opening_balance' => $openingPrincipal,
                    'principal_component' => $pComp,
                    'interest_component' => $iComp,
                    'scheduled_installment' => $installment,
                    'closing_balance' => $closingPrincipal,
                ];
            }

            $totalRepayment = round($principal + $totalInterest, 2);
        }

        // Technician-selected salary deduction calculations
        $preferredMonthlyDeductionAmount = $basicSalary > 0
            ? round(($basicSalary * $preferredDeductionPct) / 100.0, 2)
            : $monthlyInstallment;

        $estimatedMonthsAtPreferredDeduction = $preferredMonthlyDeductionAmount > 0
            ? (int) ceil($totalRepayment / $preferredMonthlyDeductionAmount)
            : $durationMonths;

        $exceedsPolicyDeductionLimit = $preferredDeductionPct > ($maxPolicyDeductionPct + 0.01);
        $canRepayWithinPermittedPeriod = $preferredMonthlyDeductionAmount >= ($monthlyInstallment - 1.00)
            && $estimatedMonthsAtPreferredDeduction <= $maxPolicyMonths;

        return [
            'principal' => $principal,
            'annual_interest_rate' => $annualInterestRate,
            'duration_months' => $durationMonths,
            'method' => $method,
            'total_interest' => $totalInterest,
            'total_repayment' => $totalRepayment,
            'monthly_installment' => $monthlyInstallment,
            'basic_salary' => round($basicSalary, 2),
            'preferred_deduction_pct' => round($preferredDeductionPct, 2),
            'preferred_monthly_deduction_amount' => $preferredMonthlyDeductionAmount,
            'max_policy_deduction_pct' => $maxPolicyDeductionPct,
            'max_policy_deduction_amount' => round(($basicSalary * $maxPolicyDeductionPct) / 100.0, 2),
            'estimated_months_at_preferred_deduction' => $estimatedMonthsAtPreferredDeduction,
            'can_repay_within_permitted_period' => $canRepayWithinPermittedPeriod,
            'exceeds_policy_deduction_limit' => $exceedsPolicyDeductionLimit,
            'schedule' => $schedule,
        ];
    }

    /**
     * Calculate working days (Monday–Saturday for ISP field technicians, excluding Sundays) between start and return date.
     */
    public function calculateWorkingDays(string $startDate, string $returnDate): int
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $return = Carbon::parse($returnDate)->startOfDay();

        if ($return->lte($start)) {
            return 1;
        }

        $days = 0;
        $cursor = $start->copy();
        while ($cursor->lt($return)) {
            if (!$cursor->isSunday()) {
                $days++;
            }
            $cursor->addDay();
        }

        return max(1, $days);
    }
}
