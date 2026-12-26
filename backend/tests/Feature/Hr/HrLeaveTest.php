<?php

namespace Tests\Feature\Hr;

use App\Models\Hr\HrLeaveLedger;
use App\Models\Hr\HrLeaveRequest;
use App\Services\Hr\HrLeaveBalanceService;

/**
 * Covers ledger-based leave balances, allocation approval, two-level approval,
 * negative-balance protection, overlap checks, and cancellation restore.
 */
class HrLeaveTest extends HrTestCase
{
    public function test_allocation_approval_deduction_two_level_flow_and_restore(): void
    {
        $user = $this->makeUser('leave@xobiya.test', 'employee');
        $employee = $this->makeEmployee($user);

        $type = $this->actingAsUser($this->admin)->postJson('/api/hr/leave-types', [
            'code' => 'ANNUAL',
            'name' => 'Annual Leave',
            'is_paid' => true,
            'requires_allocation' => true,
            'allow_negative' => false,
            'approval_levels' => 2,
            'request_unit' => 'day',
        ]);
        $type->assertCreated();
        $typeId = $type->json('data.id');

        $allocation = $this->postJson('/api/hr/leave-allocations', [
            'employee_id' => $employee->id,
            'leave_type_id' => $typeId,
            'allocation_type' => 'set',
            'days' => 5,
            'valid_from' => now()->toDateString(),
        ]);
        $allocation->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->postJson('/api/hr/leave-allocations/'.$allocation->json('data.id').'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertEquals(5.0, app(HrLeaveBalanceService::class)->balance($this->company->id, $employee->id, $typeId));

        // 2026-12-14 (Mon) to 2026-12-16 (Wed) = 3 working days.
        $request = $this->actingAsUser($user)->postJson('/api/hr/leave-requests', [
            'leave_type_id' => $typeId,
            'date_from' => '2026-12-14',
            'date_to' => '2026-12-16',
            'reason' => 'Family trip',
        ]);
        $request->assertCreated();
        $this->assertEquals(3.0, (float) $request->json('data.duration_days'));
        $requestId = $request->json('data.id');

        $this->actingAsUser($user)
            ->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'submitted'])
            ->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->actingAsUser($user)
            ->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'approved'])
            ->assertForbidden();

        // Two-level type cannot skip manager approval.
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'approved'])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'manager_approved'])
            ->assertOk()->assertJsonPath('data.status', 'manager_approved');
        $this->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertEquals(2.0, app(HrLeaveBalanceService::class)->balance($this->company->id, $employee->id, $typeId));
        $this->assertDatabaseHas('hr_leave_ledger', [
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'leave_type_id' => $typeId,
            'movement' => 'request_deduction',
            'delta_days' => -3,
        ]);

        $balances = $this->actingAsUser($user)->getJson('/api/hr/leave-balances')->assertOk()->json('data.balances');
        $this->assertEquals(2.0, (float) $balances[0]['balance_days']);
        $this->assertEquals(3.0, (float) $balances[0]['taken_days']);

        // Cancelling an approved request restores the days.
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertEquals(5.0, app(HrLeaveBalanceService::class)->balance($this->company->id, $employee->id, $typeId));
        $this->assertDatabaseHas('hr_leave_ledger', [
            'employee_id' => $employee->id,
            'movement' => 'request_restore',
            'delta_days' => 3,
        ]);
        $this->assertEquals(3, HrLeaveLedger::where('employee_id', $employee->id)->count());
    }

    public function test_insufficient_balance_overlap_and_rejection_reason(): void
    {
        $user = $this->makeUser('leave2@xobiya.test', 'employee');
        $employee = $this->makeEmployee($user);
        $this->actingAsUser($this->admin);

        $typeId = $this->postJson('/api/hr/leave-types', [
            'code' => 'SICK',
            'name' => 'Sick Leave',
            'requires_allocation' => true,
            'allow_negative' => false,
            'approval_levels' => 1,
        ])->json('data.id');

        $allocationId = $this->postJson('/api/hr/leave-allocations', [
            'employee_id' => $employee->id,
            'leave_type_id' => $typeId,
            'days' => 2,
            'valid_from' => now()->toDateString(),
        ])->json('data.id');
        $this->postJson('/api/hr/leave-allocations/'.$allocationId.'/action', ['target' => 'approved'])->assertOk();

        $requestId = $this->actingAsUser($user)->postJson('/api/hr/leave-requests', [
            'leave_type_id' => $typeId,
            'date_from' => '2026-12-14',
            'date_to' => '2026-12-15',
        ])->json('data.id');
        $this->actingAsUser($user)->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'submitted'])->assertOk();

        // Overlapping request is blocked.
        $this->actingAsUser($user)->postJson('/api/hr/leave-requests', [
            'leave_type_id' => $typeId,
            'date_from' => '2026-12-15',
            'date_to' => '2026-12-16',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/leave-requests/'.$requestId.'/action', ['target' => 'approved'])
            ->assertOk();

        $large = $this->actingAsUser($user)->postJson('/api/hr/leave-requests', [
            'leave_type_id' => $typeId,
            'date_from' => '2026-12-21',
            'date_to' => '2026-12-23',
        ]);
        $large->assertCreated();
        $this->actingAsUser($user)
            ->postJson('/api/hr/leave-requests/'.$large->json('data.id').'/action', ['target' => 'submitted'])
            ->assertOk();
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/leave-requests/'.$large->json('data.id').'/action', ['target' => 'approved'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Rejection requires a reason.
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/leave-requests/'.$large->json('data.id').'/action', ['target' => 'rejected'])
            ->assertStatus(422);
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/leave-requests/'.$large->json('data.id').'/action', [
                'target' => 'rejected',
                'rejection_reason' => 'Insufficient balance for year-end closure',
            ])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertEquals(1, HrLeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')->count());
    }
}
