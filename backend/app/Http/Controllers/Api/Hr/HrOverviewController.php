<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrApplicant;
use App\Models\Hr\HrAttendance;
use App\Models\Hr\HrAuditLog;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrExpense;
use App\Models\Hr\HrJobPosition;
use App\Models\Hr\HrLeaveRequest;
use App\Models\Hr\HrNotification;
use App\Models\Hr\HrPayslip;
use App\Models\Hr\HrPayrollPeriod;
use App\Models\Hr\HrRecruitmentStage;
use App\Models\Hr\HrRequisition;
use App\Models\Hr\HrTrainingProgram;
use App\Services\Hr\HrAccess;
use Illuminate\Http\Request;

class HrOverviewController extends HrController
{
    public function me(Request $request)
    {
        $user = $request->user();
        $employee = $this->currentEmployee($request);
        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'company_id' => $user->company_id,
            'is_super_admin' => (bool) $user->is_super_admin,
            'permissions' => HrAccess::permissionsFor($user),
            'employee_id' => $employee?->id,
            'employee' => $employee ? [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => trim($employee->first_name.' '.$employee->last_name),
                'department_id' => $employee->department_id,
            ] : null,
        ]);
    }

    public function overview(Request $request)
    {
        $companyId = $this->companyId($request);
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $in30 = now()->addDays(30)->toDateString();

        $employeeQuery = HrEmployee::withoutGlobalScopes()->where('company_id', $companyId);
        $totalEmployees = (clone $employeeQuery)->count();
        $activeEmployees = (clone $employeeQuery)->where('employment_status', 'active')->count();
        $newEmployees = (clone $employeeQuery)->whereBetween('hire_date', [$monthStart, $monthEnd])->count();

        $employeesOnLeave = HrLeaveRequest::withoutGlobalScopes()
            ->where('company_id', $companyId)->where('status', 'approved')
            ->where('date_from', '<=', $today)->where('date_to', '>=', $today)
            ->distinct('employee_id')->count('employee_id');

        $todayAttendance = HrAttendance::withoutGlobalScopes()
            ->where('company_id', $companyId)->where('attendance_date', $today);
        $checkedIn = (clone $todayAttendance)->count();
        $checkedOut = (clone $todayAttendance)->whereNotNull('check_out')->count();
        $lateToday = (clone $todayAttendance)->where('late_minutes', '>', 0)->count();
        $overtimeToday = (clone $todayAttendance)->sum('overtime_minutes');

        $pendingLeave = HrLeaveRequest::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereIn('status', ['submitted', 'manager_approved'])->count();

        $openRequisitions = HrRequisition::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereIn('status', ['submitted', 'approved', 'published'])->count();
        $activeApplicants = HrApplicant::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereNull('employee_id')->whereNull('closed_at')->count();
        $hiredThisMonth = HrApplicant::withoutGlobalScopes()
            ->where('company_id', $companyId)->whereNotNull('employee_id')
            ->whereBetween('closed_at', [$monthStart.' 00:00:00', $monthEnd.' 23:59:59'])->count();

        $pipeline = HrRecruitmentStage::withoutGlobalScopes()->where('company_id', $companyId)
            ->orderBy('sequence')->get()->map(function ($stage) use ($companyId) {
                return [
                    'stage_id' => $stage->id,
                    'name' => $stage->name,
                    'is_hired' => $stage->is_hired,
                    'count' => HrApplicant::withoutGlobalScopes()
                        ->where('company_id', $companyId)->where('stage_id', $stage->id)->count(),
                ];
            });

        $upcomingContracts = HrEmploymentContract::withoutGlobalScopes()
            ->with(['employee:id,first_name,last_name,employee_code'])
            ->where('company_id', $companyId)->where('status', 'active')
            ->whereNotNull('date_end')->whereBetween('date_end', [$today, $in30])
            ->orderBy('date_end')->limit(10)->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'employee_id' => $c->employee_id,
                'employee_name' => $c->employee ? trim($c->employee->first_name.' '.$c->employee->last_name) : null,
                'date_end' => $c->date_end?->toDateString(),
            ]);

        $latestPeriod = HrPayrollPeriod::withoutGlobalScopes()->where('company_id', $companyId)
            ->orderByDesc('date_start')->first();
        $draftPayslips = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['draft', 'validated', 'approved'])->count();
        $pendingExpenses = HrExpense::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['submitted', 'approved'])->count();

        $departments = HrDepartment::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('active', true)
            ->get()->map(function ($dept) use ($companyId) {
                $count = HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)
                    ->where('department_id', $dept->id)->where('employment_status', 'active')->count();
                $budgeted = HrJobPosition::withoutGlobalScopes()->where('company_id', $companyId)
                    ->where('department_id', $dept->id)->where('active', true)->sum('budgeted_seats');
                return [
                    'id' => $dept->id, 'name' => $dept->name, 'code' => $dept->code,
                    'active_employees' => $count, 'budgeted_seats' => (int) $budgeted,
                    'vacant_seats' => max(0, (int) $budgeted - $count),
                ];
            })->values();

        $vacantPositions = HrJobPosition::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('active', true)->where('status', 'open')->get()
            ->sum(fn ($p) => max(0, $p->budgeted_seats - HrEmployee::withoutGlobalScopes()
                ->where('company_id', $companyId)->where('job_position_id', $p->id)
                ->where('employment_status', 'active')->count()));

        $unreadNotifications = HrNotification::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(function ($q) use ($request) {
                $q->where('user_id', $request->user()->id)->orWhereNull('user_id');
            })->whereNull('read_at')->count();

        $upcomingTraining = HrTrainingProgram::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', ['open', 'ongoing'])
            ->orderBy('date_start')->limit(5)->get(['id', 'code', 'title', 'date_start', 'date_end', 'status']);

        return $this->success([
            'total_employees' => $totalEmployees,
            'active_employees' => $activeEmployees,
            'new_employees_this_month' => $newEmployees,
            'employees_on_leave_today' => $employeesOnLeave,
            'attendance_today' => [
                'date' => $today, 'checked_in' => $checkedIn, 'checked_out' => $checkedOut,
                'open' => max(0, $checkedIn - $checkedOut), 'late' => $lateToday,
                'overtime_minutes' => (int) $overtimeToday,
            ],
            'pending_leave_requests' => $pendingLeave,
            'recruitment' => [
                'open_requisitions' => $openRequisitions,
                'active_applicants' => $activeApplicants,
                'hired_this_month' => $hiredThisMonth,
                'pipeline' => $pipeline,
            ],
            'upcoming_contract_expirations' => $upcomingContracts,
            'payroll' => [
                'latest_period' => $latestPeriod ? [
                    'id' => $latestPeriod->id, 'name' => $latestPeriod->name,
                    'status' => $latestPeriod->status,
                    'date_start' => $latestPeriod->date_start?->toDateString(),
                    'date_end' => $latestPeriod->date_end?->toDateString(),
                ] : null,
                'payslips_in_progress' => $draftPayslips,
            ],
            'pending_expenses' => $pendingExpenses,
            'department_stats' => $departments,
            'vacant_positions' => (int) $vacantPositions,
            'unread_notifications' => $unreadNotifications,
            'upcoming_training' => $upcomingTraining,
        ]);
    }

    public function auditLogs(Request $request)
    {
        if (! HrAccess::can($request->user(), 'audit.view')) {
            return $this->error('Forbidden: missing permission audit.view.', 403);
        }
        $query = HrAuditLog::withoutGlobalScopes()->where('company_id', $this->companyId($request));
        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->input('entity_type'));
        }
        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }
        $query->with('user:id,name,email');
        return $this->success($this->paginate($query, $request, ['action', 'entity_type'], ['id', 'created_at', 'action'], 'id'));
    }

    public function notifications(Request $request)
    {
        $userId = $request->user()->id;
        $query = HrNotification::withoutGlobalScopes()
            ->where('company_id', $this->companyId($request))
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'))
            ->orderByDesc('id');
        return $this->success($query->paginate(min(100, max(1, (int) $request->input('per_page', 20)))));
    }

    public function unreadCount(Request $request)
    {
        $count = HrNotification::withoutGlobalScopes()
            ->where('company_id', $this->companyId($request))
            ->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhereNull('user_id'))
            ->whereNull('read_at')->count();
        return $this->success(['unread' => $count]);
    }

    public function markRead(Request $request, $id)
    {
        $notification = HrNotification::withoutGlobalScopes()
            ->where('company_id', $this->companyId($request))->findOrFail($id);
        if ($notification->user_id !== null && $notification->user_id !== $request->user()->id) {
            return $this->error('Forbidden.', 403);
        }
        $notification->read_at = now();
        $notification->save();
        return $this->success($notification);
    }

    public function markAllRead(Request $request)
    {
        HrNotification::withoutGlobalScopes()
            ->where('company_id', $this->companyId($request))
            ->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhereNull('user_id'))
            ->whereNull('read_at')->update(['read_at' => now()]);
        return $this->success(['updated' => true]);
    }
}
