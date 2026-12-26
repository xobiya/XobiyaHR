<?php

namespace App\Http\Controllers\Api\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrAttachment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmployeeHistory;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrPayslip;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAttachmentService;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrLeaveBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrEmployeeController extends HrController
{
    private const STATUSES = ['onboarding', 'active', 'on_leave', 'suspended', 'offboarding', 'terminated'];
    private const TYPES = ['employee', 'contractor', 'intern', 'trainee'];

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $canViewAll = HrAccess::can($request->user(), 'employee.view');
        $query = HrEmployee::where('company_id', $companyId)
            ->with(['department:id,name', 'jobPosition:id,title', 'manager:id,first_name,last_name']);

        if (! $canViewAll) {
            $query->where('user_id', $request->user()->id);
        } elseif ($request->filled('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }
        if ($request->filled('job_position_id')) {
            $query->where('job_position_id', $request->input('job_position_id'));
        }
        if ($request->filled('employment_status')) {
            $query->where('employment_status', $request->input('employment_status'));
        }
        if ($request->filled('employee_type')) {
            $query->where('employee_type', $request->input('employee_type'));
        }
        $scopedIds = $this->scopedEmployeeIds($request);
        if ($scopedIds !== null && $canViewAll) {
            $query->whereIn('id', $scopedIds ?: [0]);
        }
        $result = $this->paginate($query, $request, ['first_name', 'last_name', 'employee_code', 'work_email', 'phone'], ['id', 'first_name', 'last_name', 'employee_code', 'hire_date', 'employment_status'], 'id');
        $result['data'] = collect($result['data'])->map(function ($e) {
            $arr = is_array($e) ? $e : $e->toArray();
            $arr['full_name'] = trim($arr['first_name'].' '.$arr['last_name']);
            $manager = $arr['manager'] ?? null;
            $arr['manager_name'] = $manager ? trim($manager['first_name'].' '.$manager['last_name']) : null;
            unset($arr['manager']);
            return $arr;
        })->all();
        return $this->success($result);
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'employee_code' => 'nullable|string|max:40',
            'work_email' => 'nullable|email|max:200',
            'personal_email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'emergency_contact_name' => 'nullable|string|max:150',
            'emergency_contact_phone' => 'nullable|string|max:50',
            'emergency_contact_relation' => 'nullable|string|max:60',
            'birth_date' => 'nullable|date',
            'gender' => 'nullable|string|max:20',
            'nationality' => 'nullable|string|max:80',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'work_location' => 'nullable|string|max:150',
            'department_id' => 'nullable|integer',
            'job_position_id' => 'nullable|integer',
            'reports_to_id' => 'nullable|integer',
            'manager_id' => 'nullable|integer',
            'schedule_id' => 'nullable|integer',
            'employment_status' => 'sometimes|in:'.implode(',', self::STATUSES),
            'employee_type' => 'sometimes|in:'.implode(',', self::TYPES),
            'hire_date' => 'nullable|date',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $this->assertRefs($companyId, $data, null);
        if (! empty($data['work_email']) && HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('work_email', $data['work_email'])->exists()) {
            return $this->error('An employee with this work email already exists in the company.', 422);
        }
        if (! empty($data['user_id']) && HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('user_id', $data['user_id'])->exists()) {
            return $this->error('This user is already linked to another employee record.', 422);
        }
        $data['employee_code'] = ! empty($data['employee_code'])
            ? $data['employee_code']
            : $this->generateCode(HrEmployee::class, 'employee_code', 'EMP', $companyId);
        if (HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('employee_code', $data['employee_code'])->exists()) {
            return $this->error('Employee code already exists in the company.', 422);
        }
        $data['company_id'] = $companyId;
        $data['employment_status'] = $data['employment_status'] ?? 'onboarding';
        $data['employee_type'] = $data['employee_type'] ?? 'employee';
        $data['hire_date'] = $data['hire_date'] ?? now()->toDateString();

        $employee = DB::transaction(function () use ($data, $request) {
            $employee = HrEmployee::create($data);
            HrEmployeeHistory::create([
                'company_id' => $employee->company_id,
                'employee_id' => $employee->id,
                'change_type' => 'created',
                'field_name' => 'employment_status',
                'new_value' => $employee->employment_status,
                'effective_date' => $employee->hire_date,
                'changed_by' => $request->user()->id,
                'note' => 'Employee record created',
            ]);
            HrAudit::log('employee_created', 'employee', $employee->id, null, HrAudit::snapshot($employee));
            return $employee;
        });

        return $this->success($employee->load(['department:id,name', 'jobPosition:id,title']), 'Employee created', 201);
    }

    public function show(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($id);
        $this->assertCanAccessEmployee($request, $employee);

        $isSelf = (int) $employee->user_id === (int) $request->user()->id;
        $canSalary = HrAccess::can($request->user(), 'compensation.view') || $isSelf;

        $employee->load([
            'department:id,name', 'jobPosition:id,title', 'manager:id,first_name,last_name,employee_code',
            'schedule', 'documents', 'skills.skill', 'certifications',
            'contracts' => fn ($q) => $q->orderByDesc('date_start'),
        ]);
        $data = $employee->toArray();
        $data['full_name'] = trim($employee->first_name.' '.$employee->last_name);
        if (! $canSalary) {
            $data['contracts'] = collect($data['contracts'] ?? [])->map(function ($c) {
                unset($c['wage']);
                return $c;
            })->all();
        }
        $data['history'] = HrEmployeeHistory::where('company_id', $companyId)
            ->where('employee_id', $employee->id)->orderByDesc('id')->limit(50)->get();
        if (HrAccess::can($request->user(), 'leave.request')) {
            $service = app(HrLeaveBalanceService::class);
            $data['leave_balances'] = \App\Models\Hr\HrLeaveType::where('company_id', $companyId)->where('active', true)
                ->get(['id', 'code', 'name'])->map(fn ($t) => [
                    'leave_type_id' => $t->id, 'code' => $t->code, 'name' => $t->name,
                    'balance_days' => $service->balance($companyId, $employee->id, $t->id),
                ]);
        }
        return $this->success($data);
    }

    public function update(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($id);
        $before = HrAudit::snapshot($employee);
        $data = $request->validate([
            'first_name' => 'sometimes|string|max:100',
            'last_name' => 'sometimes|string|max:100',
            'work_email' => 'nullable|email|max:200',
            'personal_email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'emergency_contact_name' => 'nullable|string|max:150',
            'emergency_contact_phone' => 'nullable|string|max:50',
            'emergency_contact_relation' => 'nullable|string|max:60',
            'birth_date' => 'nullable|date',
            'gender' => 'nullable|string|max:20',
            'nationality' => 'nullable|string|max:80',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'work_location' => 'nullable|string|max:150',
            'department_id' => 'nullable|integer',
            'job_position_id' => 'nullable|integer',
            'reports_to_id' => 'nullable|integer',
            'manager_id' => 'nullable|integer',
            'schedule_id' => 'nullable|integer',
            'employee_type' => 'sometimes|in:'.implode(',', self::TYPES),
            'hire_date' => 'nullable|date',
            'departure_reason' => 'nullable|string|max:200',
        ]);
        $this->assertRefs($companyId, $data, $employee->id);
        if (array_key_exists('work_email', $data) && ! empty($data['work_email']) &&
            HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('work_email', $data['work_email'])->where('id', '!=', $employee->id)->exists()) {
            return $this->error('An employee with this work email already exists in the company.', 422);
        }

        DB::transaction(function () use ($employee, $data, $request, $before) {
            $changes = [];
            foreach ($data as $field => $newValue) {
                $oldValue = $employee->{$field};
                if ((string) $oldValue !== (string) $newValue) {
                    $changes[$field] = [$oldValue, $newValue];
                }
            }
            $employee->update($data);
            foreach ($changes as $field => [$old, $new]) {
                HrEmployeeHistory::create([
                    'company_id' => $employee->company_id,
                    'employee_id' => $employee->id,
                    'change_type' => 'updated',
                    'field_name' => $field,
                    'old_value' => is_scalar($old) ? (string) $old : json_encode($old),
                    'new_value' => is_scalar($new) ? (string) $new : json_encode($new),
                    'effective_date' => now()->toDateString(),
                    'changed_by' => $request->user()->id,
                ]);
            }
            if ($changes) {
                HrAudit::log('employee_updated', 'employee', $employee->id, $before, HrAudit::snapshot($employee));
            }
        });

        return $this->success($employee->fresh(['department:id,name', 'jobPosition:id,title']), 'Employee updated');
    }

    public function transition(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'target_status' => 'required|in:'.implode(',', self::STATUSES),
            'reason' => 'nullable|string|max:500',
            'effective_date' => 'nullable|date',
        ]);
        $from = $employee->employment_status;
        $to = $data['target_status'];
        $allowed = [
            'onboarding' => ['active', 'terminated'],
            'active' => ['on_leave', 'suspended', 'offboarding', 'terminated'],
            'on_leave' => ['active', 'offboarding', 'terminated'],
            'suspended' => ['active', 'offboarding', 'terminated'],
            'offboarding' => ['terminated', 'active'],
            'terminated' => ['onboarding', 'active'],
        ];
        if ($from === $to) {
            return $this->error('Employee is already in this status.', 422);
        }
        if (! in_array($to, $allowed[$from] ?? [], true)) {
            return $this->error("Invalid employee lifecycle transition: {$from} -> {$to}.", 422);
        }
        if ($to === 'active') {
            $hasActiveContract = HrEmploymentContract::where('company_id', $companyId)
                ->where('employee_id', $employee->id)->where('status', 'active')
                ->where('date_start', '<=', now()->toDateString())
                ->where(fn ($q) => $q->whereNull('date_end')->orWhere('date_end', '>=', now()->toDateString()))
                ->exists();
            if (! $hasActiveContract) {
                return $this->error('Employee requires an active employment contract before activation.', 422);
            }
        }
        $before = HrAudit::snapshot($employee);
        DB::transaction(function () use ($employee, $to, $data, $from, $request, $before) {
            $updates = ['employment_status' => $to];
            if (in_array($to, ['offboarding', 'terminated'], true)) {
                $updates['departure_date'] = $employee->departure_date ?: ($data['effective_date'] ?? now()->toDateString());
                if (! empty($data['reason'])) {
                    $updates['departure_reason'] = $data['reason'];
                }
            }
            if ($to === 'active') {
                $updates['departure_date'] = null;
                $updates['departure_reason'] = null;
            }
            $employee->update($updates);
            HrEmployeeHistory::create([
                'company_id' => $employee->company_id,
                'employee_id' => $employee->id,
                'change_type' => 'status_change',
                'field_name' => 'employment_status',
                'old_value' => $from,
                'new_value' => $to,
                'effective_date' => $data['effective_date'] ?? now()->toDateString(),
                'changed_by' => $request->user()->id,
                'note' => $data['reason'] ?? null,
            ]);
            HrAudit::log('employee_status_changed', 'employee', $employee->id, $before, HrAudit::snapshot($employee));
            if ($employee->user_id) {
                HrAudit::notify($employee->company_id, $employee->user_id, 'Employment status updated', "Your employment status changed from {$from} to {$to}.", 'hr', 'employee', $employee->id);
            }
        });

        return $this->success($employee->fresh(), 'Employee status updated');
    }

    public function destroy(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($id);
        if (HrEmploymentContract::where('company_id', $companyId)->where('employee_id', $employee->id)->where('status', 'active')->exists()) {
            return $this->error('Cannot delete an employee with an active contract. Terminate the contract and employee first.', 422);
        }
        if (HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)->where('employee_id', $employee->id)->exists()) {
            return $this->error('Cannot delete an employee with payroll history.', 422);
        }
        HrAudit::log('employee_deleted', 'employee', $employee->id, HrAudit::snapshot($employee));
        $employee->delete();
        return $this->success(['deleted' => true], 'Employee deleted');
    }

    public function documents(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($id);
        $this->assertCanAccessEmployee($request, $employee);
        $docs = HrAttachment::where('company_id', $companyId)->where('employee_id', $employee->id)
            ->orderByDesc('id')->get();
        return $this->success($docs);
    }

    public function uploadDocument(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($id);
        $request->validate([
            'file' => 'required|file|max:5120',
            'category' => 'sometimes|in:document,cv,contract,certificate,other',
            'is_confidential' => 'sometimes|boolean',
        ]);
        try {
            $attachment = app(HrAttachmentService::class)->store(
                $request->file('file'),
                $companyId,
                $request->input('category', 'document'),
                $employee->id,
                $request->boolean('is_confidential'),
                $request->user()->id
            );
        } catch (HrWorkflowException $e) {
            return $this->error($e->getMessage(), 422);
        }
        HrAudit::log('document_uploaded', 'attachment', $attachment->id, null, [
            'employee_id' => $employee->id, 'original_name' => $attachment->original_name, 'category' => $attachment->category,
        ]);
        return $this->success($attachment, 'Document uploaded', 201);
    }

    public function deleteDocument(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $attachment = HrAttachment::where('company_id', $companyId)->findOrFail($id);
        HrAudit::log('document_deleted', 'attachment', $attachment->id, HrAudit::snapshot($attachment));
        app(HrAttachmentService::class)->delete($attachment);
        return $this->success(['deleted' => true], 'Document deleted');
    }

    public function downloadAttachment(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $attachment = HrAttachment::where('company_id', $companyId)->findOrFail($id);
        $user = $request->user();
        $employeeId = $attachment->employee_id;
        $isSelf = $employeeId && HrEmployee::where('company_id', $companyId)
            ->where('id', $employeeId)->where('user_id', $user->id)->exists();
        if ($attachment->category === 'cv') {
            if (! HrAccess::can($user, 'recruitment.manage') && ! $isSelf) {
                HrAudit::log('document_access_denied', 'attachment', $attachment->id);
                return $this->error('Forbidden: recruitment permission required.', 403);
            }
        }
        if ($attachment->category === 'receipt' && ! $isSelf) {
            $canReview = HrAccess::can($user, 'expense.approve')
                || HrAccess::can($user, 'expense.post')
                || HrAccess::can($user, 'payroll.manage');
            if (! $canReview) {
                HrAudit::log('document_access_denied', 'attachment', $attachment->id);
                return $this->error('Forbidden: receipt access denied.', 403);
            }
        }
        if ($attachment->is_confidential && ! $isSelf && ! HrAccess::can($user, 'employee.manage')
            && $attachment->category !== 'cv') {
            HrAudit::log('document_access_denied', 'attachment', $attachment->id);
            return $this->error('Forbidden: confidential document.', 403);
        }
        if ($employeeId && ! $isSelf) {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null && ! in_array($employeeId, $scoped, true)) {
                return $this->error('Forbidden: document belongs to another department.', 403);
            }
            $canOpen = in_array($attachment->category, ['receipt', 'certificate'], true)
                ? (HrAccess::can($user, 'employee.view') || HrAccess::can($user, 'expense.approve')
                    || HrAccess::can($user, 'expense.post') || HrAccess::can($user, 'training.manage'))
                : true;
            if (! $canOpen) {
                return $this->error('Forbidden: document access denied.', 403);
            }
            $this->assertCanAccessEmployee($request, HrEmployee::where('company_id', $companyId)->withTrashed()->findOrFail($employeeId));
        }
        $path = app(HrAttachmentService::class)->path($attachment);
        if (! is_file($path)) {
            return $this->error('File is missing from storage.', 404);
        }
        HrAudit::log('document_downloaded', 'attachment', $attachment->id);
        return response()->download($path, $attachment->original_name, ['Content-Type' => $attachment->mime_type]);
    }

    private function assertCanAccessEmployee(Request $request, HrEmployee $employee): void
    {
        if ((int) $employee->user_id === (int) $request->user()->id) {
            return;
        }
        if (! HrAccess::can($request->user(), 'employee.view')) {
            abort(403, 'Forbidden.');
        }
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($employee->id, $scoped, true)) {
            abort(403, 'Forbidden: employee belongs to another department.');
        }
    }

    private function assertRefs(int $companyId, array &$data, ?int $employeeId): void
    {
        if (! empty($data['department_id'])) {
            \App\Models\Hr\HrDepartment::where('company_id', $companyId)->findOrFail($data['department_id']);
        }
        if (! empty($data['job_position_id'])) {
            \App\Models\Hr\HrJobPosition::where('company_id', $companyId)->findOrFail($data['job_position_id']);
        }
        if (! empty($data['schedule_id'])) {
            \App\Models\Hr\HrWorkSchedule::where('company_id', $companyId)->findOrFail($data['schedule_id']);
        }
        foreach (['reports_to_id', 'manager_id'] as $field) {
            if (empty($data[$field])) {
                continue;
            }
            if ($employeeId && (int) $data[$field] === $employeeId) {
                throw new HrWorkflowException('An employee cannot report to themselves.');
            }
            HrEmployee::where('company_id', $companyId)->findOrFail($data[$field]);
            if ($employeeId) {
                $cursor = HrEmployee::where('company_id', $companyId)->find($data[$field]);
                $seen = [];
                while ($cursor) {
                    if ((int) $cursor->id === $employeeId) {
                        throw new HrWorkflowException('Reporting hierarchy cycle detected.');
                    }
                    if (isset($seen[$cursor->id])) {
                        break;
                    }
                    $seen[$cursor->id] = true;
                    $cursor = $cursor->reports_to_id
                        ? HrEmployee::where('company_id', $companyId)->find($cursor->reports_to_id)
                        : null;
                }
            }
        }
    }
}
