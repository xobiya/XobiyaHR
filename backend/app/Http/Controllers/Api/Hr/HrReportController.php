<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrApplicant;
use App\Models\Hr\HrAttendance;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrExpense;
use App\Models\Hr\HrLeaveRequest;
use App\Models\Hr\HrPayslip;
use App\Models\Hr\HrPayrollPeriod;
use App\Models\Hr\HrRequisition;
use App\Models\Hr\HrTrainingEnrollment;
use Illuminate\Http\Request;

class HrReportController extends HrController
{
    public function summary(Request $request)
    {
        $companyId = $this->companyId($request);
        $from = $request->input('date_from', now()->startOfYear()->toDateString());
        $to = $request->input('date_to', now()->endOfYear()->toDateString());

        $headcount = HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)
            ->selectRaw('employment_status, count(*) as total')
            ->groupBy('employment_status')->get();

        $byDepartment = HrDepartment::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('active', true)->get()->map(function ($d) use ($companyId) {
                return [
                    'department' => $d->name,
                    'total' => HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('department_id', $d->id)->count(),
                    'active' => HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('department_id', $d->id)->where('employment_status', 'active')->count(),
                ];
            })->values();

        $attendance = HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereBetween('attendance_date', [$from, $to])
            ->selectRaw('status, count(*) as total, sum(worked_minutes) as worked_minutes, sum(late_minutes) as late_minutes, sum(overtime_minutes) as overtime_minutes')
            ->groupBy('status')->get();

        $leaveByType = HrLeaveRequest::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['approved', 'submitted', 'manager_approved'])
            ->whereBetween('date_from', [$from, $to])
            ->with('leaveType:id,name')
            ->get()->groupBy(fn ($r) => $r->leaveType?->name ?? 'Unknown')
            ->map(fn ($rows, $name) => ['leave_type' => $name, 'requests' => $rows->count(), 'days' => (float) $rows->sum('duration_days')])->values();

        $recruitment = [
            'requisitions_by_status' => HrRequisition::withoutGlobalScopes()->where('company_id', $companyId)
                ->selectRaw('status, count(*) as total')->groupBy('status')->get(),
            'applicants_by_stage' => HrApplicant::withoutGlobalScopes()->where('company_id', $companyId)
                ->with('stage:id,name')->get()->groupBy(fn ($a) => $a->stage?->name ?? 'Unassigned')
                ->map(fn ($rows, $name) => ['stage' => $name, 'count' => $rows->count()])->values(),
            'hired' => HrApplicant::withoutGlobalScopes()->where('company_id', $companyId)->whereNotNull('employee_id')->count(),
            'total' => HrApplicant::withoutGlobalScopes()->where('company_id', $companyId)->count(),
        ];

        $payroll = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['approved', 'posted'])
            ->whereHas('period', fn ($q) => $q->whereBetween('date_start', [$from, $to]))
            ->selectRaw('status, count(*) as payslips, sum(gross_pay) as gross, sum(total_deductions) as deductions, sum(net_pay) as net')
            ->groupBy('status')->get();

        $contracts = HrEmploymentContract::withoutGlobalScopes()->where('company_id', $companyId)
            ->selectRaw('status, count(*) as total')->groupBy('status')->get();

        $expenses = HrExpense::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereBetween('expense_date', [$from, $to])
            ->selectRaw('status, count(*) as total, sum(amount) as amount')->groupBy('status')->get();

        $training = HrTrainingEnrollment::withoutGlobalScopes()->where('company_id', $companyId)
            ->selectRaw('status, count(*) as total')->groupBy('status')->get();

        return $this->success([
            'range' => ['date_from' => $from, 'date_to' => $to],
            'headcount_by_status' => $headcount,
            'headcount_by_department' => $byDepartment,
            'attendance_summary' => $attendance,
            'leave_by_type' => $leaveByType,
            'recruitment' => $recruitment,
            'payroll' => $payroll,
            'contracts' => $contracts,
            'expenses' => $expenses,
            'training' => $training,
        ]);
    }

    public function show(Request $request, string $type)
    {
        $companyId = $this->companyId($request);
        $from = $request->input('date_from', now()->startOfYear()->toDateString());
        $to = $request->input('date_to', now()->endOfYear()->toDateString());

        $data = match ($type) {
            'headcount' => HrDepartment::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('active', true)->get()->map(fn ($d) => [
                    'department_id' => $d->id, 'department' => $d->name,
                    'headcount' => HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('department_id', $d->id)->count(),
                ])->values(),
            'attendance' => HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->get()->map(function ($e) use ($companyId, $from, $to) {
                $rows = HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)
                    ->where('employee_id', $e->id)->whereBetween('attendance_date', [$from, $to]);
                return [
                    'employee_id' => $e->id,
                    'employee' => trim($e->first_name.' '.$e->last_name),
                    'days_present' => (clone $rows)->count(),
                    'worked_minutes' => (int) (clone $rows)->sum('worked_minutes'),
                    'late_minutes' => (int) (clone $rows)->sum('late_minutes'),
                    'overtime_minutes' => (int) (clone $rows)->sum('overtime_minutes'),
                ];
            })->values(),
            'leave' => HrLeaveRequest::withoutGlobalScopes()->where('company_id', $companyId)
                ->whereBetween('date_from', [$from, $to])->with(['employee:id,first_name,last_name', 'leaveType:id,name'])
                ->orderByDesc('date_from')->get()->map(fn ($r) => [
                    'id' => $r->id,
                    'employee' => $r->employee ? trim($r->employee->first_name.' '.$r->employee->last_name) : null,
                    'leave_type' => $r->leaveType?->name,
                    'date_from' => $r->date_from?->toDateString(),
                    'date_to' => $r->date_to?->toDateString(),
                    'duration_days' => (float) $r->duration_days,
                    'status' => $r->status,
                ]),
            'recruitment' => HrRequisition::withoutGlobalScopes()->where('company_id', $companyId)
                ->with(['jobPosition:id,title', 'department:id,name'])
                ->orderByDesc('id')->get()->map(fn ($r) => [
                    'id' => $r->id, 'code' => $r->code, 'title' => $r->title,
                    'position' => $r->jobPosition?->title, 'department' => $r->department?->name,
                    'headcount' => $r->headcount, 'status' => $r->status,
                    'target_date' => $r->target_date?->toDateString(),
                ]),
            'payroll' => HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)
                ->whereHas('period', fn ($q) => $q->whereBetween('date_start', [$from, $to]))
                ->with(['employee:id,first_name,last_name,employee_code', 'period:id,name'])
                ->orderByDesc('id')->get()->map(fn ($p) => [
                    'id' => $p->id,
                    'employee' => $p->employee ? trim($p->employee->first_name.' '.$p->employee->last_name) : null,
                    'employee_code' => $p->employee?->employee_code,
                    'period' => $p->period?->name,
                    'basic_wage' => (float) $p->basic_wage,
                    'gross_pay' => (float) $p->gross_pay,
                    'total_deductions' => (float) $p->total_deductions,
                    'net_pay' => (float) $p->net_pay,
                    'status' => $p->status,
                ]),
            'contracts' => HrEmploymentContract::withoutGlobalScopes()->where('company_id', $companyId)
                ->with('employee:id,first_name,last_name')
                ->orderBy('date_end')->get()->map(fn ($c) => [
                    'id' => $c->id, 'code' => $c->code,
                    'employee' => $c->employee ? trim($c->employee->first_name.' '.$c->employee->last_name) : null,
                    'date_start' => $c->date_start?->toDateString(),
                    'date_end' => $c->date_end?->toDateString(),
                    'wage' => (float) $c->wage,
                    'status' => $c->status,
                ]),
            'expenses' => HrExpense::withoutGlobalScopes()->where('company_id', $companyId)
                ->whereBetween('expense_date', [$from, $to])->with(['employee:id,first_name,last_name', 'category:id,name'])
                ->get()->map(fn ($e) => [
                    'id' => $e->id,
                    'employee' => $e->employee ? trim($e->employee->first_name.' '.$e->employee->last_name) : null,
                    'category' => $e->category?->name,
                    'description' => $e->description,
                    'amount' => (float) $e->amount,
                    'expense_date' => $e->expense_date?->toDateString(),
                    'status' => $e->status,
                ]),
            default => abort(404, 'Unknown report type.'),
        };

        return $this->success($data);
    }
}
