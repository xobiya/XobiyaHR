<?php

namespace App\Http\Controllers\Api\Hr;

use App\Models\Hr\HrAttendance;
use App\Models\Hr\HrAttendanceCorrection;
use App\Models\Hr\HrAttendanceDevice;
use App\Models\Hr\HrAttendancePolicy;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrOvertimeRecord;
use App\Models\Hr\HrWorkSchedule;
use App\Services\Hr\HrAccess;
use App\Services\Hr\HrAudit;
use Carbon\Carbon;
use Illuminate\Http\Request;

class HrAttendanceController extends HrController
{
    private function policy(int $companyId): HrAttendancePolicy
    {
        $policy = HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $companyId)->where('is_default', true)->first()
            ?? HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $companyId)->orderBy('id')->first();
        if (! $policy) {
            $policy = HrAttendancePolicy::create([
                'company_id' => $companyId,
                'name' => 'Default Policy',
                'overtime_enabled' => true,
                'is_default' => true,
            ]);
        }
        return $policy;
    }

    private function schedule(?HrEmployee $employee, int $companyId): ?HrWorkSchedule
    {
        return ($employee?->schedule_id ? HrWorkSchedule::withoutGlobalScopes()->find($employee->schedule_id) : null)
            ?? HrWorkSchedule::withoutGlobalScopes()->where('company_id', $companyId)->where('is_default', true)->first();
    }

    /**
     * Compute worked, late, early-departure and overtime minutes from the schedule and policy.
     */
    public function computeMetrics(HrAttendance $attendance): HrAttendance
    {
        $companyId = $attendance->company_id;
        $employee = HrEmployee::withTrashed()->withoutGlobalScopes()->find($attendance->employee_id);
        $schedule = $this->schedule($employee, $companyId);
        $policy = $this->policy($companyId);
        $checkIn = Carbon::parse($attendance->check_in);
        $checkOut = $attendance->check_out ? Carbon::parse($attendance->check_out) : null;

        $attendance->worked_minutes = $checkOut ? max(0, (int) $checkIn->diffInMinutes($checkOut, false)) : 0;
        $attendance->late_minutes = 0;
        $attendance->early_departure_minutes = 0;
        $attendance->overtime_minutes = 0;

        if ($schedule && $checkOut) {
            $date = Carbon::parse($attendance->attendance_date)->toDateString();
            $shiftStart = Carbon::parse($date.' '.$schedule->start_time);
            $shiftEnd = Carbon::parse($date.' '.$schedule->end_time);
            if ($shiftEnd->lte($shiftStart)) {
                $shiftEnd->addDay();
            }
            $scheduledMinutes = max(0, (int) $shiftStart->diffInMinutes($shiftEnd));

            if ($checkIn->gt($shiftStart->copy()->addMinutes((int) $policy->grace_minutes))) {
                $attendance->late_minutes = (int) $shiftStart->diffInMinutes($checkIn);
            }
            if ($checkOut->lt($shiftEnd->copy()->subMinutes((int) $policy->early_departure_grace_minutes))) {
                $attendance->early_departure_minutes = (int) $checkOut->diffInMinutes($shiftEnd);
            }
            $worked = (int) $attendance->worked_minutes;
            if ($policy->overtime_enabled && $worked > $scheduledMinutes) {
                $excess = $worked - $scheduledMinutes;
                if ($excess >= (int) $policy->overtime_min_minutes) {
                    $attendance->overtime_minutes = $excess;
                }
            }
        }
        $attendance->status = $checkOut ? 'closed' : 'open';
        $attendance->save();
        return $attendance;
    }

    private function resolveSelfEmployee(Request $request, ?int $requestedId = null): ?HrEmployee
    {
        $canManage = HrAccess::can($request->user(), 'attendance.manage');
        if ($canManage && $requestedId) {
            return HrEmployee::where('company_id', $this->companyId($request))->find($requestedId);
        }
        return $this->currentEmployee($request);
    }

    public function policies(Request $request)
    {
        return $this->success(HrAttendancePolicy::where('company_id', $this->companyId($request))->orderByDesc('is_default')->orderBy('name')->get());
    }

    public function storePolicy(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'grace_minutes' => 'sometimes|integer|min:0|max:240',
            'early_departure_grace_minutes' => 'sometimes|integer|min:0|max:240',
            'overtime_enabled' => 'sometimes|boolean',
            'overtime_min_minutes' => 'sometimes|integer|min:0|max:480',
            'is_default' => 'sometimes|boolean',
        ]);
        if (HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $companyId)->where('name', $data['name'])->exists()) {
            return $this->error('An attendance policy with this name already exists.', 422);
        }
        $data['company_id'] = $companyId;
        if (! empty($data['is_default'])) {
            HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $companyId)->update(['is_default' => false]);
        }
        $policy = HrAttendancePolicy::create($data);
        HrAudit::log('attendance_policy_created', 'attendance_policy', $policy->id, null, HrAudit::snapshot($policy));
        return $this->success($policy, 'Policy created', 201);
    }

    public function updatePolicy(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $policy = HrAttendancePolicy::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|string|max:120',
            'grace_minutes' => 'sometimes|integer|min:0|max:240',
            'early_departure_grace_minutes' => 'sometimes|integer|min:0|max:240',
            'overtime_enabled' => 'sometimes|boolean',
            'overtime_min_minutes' => 'sometimes|integer|min:0|max:480',
            'is_default' => 'sometimes|boolean',
        ]);
        if (! empty($data['is_default'])) {
            HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $companyId)->where('id', '!=', $policy->id)->update(['is_default' => false]);
        }
        $before = HrAudit::snapshot($policy);
        $policy->update($data);
        HrAudit::log('attendance_policy_updated', 'attendance_policy', $policy->id, $before, HrAudit::snapshot($policy));
        return $this->success($policy, 'Policy updated');
    }

    public function deletePolicy(Request $request, $id)
    {
        $policy = HrAttendancePolicy::where('company_id', $this->companyId($request))->findOrFail($id);
        if ($policy->is_default && HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $policy->company_id)->count() > 1) {
            HrAttendancePolicy::withoutGlobalScopes()->where('company_id', $policy->company_id)->where('id', '!=', $policy->id)->orderBy('id')->first()?->update(['is_default' => true]);
        }
        $policy->delete();
        return $this->success(['deleted' => true], 'Policy deleted');
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrAttendance::where('company_id', $companyId)->with(['employee:id,employee_code,first_name,last_name,department_id']);
        $canManage = HrAccess::can($request->user(), 'attendance.manage');
        if (! $canManage) {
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
        if ($request->filled('date_from')) {
            $query->where('attendance_date', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('attendance_date', '<=', $request->input('date_to'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('date')) {
            $query->where('attendance_date', $request->input('date'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'attendance_date', 'check_in', 'status', 'worked_minutes'], 'attendance_date');
        $result['data'] = collect($result['data'])->map(function ($a) {
            $a['employee_name'] = isset($a['employee']) ? trim($a['employee']['first_name'].' '.$a['employee']['last_name']) : null;
            $a['employee_code'] = $a['employee']['employee_code'] ?? null;
            unset($a['employee']);
            return $a;
        })->all();
        return $this->success($result);
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'attendance_date' => 'required|date',
            'check_in' => 'required|date',
            'check_out' => 'nullable|date|after:check_in',
            'notes' => 'nullable|string',
            'source' => 'sometimes|in:manual,biometric,kiosk,import',
        ]);
        $employee = HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        $date = Carbon::parse($data['attendance_date'])->toDateString();
        if (HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)->where('employee_id', $employee->id)->where('attendance_date', $date)->exists()) {
            return $this->error('Attendance already recorded for this employee on this date.', 422);
        }
        $data['company_id'] = $companyId;
        $data['attendance_date'] = $date;
        $data['source'] = $data['source'] ?? 'manual';
        $attendance = HrAttendance::create($data);
        $this->computeMetrics($attendance);
        $this->syncOvertime($attendance);
        HrAudit::log('attendance_created', 'attendance', $attendance->id, null, HrAudit::snapshot($attendance));
        return $this->success($attendance->fresh(), 'Attendance recorded', 201);
    }

    public function checkIn(Request $request)
    {
        $companyId = $this->companyId($request);
        $request->validate([
            'employee_id' => 'nullable|integer',
            'check_in' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);
        $employee = $this->resolveSelfEmployee($request, $request->input('employee_id') ? (int) $request->input('employee_id') : null);
        if (! $employee) {
            return $this->error('No employee profile is linked to your user account.', 422);
        }
        $time = $request->filled('check_in') ? Carbon::parse($request->input('check_in')) : now();
        if (! HrAccess::can($request->user(), 'attendance.manage')) {
            $time = now();
        }
        $date = $time->toDateString();
        $existing = HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('employee_id', $employee->id)->where('attendance_date', $date)->first();
        if ($existing) {
            return $this->error($existing->check_out ? 'Attendance already completed for today.' : 'You are already checked in.', 422);
        }
        $attendance = HrAttendance::create([
            'company_id' => $companyId,
            'employee_id' => $employee->id,
            'attendance_date' => $date,
            'check_in' => $time,
            'source' => HrAccess::can($request->user(), 'attendance.manage') && $request->filled('check_in') ? 'manual' : 'kiosk',
            'status' => 'open',
            'notes' => $request->input('notes'),
        ]);
        HrAudit::log('attendance_check_in', 'attendance', $attendance->id, null, HrAudit::snapshot($attendance));
        return $this->success($attendance, 'Checked in', 201);
    }

    public function checkOut(Request $request)
    {
        $companyId = $this->companyId($request);
        $request->validate([
            'employee_id' => 'nullable|integer',
            'check_out' => 'nullable|date',
        ]);
        $employee = $this->resolveSelfEmployee($request, $request->input('employee_id') ? (int) $request->input('employee_id') : null);
        if (! $employee) {
            return $this->error('No employee profile is linked to your user account.', 422);
        }
        $today = now()->toDateString();
        $attendance = HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('employee_id', $employee->id)->whereNull('check_out')
            ->where('attendance_date', $today)->orderByDesc('id')->first();
        if (! $attendance) {
            return $this->error('No open check-in found for today.', 422);
        }
        $time = $request->filled('check_out') && HrAccess::can($request->user(), 'attendance.manage')
            ? Carbon::parse($request->input('check_out')) : now();
        if ($time->lte(Carbon::parse($attendance->check_in))) {
            return $this->error('Check-out time must be after check-in time.', 422);
        }
        $attendance->check_out = $time;
        $this->computeMetrics($attendance);
        $this->syncOvertime($attendance);
        HrAudit::log('attendance_check_out', 'attendance', $attendance->id, null, HrAudit::snapshot($attendance));
        return $this->success($attendance->fresh(), 'Checked out');
    }

    private function syncOvertime(HrAttendance $attendance): void
    {
        if ($attendance->overtime_minutes <= 0) {
            return;
        }
        $exists = HrOvertimeRecord::withoutGlobalScopes()->where('company_id', $attendance->company_id)
            ->where('attendance_id', $attendance->id)->where('status', 'pending')->exists();
        if ($exists) {
            return;
        }
        HrOvertimeRecord::create([
            'company_id' => $attendance->company_id,
            'employee_id' => $attendance->employee_id,
            'attendance_id' => $attendance->id,
            'work_date' => $attendance->attendance_date,
            'minutes' => $attendance->overtime_minutes,
            'status' => 'pending',
            'include_in_payroll' => true,
        ]);
    }

    public function report(Request $request)
    {
        $companyId = $this->companyId($request);
        $from = $request->input('date_from', now()->startOfMonth()->toDateString());
        $to = $request->input('date_to', now()->toDateString());
        $rows = HrEmployee::where('company_id', $companyId)
            ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->input('department_id')))
            ->get()->map(function ($e) use ($companyId, $from, $to) {
                $base = HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)
                    ->where('employee_id', $e->id)->whereBetween('attendance_date', [$from, $to]);
                return [
                    'employee_id' => $e->id,
                    'employee_code' => $e->employee_code,
                    'employee_name' => trim($e->first_name.' '.$e->last_name),
                    'days_present' => (clone $base)->count(),
                    'worked_minutes' => (int) (clone $base)->sum('worked_minutes'),
                    'late_minutes' => (int) (clone $base)->sum('late_minutes'),
                    'early_departure_minutes' => (int) (clone $base)->sum('early_departure_minutes'),
                    'overtime_minutes' => (int) (clone $base)->sum('overtime_minutes'),
                    'late_days' => (clone $base)->where('late_minutes', '>', 0)->count(),
                    'missing_checkout' => (clone $base)->whereNull('check_out')->count(),
                ];
            })->values();
        return $this->success(['date_from' => $from, 'date_to' => $to, 'rows' => $rows]);
    }

    public function corrections(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrAttendanceCorrection::where('company_id', $companyId)
            ->with(['attendance:id,attendance_date,check_in,check_out,employee_id', 'employee:id,first_name,last_name,employee_code']);
        if (! HrAccess::can($request->user(), 'attendance.manage')) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'status', 'created_at'], 'id');
        $result['data'] = collect($result['data'])->map(function ($c) {
            $c['employee_name'] = isset($c['employee']) ? trim($c['employee']['first_name'].' '.$c['employee']['last_name']) : null;
            unset($c['employee']);
            return $c;
        })->all();
        return $this->success($result);
    }

    public function storeCorrection(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'attendance_id' => 'required|integer',
            'proposed_check_in' => 'nullable|date',
            'proposed_check_out' => 'nullable|date',
            'reason' => 'required|string|max:500',
        ]);
        if (empty($data['proposed_check_in']) && empty($data['proposed_check_out'])) {
            return $this->error('At least one proposed check-in or check-out time is required.', 422);
        }
        $attendance = HrAttendance::where('company_id', $companyId)->findOrFail($data['attendance_id']);
        $employee = $this->currentEmployee($request);
        if (! HrAccess::can($request->user(), 'attendance.manage') && (int) $attendance->employee_id !== (int) $employee?->id) {
            return $this->error('You can only request corrections for your own attendance.', 403);
        }
        if (! empty($data['proposed_check_in']) && ! empty($data['proposed_check_out']) && Carbon::parse($data['proposed_check_out'])->lte(Carbon::parse($data['proposed_check_in']))) {
            return $this->error('Proposed check-out must be after proposed check-in.', 422);
        }
        $data['company_id'] = $companyId;
        $data['employee_id'] = $attendance->employee_id;
        $data['status'] = 'pending';
        $data['requested_by'] = $request->user()->id;
        $correction = HrAttendanceCorrection::create($data);
        HrAudit::log('attendance_correction_requested', 'attendance_correction', $correction->id, null, HrAudit::snapshot($correction));
        return $this->success($correction, 'Correction request submitted', 201);
    }

    public function correctionAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $correction = HrAttendanceCorrection::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate([
            'target' => 'required|in:approved,rejected',
            'review_note' => 'nullable|string|max:500',
        ]);
        if ($correction->status !== 'pending') {
            return $this->error('Correction has already been reviewed.', 422);
        }
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($correction->employee_id, $scoped, true)) {
            return $this->error('Forbidden: correction belongs to another department.', 403);
        }
        $before = HrAudit::snapshot($correction);
        if ($data['target'] === 'approved') {
            $attendance = HrAttendance::withoutGlobalScopes()->findOrFail($correction->attendance_id);
            if ($correction->proposed_check_in) {
                $attendance->check_in = $correction->proposed_check_in;
            }
            if ($correction->proposed_check_out) {
                $attendance->check_out = $correction->proposed_check_out;
            }
            $this->computeMetrics($attendance);
            $this->syncOvertime($attendance);
            HrAudit::log('attendance_corrected', 'attendance', $attendance->id, null, HrAudit::snapshot($attendance));
        }
        $correction->update([
            'status' => $data['target'],
            'reviewed_by' => $request->user()->id,
            'review_note' => $data['review_note'] ?? null,
            'reviewed_at' => now(),
        ]);
        HrAudit::log('attendance_correction_reviewed', 'attendance_correction', $correction->id, $before, HrAudit::snapshot($correction));
        if ($correction->requested_by) {
            HrAudit::notify($companyId, $correction->requested_by, 'Attendance correction '.$data['target'], $data['review_note'] ?? '', 'attendance', 'attendance_correction', $correction->id);
        }
        return $this->success($correction->fresh(), 'Correction reviewed');
    }

    public function overtime(Request $request)
    {
        $companyId = $this->companyId($request);
        $query = HrOvertimeRecord::where('company_id', $companyId)
            ->with(['employee:id,first_name,last_name,employee_code']);
        if (! HrAccess::can($request->user(), 'attendance.manage')) {
            $employee = $this->currentEmployee($request);
            $query->where('employee_id', $employee?->id ?? 0);
        } else {
            $scoped = $this->scopedEmployeeIds($request);
            if ($scoped !== null) {
                $query->whereIn('employee_id', $scoped ?: [0]);
            }
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }
        $result = $this->paginate($query, $request, [], ['id', 'work_date', 'status'], 'id');
        $result['data'] = collect($result['data'])->map(function ($o) {
            $o['employee_name'] = isset($o['employee']) ? trim($o['employee']['first_name'].' '.$o['employee']['last_name']) : null;
            unset($o['employee']);
            return $o;
        })->all();
        return $this->success($result);
    }

    public function storeOvertime(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'work_date' => 'required|date',
            'minutes' => 'required|integer|min:1|max:1440',
            'include_in_payroll' => 'sometimes|boolean',
            'note' => 'nullable|string',
        ]);
        HrEmployee::where('company_id', $companyId)->findOrFail($data['employee_id']);
        $data['company_id'] = $companyId;
        $data['status'] = 'pending';
        $record = HrOvertimeRecord::create($data);
        HrAudit::log('overtime_created', 'overtime_record', $record->id, null, HrAudit::snapshot($record));
        return $this->success($record, 'Overtime recorded', 201);
    }

    public function overtimeAction(Request $request, $id)
    {
        $companyId = $this->companyId($request);
        $record = HrOvertimeRecord::where('company_id', $companyId)->findOrFail($id);
        $data = $request->validate(['target' => 'required|in:approved,rejected', 'note' => 'nullable|string']);
        if ($record->status !== 'pending') {
            return $this->error('Overtime record has already been reviewed.', 422);
        }
        $scoped = $this->scopedEmployeeIds($request);
        if ($scoped !== null && ! in_array($record->employee_id, $scoped, true)) {
            return $this->error('Forbidden: overtime record belongs to another department.', 403);
        }
        $before = HrAudit::snapshot($record);
        $record->update([
            'status' => $data['target'],
            'reviewed_by' => $request->user()->id,
            'note' => $data['note'] ?? $record->note,
        ]);
        HrAudit::log('overtime_reviewed', 'overtime_record', $record->id, $before, HrAudit::snapshot($record));
        return $this->success($record->fresh(), 'Overtime reviewed');
    }

    public function devices(Request $request)
    {
        return $this->success(HrAttendanceDevice::where('company_id', $this->companyId($request))
            ->orderBy('name')->get(['id', 'name', 'device_code', 'active', 'last_seen_at', 'created_at']));
    }

    public function storeDevice(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'device_code' => 'required|string|max:80',
        ]);
        if (HrAttendanceDevice::withoutGlobalScopes()->where('company_id', $companyId)->where('device_code', $data['device_code'])->exists()) {
            return $this->error('A device with this code already exists.', 422);
        }
        $token = bin2hex(random_bytes(24));
        $device = HrAttendanceDevice::create([
            'company_id' => $companyId,
            'name' => $data['name'],
            'device_code' => $data['device_code'],
            'token_hash' => hash('sha256', $token),
            'active' => true,
        ]);
        HrAudit::log('attendance_device_created', 'attendance_device', $device->id, null, ['name' => $device->name, 'device_code' => $device->device_code]);
        return $this->success([
            'id' => $device->id, 'name' => $device->name, 'device_code' => $device->device_code,
            'plain_token' => $token,
            'note' => 'Store this token now: it cannot be retrieved again.',
        ], 'Device registered', 201);
    }

    public function deleteDevice(Request $request, $id)
    {
        $device = HrAttendanceDevice::where('company_id', $this->companyId($request))->findOrFail($id);
        HrAudit::log('attendance_device_deleted', 'attendance_device', $device->id, ['name' => $device->name, 'device_code' => $device->device_code]);
        $device->delete();
        return $this->success(['deleted' => true], 'Device deleted');
    }

    /**
     * Device ingestion endpoint: authenticated by the X-HR-Device-Token header.
     */
    public function ingest(Request $request)
    {
        $plain = (string) $request->header('X-HR-Device-Token', '');
        if ($plain === '') {
            return $this->error('Missing device token.', 401);
        }
        $device = HrAttendanceDevice::withoutGlobalScopes()
            ->where('token_hash', hash('sha256', $plain))->where('active', true)->first();
        if (! $device) {
            return $this->error('Invalid or inactive device token.', 401);
        }
        $data = $request->validate([
            'employee_code' => 'required|string',
            'type' => 'required|in:check_in,check_out',
            'timestamp' => 'nullable|date',
        ]);
        $companyId = (int) $device->company_id;
        $employee = HrEmployee::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('employee_code', $data['employee_code'])->first();
        if (! $employee) {
            return $this->error('Unknown employee code for this device company.', 422);
        }
        $time = $request->filled('timestamp') ? Carbon::parse($data['timestamp']) : now();
        $date = $time->toDateString();
        $attendance = HrAttendance::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('employee_id', $employee->id)->where('attendance_date', $date)->first();
        if (! $attendance) {
            $attendance = HrAttendance::create([
                'company_id' => $companyId,
                'employee_id' => $employee->id,
                'attendance_date' => $date,
                'check_in' => $time,
                'source' => 'biometric',
                'status' => 'open',
            ]);
            if ($data['type'] === 'check_out') {
                $attendance->check_out = $time;
            }
        } elseif ($data['type'] === 'check_out' && ! $attendance->check_out) {
            if ($time->lte(Carbon::parse($attendance->check_in))) {
                return $this->error('Check-out must be after check-in.', 422);
            }
            $attendance->check_out = $time;
        } else {
            return $this->error('Duplicate or out-of-sequence attendance event.', 422);
        }
        $this->computeMetrics($attendance);
        $this->syncOvertime($attendance);
        $device->last_seen_at = now();
        $device->save();
        HrAudit::log('attendance_ingested', 'attendance', $attendance->id, null, ['device_id' => $device->id, 'employee_id' => $employee->id, 'type' => $data['type']], null, $companyId);
        return $this->success($attendance->fresh(), 'Attendance event recorded');
    }
}
