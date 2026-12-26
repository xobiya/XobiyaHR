<?php

namespace App\Http\Controllers\Api\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrPayslip;
use App\Models\Hr\HrPayrollBatch;
use App\Models\Hr\HrPayrollPeriod;
use App\Models\Hr\HrSalaryComponent;
use App\Models\Hr\HrSalaryStructure;
use App\Models\Hr\HrStatutoryRule;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAccountingBridge;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrPayrollCalculator;
use App\Services\Hr\HrStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrPayrollController extends HrController
{
    public function __construct(
        private readonly HrPayrollCalculator $calculator,
        private readonly HrAccountingBridge $bridge
    ) {
    }

    // ---- Salary structures ----
    public function structures(Request $request)
    {
        $companyId = $this->companyId($request);
        $structures = HrSalaryStructure::where('company_id', $companyId)->orderByDesc('is_default')->orderBy('name')->get()
            ->map(function ($s) use ($companyId) {
                $arr = $s->toArray();
                $arr['components_count'] = HrSalaryComponent::withoutGlobalScopes()->where('company_id', $companyId)->where('structure_id', $s->id)->count();
                return $arr;
            });
        return $this->success($structures);
    }

    public function storeStructure(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:40',
            'name' => 'required|string|max:120',
            'is_default' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'description' => 'nullable|string',
        ]);
        if (HrSalaryStructure::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('code', $data['code'])->orWhere('name', $data['name']))->exists()) {
            return $this->error('A salary structure with this code or name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        if (! empty($data['is_default'])) {
            HrSalaryStructure::withoutGlobalScopes()->where('company_id', $companyId)->update(['is_default' => false]);
        }
        $structure = HrSalaryStructure::create($data);
        HrAudit::log('salary_structure_created', 'salary_structure', $structure->id, null, HrAudit::snapshot($structure));
        return $this->success($structure, 'Salary structure created', 201);
    }

    public function updateStructure(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $structure = HrSalaryStructure::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'is_default' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'description' => 'nullable|string',
        ]);
        if (! empty($data['is_default'])) {
            HrSalaryStructure::withoutGlobalScopes()->where('company_id', $companyId)->where('id', '!=', $structure->id)->update(['is_default' => false]);
        }
        $before = HrAudit::snapshot($structure);
        $structure->update($data);
        HrAudit::log('salary_structure_updated', 'salary_structure', $structure->id, $before, HrAudit::snapshot($structure));
        return $this->success($structure, 'Salary structure updated');
    }

    public function deleteStructure(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $structure = HrSalaryStructure::where('company_id', $companyId)->findOrFail($id);
        if (HrPayrollBatch::withoutGlobalScopes()->where('structure_id', $structure->id)->exists()) {
            return $this->error('Salary structure is referenced by payroll batches.', 422);
        }
        HrSalaryComponent::withoutGlobalScopes()->where('structure_id', $structure->id)->delete();
        $structure->delete();
        return $this->success(['deleted' => true], 'Salary structure deleted');
    }

    // ---- Salary components ----
    public function components(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrSalaryComponent::where('company_id', $companyId);
        if ($request->filled('structure_id')) {
            $query->where('structure_id', $request->input('structure_id'));
        }
        return $this->success($query->orderBy('structure_id')->orderBy('id')->get());
    }

    private function validateComponent(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';
        return $request->validate([
            'structure_id' => $partial ? 'sometimes|integer' : 'required|integer',
            'code' => $partial ? 'sometimes|string|max:40' : 'required|string|max:40',
            'name' => $partial ? 'sometimes|string|max:120' : 'required|string|max:120',
            'kind' => $partial ? 'sometimes|in:earning,deduction,employer_cost' : 'required|in:earning,deduction,employer_cost',
            'computation_type' => 'sometimes|in:fixed,percent',
            'amount' => 'sometimes|numeric|min:0',
            'percent' => 'sometimes|numeric|min:0|max:100',
            'formula_input' => 'sometimes|in:basic,gross,worked_hours,approved_overtime_hours',
            'is_statutory' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
        ]);
    }

    public function storeComponent(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $this->validateComponent($request);
        HrSalaryStructure::where('company_id', $companyId)->findOrFail($data['structure_id']);
        if (HrSalaryComponent::withoutGlobalScopes()->where('company_id', $companyId)->where('structure_id', $data['structure_id'])->where('code', $data['code'])->exists()) {
            return $this->error('A component with this code already exists in the structure.', 422);
        }
        $data['company_id'] = $companyId;
        $component = HrSalaryComponent::create($data);
        HrAudit::log('salary_component_created', 'salary_component', $component->id, null, HrAudit::snapshot($component));
        return $this->success($component, 'Salary component created', 201);
    }

    public function updateComponent(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $component = HrSalaryComponent::where('company_id', $companyId)->findOrFail($id);
        $data = $this->validateComponent($request, true);
        unset($data['structure_id'], $data['code']);
        $before = HrAudit::snapshot($component);
        $component->update($data);
        HrAudit::log('salary_component_updated', 'salary_component', $component->id, $before, HrAudit::snapshot($component));
        return $this->success($component, 'Salary component updated');
    }

    public function deleteComponent(Request $request, $id)
    {
        $component = HrSalaryComponent::where('company_id', $this->companyId($request))->findOrFail($id);
        $component->delete();
        return $this->success(['deleted' => true], 'Salary component deleted');
    }

    // ---- Statutory rules ----
    public function statutoryRules(Request $request)
    {
        return $this->success(HrStatutoryRule::where('company_id', $this->companyId($request))->orderBy('name')->get());
    }

    public function storeStatutoryRule(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'code' => 'required|string|max:40',
            'name' => 'required|string|max:150',
            'kind' => 'sometimes|in:deduction,employer_contribution',
            'rate_percent' => 'sometimes|numeric|min:0|max:100',
            'fixed_amount' => 'sometimes|numeric|min:0',
            'basis' => 'sometimes|in:gross,basic,taxable',
            'effective_from' => 'nullable|date',
            'requires_verification' => 'sometimes|boolean',
            'legal_reference' => 'nullable|string|max:255',
            'active' => 'sometimes|boolean',
        ]);
        if (HrStatutoryRule::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $data['code'])->exists()) {
            return $this->error('A statutory rule with this code already exists.', 422);
        }
        $data['company_id'] = $companyId;
        $data['rate_percent'] = $data['rate_percent'] ?? 0;
        $data['fixed_amount'] = $data['fixed_amount'] ?? 0;
        $data['requires_verification'] = $data['requires_verification'] ?? true;
        $rule = HrStatutoryRule::create($data);
        HrAudit::log('statutory_rule_created', 'statutory_rule', $rule->id, null, HrAudit::snapshot($rule));
        return $this->success($rule, 'Statutory rule created', 201);
    }

    public function updateStatutoryRule(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $rule = HrStatutoryRule::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:150',
            'kind' => 'sometimes|in:deduction,employer_contribution',
            'rate_percent' => 'sometimes|numeric|min:0|max:100',
            'fixed_amount' => 'sometimes|numeric|min:0',
            'basis' => 'sometimes|in:gross,basic,taxable',
            'effective_from' => 'nullable|date',
            'requires_verification' => 'sometimes|boolean',
            'legal_reference' => 'nullable|string|max:255',
            'active' => 'sometimes|boolean',
        ]);
        $before = HrAudit::snapshot($rule);
        $rule->update($data);
        HrAudit::log('statutory_rule_updated', 'statutory_rule', $rule->id, $before, HrAudit::snapshot($rule));
        return $this->success($rule, 'Statutory rule updated');
    }

    public function deleteStatutoryRule(Request $request, $id)
    {
        $rule = HrStatutoryRule::where('company_id', $this->companyId($request))->findOrFail($id);
        $rule->delete();
        return $this->success(['deleted' => true], 'Statutory rule deleted');
    }

    // ---- Payroll periods ----
    public function periods(Request $request)
    {
        $companyId = $this->companyId($request);
        $periods = HrPayrollPeriod::where('company_id', $companyId)->orderByDesc('date_start')->get()
            ->map(function ($p) use ($companyId) {
                $arr = $p->toArray();
                $arr['payslips_count'] = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)->where('period_id', $p->id)->count();
                return $arr;
            });
        return $this->success($periods);
    }

    public function storePeriod(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'period_type' => 'sometimes|in:month,biweekly,weekly',
            'date_start' => 'required|date',
            'date_end' => 'required|date|after_or_equal:date_start',
        ]);
        if (HrPayrollPeriod::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('A payroll period with this name already exists.', 422);
        }
        $overlap = HrPayrollPeriod::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('date_start', '<=', $data['date_end'])->where('date_end', '>=', $data['date_start'])->exists();
        if ($overlap) {
            return $this->error('The payroll period overlaps an existing period.', 422);
        }
        $data['company_id'] = $companyId;
        $data['period_type'] = $data['period_type'] ?? 'month';
        $data['status'] = 'draft';
        $data['created_by'] = $request->user()->id;
        $period = HrPayrollPeriod::create($data);
        HrAudit::log('payroll_period_created', 'payroll_period', $period->id, null, HrAudit::snapshot($period));
        return $this->success($period, 'Payroll period created', 201);
    }

    public function updatePeriod(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($id);
        if ($period->status !== 'draft') {
            return $this->error('Only draft periods can be edited.', 422);
        }
        $data = $request->validate([
            'name' => 'sometimes|string|max:80',
            'period_type' => 'sometimes|in:month,biweekly,weekly',
            'date_start' => 'sometimes|date',
            'date_end' => 'sometimes|date|after_or_equal:date_start',
        ]);
        $before = HrAudit::snapshot($period);
        $period->update($data);
        HrAudit::log('payroll_period_updated', 'payroll_period', $period->id, $before, HrAudit::snapshot($period));
        return $this->success($period, 'Payroll period updated');
    }

    public function deletePeriod(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($id);
        if ($period->status !== 'draft') {
            return $this->error('Only draft periods can be deleted.', 422);
        }
        if (HrPayslip::withoutGlobalScopes()->where('period_id', $period->id)->exists()
            || HrPayrollBatch::withoutGlobalScopes()->where('period_id', $period->id)->exists()) {
            return $this->error('Period has payslips or batches; delete them first.', 422);
        }
        $period->delete();
        return $this->success(['deleted' => true], 'Payroll period deleted');
    }

    public function periodAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:open,locked,posted']);
        $target = $data['target'];
        HrStateMachine::assert('payroll_period', $period->status, $target);
        $before = HrAudit::snapshot($period);

        DB::transaction(function () use ($period, $target, $request, $companyId, $before) {
            $payslips = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)->where('period_id', $period->id)->get();
            if ($target === 'locked') {
                if ($payslips->whereIn('status', ['draft', 'validated'])->count() > 0) {
                    throw new HrWorkflowException('Validate/approve or cancel all payslips before locking the period.');
                }
            }
            if ($target === 'posted') {
                if ($payslips->whereIn('status', ['draft', 'validated'])->count() > 0) {
                    throw new HrWorkflowException('Approve or cancel all payslips before posting the period.');
                }
                foreach ($payslips->where('status', 'approved') as $payslip) {
                    $this->bridge->postPayroll($payslip);
                    $payslip->status = 'posted';
                    $payslip->posted_at = now();
                    $payslip->save();
                    HrAudit::log('payslip_posted', 'payslip', $payslip->id, ['status' => 'approved'], ['status' => 'posted']);
                }
            }
            $period->status = $target;
            $period->save();
            HrAudit::log('payroll_period_'.$target, 'payroll_period', $period->id, $before, HrAudit::snapshot($period));
        });
        return $this->success($period->fresh(), 'Payroll period updated');
    }

    // ---- Batches ----
    public function batches(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrPayrollBatch::where('company_id', $companyId);
        if ($request->filled('period_id')) {
            $query->where('period_id', $request->input('period_id'));
        }
        $result = $this->paginate($query, $request, ['name'], ['id', 'name', 'status'], 'id');
        $periods = HrPayrollPeriod::where('company_id', $companyId)->get()->keyBy('id');
        $structures = HrSalaryStructure::where('company_id', $companyId)->get()->keyBy('id');
        $result['data'] = collect($result['data'])->map(function ($b) use ($companyId, $periods, $structures) {
            $b['period_name'] = $periods->get($b['period_id'])?->name;
            $b['structure_name'] = $structures->get($b['structure_id'])?->name;
            $b['payslips_count'] = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)->where('batch_id', $b['id'])->count();
            return $b;
        })->all();
        return $this->success($result);
    }

    public function storeBatch(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'period_id' => 'required|integer',
            'structure_id' => 'nullable|integer',
            'name' => 'required|string|max:120',
        ]);
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($data['period_id']);
        if (in_array($period->status, ['locked', 'posted'], true)) {
            return $this->error('Cannot create a batch for a locked or posted period.', 422);
        }
        if (! empty($data['structure_id'])) {
            HrSalaryStructure::where('company_id', $companyId)->findOrFail($data['structure_id']);
        }
        $data['company_id'] = $companyId;
        $data['status'] = 'draft';
        $data['created_by'] = $request->user()->id;
        $batch = HrPayrollBatch::create($data);
        HrAudit::log('payroll_batch_created', 'payroll_batch', $batch->id, null, HrAudit::snapshot($batch));
        return $this->success($batch, 'Payroll batch created', 201);
    }

    public function calculateBatch(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $batch = HrPayrollBatch::where('company_id', $companyId)->findOrFail($id);
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($batch->period_id);
        if (in_array($period->status, ['locked', 'posted'], true)) {
            return $this->error('Cannot calculate payroll for a locked or posted period.', 422);
        }
        $contracts = HrEmploymentContract::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->where('date_start', '<=', $period->date_end->toDateString())
            ->where(fn ($q) => $q->whereNull('date_end')->orWhere('date_end', '>=', $period->date_start->toDateString()))
            ->orderBy('id')->get()
            ->unique('employee_id');
        if ($contracts->isEmpty()) {
            return $this->error('No active employment contracts cover this payroll period.', 422);
        }

        $result = DB::transaction(function () use ($contracts, $companyId, $period, $batch, $request) {
            $payslips = [];
            $skipped = [];
            foreach ($contracts as $contract) {
                $payslip = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)
                    ->where('period_id', $period->id)->where('employee_id', $contract->employee_id)->first();
                if ($payslip && $payslip->status !== 'draft') {
                    $skipped[] = $payslip->id;
                    continue;
                }
                if (! $payslip) {
                    $payslip = HrPayslip::create([
                        'company_id' => $companyId,
                        'period_id' => $period->id,
                        'batch_id' => $batch->id,
                        'employee_id' => $contract->employee_id,
                        'contract_id' => $contract->id,
                        'currency_code' => $contract->currency_code ?? 'ETB',
                        'status' => 'draft',
                    ]);
                } elseif ($payslip->batch_id === null) {
                    $payslip->batch_id = $batch->id;
                    $payslip->save();
                }
                $payslips[] = $this->calculator->calculate($payslip)->id;
            }
            $batch->update(['status' => 'calculated']);
            HrAudit::log('payroll_batch_calculated', 'payroll_batch', $batch->id, null, [
                'payslips' => count($payslips), 'skipped_non_draft' => count($skipped), 'period_id' => $period->id,
            ]);
            return ['payslips_calculated' => count($payslips), 'skipped_non_draft' => count($skipped)];
        });

        $fresh = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('period_id', $period->id)->with(['employee:id,employee_code,first_name,last_name', 'lines'])->get();
        return $this->success([
            'batch' => $batch->fresh(),
            'result' => $result,
            'payslips' => $fresh,
        ], 'Payroll batch calculated');
    }

    // ---- Payslips ----
    public function payslips(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrPayslip::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id', 'period:id,name,date_start,date_end,status']);
        $canViewAll = HrAccess::can($request->user(), 'payroll.manage') || HrAccess::can($request->user(), 'compensation.view');
        if (! $canViewAll) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } elseif ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }
        if ($request->filled('period_id')) {
            $query->where('period_id', $request->input('period_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('batch_id')) {
            $query->where('batch_id', $request->input('batch_id'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'employee_id', 'period_id', 'status', 'net_pay', 'created_at'], 'id');
        $result['data'] = collect($result['data'])->map(function ($p) {
            $p['employee_name'] = isset($p['employee']) ? trim($p['employee']['first_name'].' '.$p['employee']['last_name']) : null;
            $p['employee_code'] = $p['employee']['employee_code'] ?? null;
            $p['period_name'] = $p['period']['name'] ?? null;
            unset($p['employee'], $p['period']);
            return $p;
        })->all();
        return $this->success($result);
    }

    public function showPayslip(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $payslip = HrPayslip::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id,department_id', 'period', 'lines'])
            ->findOrFail($id);
        $canViewAll = HrAccess::can($request->user(), 'payroll.manage') || HrAccess::can($request->user(), 'compensation.view');
        if (! $canViewAll) {
            $employee = $this->currentEmployee($request);
            if (! $employee || (int) $employee->id !== (int) $payslip->employee_id) {
                return $this->error('Forbidden: you can only view your own payslips.', 403);
            }
        }
        return $this->success($payslip);
    }

    public function storePayslip(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'period_id' => 'required|integer',
            'batch_id' => 'nullable|integer',
            'notes' => 'nullable|string',
        ]);
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($data['period_id']);
        if (in_array($period->status, ['locked', 'posted'], true)) {
            return $this->error('Cannot add payslips to a locked or posted period.', 422);
        }
        HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        if (HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)->where('period_id', $period->id)->where('employee_id', $data['employee_id'])->exists()) {
            return $this->error('A payslip already exists for this employee and period.', 422);
        }
        if (! empty($data['batch_id'])) {
            HrPayrollBatch::where('company_id', $companyId)->findOrFail($data['batch_id']);
        }
        $payslip = HrPayslip::create([
            'company_id' => $companyId,
            'period_id' => $period->id,
            'batch_id' => $data['batch_id'] ?? null,
            'employee_id' => $data['employee_id'],
            'status' => 'draft',
            'currency_code' => $period->company?->currency_code ?? 'ETB',
            'notes' => $data['notes'] ?? null,
        ]);
        $payslip = $this->calculator->calculate($payslip);
        HrAudit::log('payslip_created', 'payslip', $payslip->id, null, HrAudit::snapshot($payslip));
        return $this->success($payslip->load(['employee:id,employee_code,first_name,last_name', 'period:id,name', 'lines']), 'Payslip created', 201);
    }

    public function recalculatePayslip(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $payslip = HrPayslip::where('company_id', $companyId)->findOrFail($id);
        if ($payslip->status !== 'draft') {
            return $this->error('Only draft payslips can be recalculated.', 422);
        }
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($payslip->period_id);
        if (in_array($period->status, ['locked', 'posted'], true)) {
            return $this->error('Cannot recalculate payslips in a locked or posted period.', 422);
        }
        $before = HrAudit::snapshot($payslip);
        $payslip = $this->calculator->calculate($payslip);
        HrAudit::log('payslip_recalculated', 'payslip', $payslip->id, $before, HrAudit::snapshot($payslip));
        return $this->success($payslip->load(['lines', 'employee:id,employee_code,first_name,last_name', 'period:id,name']), 'Payslip recalculated');
    }

    public function payslipAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $payslip = HrPayslip::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:validated,approved,posted,cancelled', 'notes' => 'nullable|string']);
        $target = $data['target'];
        $period = HrPayrollPeriod::where('company_id', $companyId)->findOrFail($payslip->period_id);
        if ($period->status === 'posted') {
            return $this->error('Payroll period is already posted; payslips are immutable.', 422);
        }
        if ($target !== 'posted' && in_array($period->status, ['locked'], true)) {
            return $this->error('Payroll period is locked; payslips can only be posted.', 422);
        }
        HrStateMachine::assert('payslip', $payslip->status, $target);
        $before = HrAudit::snapshot($payslip);
        DB::transaction(function () use ($payslip, $target, $request, $before, $companyId, $data) {
            if ($target === 'validated') {
                $payslip->validated_by = $request->user()->id;
                $payslip->validated_at = now();
            } elseif ($target === 'approved') {
                $payslip->approved_by = $request->user()->id;
                $payslip->approved_at = now();
            } elseif ($target === 'posted') {
                $this->bridge->postPayroll($payslip);
                $payslip->posted_at = now();
            }
            if (! empty($data['notes'])) {
                $payslip->notes = $data['notes'];
            }
            $payslip->status = $target;
            $payslip->save();
            HrAudit::log('payslip_'.$target, 'payslip', $payslip->id, $before, HrAudit::snapshot($payslip));
            if (in_array($target, ['approved', 'posted'], true)) {
                $employee = HrEmployee::withoutGlobalScopes()->find($payslip->employee_id);
                if ($employee?->user_id) {
                    HrAudit::notify($companyId, $employee->user_id, 'Payslip available', "Your payslip for the period is now {$target}.", 'payroll', 'payslip', $payslip->id);
                }
            }
        });
        return $this->success($payslip->fresh(['lines', 'employee:id,employee_code,first_name,last_name', 'period:id,name']), 'Payslip updated');
    }

    public function summary(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId);
        if ($request->filled('period_id')) {
            $query->where('period_id', $request->input('period_id'));
        }
        $rows = $query->selectRaw('status, count(*) as payslips, coalesce(sum(gross_pay),0) as gross, coalesce(sum(total_deductions),0) as deductions, coalesce(sum(net_pay),0) as net')
            ->groupBy('status')->get()->map(fn ($r) => [
                'status' => $r->status,
                'payslips' => (int) $r->payslips,
                'gross' => (float) $r->gross,
                'deductions' => (float) $r->deductions,
                'net' => (float) $r->net,
            ]);
        $periods = HrPayrollPeriod::where('company_id', $companyId)->orderByDesc('date_start')->limit(12)->get()
            ->map(function ($p) use ($companyId) {
                $payslips = HrPayslip::withoutGlobalScopes()->where('company_id', $companyId)->where('period_id', $p->id);
                return [
                    'id' => $p->id, 'name' => $p->name, 'status' => $p->status,
                    'date_start' => $p->date_start?->toDateString(), 'date_end' => $p->date_end?->toDateString(),
                    'payslips' => (clone $payslips)->count(),
                    'gross' => (float) (clone $payslips)->sum('gross_pay'),
                    'deductions' => (float) (clone $payslips)->sum('total_deductions'),
                    'net' => (float) (clone $payslips)->sum('net_pay'),
                ];
            });
        return $this->success(['by_status' => $rows, 'periods' => $periods]);
    }
}
