<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrContractType;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmployeeHistory;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrWorkSchedule;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrContractController extends HrController
{
    public function types(Request $request)
    {
        $query = HrContractType::where('company_id', $this->companyId($request));
        if ($request->boolean('active_only')) {
            $query->where('active', true);
        }
        return $this->success($query->orderBy('name')->get());
    }

    public function storeType(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:30',
            'name' => 'required|string|max:120',
            'is_default' => 'sometimes|boolean',
            'description' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);
        if (HrContractType::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('code', $data['code'])->orWhere('name', $data['name']))->exists()) {
            return $this->error('A contract type with this code or name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        if (! empty($data['is_default'])) {
            HrContractType::withoutGlobalScopes()->where('company_id', $companyId)->update(['is_default' => false]);
        }
        $type = HrContractType::create($data);
        HrAudit::log('contract_type_created', 'contract_type', $type->id, null, HrAudit::snapshot($type));
        return $this->success($type, 'Contract type created', 201);
    }

    public function updateType(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $type = HrContractType::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'is_default' => 'sometimes|boolean',
            'description' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);
        if (! empty($data['is_default'])) {
            HrContractType::withoutGlobalScopes()->where('company_id', $companyId)->where('id', '!=', $type->id)->update(['is_default' => false]);
        }
        $before = HrAudit::snapshot($type);
        $type->update($data);
        HrAudit::log('contract_type_updated', 'contract_type', $type->id, $before, HrAudit::snapshot($type));
        return $this->success($type, 'Contract type updated');
    }

    public function deleteType(Request $request, $id)
    {
        $type = HrContractType::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrEmploymentContract::withoutGlobalScopes()->where('contract_type_id', $type->id)->exists()) {
            return $this->error('Contract type is in use; deactivate it instead of deleting.', 422);
        }
        $type->delete();
        return $this->success(['deleted' => true], 'Contract type deleted');
    }

    private function authorizeView(Request $request, HrEmploymentContract $contract): void
    {
        $employee = HrEmployee::withoutGlobalScopes()->find($contract->employee_id);
        $isOwn = $employee && (int) $employee->user_id === (int) $request->user()->id;
        if ($isOwn) {
            return;
        }
        if (! HrAccess::can($request->user(), 'contract.manage') && ! HrAccess::can($request->user(), 'employee.view')) {
            abort(403, 'Forbidden: you can only view your own contract.');
        }
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($contract->employee_id, $scoped, true)) {
            abort(403, 'Forbidden: contract belongs to employee outside your department.');
        }
    }

    private function stripSalary(array $contract): array
    {
        unset($contract['wage']);
        return $contract;
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrEmploymentContract::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id,department_id', 'contractType:id,name,code']);
        $canViewAll = HrAccess::can($request->user(), 'contract.manage') || HrAccess::can($request->user(), 'employee.view');
        if (! $canViewAll) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->boolean('expiring')) {
            $query->where('status', 'active')->whereNotNull('date_end')
                ->whereBetween('date_end', [now()->toDateString(), now()->addDays(30)->toDateString()]);
        }
        if ($request->filled('contract_type_id')) {
            $query->where('contract_type_id', $request->input('contract_type_id'));
        }
        $result = $this->paginate($query, $request, ['code'], ['id', 'code', 'date_start', 'date_end', 'status', 'wage'], 'id');
        $canSalaryAll = HrAccess::can($request->user(), 'compensation.view');
        $result['data'] = collect($result['data'])->map(function ($c) use ($canSalaryAll, $request) {
            $employee = $c['employee'] ?? null;
            $c['employee_name'] = $employee ? trim($employee['first_name'].' '.$employee['last_name']) : null;
            $c['employee_code'] = $employee['employee_code'] ?? null;
            $c['contract_type_name'] = $c['contract_type']['name'] ?? null;
            $isOwn = $employee && (int) ($employee['user_id'] ?? 0) === (int) $request->user()->id;
            if (! $canSalaryAll && ! $isOwn) {
                unset($c['wage']);
            }
            unset($c['employee'], $c['contract_type']);
            return $c;
        })->all();
        return $this->success($result);
    }

    public function show(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $contract = HrEmploymentContract::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id', 'contractType:id,name,code'])
            ->findOrFail($id);
        $this->authorizeView($request, $contract);
        $data = $contract->toArray();
        $isOwn = isset($data['employee']) && (int) ($data['employee']['user_id'] ?? 0) === (int) $request->user()->id;
        if (! HrAccess::can($request->user(), 'compensation.view') && ! $isOwn) {
            unset($data['wage']);
        }
        return $this->success($data);
    }

    private function overlaps(int $companyId, int $employeeId, string $start, ?string $end, ?int $excludeId): bool
    {
        $query = HrEmploymentContract::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('employee_id', $employeeId)->whereIn('status', ['active', 'renewed']);
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }
        $query->where('date_start', '<=', $end ?? '9999-12-31')
            ->where(function ($q) use ($start) {
                $q->whereNull('date_end')->orWhere('date_end', '>=', $start);
            });
        return $query->exists();
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'contract_type_id' => 'nullable|integer',
            'code' => 'nullable|string|max:50',
            'date_start' => 'required|date',
            'date_end' => 'nullable|date|after_or_equal:date_start',
            'trial_date_end' => 'nullable|date|after_or_equal:date_start',
            'wage' => 'required|numeric|min:0',
            'currency_code' => 'sometimes|string|max:10',
            'schedule_id' => 'nullable|integer',
            'status' => 'sometimes|in:draft,active',
            'notes' => 'nullable|string',
        ]);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        if (! empty($data['contract_type_id'])) {
            HrContractType::where('company_id', $companyId)->findOrFail($data['contract_type_id']);
        }
        if (! empty($data['schedule_id'])) {
            HrWorkSchedule::where('company_id', $companyId)->findOrFail($data['schedule_id']);
        }
        $status = $data['status'] ?? 'draft';
        if ($this->overlaps($companyId, $employee->id, $data['date_start'], $data['date_end'] ?? null, null)) {
            return $this->error('The employee already has an active or overlapping contract for these dates.', 422);
        }
        $data['company_id'] = $companyId;
        $data['contract_type_id'] = $data['contract_type_id']
            ?? HrContractType::where('company_id', $companyId)->where('is_default', true)->value('id');
        $data['code'] = ! empty($data['code']) ? $data['code'] : $this->generateCode(HrEmploymentContract::class, 'code', 'CNT', $companyId);
        if (HrEmploymentContract::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $data['code'])->exists()) {
            return $this->error('Contract code already exists.', 422);
        }
        $data['currency_code'] = $data['currency_code'] ?? 'ETB';
        $data['status'] = $status;
        $data['created_by'] = $request->user()->id;

        $contract = DB::transaction(function () use ($data, $employee, $request, $companyId) {
            $contract = HrEmploymentContract::create($data);
            if ($contract->status === 'active' && $employee->employment_status === 'onboarding') {
                $employee->update(['employment_status' => 'active']);
                HrEmployeeHistory::create([
                    'company_id' => $companyId, 'employee_id' => $employee->id,
                    'change_type' => 'status_change', 'field_name' => 'employment_status',
                    'old_value' => 'onboarding', 'new_value' => 'active',
                    'effective_date' => now()->toDateString(), 'changed_by' => $request->user()->id,
                    'note' => 'Automatically activated by contract '.$contract->code,
                ]);
            }
            HrAudit::log('contract_created', 'employment_contract', $contract->id, null, HrAudit::snapshot($contract));
            return $contract;
        });
        return $this->success($contract, 'Contract created', 201);
    }

    public function update(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $contract = HrEmploymentContract::where('company_id', $companyId)->findOrFail($id);
        if (! in_array($contract->status, ['draft', 'active'], true)) {
            return $this->error('Only draft or active contracts can be edited.', 422);
        }
        $data = $request->validate([
            'contract_type_id' => 'nullable|integer',
            'date_start' => 'sometimes|date',
            'date_end' => 'nullable|date|after_or_equal:date_start',
            'trial_date_end' => 'nullable|date',
            'wage' => 'sometimes|numeric|min:0',
            'currency_code' => 'sometimes|string|max:10',
            'schedule_id' => 'nullable|integer',
            'notes' => 'nullable|string',
        ]);
        $newStart = $data['date_start'] ?? $contract->date_start?->toDateString();
        $newEnd = array_key_exists('date_end', $data) ? $data['date_end'] : $contract->date_end?->toDateString();
        if ($newEnd && $newStart && $newEnd < $newStart) {
            return $this->error('Contract end date must be on or after the start date.', 422);
        }
        if (! empty($data['contract_type_id'])) {
            HrContractType::where('company_id', $companyId)->findOrFail($data['contract_type_id']);
        }
        if (! empty($data['schedule_id'])) {
            HrWorkSchedule::where('company_id', $companyId)->findOrFail($data['schedule_id']);
        }
        if ($this->overlaps($companyId, $contract->employee_id, $newStart, $newEnd, $contract->id)) {
            return $this->error('The updated dates overlap another active contract for this employee.', 422);
        }
        $before = HrAudit::snapshot($contract);
        $contract->update($data);
        HrAudit::log('contract_updated', 'employment_contract', $contract->id, $before, HrAudit::snapshot($contract));
        return $this->success($contract->fresh(), 'Contract updated');
    }

    public function destroy(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $contract = HrEmploymentContract::where('company_id', $companyId)->findOrFail($id);
        if (! in_array($contract->status, ['draft', 'terminated', 'expired'], true)) {
            return $this->error('Only draft, terminated or expired contracts can be deleted.', 422);
        }
        HrAudit::log('contract_deleted', 'employment_contract', $contract->id, HrAudit::snapshot($contract));
        $contract->delete();
        return $this->success(['deleted' => true], 'Contract deleted');
    }

    public function action(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $contract = HrEmploymentContract::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:active,expired,terminated', 'notes' => 'nullable|string']);
        if ($data['target'] === 'renewed') {
            return $this->error('Use the renew endpoint to renew a contract.', 422);
        }
        HrStateMachine::assert('contract', $contract->status, $data['target']);
        if ($data['target'] === 'active') {
            if ($this->overlaps($companyId, $contract->employee_id, $contract->date_start->toDateString(), $contract->date_end?->toDateString(), $contract->id)) {
                return $this->error('Another active contract overlaps these dates for the employee.', 422);
            }
        }
        $before = HrAudit::snapshot($contract);
        DB::transaction(function () use ($contract, $data, $request, $before, $companyId) {
            $contract->status = $data['target'];
            if (! empty($data['notes'])) {
                $contract->notes = $data['notes'];
            }
            $contract->save();
            if ($data['target'] === 'active') {
                $employee = HrEmployee::withoutGlobalScopes()->find($contract->employee_id);
                if ($employee && $employee->employment_status === 'onboarding') {
                    $employee->update(['employment_status' => 'active']);
                    HrEmployeeHistory::create([
                        'company_id' => $companyId, 'employee_id' => $employee->id,
                        'change_type' => 'status_change', 'field_name' => 'employment_status',
                        'old_value' => 'onboarding', 'new_value' => 'active',
                        'effective_date' => now()->toDateString(), 'changed_by' => $request->user()->id,
                        'note' => 'Activated with contract '.$contract->code,
                    ]);
                }
            }
            HrAudit::log('contract_'.$data['target'], 'employment_contract', $contract->id, $before, HrAudit::snapshot($contract));
            $employee = HrEmployee::withoutGlobalScopes()->find($contract->employee_id);
            if ($employee?->user_id) {
                HrAudit::notify($companyId, $employee->user_id, 'Contract status updated', "Contract {$contract->code} is now {$contract->status}.", 'contract', 'employment_contract', $contract->id);
            }
        });
        return $this->success($contract->fresh(), 'Contract updated');
    }

    public function renew(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $old = HrEmploymentContract::where('company_id', $companyId)->findOrFail($id);
        if (! in_array($old->status, ['active', 'expired'], true)) {
            return $this->error('Only active or expired contracts can be renewed.', 422);
        }
        $data = $request->validate([
            'date_start' => 'required|date',
            'date_end' => 'nullable|date|after_or_equal:date_start',
            'trial_date_end' => 'nullable|date|after_or_equal:date_start',
            'wage' => 'sometimes|numeric|min:0',
            'contract_type_id' => 'nullable|integer',
            'schedule_id' => 'nullable|integer',
            'notes' => 'nullable|string',
        ]);
        if ($data['date_start'] <= $old->date_start->toDateString()) {
            return $this->error('Renewal start date must be after the original contract start date.', 422);
        }
        if (! empty($data['contract_type_id'])) {
            HrContractType::where('company_id', $companyId)->findOrFail($data['contract_type_id']);
        }
        if (! empty($data['schedule_id'])) {
            HrWorkSchedule::where('company_id', $companyId)->findOrFail($data['schedule_id']);
        }
        if ($this->overlaps($companyId, $old->employee_id, $data['date_start'], $data['date_end'] ?? null, $old->id)) {
            return $this->error('Renewal dates overlap another active contract for this employee.', 422);
        }
        HrStateMachine::assert('contract', $old->status, 'renewed');

        $new = DB::transaction(function () use ($old, $data, $companyId, $request) {
            $before = HrAudit::snapshot($old);
            $old->status = 'renewed';
            $old->save();
            HrAudit::log('contract_renewed', 'employment_contract', $old->id, $before, HrAudit::snapshot($old));

            $contract = HrEmploymentContract::create([
                'company_id' => $companyId,
                'employee_id' => $old->employee_id,
                'contract_type_id' => $data['contract_type_id'] ?? $old->contract_type_id,
                'code' => $this->generateCode(HrEmploymentContract::class, 'code', 'CNT', $companyId),
                'date_start' => $data['date_start'],
                'date_end' => $data['date_end'] ?? null,
                'trial_date_end' => $data['trial_date_end'] ?? null,
                'wage' => round((float) ($data['wage'] ?? $old->wage), 2),
                'currency_code' => $old->currency_code,
                'schedule_id' => $data['schedule_id'] ?? $old->schedule_id,
                'status' => 'active',
                'renewed_from_id' => $old->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            HrAudit::log('contract_created', 'employment_contract', $contract->id, null, HrAudit::snapshot($contract));
            return $contract;
        });
        return $this->success($new, 'Contract renewed', 201);
    }
}
