<?php

namespace App\Http\Controllers\Api\Hr;

use App\Exceptions\HrWorkflowException;
use App\Models\Hr\HrAttachment;
use App\Models\Hr\HrCertification;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrEmployeeSkill;
use App\Models\Hr\HrSkill;
use App\Models\Hr\HrTrainingEnrollment;
use App\Models\Hr\HrTrainingProgram;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAttachmentService;
use App\Services\Hr\HrAudit;
use App\Services\Hr\HrStateMachine;
use Illuminate\Http\Request;

/**
 * Skills catalogue, employee skill profiles, certifications and training
 * program/enrollment management.
 */
class HrTrainingController extends HrController
{
    public function __construct(private readonly HrAttachmentService $attachments)
    {
    }

    private function canManage(Request $request): bool
    {
        return HrAccess::can($request->user(), 'training.manage');
    }

    private function assertEmployeeScope(Request $request, int $employeeId): void
    {
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($employeeId, $scoped, true)) {
            abort(403, 'Forbidden: employee is outside your department scope.');
        }
    }

    // ---- Skills catalogue ----
    public function skills(Request $request)
    {
        $query = HrSkill::where('company_id', $this->companyId($request));
        if ($request->boolean('active_only')) {
            $query->where('active', true);
        }
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }
        return $this->success($query->orderBy('category')->orderBy('name')->get());
    }

    public function storeSkill(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'category' => 'sometimes|string|max:100',
            'name' => 'required|string|max:150',
            'description' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);
        if (HrSkill::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('A skill with this name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        $data['category'] = $data['category'] ?? 'General';
        $skill = HrSkill::create($data);
        HrAudit::log('skill_created', 'skill', $skill->id, null, HrAudit::snapshot($skill));
        return $this->success($skill, 'Skill created', 201);
    }

    public function updateSkill(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $skill = HrSkill::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'category' => 'sometimes|string|max:100',
            'name' => 'sometimes|string|max:150',
            'description' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);
        if (isset($data['name']) && HrSkill::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('name', $data['name'])->where('id', '!=', $skill->id)->exists()) {
            return $this->error('A skill with this name already exists.', 422);
        }
        $before = HrAudit::snapshot($skill);
        $skill->update($data);
        HrAudit::log('skill_updated', 'skill', $skill->id, $before, HrAudit::snapshot($skill));
        return $this->success($skill, 'Skill updated');
    }

    public function deleteSkill(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $skill = HrSkill::where('company_id', $companyId)->findOrFail($id);
        if (HrEmployeeSkill::withoutGlobalScopes()->where('skill_id', $skill->id)->exists()
            || HrCertification::withoutGlobalScopes()->where('skill_id', $skill->id)->exists()) {
            return $this->error('Skill is in use; deactivate it instead.', 422);
        }
        $skill->delete();
        return $this->success(['deleted' => true], 'Skill deleted');
    }

    // ---- Employee skills ----
    public function employeeSkills(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrEmployeeSkill::where('company_id', $companyId)
            ->with(['skill:id,name,category', 'employee:id,employee_code,first_name,last_name,department_id']);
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
        if ($request->filled('skill_id')) {
            $query->where('skill_id', $request->input('skill_id'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'proficiency_level', 'validated_years'], 'id');
        $result['data'] = collect($result['data'])->map(function ($s) {
            $s['employee_name'] = isset($s['employee']) ? trim($s['employee']['first_name'].' '.$s['employee']['last_name']) : null;
            $s['skill_name'] = $s['skill']['name'] ?? null;
            $s['skill_category'] = $s['skill']['category'] ?? null;
            unset($s['employee'], $s['skill']);
            return $s;
        })->all();
        return $this->success($result);
    }

    public function storeEmployeeSkill(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'skill_id' => 'required|integer',
            'proficiency_level' => 'sometimes|integer|min:1|max:5',
            'validated_years' => 'sometimes|numeric|min:0|max:60',
            'notes' => 'nullable|string',
        ]);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        $this->assertEmployeeScope($request, $employee->id);
        $skill = HrSkill::where('company_id', $companyId)->findOrFail($data['skill_id']);
        if (HrEmployeeSkill::withoutGlobalScopes()->where('employee_id', $employee->id)->where('skill_id', $skill->id)->exists()) {
            return $this->error('Employee already has this skill recorded.', 422);
        }
        $record = HrEmployeeSkill::create([
            'company_id' => $companyId,
            'employee_id' => $employee->id,
            'skill_id' => $skill->id,
            'proficiency_level' => $data['proficiency_level'] ?? 1,
            'validated_years' => $data['validated_years'] ?? 0,
            'notes' => $data['notes'] ?? null,
        ]);
        HrAudit::log('employee_skill_created', 'employee_skill', $record->id, null, HrAudit::snapshot($record));
        return $this->success($record->load('skill:id,name,category'), 'Employee skill recorded', 201);
    }

    public function updateEmployeeSkill(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $record = HrEmployeeSkill::where('company_id', $companyId)->findOrFail($id);
        $this->assertEmployeeScope($request, $record->employee_id);
        $data = $request->validate([
            'proficiency_level' => 'sometimes|integer|min:1|max:5',
            'validated_years' => 'sometimes|numeric|min:0|max:60',
            'notes' => 'nullable|string',
        ]);
        $before = HrAudit::snapshot($record);
        $record->update($data);
        HrAudit::log('employee_skill_updated', 'employee_skill', $record->id, $before, HrAudit::snapshot($record));
        return $this->success($record->fresh('skill:id,name,category'), 'Employee skill updated');
    }

    public function deleteEmployeeSkill(Request $request, $id)
    {
        $record = HrEmployeeSkill::where('company_id', $this->companyId($request))->findOrFail($id);
        $this->assertEmployeeScope($request, $record->employee_id);
        HrAudit::log('employee_skill_deleted', 'employee_skill', $record->id, HrAudit::snapshot($record));
        $record->delete();
        return $this->success(['deleted' => true], 'Employee skill removed');
    }

    // ---- Certifications ----
    public function certifications(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrCertification::where('company_id', $companyId)
            ->with(['skill:id,name', 'employee:id,employee_code,first_name,last_name,department_id']);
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
        if ($request->boolean('expiring')) {
            $query->whereNotNull('expires_on')->whereBetween('expires_on', [now()->toDateString(), now()->addDays(60)->toDateString()]);
        }
        if ($request->boolean('expired')) {
            $query->whereNotNull('expires_on')->where('expires_on', '<', now()->toDateString());
        }
        $result = $this->paginate($query, $request, ['name', 'issuing_body', 'credential_id'], ['id', 'expires_on', 'issued_on'], 'id');
        $result['data'] = collect($result['data'])->map(function ($c) {
            $c['employee_name'] = isset($c['employee']) ? trim($c['employee']['first_name'].' '.$c['employee']['last_name']) : null;
            $c['skill_name'] = $c['skill']['name'] ?? null;
            $c['is_expired'] = $c['expires_on'] && $c['expires_on'] < now()->toDateString();
            unset($c['employee'], $c['skill']);
            return $c;
        })->all();
        return $this->success($result);
    }

    private function certificationRules(Request $request, bool $partial = false): array
    {
        $rules = [
            'employee_id' => $partial ? 'sometimes|integer' : 'required|integer',
            'skill_id' => 'nullable|integer',
            'name' => $partial ? 'sometimes|string|max:150' : 'required|string|max:150',
            'issuing_body' => 'nullable|string|max:150',
            'credential_id' => 'nullable|string|max:100',
            'issued_on' => 'nullable|date',
            'expires_on' => 'nullable|date',
            'attachment' => 'nullable|file|max:5120',
        ];

        // expires_on may only be constrained to issued_on when issued_on is provided.
        if ($request->filled('issued_on')) {
            $rules['expires_on'] = 'nullable|date|after_or_equal:issued_on';
        }

        return $request->validate($rules);
    }

    public function storeCertification(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $this->certificationRules($request);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        $this->assertEmployeeScope($request, $employee->id);
        if (! empty($data['skill_id'])) {
            HrSkill::where('company_id', $companyId)->findOrFail($data['skill_id']);
        }
        $attachmentId = null;
        if ($request->hasFile('attachment')) {
            try {
                $attachmentId = $this->attachments->store($request->file('attachment'), $companyId, 'certificate', $employee->id, false, $request->user()->id)->id;
            } catch (HrWorkflowException $e) {
                return $this->error($e->getMessage(), 422);
            }
        }
        unset($data['attachment']);
        $data['company_id'] = $companyId;
        $data['attachment_id'] = $attachmentId;
        $cert = HrCertification::create($data);
        HrAudit::log('certification_created', 'certification', $cert->id, null, HrAudit::snapshot($cert));
        return $this->success($cert, 'Certification recorded', 201);
    }

    public function updateCertification(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $cert = HrCertification::where('company_id', $companyId)->findOrFail($id);
        $this->assertEmployeeScope($request, $cert->employee_id);
        $data = $this->certificationRules($request, true);
        if (! empty($data['skill_id'])) {
            HrSkill::where('company_id', $companyId)->findOrFail($data['skill_id']);
        }
        $before = HrAudit::snapshot($cert);
        if ($request->hasFile('attachment')) {
            try {
                $attachment = $this->attachments->store($request->file('attachment'), $companyId, 'certificate', $cert->employee_id, false, $request->user()->id);
                $data['attachment_id'] = $attachment->id;
                if ($cert->attachment_id) {
                    $old = HrAttachment::where('company_id', $companyId)->find($cert->attachment_id);
                    if ($old) {
                        $this->attachments->delete($old);
                    }
                }
            } catch (HrWorkflowException $e) {
                return $this->error($e->getMessage(), 422);
            }
        }
        unset($data['attachment'], $data['employee_id']);
        $cert->update($data);
        HrAudit::log('certification_updated', 'certification', $cert->id, $before, HrAudit::snapshot($cert));
        return $this->success($cert->fresh(), 'Certification updated');
    }

    public function deleteCertification(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $cert = HrCertification::where('company_id', $companyId)->findOrFail($id);
        $this->assertEmployeeScope($request, $cert->employee_id);
        if ($cert->attachment_id) {
            $attachment = HrAttachment::where('company_id', $companyId)->find($cert->attachment_id);
            if ($attachment) {
                $this->attachments->delete($attachment);
            }
        }
        HrAudit::log('certification_deleted', 'certification', $cert->id, HrAudit::snapshot($cert));
        $cert->delete();
        return $this->success(['deleted' => true], 'Certification deleted');
    }

    // ---- Training programs ----
    public function programs(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrTrainingProgram::where('company_id', $companyId);
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $result = $this->paginate($query, $request, ['code', 'title', 'instructor'], ['id', 'date_start', 'status', 'title'], 'id');
        $result['data'] = collect($result['data'])->map(function ($p) use ($companyId) {
            $active = HrTrainingEnrollment::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('program_id', $p['id'])->where('status', '!=', 'cancelled')->count();
            $p['enrollments_count'] = $active;
            $p['seats_remaining'] = $p['capacity'] !== null ? max(0, (int) $p['capacity'] - $active) : null;
            return $p;
        })->all();
        return $this->success($result);
    }

    private function programRules(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'code' => 'nullable|string|max:40',
            'title' => $partial ? 'sometimes|string|max:180' : 'required|string|max:180',
            'description' => 'nullable|string',
            'instructor' => 'nullable|string|max:150',
            'duration_hours' => 'sometimes|integer|min:0|max:10000',
            'capacity' => 'nullable|integer|min:1|max:100000',
            'date_start' => 'nullable|date',
            'date_end' => 'nullable|date|after_or_equal:date_start',
            'prerequisites' => 'nullable|string',
        ]);
    }

    public function storeProgram(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $this->programRules($request);
        $code = ! empty($data['code']) ? $data['code'] : $this->generateCode(HrTrainingProgram::class, 'code', 'TRN', $companyId);
        if (HrTrainingProgram::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $code)->exists()) {
            return $this->error('A training program with this code already exists.', 422);
        }
        $program = HrTrainingProgram::create([
            'company_id' => $companyId,
            'code' => $code,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'instructor' => $data['instructor'] ?? null,
            'duration_hours' => $data['duration_hours'] ?? 0,
            'capacity' => $data['capacity'] ?? null,
            'date_start' => $data['date_start'] ?? null,
            'date_end' => $data['date_end'] ?? null,
            'prerequisites' => $data['prerequisites'] ?? null,
            'status' => 'draft',
        ]);
        HrAudit::log('training_program_created', 'training_program', $program->id, null, HrAudit::snapshot($program));
        return $this->success($program, 'Training program created', 201);
    }

    public function updateProgram(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $program = HrTrainingProgram::where('company_id', $companyId)->findOrFail($id);
        if (in_array($program->status, ['completed', 'cancelled'], true)) {
            return $this->error('Completed or cancelled programs cannot be edited.', 422);
        }
        $data = $this->programRules($request, true);
        if (isset($data['code']) && ! empty($data['code']) && HrTrainingProgram::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('code', $data['code'])->where('id', '!=', $program->id)->exists()) {
            return $this->error('A training program with this code already exists.', 422);
        }
        if (empty($data['code'])) {
            unset($data['code']);
        }
        $before = HrAudit::snapshot($program);
        $program->update($data);
        HrAudit::log('training_program_updated', 'training_program', $program->id, $before, HrAudit::snapshot($program));
        return $this->success($program, 'Training program updated');
    }

    public function deleteProgram(Request $request, $id)
    {
        $program = HrTrainingProgram::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrTrainingEnrollment::withoutGlobalScopes()->where('program_id', $program->id)->exists()) {
            return $this->error('Program has enrollments; cancel it instead.', 422);
        }
        HrAudit::log('training_program_deleted', 'training_program', $program->id, HrAudit::snapshot($program));
        $program->delete();
        return $this->success(['deleted' => true], 'Training program deleted');
    }

    public function programAction(Request $request, $id)
    {
        $program = HrTrainingProgram::where('company_id', $this->companyId($request))->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:open,ongoing,completed,cancelled']);
        HrStateMachine::assert('training_program', $program->status, $data['target']);
        $before = HrAudit::snapshot($program);
        $program->update(['status' => $data['target']]);
        HrAudit::log('training_program_'.$data['target'], 'training_program', $program->id, $before, HrAudit::snapshot($program));
        return $this->success($program, 'Training program updated');
    }

    // ---- Enrollments ----
    public function enrollments(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrTrainingEnrollment::where('company_id', $companyId)
            ->with(['program:id,code,title,status,date_start,date_end,capacity', 'employee:id,employee_code,first_name,last_name,department_id']);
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
        if ($request->filled('program_id')) {
            $query->where('program_id', $request->input('program_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'status', 'score', 'created_at'], 'id');
        $result['data'] = collect($result['data'])->map(function ($e) {
            $e['employee_name'] = isset($e['employee']) ? trim($e['employee']['first_name'].' '.$e['employee']['last_name']) : null;
            $e['employee_code'] = $e['employee']['employee_code'] ?? null;
            $e['program_title'] = $e['program']['title'] ?? null;
            $e['program_code'] = $e['program']['code'] ?? null;
            $e['program_status'] = $e['program']['status'] ?? null;
            unset($e['employee'], $e['program']);
            return $e;
        })->all();
        return $this->success($result);
    }

    public function storeEnrollment(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'program_id' => 'required|integer',
            'employee_id' => 'nullable|integer',
            'notes' => 'nullable|string',
        ]);
        $manage = $this->canManage($request);
        if ($manage && ! empty($data['employee_id'])) {
            $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
            $this->assertEmployeeScope($request, $employee->id);
        } else {
            $employee = $this->currentEmployee($request);
            if (! $employee) {
                return $this->error('No employee profile is linked to your user account.', 422);
            }
        }
        $program = HrTrainingProgram::where('company_id', $companyId)->findOrFail($data['program_id']);
        $allowedStatuses = $manage ? ['open', 'ongoing'] : ['open'];
        if (! in_array($program->status, $allowedStatuses, true)) {
            return $this->error('Training program is not open for enrollment.', 422);
        }
        if ($program->capacity !== null) {
            $active = HrTrainingEnrollment::withoutGlobalScopes()->where('company_id', $companyId)
                ->where('program_id', $program->id)->where('status', '!=', 'cancelled')->count();
            if ($active >= (int) $program->capacity) {
                return $this->error('Training program is full.', 422);
            }
        }
        $existing = HrTrainingEnrollment::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('program_id', $program->id)->where('employee_id', $employee->id)->first();
        if ($existing && $existing->status !== 'cancelled') {
            return $this->error('Employee is already enrolled in this program.', 422);
        }
        if ($existing) {
            $existing->update(['status' => 'enrolled', 'score' => null, 'completed_at' => null, 'notes' => $data['notes'] ?? $existing->notes]);
            $enrollment = $existing;
        } else {
            $enrollment = HrTrainingEnrollment::create([
                'company_id' => $companyId,
                'program_id' => $program->id,
                'employee_id' => $employee->id,
                'status' => 'enrolled',
                'notes' => $data['notes'] ?? null,
            ]);
        }
        HrAudit::log('training_enrolled', 'training_enrollment', $enrollment->id, null, HrAudit::snapshot($enrollment));
        if ($program->title) {
            $recipient = HrEmployee::withoutGlobalScopes()->where('id', $employee->id)->value('user_id');
            if ($recipient && $recipient !== $request->user()->id) {
                HrAudit::notify($companyId, $recipient, 'Training enrollment', "You are enrolled in {$program->title}.", 'training', 'training_enrollment', $enrollment->id);
            }
        }
        return $this->success($enrollment->load(['program:id,code,title,status'], 'employee:id,employee_code,first_name,last_name'), 'Enrolled in training', 201);
    }

    public function enrollmentAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $enrollment = HrTrainingEnrollment::where('company_id', $companyId)->with('program')->findOrFail($id);
        $data = $request->validate([
            'target' => 'required|in:in_progress,completed,cancelled',
            'score' => 'nullable|numeric|min:0|max:100',
            'notes' => 'nullable|string',
        ]);
        $manage = $this->canManage($request);
        $own = $this->currentEmployee($request);
        $isOwn = $own && (int) $own->id === (int) $enrollment->employee_id;
        if ($manage) {
            $this->assertEmployeeScope($request, $enrollment->employee_id);
        } elseif (! $isOwn) {
            return $this->error('Forbidden: you can only manage your own enrollments.', 403);
        } elseif ($data['target'] !== 'cancelled') {
            return $this->error('Forbidden: employees can only cancel their own enrollment.', 403);
        }
        $target = $data['target'];
        HrStateMachine::assert('training_enrollment', $enrollment->status, $target);
        $before = HrAudit::snapshot($enrollment);
        $updates = ['status' => $target];
        if (array_key_exists('score', $data)) {
            $updates['score'] = $data['score'];
        }
        if (array_key_exists('notes', $data)) {
            $updates['notes'] = $data['notes'];
        }
        if ($target === 'completed') {
            $updates['completed_at'] = now();
        }
        $enrollment->update($updates);
        HrAudit::log('training_enrollment_'.$target, 'training_enrollment', $enrollment->id, $before, HrAudit::snapshot($enrollment));
        $recipient = HrEmployee::withoutGlobalScopes()->where('id', $enrollment->employee_id)->value('user_id');
        if ($recipient && ! $isOwn && in_array($target, ['completed', 'cancelled'], true)) {
            $title = $enrollment->program?->title ?? 'Training';
            HrAudit::notify($companyId, $recipient, 'Training enrollment '.$target, "Your enrollment in {$title} is now {$target}.", 'training', 'training_enrollment', $enrollment->id);
        }
        return $this->success($enrollment->fresh(['program:id,code,title,status', 'employee:id,employee_code,first_name,last_name']), 'Enrollment updated');
    }
}
