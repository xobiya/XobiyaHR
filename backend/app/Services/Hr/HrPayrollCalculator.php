<?php

namespace App\Services\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrLeaveRequest;
use App\Models\Hr\HrOvertimeRecord;
use App\Models\Hr\HrPayslip;
use App\Models\Hr\HrPayslipLine;
use App\Models\Hr\HrPayrollPeriod;
use App\Models\Hr\HrSalaryComponent;
use App\Models\Hr\HrSalaryStructure;
use App\Models\Hr\HrStatutoryRule;
use App\Models\Hr\HrWorkSchedule;
use Carbon\Carbon;

/**
 * Deterministic, configurable payroll calculator. No tax or contribution rates
 * are hardcoded: only active hr_statutory_rules rows are applied.
 */
class HrPayrollCalculator
{
    public function calculate(HrPayslip $payslip): HrPayslip
    {
        if (in_array($payslip->status, ['validated', 'approved', 'posted'], true)) {
            throw new HrWorkflowException('Payslip is frozen and cannot be recalculated.');
        }

        $companyId = $payslip->company_id;
        $period = HrPayrollPeriod::withoutGlobalScopes()->findOrFail($payslip->period_id);
        $employee = HrEmployee::withTrashed()->withoutGlobalScopes()->findOrFail($payslip->employee_id);

        $contract = $payslip->contract_id
            ? HrEmploymentContract::withoutGlobalScopes()->find($payslip->contract_id)
            : $this->activeContract($companyId, $employee->id, $period->date_end);

        if (! $contract) {
            throw new HrWorkflowException("No active contract for employee {$employee->id} in period {$period->name}.");
        }

        $start = Carbon::parse($period->date_start)->startOfDay();
        $end = Carbon::parse($period->date_end)->startOfDay();
        $totalDays = max(1, $start->diffInDays($end) + 1);
        $schedule = $contract->schedule_id
            ? HrWorkSchedule::withoutGlobalScopes()->find($contract->schedule_id)
            : HrWorkSchedule::withoutGlobalScopes()
                ->where('company_id', $companyId)->where('is_default', true)->first();
        $workingDays = $schedule?->working_days ?: [1, 2, 3, 4, 5];
        $hoursPerDay = (float) ($schedule?->hours_per_day ?? 8);
        $scheduledWorkDays = $this->countWorkingDays($start, $end, $workingDays);
        $scheduledHours = max(1, $scheduledWorkDays * $hoursPerDay);

        $unpaidLeaveDays = $this->unpaidLeaveDays($companyId, $employee->id, $start, $end, $totalDays);
        $workedDays = max(0, $totalDays - $unpaidLeaveDays);
        $proration = $totalDays > 0 ? $workedDays / $totalDays : 1;

        $basicWage = round((float) $contract->wage, 2);
        $basicPay = round($basicWage * $proration, 2);
        $overtimeHours = round($this->approvedOvertimeMinutes($companyId, $employee->id, $start, $end) / 60, 2);

        $structure = $this->resolveStructure($companyId, $payslip);
        $lines = [];
        $gross = 0.0;
        $deductions = 0.0;

        // Base earning line.
        $lines[] = $this->line($companyId, 'BASIC', 'Basic Salary', 'earning', 'component', $basicPay, $workedDays, $basicWage);
        $gross += $basicPay;

        // Overtime earning at straight-time hourly rate (no invented multiplier).
        if ($overtimeHours > 0) {
            $hourlyRate = $basicWage / $scheduledHours;
            $overtimeAmount = round($hourlyRate * $overtimeHours, 2);
            $lines[] = $this->line($companyId, 'OVERTIME', 'Approved Overtime', 'earning', 'overtime', $overtimeAmount, $overtimeHours, $hourlyRate);
            $gross += $overtimeAmount;
        }

        // Configurable salary components.
        $components = $structure
            ? HrSalaryComponent::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('structure_id', $structure->id)
                ->where('active', true)
                ->orderBy('id')->get()
            : collect();

        foreach ($components as $component) {
            $quantity = 1.0;
            $base = match ($component->formula_input) {
                'gross' => $gross,
                'worked_hours' => $scheduledHours * $proration,
                'approved_overtime_hours' => $overtimeHours,
                default => $basicPay,
            };
            if ($component->computation_type === 'percent') {
                $amount = $base * ((float) $component->percent / 100);
            } else {
                $amount = in_array($component->formula_input, ['worked_hours', 'approved_overtime_hours'], true)
                    ? (float) $component->amount * $base
                    : (float) $component->amount;
            }
            $amount = round($amount, 2);
            $lines[] = $this->line($companyId, $component->code, $component->name, $component->kind, 'component', $amount, $quantity, null, $component->id);
            if ($component->kind === 'earning') {
                $gross += $amount;
            } elseif ($component->kind === 'deduction') {
                $deductions += $amount;
            }
        }

        // Configurable statutory rules (effective, active). Zero rates by default.
        $rules = HrStatutoryRule::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->where(function ($q) use ($end) {
                $q->whereNull('effective_from')->orWhere('effective_from', '<=', $end->toDateString());
            })
            ->orderBy('id')->get();

        foreach ($rules as $rule) {
            $basis = match ($rule->basis) {
                'basic' => $basicPay,
                'taxable' => max(0, $gross - $deductions),
                default => $gross,
            };
            $amount = round((float) $rule->fixed_amount + $basis * ((float) $rule->rate_percent / 100), 2);
            $lines[] = $this->line(
                $companyId,
                $rule->code,
                $rule->name,
                $rule->kind === 'employer_contribution' ? 'employer_contribution' : 'deduction',
                'statutory',
                $amount,
                1.0,
                (float) $rule->rate_percent,
                null,
                $rule->id
            );
            if ($rule->kind !== 'employer_contribution') {
                $deductions += $amount;
            }
        }

        $deductions = round($deductions, 2);
        $net = round($gross - $deductions, 2);

        HrPayslipLine::withoutGlobalScopes()->where('payslip_id', $payslip->id)->delete();
        foreach ($lines as $line) {
            HrPayslipLine::withoutGlobalScopes()->create($line + ['payslip_id' => $payslip->id]);
        }

        $payslip->fill([
            'contract_id' => $contract->id,
            'basic_wage' => $basicWage,
            'gross_pay' => round($gross, 2),
            'total_deductions' => $deductions,
            'net_pay' => $net,
            'worked_days' => $workedDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'overtime_hours' => $overtimeHours,
            'currency_code' => $contract->currency_code ?? 'ETB',
        ])->save();

        return $payslip->fresh(['lines']);
    }

    private function activeContract(int $companyId, int $employeeId, string $onDate): ?HrEmploymentContract
    {
        return HrEmploymentContract::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->whereIn('status', ['active', 'renewed', 'expired'])
            ->where('date_start', '<=', $onDate)
            ->where(function ($q) use ($onDate) {
                $q->whereNull('date_end')->orWhere('date_end', '>=', $onDate);
            })
            ->orderByDesc('date_start')
            ->first()
            ?? HrEmploymentContract::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('employee_id', $employeeId)
                ->where('status', 'active')
                ->orderByDesc('date_start')
                ->first();
    }

    private function resolveStructure(int $companyId, HrPayslip $payslip): ?HrSalaryStructure
    {
        if ($payslip->batch_id) {
            $batch = \App\Models\Hr\HrPayrollBatch::withoutGlobalScopes()->find($payslip->batch_id);
            if ($batch?->structure_id) {
                return HrSalaryStructure::withoutGlobalScopes()->find($batch->structure_id);
            }
        }
        return HrSalaryStructure::withoutGlobalScopes()
            ->where('company_id', $companyId)->where('is_default', true)->first()
            ?? HrSalaryStructure::withoutGlobalScopes()
                ->where('company_id', $companyId)->where('active', true)->first();
    }

    private function unpaidLeaveDays(int $companyId, int $employeeId, Carbon $start, Carbon $end, int $totalDays): float
    {
        $requests = HrLeaveRequest::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('date_from', [$start->toDateString(), $end->toDateString()])
                    ->orWhereBetween('date_to', [$start->toDateString(), $end->toDateString()])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->where('date_from', '<=', $start->toDateString())
                            ->where('date_to', '>=', $end->toDateString());
                    });
            })->get();

        $days = 0;
        foreach ($requests as $request) {
            $from = Carbon::parse($request->date_from)->max($start);
            $to = Carbon::parse($request->date_to)->min($end);
            if ($to->gte($from)) {
                $days += $from->diffInDays($to) + 1;
            }
        }
        return (float) min($days, $totalDays);
    }

    private function approvedOvertimeMinutes(int $companyId, int $employeeId, Carbon $start, Carbon $end): int
    {
        return (int) HrOvertimeRecord::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('include_in_payroll', true)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->sum('minutes');
    }

    private function countWorkingDays(Carbon $start, Carbon $end, array $workingDays): int
    {
        $days = 0;
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            if (in_array($cursor->isoWeekday(), array_map('intval', $workingDays), true)) {
                $days++;
            }
            $cursor->addDay();
        }
        return max(1, $days);
    }

    private function line(
        int $companyId,
        string $code,
        string $name,
        string $kind,
        string $source,
        float $amount,
        ?float $quantity = null,
        ?float $rate = null,
        ?int $componentId = null,
        ?int $statutoryRuleId = null
    ): array {
        return [
            'company_id' => $companyId,
            'code' => $code,
            'name' => $name,
            'kind' => $kind,
            'source' => $source,
            'component_id' => $componentId,
            'statutory_rule_id' => $statutoryRuleId,
            'amount' => round($amount, 2),
            'quantity' => $quantity,
            'rate' => $rate,
        ];
    }
}
