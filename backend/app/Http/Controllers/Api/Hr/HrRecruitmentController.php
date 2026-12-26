<?php

namespace App\Http\Controllers\Api\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrApplicant;
use App\Models\Hr\HrAttachment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmployeeHistory;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrInterview;
use App\Models\Hr\HrJobPosition;
use App\Models\Hr\HrOffer;
use App\Models\Hr\HrRecruitmentStage;
use App\Models\Hr\HrRequisition;
use App\Services\Hr\HrAttachmentService;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrStateMachine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrRecruitmentController extends HrController
{
    public function stages(Request $request)
    {
        return $this->success(
            HrRecruitmentStage::where('company_id', $this->companyId($request))->orderBy('sequence')->get()
        );
    }

    public function storeStage(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'sequence' => 'sometimes|integer|min:0',
            'is_hired' => 'sometimes|boolean',
            'is_refused' => 'sometimes|boolean',
            'is_folded' => 'sometimes|boolean',
            'color' => 'nullable|string|max:30',
        ]);
        if (HrRecruitmentStage::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('A stage with this name already exists.', 422);
        }
        if (! empty($data['is_hired']) && HrRecruitmentStage::withoutGlobalScopes()->where('company_id', $companyId)->where('is_hired', true)->exists()) {
            return $this->error('Only one hired stage is allowed per company.', 422);
        }
        $data['company_id'] = $companyId;
        $stage = HrRecruitmentStage::create($data);
        HrAudit::log('recruitment_stage_created', 'recruitment_stage', $stage->id, null, HrAudit::snapshot($stage));
        return $this->success($stage, 'Stage created', 201);
    }

    public function updateStage(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $stage = HrRecruitmentStage::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:100',
            'sequence' => 'sometimes|integer|min:0',
            'is_hired' => 'sometimes|boolean',
            'is_refused' => 'sometimes|boolean',
            'is_folded' => 'sometimes|boolean',
            'color' => 'nullable|string|max:30',
        ]);
        if (! empty($data['is_hired'])) {
            $exists = HrRecruitmentStage::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('is_hired', true)->where('id', '!=', $stage->id)->exists();
            if ($exists) {
                return $this->error('Only one hired stage is allowed per company.', 422);
            }
        }
        if ($stage->is_hired && array_key_exists('is_hired', $data) && ! $data['is_hired']) {
            $hasHired = HrApplicant::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('stage_id', $stage->id)->whereNotNull('employee_id')->exists();
            if ($hasHired) {
                return $this->error('Cannot unset hired stage while applicants were hired from it.', 422);
            }
        }
        $before = HrAudit::snapshot($stage);
        $stage->update($data);
        HrAudit::log('recruitment_stage_updated', 'recruitment_stage', $stage->id, $before, HrAudit::snapshot($stage));
        return $this->success($stage, 'Stage updated');
    }

    public function deleteStage(Request $request, $id)
    {
        $stage = HrRecruitmentStage::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrApplicant::withoutGlobalScopes()->where('company_id', $stage->company_id)->where('stage_id', $stage->id)->exists()) {
            return $this->error('Cannot delete a stage with applicants.', 422);
        }
        if (HrRecruitmentStage::withoutGlobalScopes()->where('company_id', $stage->company_id)->where('is_hired', true)->where('id', $stage->id)->exists()) {
            return $this->error('Cannot delete the hired stage.', 422);
        }
        $stage->delete();
        return $this->success(['deleted' => true], 'Stage deleted');
    }

    public function requisitions(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrRequisition::where('company_id', $companyId)
            ->with(['jobPosition:id,title', 'department:id,name', 'hiringManager:id,first_name,last_name']);
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }
        $result = $this->paginate($query, $request, ['code', 'title', 'description'], ['id', 'code', 'title', 'status', 'target_date'], 'id');
        $result['data'] = collect($result['data'])->map(function ($r) use ($companyId) {
            $r['applicants_count'] = HrApplicant::withoutGlobalScopes()->where('company_id', $companyId)->where('requisition_id', $r['id'])->count();
            $r['job_position_title'] = $r['job_position']['title'] ?? null;
            $r['department_name'] = $r['department']['name'] ?? null;
            $r['hiring_manager_name'] = isset($r['hiring_manager']) ? trim($r['hiring_manager']['first_name'].' '.$r['hiring_manager']['last_name']) : null;
            unset($r['job_position'], $r['department'], $r['hiring_manager']);
            return $r;
        })->all();
        return $this->success($result);
    }

    public function storeRequisition(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'job_position_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'hiring_manager_id' => 'nullable|integer',
            'headcount' => 'sometimes|integer|min:1|max:1000',
            'description' => 'nullable|string',
            'target_date' => 'nullable|date',
        ]);
        if (! empty($data['job_position_id'])) {
            HrJobPosition::where('company_id', $companyId)->findOrFail($data['job_position_id']);
        }
        if (! empty($data['department_id'])) {
            \App\Models\Hr\HrDepartment::where('company_id', $companyId)->findOrFail($data['department_id']);
        }
        if (! empty($data['hiring_manager_id'])) {
            HrEmployee::where('company_id', $companyId)->findOrFail($data['hiring_manager_id']);
        }
        $data['company_id'] = $companyId;
        $data['code'] = $this->generateCode(HrRequisition::class, 'code', 'REQ', $companyId);
        $data['status'] = 'draft';
        $data['created_by'] = $request->user()->id;
        $requisition = HrRequisition::create($data);
        HrAudit::log('requisition_created', 'requisition', $requisition->id, null, HrAudit::snapshot($requisition));
        return $this->success($requisition, 'Requisition created', 201);
    }

    public function updateRequisition(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $requisition = HrRequisition::where('company_id', $companyId)->findOrFail($id);
        if (! in_array($requisition->status, ['draft', 'submitted'], true)) {
            return $this->error('Only draft or submitted requisitions can be edited.', 422);
        }
        $data = $request->validate([
            'title' => 'sometimes|string|max:150',
            'job_position_id' => 'nullable|integer',
            'department_id' => 'nullable|integer',
            'hiring_manager_id' => 'nullable|integer',
            'headcount' => 'sometimes|integer|min:1|max:1000',
            'description' => 'nullable|string',
            'target_date' => 'nullable|date',
        ]);
        $before = HrAudit::snapshot($requisition);
        $requisition->update($data);
        HrAudit::log('requisition_updated', 'requisition', $requisition->id, $before, HrAudit::snapshot($requisition));
        return $this->success($requisition, 'Requisition updated');
    }

    public function deleteRequisition(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $requisition = HrRequisition::where('company_id', $companyId)->findOrFail($id);
        if (! in_array($requisition->status, ['draft', 'cancelled', 'closed'], true)) {
            return $this->error('Only draft, cancelled or closed requisitions can be deleted.', 422);
        }
        if (HrApplicant::withoutGlobalScopes()->where('company_id', $companyId)->where('requisition_id', $requisition->id)->exists()) {
            return $this->error('Cannot delete a requisition with applicants.', 422);
        }
        HrAudit::log('requisition_deleted', 'requisition', $requisition->id, HrAudit::snapshot($requisition));
        $requisition->delete();
        return $this->success(['deleted' => true], 'Requisition deleted');
    }

    public function requisitionAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $requisition = HrRequisition::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|string']);
        $from = $requisition->status;
        $to = $data['target'];
        HrStateMachine::assert('requisition', $from, $to);
        $before = HrAudit::snapshot($requisition);
        $requisition->status = $to;
        if ($to === 'approved') {
            $requisition->approved_at = now();
        }
        $requisition->save();
        HrAudit::log('requisition_transition', 'requisition', $requisition->id, $before, HrAudit::snapshot($requisition));
        if (in_array($to, ['submitted', 'approved', 'published'], true) && $requisition->hiring_manager_id) {
            $manager = HrEmployee::withoutGlobalScopes()->find($requisition->hiring_manager_id);
            if ($manager?->user_id) {
                HrAudit::notify($companyId, $manager->user_id, 'Requisition status updated', "Requisition {$requisition->code} is now {$to}.", 'recruitment', 'requisition', $requisition->id);
            }
        }
        return $this->success($requisition->fresh(), 'Requisition updated');
    }

    private function defaultStageId(int $companyId): ?int
    {
        $stage = HrRecruitmentStage::withoutGlobalScopes()->where('company_id', $companyId)->orderBy('sequence')->first();
        if (! $stage) {
            $stage = HrRecruitmentStage::create([
                'company_id' => $companyId, 'name' => 'New', 'sequence' => 1, 'color' => '#6366f1',
            ]);
        }
        return $stage->id;
    }

    public function applicants(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrApplicant::where('company_id', $companyId)
            ->with(['stage:id,name,is_hired,is_refused', 'requisition:id,code,title,department_id,job_position_id', 'jobPosition:id,title', 'owner:id,name']);
        if ($request->filled('stage_id')) {
            $query->where('stage_id', $request->input('stage_id'));
        }
        if ($request->filled('requisition_id')) {
            $query->where('requisition_id', $request->input('requisition_id'));
        }
        if ($request->filled('job_position_id')) {
            $query->where('job_position_id', $request->input('job_position_id'));
        }
        $result = $this->paginate($query, $request, ['partner_name', 'email', 'phone', 'current_title'], ['id', 'partner_name', 'rating', 'created_at'], 'id');
        $result['data'] = collect($result['data'])->map(function ($a) {
            $a['stage_name'] = $a['stage']['name'] ?? null;
            $a['job_position_title'] = $a['job_position']['title'] ?? null;
            $a['requisition_code'] = $a['requisition']['code'] ?? null;
            $a['owner_name'] = $a['owner']['name'] ?? null;
            unset($a['stage'], $a['job_position'], $a['owner']);
            return $a;
        })->all();
        return $this->success($result);
    }

    public function storeApplicant(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'requisition_id' => 'nullable|integer',
            'job_position_id' => 'nullable|integer',
            'stage_id' => 'nullable|integer',
            'owner_id' => 'nullable|integer',
            'partner_name' => 'required|string|max:150',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'source' => 'nullable|string|max:80',
            'current_title' => 'nullable|string|max:150',
            'notes' => 'nullable|string',
            'rating' => 'sometimes|integer|min:0|max:5',
            'cv' => 'nullable|file|max:5120',
        ]);
        if (! empty($data['requisition_id'])) {
            HrRequisition::where('company_id', $companyId)->findOrFail($data['requisition_id']);
        }
        if (! empty($data['job_position_id'])) {
            HrJobPosition::where('company_id', $companyId)->findOrFail($data['job_position_id']);
        }
        if (! empty($data['stage_id'])) {
            HrRecruitmentStage::where('company_id', $companyId)->findOrFail($data['stage_id']);
        }
        $data['company_id'] = $companyId;
        $data['stage_id'] = $data['stage_id'] ?? $this->defaultStageId($companyId);
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;
        unset($data['cv']);

        if ($request->hasFile('cv')) {
            try {
                $attachment = app(HrAttachmentService::class)->store($request->file('cv'), $companyId, 'cv', null, true, $request->user()->id);
                $data['cv_attachment_id'] = $attachment->id;
            } catch (HrWorkflowException $e) {
                return $this->error($e->getMessage(), 422);
            }
        }
        $applicant = HrApplicant::create($data);
        HrAudit::log('applicant_created', 'applicant', $applicant->id, null, HrAudit::snapshot($applicant));
        return $this->success($applicant->load(['stage:id,name', 'jobPosition:id,title']), 'Applicant created', 201);
    }

    public function showApplicant(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $applicant = HrApplicant::where('company_id', $companyId)
            ->with(['stage', 'requisition', 'jobPosition', 'owner:id,name', 'interviews', 'offers'])
            ->findOrFail($id);
        return $this->success($applicant);
    }

    public function updateApplicant(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $applicant = HrApplicant::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'requisition_id' => 'nullable|integer',
            'job_position_id' => 'nullable|integer',
            'stage_id' => 'nullable|integer',
            'owner_id' => 'nullable|integer',
            'partner_name' => 'sometimes|string|max:150',
            'email' => 'nullable|email|max:200',
            'phone' => 'nullable|string|max:50',
            'source' => 'nullable|string|max:80',
            'current_title' => 'nullable|string|max:150',
            'notes' => 'nullable|string',
            'rating' => 'sometimes|integer|min:0|max:5',
        ]);
        $before = HrAudit::snapshot($applicant);
        if (! empty($data['stage_id'])) {
            $stage = HrRecruitmentStage::where('company_id', $companyId)->findOrFail($data['stage_id']);
            if ($stage->is_refused && $applicant->stage_id !== $stage->id) {
                $data['closed_at'] = now();
            } elseif (! $stage->is_refused && $applicant->stage_id !== $stage->id && $applicant->closed_at) {
                $data['closed_at'] = null;
            }
            if ($stage->id !== $applicant->stage_id) {
                HrAudit::log('applicant_stage_changed', 'applicant', $applicant->id, ['stage_id' => $applicant->stage_id], ['stage_id' => $stage->id]);
            }
        }
        $applicant->update($data);
        HrAudit::log('applicant_updated', 'applicant', $applicant->id, $before, HrAudit::snapshot($applicant));
        return $this->success($applicant->fresh(['stage:id,name', 'jobPosition:id,title']), 'Applicant updated');
    }

    public function deleteApplicant(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $applicant = HrApplicant::where('company_id', $companyId)->findOrFail($id);
        if ($applicant->employee_id) {
            return $this->error('Cannot delete an applicant already converted to an employee.', 422);
        }
        HrAudit::log('applicant_deleted', 'applicant', $applicant->id, HrAudit::snapshot($applicant));
        $applicant->delete();
        return $this->success(['deleted' => true], 'Applicant deleted');
    }

    public function interviews(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrInterview::where('company_id', $companyId)
            ->with(['applicant:id,partner_name,stage_id,requisition_id']);
        if ($request->filled('applicant_id')) {
            $query->where('applicant_id', $request->input('applicant_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        return $this->success($this->paginate($query, $request, [], ['id', 'scheduled_at', 'status'], 'id'));
    }

    public function storeInterview(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'applicant_id' => 'required|integer',
            'interviewer_id' => 'nullable|integer',
            'scheduled_at' => 'required|date',
            'mode' => 'sometimes|in:onsite,video,phone',
            'location' => 'nullable|string|max:200',
            'status' => 'sometimes|in:scheduled,completed,cancelled,no_show',
            'score' => 'nullable|integer|min:1|max:5',
            'recommendation' => 'nullable|in:hire,maybe,reject',
            'feedback' => 'nullable|string',
        ]);
        $applicant = HrApplicant::where('company_id', $companyId)->findOrFail($data['applicant_id']);
        if (! empty($data['interviewer_id'])) {
            \App\Models\User::where('company_id', $companyId)->findOrFail($data['interviewer_id']);
        }
        $data['company_id'] = $companyId;
        $interview = HrInterview::create($data);
        HrAudit::log('interview_scheduled', 'interview', $interview->id, null, HrAudit::snapshot($interview));
        if (! empty($data['interviewer_id'])) {
            HrAudit::notify($companyId, $data['interviewer_id'], 'Interview scheduled', "Interview with {$applicant->partner_name} on {$data['scheduled_at']}.", 'recruitment', 'interview', $interview->id);
        }
        return $this->success($interview, 'Interview scheduled', 201);
    }

    public function updateInterview(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $interview = HrInterview::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'scheduled_at' => 'sometimes|date',
            'mode' => 'sometimes|in:onsite,video,phone',
            'location' => 'nullable|string|max:200',
            'status' => 'sometimes|in:scheduled,completed,cancelled,no_show',
            'score' => 'nullable|integer|min:1|max:5',
            'recommendation' => 'nullable|in:hire,maybe,reject',
            'feedback' => 'nullable|string',
        ]);
        if (array_key_exists('feedback', $data) || array_key_exists('score', $data)) {
            if (($data['status'] ?? $interview->status) === 'scheduled') {
                $data['status'] = 'completed';
            }
        }
        $before = HrAudit::snapshot($interview);
        $interview->update($data);
        HrAudit::log('interview_updated', 'interview', $interview->id, $before, HrAudit::snapshot($interview));
        return $this->success($interview, 'Interview updated');
    }

    public function offers(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrOffer::where('company_id', $companyId)
            ->with(['applicant:id,partner_name,email,requisition_id,stage_id']);
        if ($request->filled('applicant_id')) {
            $query->where('applicant_id', $request->input('applicant_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        return $this->success($this->paginate($query, $request, [], ['id', 'status', 'offered_wage'], 'id'));
    }

    public function storeOffer(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'applicant_id' => 'required|integer',
            'offered_wage' => 'required|numeric|min:0',
            'currency_code' => 'sometimes|string|max:10',
            'proposed_start_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);
        HrApplicant::where('company_id', $companyId)->findOrFail($data['applicant_id']);
        $data['company_id'] = $companyId;
        $data['status'] = 'draft';
        $offer = HrOffer::create($data);
        HrAudit::log('offer_created', 'offer', $offer->id, null, HrAudit::snapshot($offer));
        return $this->success($offer, 'Offer created', 201);
    }

    public function offerAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $offer = HrOffer::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:sent,accepted,declined']);
        HrStateMachine::assert('offer', $offer->status, $data['target']);
        $before = HrAudit::snapshot($offer);
        $offer->status = $data['target'];
        if ($data['target'] === 'sent') {
            $offer->sent_at = now();
        }
        if (in_array($data['target'], ['accepted', 'declined'], true)) {
            $offer->responded_at = now();
        }
        $offer->save();
        HrAudit::log('offer_transition', 'offer', $offer->id, $before, HrAudit::snapshot($offer));
        return $this->success($offer->fresh(), 'Offer updated');
    }

    public function convertApplicant(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $applicant = HrApplicant::with(['requisition', 'jobPosition', 'stage'])->where('company_id', $companyId)->findOrFail($id);
        if ($applicant->employee_id) {
            return $this->error('Applicant has already been converted to an employee.', 422);
        }
        $acceptedOffer = HrOffer::where('company_id', $companyId)->where('applicant_id', $applicant->id)
            ->where('status', 'accepted')->orderByDesc('id')->first();
        if (! ($applicant->stage && $applicant->stage->is_hired) && ! $acceptedOffer) {
            return $this->error('Applicant must be in the hired stage or have an accepted offer before conversion.', 422);
        }

        $data = $request->validate([
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'hire_date' => 'nullable|date',
            'employee_type' => 'sometimes|in:employee,contractor,intern,trainee',
            'department_id' => 'nullable|integer',
            'job_position_id' => 'nullable|integer',
            'contract_type_id' => 'nullable|integer',
            'schedule_id' => 'nullable|integer',
            'wage' => 'nullable|numeric|min:0',
            'date_start' => 'nullable|date',
        ]);

        $nameParts = preg_split('/\s+/', trim($applicant->partner_name), 2);
        $firstName = $data['first_name'] ?? $nameParts[0];
        $lastName = $data['last_name'] ?? ($nameParts[1] ?? '');
        $workEmail = $applicant->email;
        if ($workEmail && HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)->where('work_email', $workEmail)->exists()) {
            return $this->error('An employee with the applicant email already exists. Update the applicant email before converting.', 422);
        }
        $departmentId = $data['department_id']
            ?? $applicant->requisition?->department_id
            ?? $applicant->jobPosition?->department_id;
        if ($departmentId) {
            \App\Models\Hr\HrDepartment::where('company_id', $companyId)->findOrFail($departmentId);
        }
        $jobPositionId = $data['job_position_id'] ?? $applicant->job_position_id ?? $applicant->requisition?->job_position_id;
        if ($jobPositionId) {
            HrJobPosition::where('company_id', $companyId)->findOrFail($jobPositionId);
        }
        if (! empty($data['contract_type_id'])) {
            \App\Models\Hr\HrContractType::where('company_id', $companyId)->findOrFail($data['contract_type_id']);
        }
        if (! empty($data['schedule_id'])) {
            \App\Models\Hr\HrWorkSchedule::where('company_id', $companyId)->findOrFail($data['schedule_id']);
        }
        $scheduleId = $data['schedule_id']
            ?? \App\Models\Hr\HrWorkSchedule::where('company_id', $companyId)->where('is_default', true)->value('id');
        $start = $data['date_start'] ?? $data['hire_date'] ?? $acceptedOffer?->proposed_start_date?->toDateString() ?? now()->toDateString();
        $wage = $data['wage'] ?? (float) ($acceptedOffer?->offered_wage ?? 0);

        $result = DB::transaction(function () use ($applicant, $companyId, $firstName, $lastName, $workEmail, $data, $departmentId, $jobPositionId, $scheduleId, $start, $wage, $request) {
            $employee = HrEmployee::create([
                'company_id' => $companyId,
                'employee_code' => $this->generateCode(HrEmployee::class, 'employee_code', 'EMP', $companyId),
                'first_name' => $firstName,
                'last_name' => $lastName,
                'work_email' => $workEmail,
                'phone' => $data['phone'] ?? $applicant->phone,
                'department_id' => $departmentId,
                'job_position_id' => $jobPositionId,
                'schedule_id' => $scheduleId,
                'employment_status' => 'active',
                'employee_type' => $data['employee_type'] ?? 'employee',
                'hire_date' => $data['hire_date'] ?? $start,
                'work_location' => $applicant->requisition?->department?->name,
            ]);
            HrEmployeeHistory::create([
                'company_id' => $companyId,
                'employee_id' => $employee->id,
                'change_type' => 'created',
                'field_name' => 'employment_status',
                'new_value' => 'active',
                'effective_date' => $data['hire_date'] ?? $start,
                'changed_by' => $request->user()->id,
                'note' => "Converted from applicant #{$applicant->id}",
            ]);
            $contract = HrEmploymentContract::create([
                'company_id' => $companyId,
                'employee_id' => $employee->id,
                'contract_type_id' => $data['contract_type_id']
                    ?? \App\Models\Hr\HrContractType::where('company_id', $companyId)->where('is_default', true)->value('id'),
                'code' => $this->generateCode(HrEmploymentContract::class, 'code', 'CNT', $companyId),
                'date_start' => $start,
                'wage' => round((float) $wage, 2),
                'currency_code' => $acceptedOffer?->currency_code ?? 'ETB',
                'schedule_id' => $scheduleId,
                'status' => 'active',
                'created_by' => $request->user()->id,
                'notes' => "Initial contract from recruitment conversion (applicant #{$applicant->id}).",
            ]);
            $applicant->update(['employee_id' => $employee->id, 'closed_at' => $applicant->closed_at ?? now()]);
            HrAudit::log('applicant_converted', 'applicant', $applicant->id, ['employee_id' => null], ['employee_id' => $employee->id, 'contract_id' => $contract->id]);
            HrAudit::log('employee_created', 'employee', $employee->id, null, HrAudit::snapshot($employee));
            if ($applicant->owner_id) {
                HrAudit::notify($companyId, $applicant->owner_id, 'Applicant hired', "{$applicant->partner_name} was converted to employee {$employee->employee_code}.", 'recruitment', 'employee', $employee->id);
            }
            return ['employee' => $employee, 'contract' => $contract];
        });

        return $this->success($result, 'Applicant converted to employee', 201);
    }
}
