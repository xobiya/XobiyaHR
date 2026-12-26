<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrAppraisal;
use App\Models\Hr\HrAppraisalCriteria;
use App\Models\Hr\HrAppraisalCycle;
use App\Models\Hr\HrAppraisalTemplate;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrPerformanceGoal;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Performance management: appraisal cycles, weighted criteria templates,
 * employee goals and self/manager evaluation workflow.
 */
class HrAppraisalController extends HrController
{
    private function canManage(Request $request): bool
    {
        return HrAccess::can($request->user(), 'appraisal.manage');
    }

    private function assertEmployeeScope(Request $request, int $employeeId): void
    {
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($employeeId, $scoped, true)) {
            abort(403, 'Forbidden: employee is outside your department scope.');
        }
    }

    // ---- Cycles ----
    public function cycles(Request $request)
    {
        return $this->success(
            HrAppraisalCycle::where('company_id', $this->companyId($request))
                ->orderByDesc('date_start')->get()
        );
    }

    public function storeCycle(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'date_start' => 'required|date',
            'date_end' => 'required|date|after_or_equal:date_start',
            'description' => 'nullable|string',
        ]);
        if (HrAppraisalCycle::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('An appraisal cycle with this name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        $data['status'] = 'draft';
        $cycle = HrAppraisalCycle::create($data);
        HrAudit::log('appraisal_cycle_created', 'appraisal_cycle', $cycle->id, null, HrAudit::snapshot($cycle));
        return $this->success($cycle, 'Appraisal cycle created', 201);
    }

    public function updateCycle(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $cycle = HrAppraisalCycle::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:150',
            'date_start' => 'sometimes|date',
            'date_end' => 'sometimes|date|after_or_equal:date_start',
            'description' => 'nullable|string',
        ]);
        if (isset($data['name']) && HrAppraisalCycle::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('name', $data['name'])->where('id', '!=', $cycle->id)->exists()) {
            return $this->error('An appraisal cycle with this name already exists.', 422);
        }
        $before = HrAudit::snapshot($cycle);
        $cycle->update($data);
        HrAudit::log('appraisal_cycle_updated', 'appraisal_cycle', $cycle->id, $before, HrAudit::snapshot($cycle));
        return $this->success($cycle, 'Appraisal cycle updated');
    }

    public function deleteCycle(Request $request, $id)
    {
        $cycle = HrAppraisalCycle::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrAppraisal::withoutGlobalScopes()->where('cycle_id', $cycle->id)->exists()) {
            return $this->error('Cycle has appraisals; close it instead of deleting.', 422);
        }
        if ($cycle->status !== 'draft') {
            return $this->error('Only draft cycles can be deleted.', 422);
        }
        $cycle->delete();
        return $this->success(['deleted' => true], 'Appraisal cycle deleted');
    }

    public function cycleAction(Request $request, $id)
    {
        $cycle = HrAppraisalCycle::where('company_id', $this->companyId($request))->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:active,closed']);
        HrStateMachine::assert('appraisal_cycle', $cycle->status, $data['target']);
        $before = HrAudit::snapshot($cycle);
        $cycle->update(['status' => $data['target']]);
        HrAudit::log('appraisal_cycle_'.$data['target'], 'appraisal_cycle', $cycle->id, $before, HrAudit::snapshot($cycle));
        return $this->success($cycle, 'Appraisal cycle updated');
    }

    // ---- Templates ----
    public function templates(Request $request)
    {
        return $this->success(
            HrAppraisalTemplate::where('company_id', $this->companyId($request))
                ->with('criteria:id,template_id,name,description,weight,sequence')
                ->orderByDesc('active')->orderBy('name')->get()
        );
    }

    private function validatedCriteria(Request $request): array
    {
        $data = $request->validate([
            'criteria' => 'required|array|min:1',
            'criteria.*.name' => 'required|string|max:150',
            'criteria.*.description' => 'nullable|string',
            'criteria.*.weight' => 'required|integer|min:1|max:100',
            'criteria.*.sequence' => 'sometimes|integer|min:0',
        ]);
        $criteria = $data['criteria'];
        if (array_sum(array_map(fn ($c) => (int) $c['weight'], $criteria)) !== 100) {
            throw new \App\Exceptions\HrWorkflowException('Criteria weights must sum to exactly 100.');
        }
        return $criteria;
    }

    public function storeTemplate(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'active' => 'sometimes|boolean',
            'criteria' => 'sometimes|array',
        ]);
        if (HrAppraisalTemplate::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('An appraisal template with this name already exists.', 422);
        }
        $criteria = [];
        if ($request->has('criteria') && is_array($request->input('criteria'))) {
            $criteria = $this->validatedCriteria($request);
        }
        $template = DB::transaction(function () use ($companyId, $data, $criteria) {
            $template = HrAppraisalTemplate::create([
                'company_id' => $companyId,
                'name' => $data['name'],
                'active' => $data['active'] ?? true,
            ]);
            foreach ($criteria as $index => $criterion) {
                HrAppraisalCriteria::create([
                    'company_id' => $companyId,
                    'template_id' => $template->id,
                    'name' => $criterion['name'],
                    'description' => $criterion['description'] ?? null,
                    'weight' => (int) $criterion['weight'],
                    'sequence' => $criterion['sequence'] ?? (($index + 1) * 10),
                ]);
            }
            HrAudit::log('appraisal_template_created', 'appraisal_template', $template->id, null, HrAudit::snapshot($template));
            return $template;
        });
        return $this->success($template->load('criteria'), 'Appraisal template created', 201);
    }

    public function updateTemplate(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $template = HrAppraisalTemplate::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:150',
            'active' => 'sometimes|boolean',
        ]);
        if (isset($data['name']) && HrAppraisalTemplate::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('name', $data['name'])->where('id', '!=', $template->id)->exists()) {
            return $this->error('An appraisal template with this name already exists.', 422);
        }
        $replaceCriteria = $request->has('criteria');
        $criteria = $replaceCriteria ? $this->validatedCriteria($request) : [];
        if ($replaceCriteria && HrAppraisal::withoutGlobalScopes()->where('template_id', $template->id)->exists()) {
            return $this->error('Template is already used by appraisals; create a new template instead of changing criteria.', 422);
        }
        DB::transaction(function () use ($template, $data, $replaceCriteria, $criteria, $companyId) {
            $before = HrAudit::snapshot($template);
            $template->update($data);
            if ($replaceCriteria) {
                HrAppraisalCriteria::withoutGlobalScopes()->where('template_id', $template->id)->delete();
                foreach ($criteria as $index => $criterion) {
                    HrAppraisalCriteria::create([
                        'company_id' => $companyId,
                        'template_id' => $template->id,
                        'name' => $criterion['name'],
                        'description' => $criterion['description'] ?? null,
                        'weight' => (int) $criterion['weight'],
                        'sequence' => $criterion['sequence'] ?? (($index + 1) * 10),
                    ]);
                }
            }
            HrAudit::log('appraisal_template_updated', 'appraisal_template', $template->id, $before, HrAudit::snapshot($template));
        });
        return $this->success($template->fresh('criteria'), 'Appraisal template updated');
    }

    public function deleteTemplate(Request $request, $id)
    {
        $template = HrAppraisalTemplate::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrAppraisal::withoutGlobalScopes()->where('template_id', $template->id)->exists()) {
            return $this->error('Template is in use by appraisals; deactivate it instead.', 422);
        }
        $template->delete();
        return $this->success(['deleted' => true], 'Appraisal template deleted');
    }

    // ---- Goals ----
    private function assertGoalAccess(Request $request, HrPerformanceGoal $goal, bool $forWrite = true): void
    {
        $own = $this->currentEmployee($request);
        $isOwn = $own && (int) $own->id === (int) $goal->employee_id;
        if ($isOwn) {
            return;
        }
        if (! $this->canManage($request)) {
            abort(403, 'Forbidden: you can only access your own goals.');
        }
        $this->assertEmployeeScope($request, $goal->employee_id);
    }

    public function goals(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrPerformanceGoal::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,department_id', 'cycle:id,name']);
        if (! $this->canManage($request)) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
            if ($request->filled('employee_id')) {
                $query->where('employee_id', $request->input('employee_id'));
            }
        }
        if ($request->filled('cycle_id')) {
            $query->where('cycle_id', $request->input('cycle_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $result = $this->paginate($query, $request, ['title'], ['id', 'due_date', 'status', 'weight'], 'id');
        $result['data'] = collect($result['data'])->map(function ($g) {
            $g['employee_name'] = isset($g['employee']) ? trim($g['employee']['first_name'].' '.$g['employee']['last_name']) : null;
            $g['cycle_name'] = $g['cycle']['name'] ?? null;
            unset($g['employee'], $g['cycle']);
            return $g;
        })->all();
        return $this->success($result);
    }

    public function storeGoal(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'nullable|integer',
            'cycle_id' => 'nullable|integer',
            'title' => 'required|string|max:200',
            'description' => 'nullable|string',
            'weight' => 'sometimes|integer|min:1|max:100',
            'due_date' => 'nullable|date',
            'progress_percent' => 'sometimes|numeric|min:0|max:100',
        ]);
        if ($this->canManage($request) && ! empty($data['employee_id'])) {
            $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
            $this->assertEmployeeScope($request, $employee->id);
        } else {
            $employee = $this->currentEmployee($request);
            if (! $employee) {
                return $this->error('No employee profile is linked to your user account.', 422);
            }
        }
        if (! empty($data['cycle_id'])) {
            HrAppraisalCycle::where('company_id', $companyId)->findOrFail($data['cycle_id']);
        }
        $goal = HrPerformanceGoal::create([
            'company_id' => $companyId,
            'employee_id' => $employee->id,
            'cycle_id' => $data['cycle_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'draft',
            'weight' => $data['weight'] ?? 10,
            'due_date' => $data['due_date'] ?? null,
            'progress_percent' => $data['progress_percent'] ?? 0,
        ]);
        HrAudit::log('goal_created', 'performance_goal', $goal->id, null, HrAudit::snapshot($goal));
        return $this->success($goal, 'Goal created', 201);
    }

    public function updateGoal(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $goal = HrPerformanceGoal::where('company_id', $companyId)->findOrFail($id);
        $this->assertGoalAccess($request, $goal);
        if (! in_array($goal->status, ['draft', 'in_progress'], true)) {
            return $this->error('Only draft or in-progress goals can be edited.', 422);
        }
        $data = $request->validate([
            'cycle_id' => 'nullable|integer',
            'title' => 'sometimes|string|max:200',
            'description' => 'nullable|string',
            'weight' => 'sometimes|integer|min:1|max:100',
            'due_date' => 'nullable|date',
            'progress_percent' => 'sometimes|numeric|min:0|max:100',
        ]);
        if (! empty($data['cycle_id'])) {
            HrAppraisalCycle::where('company_id', $companyId)->findOrFail($data['cycle_id']);
        }
        $before = HrAudit::snapshot($goal);
        $goal->update($data);
        HrAudit::log('goal_updated', 'performance_goal', $goal->id, $before, HrAudit::snapshot($goal));
        return $this->success($goal, 'Goal updated');
    }

    public function deleteGoal(Request $request, $id)
    {
        $goal = HrPerformanceGoal::where('company_id', $this->companyId($request))->findOrFail($id);
        $this->assertGoalAccess($request, $goal);
        if (! in_array($goal->status, ['draft', 'cancelled'], true)) {
            return $this->error('Only draft or cancelled goals can be deleted.', 422);
        }
        HrAudit::log('goal_deleted', 'performance_goal', $goal->id, HrAudit::snapshot($goal));
        $goal->delete();
        return $this->success(['deleted' => true], 'Goal deleted');
    }

    public function goalAction(Request $request, $id)
    {
        $goal = HrPerformanceGoal::where('company_id', $this->companyId($request))->findOrFail($id);
        $this->assertGoalAccess($request, $goal);
        $data = $request->validate([
            'target' => 'required|in:in_progress,achieved,missed,cancelled',
            'progress_percent' => 'nullable|numeric|min:0|max:100',
        ]);
        $target = $data['target'];
        HrStateMachine::assert('goal', $goal->status, $target);
        $before = HrAudit::snapshot($goal);
        $updates = ['status' => $target];
        if ($target === 'achieved') {
            $updates['progress_percent'] = 100;
        } elseif (isset($data['progress_percent']) && $data['progress_percent'] !== null) {
            $updates['progress_percent'] = $data['progress_percent'];
        }
        $goal->update($updates);
        HrAudit::log('goal_'.$target, 'performance_goal', $goal->id, $before, HrAudit::snapshot($goal));
        return $this->success($goal->fresh(), 'Goal updated');
    }

    // ---- Appraisals ----
    private function assertAppraisalAccess(Request $request, HrAppraisal $appraisal, bool $manageOnly = false): void
    {
        $own = $this->currentEmployee($request);
        $isEmployee = $own && (int) $own->id === (int) $appraisal->employee_id;
        $isManager = $own && (int) $own->id === (int) $appraisal->manager_id;
        if (! $manageOnly && ($isEmployee || $isManager)) {
            return;
        }
        if (! $this->canManage($request)) {
            abort(403, 'Forbidden: you cannot access this appraisal.');
        }
        if (! $manageOnly && $isManager) {
            return;
        }
        $this->assertEmployeeScope($request, $appraisal->employee_id);
    }

    private function criteriaFor(HrAppraisal $appraisal): array
    {
        if (! $appraisal->template_id) {
            return [];
        }
        return HrAppraisalCriteria::withoutGlobalScopes()
            ->where('template_id', $appraisal->template_id)
            ->orderBy('sequence')->orderBy('id')->get()->all();
    }

    public function appraisals(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrAppraisal::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id,department_id', 'cycle:id,name,status', 'manager:id,first_name,last_name', 'template:id,name']);
        $own = $this->currentEmployee($request);
        if (! $this->canManage($request)) {
            $query->where(function ($q) use ($own) {
                $q->where('employee_id', $own?->id ?? 0);
                if ($own) {
                    $q->orWhere('manager_id', $own->id);
                }
            });
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->where(function ($q) use ($scoped, $own) {
                    $q->whereIn('employee_id', $scoped ?: [0]);
                    if ($own) {
                        $q->orWhere('manager_id', $own->id);
                    }
                });
            }
            if ($request->filled('employee_id')) {
                $query->where('employee_id', $request->input('employee_id'));
            }
        }
        if ($request->filled('cycle_id')) {
            $query->where('cycle_id', $request->input('cycle_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'status', 'final_score', 'created_at'], 'id');
        $result['data'] = collect($result['data'])->map(function ($a) use ($own) {
            $a['employee_name'] = isset($a['employee']) ? trim($a['employee']['first_name'].' '.$a['employee']['last_name']) : null;
            $a['employee_code'] = $a['employee']['employee_code'] ?? null;
            $a['cycle_name'] = $a['cycle']['name'] ?? null;
            $a['manager_name'] = isset($a['manager']) ? trim($a['manager']['first_name'].' '.$a['manager']['last_name']) : null;
            $a['template_name'] = $a['template']['name'] ?? null;
            $a['is_own'] = $own && (int) $own->id === (int) $a['employee_id'];
            $a['is_manager'] = $own && isset($a['manager_id']) && (int) $own->id === (int) $a['manager_id'];
            unset($a['employee'], $a['cycle'], $a['manager'], $a['template']);
            return $a;
        })->all();
        return $this->success($result);
    }

    public function storeAppraisal(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'cycle_id' => 'required|integer',
            'employee_id' => 'required|integer',
            'manager_id' => 'nullable|integer',
            'template_id' => 'nullable|integer',
        ]);
        $cycle = HrAppraisalCycle::where('company_id', $companyId)->findOrFail($data['cycle_id']);
        if ($cycle->status === 'closed') {
            return $this->error('Cannot create appraisals in a closed cycle.', 422);
        }
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        $this->assertEmployeeScope($request, $employee->id);
        $managerId = $data['manager_id']
            ?? $employee->manager_id
            ?? \App\Models\Hr\HrDepartment::withoutGlobalScopes()->where('id', $employee->department_id)->value('manager_id');
        if ($managerId) {
            HrEmployee::where('company_id', $companyId)->findOrFail($managerId);
        }
        $templateId = $data['template_id']
            ?? HrAppraisalTemplate::where('company_id', $companyId)->where('active', true)->orderBy('id')->value('id');
        if (! $templateId) {
            return $this->error('No active appraisal template is configured.', 422);
        }
        $template = HrAppraisalTemplate::where('company_id', $companyId)->with('criteria')->findOrFail($templateId);
        if ($template->criteria->isEmpty()) {
            return $this->error('The selected appraisal template has no criteria.', 422);
        }
        if ((int) $template->criteria->sum('weight') !== 100) {
            return $this->error('Template criteria weights must sum to exactly 100.', 422);
        }
        if (HrAppraisal::withoutGlobalScopes()->where('company_id', $companyId)->where('cycle_id', $cycle->id)->where('employee_id', $employee->id)->exists()) {
            return $this->error('An appraisal already exists for this employee in the selected cycle.', 422);
        }
        $scores = [];
        foreach ($template->criteria as $criterion) {
            $scores[(string) $criterion->id] = ['self' => null, 'manager' => null];
        }
        $appraisal = HrAppraisal::create([
            'company_id' => $companyId,
            'cycle_id' => $cycle->id,
            'employee_id' => $employee->id,
            'manager_id' => $managerId,
            'template_id' => $template->id,
            'status' => 'draft',
            'scores' => $scores,
        ]);
        HrAudit::log('appraisal_created', 'appraisal', $appraisal->id, null, HrAudit::snapshot($appraisal));
        if ($employee->user_id) {
            HrAudit::notify($companyId, $employee->user_id, 'Appraisal assigned', "You have a new appraisal in cycle {$cycle->name}.", 'appraisal', 'appraisal', $appraisal->id);
        }
        return $this->success($appraisal->load(['employee:id,employee_code,first_name,last_name', 'cycle:id,name', 'template.criteria']), 'Appraisal created', 201);
    }

    public function showAppraisal(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $appraisal = HrAppraisal::where('company_id', $companyId)
            ->with(['employee:id,employee_code,first_name,last_name,user_id,department_id,job_position_id', 'cycle', 'manager:id,first_name,last_name,user_id', 'template:id,name'])
            ->findOrFail($id);
        $this->assertAppraisalAccess($request, $appraisal);
        $criteria = $this->criteriaFor($appraisal);
        $data = $appraisal->toArray();
        $data['criteria'] = array_map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'description' => $c->description,
            'weight' => (int) $c->weight, 'sequence' => (int) $c->sequence,
        ], $criteria);
        return $this->success($data);
    }

    private function weightedScore(HrAppraisal $appraisal, string $role, array $inputScores): float
    {
        $criteria = $this->criteriaFor($appraisal);
        if (empty($criteria)) {
            throw new \App\Exceptions\HrWorkflowException('Appraisal has no scoring criteria.');
        }
        $existing = is_array($appraisal->scores) ? $appraisal->scores : [];
        $weighted = 0.0;
        $totalWeight = 0;
        foreach ($criteria as $criterion) {
            $key = (string) $criterion->id;
            if (! array_key_exists($key, $inputScores) && ! array_key_exists($criterion->id, $inputScores)) {
                throw new \App\Exceptions\HrWorkflowException("A score is required for criterion '{$criterion->name}'.");
            }
            $score = $inputScores[$key] ?? $inputScores[$criterion->id];
            if (! is_numeric($score) || (float) $score < 0 || (float) $score > 100) {
                throw new \App\Exceptions\HrWorkflowException("Score for criterion '{$criterion->name}' must be between 0 and 100.");
            }
            $weighted += (float) $score * (int) $criterion->weight;
            $totalWeight += (int) $criterion->weight;
            $existing[$key] = $existing[$key] ?? ['self' => null, 'manager' => null];
            $existing[$key][$role] = round((float) $score, 2);
        }
        if ($totalWeight <= 0) {
            throw new \App\Exceptions\HrWorkflowException('Appraisal criteria weights must sum to a positive value.');
        }
        $appraisal->scores = $existing;
        return round($weighted / $totalWeight, 2);
    }

    public function selfReview(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $appraisal = HrAppraisal::where('company_id', $companyId)->with('cycle')->findOrFail($id);
        $own = $this->currentEmployee($request);
        if (! $own || (int) $own->id !== (int) $appraisal->employee_id) {
            return $this->error('Forbidden: only the appraised employee can submit a self review.', 403);
        }
        if ($appraisal->cycle && $appraisal->cycle->status === 'closed') {
            return $this->error('Appraisal cycle is closed.', 422);
        }
        if (in_array($appraisal->status, ['finalized'], true)) {
            return $this->error('Finalized appraisals cannot be changed.', 422);
        }
        $data = $request->validate([
            'scores' => 'required|array',
            'self_comments' => 'nullable|string',
        ]);
        $before = HrAudit::snapshot($appraisal);
        $selfScore = $this->weightedScore($appraisal, 'self', $data['scores']);
        if ($appraisal->status !== 'manager_review') {
            HrStateMachine::assert('appraisal', $appraisal->status, 'manager_review');
        }
        $appraisal->fill([
            'self_score' => $selfScore,
            'self_comments' => $data['self_comments'] ?? $appraisal->self_comments,
            'self_submitted_at' => now(),
            'status' => 'manager_review',
        ])->save();
        if ($appraisal->manager_id) {
            $managerUserId = HrEmployee::withoutGlobalScopes()->where('id', $appraisal->manager_id)->value('user_id');
            if ($managerUserId) {
                HrAudit::notify($companyId, $managerUserId, 'Self review submitted', 'An employee submitted a self review for your feedback.', 'appraisal', 'appraisal', $appraisal->id);
            }
        }
        HrAudit::log('appraisal_self_review', 'appraisal', $appraisal->id, $before, HrAudit::snapshot($appraisal));
        return $this->success($appraisal->fresh(), 'Self review submitted');
    }

    public function managerReview(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $appraisal = HrAppraisal::where('company_id', $companyId)->with('cycle')->findOrFail($id);
        $own = $this->currentEmployee($request);
        $isManager = $own && (int) $own->id === (int) $appraisal->manager_id;
        if (! $isManager) {
            if (! $this->canManage($request)) {
                return $this->error('Forbidden: only the appraisal manager can submit a manager review.', 403);
            }
            $this->assertEmployeeScope($request, $appraisal->employee_id);
        }
        if ($appraisal->cycle && $appraisal->cycle->status === 'closed') {
            return $this->error('Appraisal cycle is closed.', 422);
        }
        if (in_array($appraisal->status, ['finalized'], true)) {
            return $this->error('Finalized appraisals cannot be changed.', 422);
        }
        $data = $request->validate([
            'scores' => 'required|array',
            'manager_feedback' => 'nullable|string',
        ]);
        $before = HrAudit::snapshot($appraisal);
        $managerScore = $this->weightedScore($appraisal, 'manager', $data['scores']);
        if ($appraisal->status !== 'manager_review') {
            HrStateMachine::assert('appraisal', $appraisal->status, 'manager_review');
        }
        $appraisal->fill([
            'manager_score' => $managerScore,
            'manager_feedback' => $data['manager_feedback'] ?? $appraisal->manager_feedback,
            'manager_submitted_at' => now(),
            'status' => 'manager_review',
        ])->save();
        HrAudit::log('appraisal_manager_review', 'appraisal', $appraisal->id, $before, HrAudit::snapshot($appraisal));
        return $this->success($appraisal->fresh(), 'Manager review submitted');
    }

    public function finalizeAppraisal(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $appraisal = HrAppraisal::where('company_id', $companyId)->findOrFail($id);
        $this->assertAppraisalAccess($request, $appraisal, true);
        if ($appraisal->status !== 'manager_review') {
            return $this->error('Appraisal must be in manager review before finalization.', 422);
        }
        if ($appraisal->manager_score === null) {
            return $this->error('A manager review must be submitted before finalizing the appraisal.', 422);
        }
        $before = HrAudit::snapshot($appraisal);
        // Final score is the weighted manager evaluation.
        $appraisal->fill([
            'final_score' => $appraisal->manager_score,
            'status' => 'finalized',
            'finalized_at' => now(),
        ])->save();
        HrAudit::log('appraisal_finalized', 'appraisal', $appraisal->id, $before, HrAudit::snapshot($appraisal));
        $employee = HrEmployee::withoutGlobalScopes()->find($appraisal->employee_id);
        if ($employee?->user_id) {
            HrAudit::notify($companyId, $employee->user_id, 'Appraisal finalized', "Your appraisal final score is {$appraisal->final_score}.", 'appraisal', 'appraisal', $appraisal->id);
        }
        return $this->success($appraisal->fresh(), 'Appraisal finalized');
    }
}
