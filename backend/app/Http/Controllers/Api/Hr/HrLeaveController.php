<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrLeaveAllocation;
use App\Models\Hr\HrLeaveLedger;
use App\Models\Hr\HrLeaveRequest;
use App\Models\Hr\HrLeaveType;
use App\Models\Hr\HrPublicHoliday;
use App\Models\Hr\HrWorkSchedule;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrLeaveBalanceService;
use App\Services\Hr\HrStateMachine;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrLeaveController extends HrController
{
    public function __construct(private readonly HrLeaveBalanceService $balances)
    {
    }

    public function leaveTypes(Request $request)
    {
        $query = HrLeaveType::where('company_id', $this->companyId($request));
        if ($request->boolean('active_only')) {
            $query->where('active', true);
        }
        return $this->success($query->orderBy('name')->get());
    }

    public function storeLeaveType(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:120',
            'is_paid' => 'sometimes|boolean',
            'requires_allocation' => 'sometimes|boolean',
            'allow_negative' => 'sometimes|boolean',
            'approval_levels' => 'sometimes|integer|in:1,2',
            'request_unit' => 'sometimes|in:day,hour',
            'include_public_holidays' => 'sometimes|boolean',
            'max_days_per_request' => 'nullable|numeric|min:0',
            'active' => 'sometimes|boolean',
        ]);
        if (HrLeaveType::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('code', $data['code'])->orWhere('name', $data['name']))->exists()) {
            return $this->error('A leave type with this code or name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        $type = HrLeaveType::create($data);
        HrAudit::log('leave_type_created', 'leave_type', $type->id, null, HrAudit::snapshot($type));
        return $this->success($type, 'Leave type created', 201);
    }

    public function updateLeaveType(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $type = HrLeaveType::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'is_paid' => 'sometimes|boolean',
            'requires_allocation' => 'sometimes|boolean',
            'allow_negative' => 'sometimes|boolean',
            'approval_levels' => 'sometimes|integer|in:1,2',
            'request_unit' => 'sometimes|in:day,hour',
            'include_public_holidays' => 'sometimes|boolean',
            'max_days_per_request' => 'nullable|numeric|min:0',
            'active' => 'sometimes|boolean',
        ]);
        $before = HrAudit::snapshot($type);
        $type->update($data);
        HrAudit::log('leave_type_updated', 'leave_type', $type->id, $before, HrAudit::snapshot($type));
        return $this->success($type, 'Leave type updated');
    }

    public function deleteLeaveType(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $type = HrLeaveType::where('company_id', $companyId)->findOrFail($id);
        if (HrLeaveRequest::withoutGlobalScopes()->where('company_id', $companyId)->where('leave_type_id', $type->id)->exists()) {
            return $this->error('Leave type has requests; deactivate it instead of deleting.', 422);
        }
        if (HrLeaveAllocation::withoutGlobalScopes()->where('company_id', $companyId)->where('leave_type_id', $type->id)->exists()
            || HrLeaveLedger::withoutGlobalScopes()->where('company_id', $companyId)->where('leave_type_id', $type->id)->exists()) {
            return $this->error('Leave type has ledger history; deactivate it instead of deleting.', 422);
        }
        $type->delete();
        return $this->success(['deleted' => true], 'Leave type deleted');
    }

    public function allocations(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrLeaveAllocation::where('company_id', $companyId);
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }
        if ($request->filled('leave_type_id')) {
            $query->where('leave_type_id', $request->input('leave_type_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'valid_from', 'status', 'days'], 'id');
        $employees = HrEmployee::where('company_id', $companyId)->get(['id', 'employee_code', 'first_name', 'last_name'])->keyBy('id');
        $types = HrLeaveType::where('company_id', $companyId)->get(['id', 'name', 'code'])->keyBy('id');
        $result['data'] = collect($result['data'])->map(function ($a) use ($employees, $types) {
            $emp = $employees->get($a['employee_id']);
            $a['employee_name'] = $emp ? trim($emp->first_name.' '.$emp->last_name) : null;
            $a['employee_code'] = $emp?->employee_code;
            $a['leave_type_name'] = $types->get($a['leave_type_id'])?->name;
            return $a;
        })->all();
        return $this->success($result);
    }

    public function storeAllocation(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'leave_type_id' => 'required|integer',
            'allocation_type' => 'sometimes|in:set,add,accrual',
            'days' => 'required|numeric|min:0',
            'accrual_rate_per_month' => 'sometimes|numeric|min:0',
            'valid_from' => 'required|date',
            'valid_to' => 'nullable|date|after_or_equal:valid_from',
            'note' => 'nullable|string',
        ]);
        HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        HrLeaveType::where('company_id', $companyId)->findOrFail($data['leave_type_id']);
        $data['company_id'] = $companyId;
        $data['allocation_type'] = $data['allocation_type'] ?? 'add';
        $data['status'] = 'draft';
        $data['created_by'] = $request->user()->id;
        $allocation = HrLeaveAllocation::create($data);
        HrAudit::log('leave_allocation_created', 'leave_allocation', $allocation->id, null, HrAudit::snapshot($allocation));
        return $this->success($allocation, 'Allocation created', 201);
    }

    public function allocationAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $allocation = HrLeaveAllocation::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:approved,rejected', 'note' => 'nullable|string']);
        HrStateMachine::assert('leave_allocation', $allocation->status, $data['target']);
        $before = HrAudit::snapshot($allocation);
        DB::transaction(function () use ($allocation, $data, $request, $before, $companyId) {
            $allocation->status = $data['target'];
            if ($data['target'] === 'approved') {
                $allocation->approved_by = $request->user()->id;
                $allocation->approved_at = now();
                $current = $this->balances->balance($companyId, $allocation->employee_id, $allocation->leave_type_id);
                $delta = $allocation->allocation_type === 'set'
                    ? ((float) $allocation->days - $current)
                    : (float) $allocation->days;
                if (abs($delta) > 0.0001) {
                    $this->balances->apply($companyId, $allocation->employee_id, $allocation->leave_type_id, $delta, 'allocation', 'leave_allocation', $allocation->id, $data['note'] ?? $allocation->note, $request->user()->id);
                }
            }
            $allocation->save();
            HrAudit::log('leave_allocation_reviewed', 'leave_allocation', $allocation->id, $before, HrAudit::snapshot($allocation));
            $employee = HrEmployee::withoutGlobalScopes()->find($allocation->employee_id);
            if ($allocation->status === 'approved' && $employee?->user_id) {
                HrAudit::notify($companyId, $employee->user_id, 'Leave allocation approved', "{$allocation->days} day(s) allocated.", 'leave', 'leave_allocation', $allocation->id);
            }
        });
        return $this->success($allocation->fresh(), 'Allocation reviewed');
    }

    private function resolveEmployee(Request $request, ?int $requestedId = null, bool $allowAny = false): ?HrEmployee
    {
        $companyId = $this->companyId($request);
        if ($allowAny && $requestedId) {
            return HrEmployee::where('company_id', $companyId)->find($requestedId);
        }
        return $this->currentEmployee($request);
    }

    public function requests(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrLeaveRequest::where('company_id', $companyId)->with(['employee:id,employee_code,first_name,last_name,department_id', 'leaveType:id,name,code,request_unit']);
        $canViewAll = HrAccess::can($request->user(), 'leave.manage') || HrAccess::can($request->user(), 'leave.approve');
        if (! $canViewAll) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
        }
        foreach (['employee_id', 'leave_type_id', 'status'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->filled('date_from')) {
            $query->where('date_to', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('date_from', '<=', $request->input('date_to'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'date_from', 'date_to', 'status', 'created_at'], 'id');
        $result['data'] = collect($result['data'])->map(function ($r) {
            $r['employee_name'] = isset($r['employee']) ? trim($r['employee']['first_name'].' '.$r['employee']['last_name']) : null;
            $r['employee_code'] = $r['employee']['employee_code'] ?? null;
            $r['leave_type_name'] = $r['leave_type']['name'] ?? null;
            unset($r['employee'], $r['leave_type']);
            return $r;
        })->all();
        return $this->success($result);
    }

    public function storeRequest(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'nullable|integer',
            'leave_type_id' => 'required|integer',
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'duration_hours' => 'nullable|numeric|min:0.25',
            'reason' => 'nullable|string|max:1000',
        ]);
        $canManage = HrAccess::can($request->user(), 'leave.manage') || HrAccess::can($request->user(), 'leave.approve');
        $employee = $this->resolveEmployee($request, $data['employee_id'] ?? null, $canManage);
        if (! $employee) {
            return $this->error('No employee profile is linked to your user account.', 422);
        }
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($employee->id, $scoped, true)) {
            return $this->error('Forbidden: employee is outside your department.', 403);
        }
        $type = HrLeaveType::where('company_id', $companyId)->findOrFail($data['leave_type_id']);
        if (! $type->active) {
            return $this->error('Leave type is inactive.', 422);
        }
        $from = Carbon::parse($data['date_from'])->startOfDay();
        $to = Carbon::parse($data['date_to'])->startOfDay();
        if ($type->request_unit === 'hour') {
            if ($from->toDateString() !== $to->toDateString()) {
                return $this->error('Hourly leave requests must start and end on the same day.', 422);
            }
            if (empty($data['duration_hours'])) {
                return $this->error('duration_hours is required for hourly leave types.', 422);
            }
            $schedule = $employee->schedule_id ? HrWorkSchedule::withoutGlobalScopes()->find($employee->schedule_id) : null;
            $hoursPerDay = (float) ($schedule?->hours_per_day ?? 8);
            $days = round((float) $data['duration_hours'] / max(0.5, $hoursPerDay), 2);
        } else {
            $days = $this->calculateBusinessDays($companyId, $employee, $type, $from, $to);
            if ($days <= 0) {
                return $this->error('The selected dates contain no working days.', 422);
            }
        }
        if ($type->max_days_per_request !== null && $days > (float) $type->max_days_per_request) {
            return $this->error("This leave type allows a maximum of {$type->max_days_per_request} day(s) per request.", 422);
        }
        $overlap = HrLeaveRequest::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['submitted', 'manager_approved', 'approved'])
            ->where('date_from', '<=', $to->toDateString())
            ->where('date_to', '>=', $from->toDateString())
            ->exists();
        if ($overlap) {
            return $this->error('The employee already has a leave request overlapping these dates.', 422);
        }

        $leave = HrLeaveRequest::create([
            'company_id' => $companyId,
            'employee_id' => $employee->id,
            'leave_type_id' => $type->id,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'duration_days' => $days,
            'status' => 'draft',
            'reason' => $data['reason'] ?? null,
            'created_by' => $request->user()->id,
        ]);
        HrAudit::log('leave_request_created', 'leave_request', $leave->id, null, HrAudit::snapshot($leave));
        return $this->success($leave, 'Leave request created', 201);
    }

    private function calculateBusinessDays(int $companyId, HrEmployee $employee, HrLeaveType $type, Carbon $from, Carbon $to): float
    {
        $schedule = $employee->schedule_id ? HrWorkSchedule::withoutGlobalScopes()->find($employee->schedule_id) : null;
        if (! $schedule) {
            $schedule = HrWorkSchedule::withoutGlobalScopes()->where('company_id', $companyId)->where('is_default', true)->first();
        }
        $workingDays = array_map('intval', $schedule?->working_days ?: [1, 2, 3, 4, 5]);
        $holidays = HrPublicHoliday::withoutGlobalScopes()->where('company_id', $companyId)
            ->whereBetween('holiday_date', [$from->toDateString(), $to->toDateString()])
            ->pluck('holiday_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $days = 0;
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $isWorking = in_array($cursor->isoWeekday(), $workingDays, true);
            $isHoliday = in_array($cursor->toDateString(), $holidays, true);
            if ($isWorking && ($type->include_public_holidays || ! $isHoliday)) {
                $days++;
            }
            $cursor->addDay();
        }
        return (float) $days;
    }

    public function requestAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $leave = HrLeaveRequest::where('company_id', $companyId)->with(['leaveType', 'employee'])->findOrFail($id);
        $data = $request->validate([
            'target' => 'required|in:submitted,manager_approved,approved,rejected,cancelled',
            'note' => 'nullable|string|max:1000',
            'rejection_reason' => 'nullable|string|max:1000',
        ]);
        $target = $data['target'];
        $from = $leave->status;
        HrStateMachine::assert('leave_request', $from, $target);

        $user = $request->user();
        $canManage = HrAccess::can($user, 'leave.manage');
        $canApprove = HrAccess::can($user, 'leave.approve');
        $employee = $this->currentEmployee($request);
        $isOwner = $employee && (int) $employee->id === (int) $leave->employee_id;
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($leave->employee_id, $scoped, true)) {
            return $this->error('Forbidden: leave request belongs to employee outside your scope.', 403);
        }
        if (in_array($target, ['manager_approved', 'approved', 'rejected'], true) && ! ($canApprove || $canManage)) {
            return $this->error('Forbidden: missing leave approval permission.', 403);
        }
        if (in_array($target, ['submitted', 'cancelled'], true) && ! $isOwner && ! $canManage && ! $canApprove) {
            return $this->error('Forbidden: you can only act on your own leave requests.', 403);
        }
        $type = $leave->leaveType;
        if ($target === 'approved' && $type && (int) $type->approval_levels === 2 && $from === 'submitted') {
            return $this->error('This leave type requires manager approval before final approval.', 422);
        }
        if ($target === 'rejected' && empty($data['rejection_reason']) && empty($data['note'])) {
            return $this->error('A rejection reason is required.', 422);
        }

        $before = HrAudit::snapshot($leave);
        DB::transaction(function () use ($leave, $target, $from, $type, $data, $request, $before, $companyId, $user) {
            if ($target === 'approved') {
                $allowNegative = (bool) $type->allow_negative;
                if ($type->requires_allocation) {
                    $this->balances->assertCanConsume($companyId, $leave->employee_id, $leave->leave_type_id, (float) $leave->duration_days, $allowNegative);
                }
                $this->balances->apply(
                    $companyId,
                    $leave->employee_id,
                    $leave->leave_type_id,
                    -(float) $leave->duration_days,
                    'request_deduction',
                    'leave_request',
                    $leave->id,
                    $data['note'] ?? null,
                    $user->id
                );
                $leave->final_reviewer_id = $user->id;
                $leave->approved_at = now();
            }
            if ($target === 'manager_approved') {
                $leave->manager_reviewer_id = $user->id;
                $leave->manager_approved_at = now();
            }
            if ($target === 'rejected') {
                $leave->rejection_reason = $data['rejection_reason'] ?? $data['note'] ?? null;
                if (! $leave->final_reviewer_id) {
                    $leave->final_reviewer_id = $user->id;
                }
            }
            if ($target === 'cancelled' && $from === 'approved') {
                $this->balances->apply(
                    $companyId,
                    $leave->employee_id,
                    $leave->leave_type_id,
                    (float) $leave->duration_days,
                    'request_restore',
                    'leave_request',
                    $leave->id,
                    $data['note'] ?? 'Cancelled approved leave',
                    $user->id
                );
            }
            $leave->status = $target;
            $leave->save();
            HrAudit::log('leave_request_'.$target, 'leave_request', $leave->id, $before, HrAudit::snapshot($leave));

            $recipientUserId = null;
            if (in_array($target, ['approved', 'rejected', 'manager_approved'], true)) {
                $recipientUserId = HrEmployee::withoutGlobalScopes()->where('id', $leave->employee_id)->value('user_id');
            }
            if ($recipientUserId) {
                HrAudit::notify($companyId, $recipientUserId, 'Leave request '.$target, "Request #{$leave->id} ({$leave->date_from} to {$leave->date_to}) is now {$target}.", 'leave', 'leave_request', $leave->id);
            }
        });

        return $this->success($leave->fresh(['leaveType', 'employee']), 'Leave request updated');
    }

    public function balances(Request $request)
    {
        $companyId = $this->companyId($request);
        $canSeeOthers = HrAccess::can($request->user(), 'leave.manage') || HrAccess::can($request->user(), 'leave.approve');
        $employee = $this->resolveEmployee($request, $request->input('employee_id') ? (int) $request->input('employee_id') : null, $canSeeOthers);
        if (! $employee) {
            return $this->error('No employee profile is linked to your user account.', 422);
        }
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($employee->id, $scoped, true)) {
            return $this->error('Forbidden: employee is outside your department.', 403);
        }
        $types = HrLeaveType::where('company_id', $companyId)->orderBy('name')->get();
        $rows = $types->map(function ($t) use ($companyId, $employee) {
            $ledger = HrLeaveLedger::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('employee_id', $employee->id)->where('leave_type_id', $t->id);
            $balance = (float) (clone $ledger)->sum('delta_days');
            $used = (float) (clone $ledger)->where('delta_days', '<', 0)->sum('delta_days');
            return [
                'leave_type_id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'is_paid' => (bool) $t->is_paid,
                'requires_allocation' => (bool) $t->requires_allocation,
                'allow_negative' => (bool) $t->allow_negative,
                'approval_levels' => (int) $t->approval_levels,
                'request_unit' => $t->request_unit,
                'balance_days' => round($balance, 2),
                'taken_days' => round(abs($used), 2),
            ];
        });
        return $this->success([
            'employee_id' => $employee->id,
            'employee_name' => trim($employee->first_name.' '.$employee->last_name),
            'balances' => $rows,
        ]);
    }

    public function ledger(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrLeaveLedger::where('company_id', $companyId);
        $canSeeOthers = HrAccess::can($request->user(), 'leave.manage') || HrAccess::can($request->user(), 'leave.approve');
        if (! $canSeeOthers) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } elseif ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }
        if ($request->filled('leave_type_id')) {
            $query->where('leave_type_id', $request->input('leave_type_id'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'created_at', 'delta_days'], 'id');
        $employees = HrEmployee::where('company_id', $companyId)->get(['id', 'employee_code', 'first_name', 'last_name'])->keyBy('id');
        $types = HrLeaveType::where('company_id', $companyId)->get(['id', 'name'])->keyBy('id');
        $result['data'] = collect($result['data'])->map(function ($l) use ($employees, $types) {
            $emp = $employees->get($l['employee_id']);
            $l['employee_name'] = $emp ? trim($emp->first_name.' '.$emp->last_name) : null;
            $l['leave_type_name'] = $types->get($l['leave_type_id'])?->name;
            return $l;
        })->all();
        return $this->success($result);
    }

    public function calendar(Request $request)
    {
        $companyId = $this->companyId($request);
        $from = $request->input('date_from', now()->startOfMonth()->toDateString());
        $to = $request->input('date_to', now()->endOfMonth()->toDateString());
        $query = HrLeaveRequest::where('company_id', $companyId)
            ->whereIn('status', ['submitted', 'manager_approved', 'approved'])
            ->where('date_from', '<=', $to)->where('date_to', '>=', $from);
        $canSeeAll = HrAccess::can($request->user(), 'leave.manage') || HrAccess::can($request->user(), 'leave.approve');
        if (! $canSeeAll) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
        }
        $requests = $query->with(['employee:id,first_name,last_name,employee_code', 'leaveType:id,name'])->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'employee_id' => $r->employee_id,
                'employee_name' => $r->employee ? trim($r->employee->first_name.' '.$r->employee->last_name) : null,
                'leave_type' => $r->leaveType?->name,
                'date_from' => $r->date_from?->toDateString(),
                'date_to' => $r->date_to?->toDateString(),
                'duration_days' => (float) $r->duration_days,
                'status' => $r->status,
            ]);
        return $this->success(['date_from' => $from, 'date_to' => $to, 'entries' => $requests]);
    }
}
