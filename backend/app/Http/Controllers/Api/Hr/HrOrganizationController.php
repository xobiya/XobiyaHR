<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrJobPosition;
use App\Models\Hr\HrPublicHoliday;
use App\Models\Hr\HrWorkSchedule;
use App\Services\Hr\HrAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrOrganizationController extends HrController
{
    public function departments(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrDepartment::where('company_id', $companyId)->with(['manager:id,first_name,last_name']);
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
        }
        $departments = $query->orderBy('name')->get()->map(function ($d) use ($companyId) {
            $arr = $d->toArray();
            $arr['manager_name'] = $d->manager ? trim($d->manager->first_name.' '.$d->manager->last_name) : null;
            $arr['active_employees'] = HrEmployee::where('company_id', $companyId)
                ->where('department_id', $d->id)->where('employment_status', 'active')->count();
            $arr['total_employees'] = HrEmployee::where('company_id', $companyId)->where('department_id', $d->id)->count();
            $arr['budgeted_seats'] = (int) HrJobPosition::where('company_id', $companyId)
                ->where('department_id', $d->id)->where('active', true)->sum('budgeted_seats');
            return $arr;
        });
        if ($request->boolean('tree')) {
            return $this->success($this->buildTree($departments->toArray()));
        }
        return $this->success($departments);
    }

    private function buildTree(array $rows, $parentId = null): array
    {
        $tree = [];
        foreach ($rows as $row) {
            if (($row['parent_id'] ?? null) == $parentId) {
                $children = $this->buildTree($rows, $row['id']);
                if ($children) {
                    $row['children'] = $children;
                }
                $tree[] = $row;
            }
        }
        return $tree;
    }

    public function storeDepartment(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:40',
            'parent_id' => 'nullable|integer',
            'manager_id' => 'nullable|integer',
            'description' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);
        $exists = HrDepartment::withoutGlobalScopes()->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('name', $data['name'])->orWhere('code', $data['code']))->exists();
        if ($exists) {
            return $this->error('A department with this name or code already exists.', 422);
        }
        if (! empty($data['parent_id'])) {
            HrDepartment::where('company_id', $companyId)->findOrFail($data['parent_id']);
        }
        if (! empty($data['manager_id'])) {
            HrEmployee::where('company_id', $companyId)->findOrFail($data['manager_id']);
        }
        $data['company_id'] = $companyId;
        $dept = HrDepartment::create($data);
        HrAudit::log('department_created', 'department', $dept->id, null, HrAudit::snapshot($dept));
        return $this->success($dept, 'Department created', 201);
    }

    public function updateDepartment(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $dept = HrDepartment::where('company_id', $companyId)->findOrFail($id);
        $before = HrAudit::snapshot($dept);
        $data = $request->validate([
            'name' => 'sometimes|string|max:150',
            'code' => 'sometimes|string|max:40',
            'parent_id' => 'nullable|integer',
            'manager_id' => 'nullable|integer',
            'description' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);
        if (! empty($data['parent_id'])) {
            if ((int) $data['parent_id'] === (int) $dept->id) {
                return $this->error('A department cannot be its own parent.', 422);
            }
            $parent = HrDepartment::where('company_id', $companyId)->findOrFail($data['parent_id']);
            $cursor = $parent;
            while ($cursor) {
                if ((int) $cursor->id === (int) $dept->id) {
                    return $this->error('Department hierarchy cycle detected.', 422);
                }
                $cursor = $cursor->parent_id ? HrDepartment::where('company_id', $companyId)->find($cursor->parent_id) : null;
            }
        }
        if (! empty($data['manager_id'])) {
            HrEmployee::where('company_id', $companyId)->findOrFail($data['manager_id']);
        }
        $dept->update($data);
        HrAudit::log('department_updated', 'department', $dept->id, $before, HrAudit::snapshot($dept));
        return $this->success($dept, 'Department updated');
    }

    public function deleteDepartment(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $dept = HrDepartment::where('company_id', $companyId)->findOrFail($id);
        if (HrDepartment::where('company_id', $companyId)->where('parent_id', $dept->id)->exists()) {
            return $this->error('Cannot delete a department that has child departments.', 422);
        }
        if (HrEmployee::where('company_id', $companyId)->where('department_id', $dept->id)->exists()) {
            return $this->error('Cannot delete a department with assigned employees.', 422);
        }
        HrAudit::log('department_deleted', 'department', $dept->id, HrAudit::snapshot($dept));
        $dept->delete();
        return $this->success(['deleted' => true], 'Department deleted');
    }

    public function positions(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrJobPosition::where('company_id', $companyId)->with('department:id,name');
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('code', 'like', $term));
        }
        if ($request->filled('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $positions = $query->orderBy('title')->get()->map(function ($p) use ($companyId) {
            $filled = HrEmployee::where('company_id', $companyId)->where('job_position_id', $p->id)
                ->whereIn('employment_status', ['active', 'on_leave'])->count();
            $arr = $p->toArray();
            $arr['department_name'] = $p->department?->name;
            $arr['filled_seats'] = $filled;
            $arr['vacant_seats'] = max(0, (int) $p->budgeted_seats - $filled);
            return $arr;
        });
        return $this->success($positions);
    }

    public function storePosition(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'code' => 'required|string|max:40',
            'department_id' => 'nullable|integer',
            'reports_to_id' => 'nullable|integer',
            'manager_id' => 'nullable|integer',
            'grade' => 'nullable|string|max:40',
            'description' => 'nullable|string',
            'budgeted_seats' => 'sometimes|integer|min:0|max:1000',
            'no_of_recruitment' => 'sometimes|integer|min:0',
            'status' => 'sometimes|in:open,on_hold,closed',
            'active' => 'sometimes|boolean',
        ]);
        if (HrJobPosition::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $data['code'])->exists()) {
            return $this->error('A job position with this code already exists.', 422);
        }
        if (! empty($data['department_id'])) {
            HrDepartment::where('company_id', $companyId)->findOrFail($data['department_id']);
        }
        $data['company_id'] = $companyId;
        $position = HrJobPosition::create($data);
        HrAudit::log('position_created', 'job_position', $position->id, null, HrAudit::snapshot($position));
        return $this->success($position, 'Job position created', 201);
    }

    public function updatePosition(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $position = HrJobPosition::where('company_id', $companyId)->findOrFail($id);
        $before = HrAudit::snapshot($position);
        $data = $request->validate([
            'title' => 'sometimes|string|max:150',
            'code' => 'sometimes|string|max:40',
            'department_id' => 'nullable|integer',
            'reports_to_id' => 'nullable|integer',
            'manager_id' => 'nullable|integer',
            'grade' => 'nullable|string|max:40',
            'description' => 'nullable|string',
            'budgeted_seats' => 'sometimes|integer|min:0|max:1000',
            'no_of_recruitment' => 'sometimes|integer|min:0',
            'status' => 'sometimes|in:open,on_hold,closed',
            'active' => 'sometimes|boolean',
        ]);
        if (! empty($data['department_id'])) {
            HrDepartment::where('company_id', $companyId)->findOrFail($data['department_id']);
        }
        if (! empty($data['reports_to_id'])) {
            if ((int) $data['reports_to_id'] === (int) $position->id) {
                return $this->error('A position cannot report to itself.', 422);
            }
            $cursor = HrJobPosition::where('company_id', $companyId)->findOrFail($data['reports_to_id']);
            while ($cursor) {
                if ((int) $cursor->id === (int) $position->id) {
                    return $this->error('Position hierarchy cycle detected.', 422);
                }
                $cursor = $cursor->reports_to_id ? HrJobPosition::where('company_id', $companyId)->find($cursor->reports_to_id) : null;
            }
        }
        $position->update($data);
        HrAudit::log('position_updated', 'job_position', $position->id, $before, HrAudit::snapshot($position));
        return $this->success($position, 'Job position updated');
    }

    public function deletePosition(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $position = HrJobPosition::where('company_id', $companyId)->findOrFail($id);
        if (HrEmployee::where('company_id', $companyId)->where('job_position_id', $position->id)->exists()) {
            return $this->error('Cannot delete a job position currently assigned to employees.', 422);
        }
        HrAudit::log('position_deleted', 'job_position', $position->id, HrAudit::snapshot($position));
        $position->delete();
        return $this->success(['deleted' => true], 'Job position deleted');
    }

    public function schedules(Request $request)
    {
        return $this->success(HrWorkSchedule::where('company_id', $this->companyId($request))->orderBy('name')->get());
    }

    public function storeSchedule(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'hours_per_day' => 'required|numeric|min:1|max:24',
            'working_days' => 'required|array|min:1',
            'working_days.*' => 'integer|between:1,7',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'is_default' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
        ]);
        if (HrWorkSchedule::where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('A work schedule with this name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        if (! empty($data['is_default'])) {
            HrWorkSchedule::where('company_id', $companyId)->update(['is_default' => false]);
        }
        $schedule = HrWorkSchedule::create($data);
        HrAudit::log('schedule_created', 'work_schedule', $schedule->id, null, HrAudit::snapshot($schedule));
        return $this->success($schedule, 'Work schedule created', 201);
    }

    public function updateSchedule(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $schedule = HrWorkSchedule::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'hours_per_day' => 'sometimes|numeric|min:1|max:24',
            'working_days' => 'sometimes|array|min:1',
            'working_days.*' => 'integer|between:1,7',
            'start_time' => 'sometimes|date_format:H:i',
            'end_time' => 'sometimes|date_format:H:i',
            'is_default' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
        ]);
        if (! empty($data['is_default'])) {
            HrWorkSchedule::where('company_id', $companyId)->where('id', '!=', $schedule->id)->update(['is_default' => false]);
        }
        $schedule->update($data);
        return $this->success($schedule, 'Work schedule updated');
    }

    public function deleteSchedule(Request $request, $id)
    {
        $schedule = HrWorkSchedule::where('company_id', $this->companyId($request))->findOrFail($id);
        if (HrEmployee::where('company_id', $schedule->company_id)->where('schedule_id', $schedule->id)->exists()) {
            return $this->error('Cannot delete a schedule assigned to employees.', 422);
        }
        $schedule->delete();
        return $this->success(['deleted' => true], 'Work schedule deleted');
    }

    public function holidays(Request $request)
    {
        $query = HrPublicHoliday::where('company_id', $this->companyId($request));
        if ($request->filled('year')) {
            $query->whereYear('holiday_date', (int) $request->input('year'));
        }
        return $this->success($query->orderBy('holiday_date')->get());
    }

    public function storeHoliday(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'holiday_date' => 'required|date',
        ]);
        if (HrPublicHoliday::withoutGlobalScopes()->where('company_id', $companyId)->where('holiday_date', $data['holiday_date'])->exists()) {
            return $this->error('A public holiday already exists for this date.', 422);
        }
        $data['company_id'] = $companyId;
        $holiday = HrPublicHoliday::create($data);
        return $this->success($holiday, 'Public holiday created', 201);
    }

    public function deleteHoliday(Request $request, $id)
    {
        $holiday = HrPublicHoliday::where('company_id', $this->companyId($request))->findOrFail($id);
        $holiday->delete();
        return $this->success(['deleted' => true], 'Public holiday deleted');
    }

    public function orgChart(Request $request)
    {
        $companyId = $this->companyId($request);
        $employees = HrEmployee::where('company_id', $companyId)
            ->where('employment_status', '!=', 'terminated')
            ->with(['department:id,name', 'jobPosition:id,title'])
            ->orderBy('first_name')->get();

        $nodes = [];
        foreach ($employees as $e) {
            $nodes[$e->id] = [
                'id' => $e->id,
                'employee_code' => $e->employee_code,
                'name' => trim($e->first_name.' '.$e->last_name),
                'email' => $e->work_email,
                'department' => $e->department?->name,
                'position' => $e->jobPosition?->title,
                'reports_to_id' => $e->reports_to_id,
                'manager_id' => $e->manager_id,
                'children' => [],
            ];
        }
        $roots = [];
        foreach ($nodes as $id => &$node) {
            $parentId = $node['reports_to_id'] ?: $node['manager_id'];
            if ($parentId && isset($nodes[$parentId])) {
                $nodes[$parentId]['children'][] = &$node;
            } else {
                $roots[] = &$node;
            }
        }
        unset($node);
        return $this->success($roots);
    }
}
