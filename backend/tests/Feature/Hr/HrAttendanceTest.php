<?php

namespace Tests\Feature\Hr;

use App\Models\Hr\HrAttendance;
use App\Models\Hr\HrAttendanceCorrection;
use App\Models\Hr\HrAttendanceDevice;
use App\Models\Hr\HrAttendancePolicy;
use App\Models\Hr\HrOvertimeRecord;
use App\Models\Hr\HrWorkSchedule;

/**
 * Covers attendance metrics, corrections, overtime approval, device token ingestion,
 * and self-service scoping.
 */
class HrAttendanceTest extends HrTestCase
{
    public function test_attendance_metrics_and_overtime_approval(): void
    {
        $policy = HrAttendancePolicy::create([
            'company_id' => $this->company->id,
            'name' => 'Standard',
            'grace_minutes' => 5,
            'overtime_enabled' => true,
            'overtime_min_minutes' => 30,
            'is_default' => true,
        ]);
        $schedule = HrWorkSchedule::create([
            'company_id' => $this->company->id,
            'name' => 'Day Shift',
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_default' => true,
        ]);
        $employee = $this->makeEmployee(null, ['schedule_id' => $schedule->id]);
        $this->actingAsUser($this->admin);

        $response = $this->postJson('/api/hr/attendance', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-10',
            'check_in' => '2026-12-10 09:30:00',
            'check_out' => '2026-12-10 18:30:00',
        ]);
        $response->assertCreated()
            ->assertJsonPath('data.worked_minutes', 540)
            ->assertJsonPath('data.late_minutes', 30)
            ->assertJsonPath('data.overtime_minutes', 60)
            ->assertJsonPath('data.status', 'closed');

        // Duplicate attendance on same date is blocked.
        $this->postJson('/api/hr/attendance', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-10',
            'check_in' => '2026-12-10 09:00:00',
        ])->assertStatus(422);

        $overtime = HrOvertimeRecord::where('company_id', $this->company->id)
            ->where('attendance_id', $response->json('data.id'))->firstOrFail();
        $this->assertEquals('pending', $overtime->status);
        $this->assertEquals(60, (int) $overtime->minutes);

        $this->postJson('/api/hr/overtime/'.$overtime->id.'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_check_in_check_out_and_correction_review(): void
    {
        HrAttendancePolicy::create([
            'company_id' => $this->company->id,
            'name' => 'Standard',
            'grace_minutes' => 10,
            'overtime_enabled' => false,
            'is_default' => true,
        ]);
        HrWorkSchedule::create([
            'company_id' => $this->company->id,
            'name' => 'Day Shift',
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_default' => true,
        ]);
        $user = $this->makeUser('clock@xobiya.test', 'employee');
        $employee = $this->makeEmployee($user);

        $this->actingAsUser($user)
            ->postJson('/api/hr/attendance/check-in', [])
            ->assertCreated()->assertJsonPath('data.status', 'open');
        $this->actingAsUser($user)
            ->postJson('/api/hr/attendance/check-in', [])
            ->assertStatus(422);

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/attendance/check-out', [
                'employee_id' => $employee->id,
                'check_out' => now()->addHours(9)->toDateTimeString(),
            ])
            ->assertOk()->assertJsonPath('data.status', 'closed');

        $attendance = HrAttendance::where('company_id', $this->company->id)->where('employee_id', $employee->id)->firstOrFail();
        $correction = $this->actingAsUser($user)->postJson('/api/hr/attendance/corrections', [
            'attendance_id' => $attendance->id,
            'proposed_check_in' => now()->subHours(9)->startOfHour()->toDateTimeString(),
            'reason' => 'Biometric reader was offline',
        ]);
        $correction->assertCreated()->assertJsonPath('data.status', 'pending');
        $correctionId = $correction->json('data.id');

        $this->actingAsUser($user)
            ->postJson('/api/hr/attendance/corrections/'.$correctionId.'/action', ['target' => 'approved'])
            ->assertForbidden();

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/attendance/corrections/'.$correctionId.'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertDatabaseHas('hr_attendance_corrections', ['id' => $correctionId, 'status' => 'approved']);

        // Employees only see their own attendance records.
        $other = $this->makeEmployee();
        HrAttendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $other->id,
            'attendance_date' => now()->toDateString(),
            'check_in' => now(),
            'status' => 'open',
        ]);
        $rows = $this->actingAsUser($user)->getJson('/api/hr/attendance')->assertOk()->json('data.data');
        $this->assertCount(1, $rows);
        $this->assertEquals($employee->id, $rows[0]['employee_id']);
    }

    public function test_device_ingestion_is_token_authenticated_and_scoped(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAsUser($this->admin);

        $device = $this->postJson('/api/hr/attendance-devices', [
            'name' => 'Gate 1',
            'device_code' => 'GATE-1',
        ]);
        $device->assertCreated();
        $token = $device->json('data.plain_token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseMissing('hr_attendance_devices', ['plain_token' => $token]);

        $this->postJson('/api/hr/attendance/ingest', [
            'employee_code' => $employee->employee_code,
            'type' => 'check_in',
            'timestamp' => '2026-12-12 08:55:00',
        ])->assertUnauthorized();

        $this->withHeader('X-HR-Device-Token', 'invalid-token')
            ->postJson('/api/hr/attendance/ingest', [
                'employee_code' => $employee->employee_code,
                'type' => 'check_in',
            ])->assertUnauthorized();

        $this->withHeader('X-HR-Device-Token', $token)
            ->postJson('/api/hr/attendance/ingest', [
                'employee_code' => $employee->employee_code,
                'type' => 'check_in',
                'timestamp' => '2026-12-12 08:55:00',
            ])
            ->assertOk()->assertJsonPath('data.source', 'biometric');

        $this->withHeader('X-HR-Device-Token', $token)
            ->postJson('/api/hr/attendance/ingest', [
                'employee_code' => $employee->employee_code,
                'type' => 'check_out',
                'timestamp' => '2026-12-12 17:05:00',
            ])
            ->assertOk()->assertJsonPath('data.status', 'closed');

        $this->withHeader('X-HR-Device-Token', $token)
            ->postJson('/api/hr/attendance/ingest', [
                'employee_code' => $employee->employee_code,
                'type' => 'check_out',
                'timestamp' => '2026-12-12 17:10:00',
            ])->assertStatus(422);

        $stored = HrAttendanceDevice::findOrFail($device->json('data.id'));
        $this->assertEquals(hash('sha256', $token), $stored->token_hash);
        $this->assertNotEquals($token, $stored->token_hash);
    }
}
