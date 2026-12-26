<?php

namespace Tests\Feature\Hr;

use App\Models\Account;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrLeaveRequest;
use App\Models\Hr\HrLeaveType;
use App\Models\Hr\HrOvertimeRecord;
use App\Models\Hr\HrPayslip;
use App\Models\Hr\HrPayslipLine;
use App\Models\Hr\HrWorkSchedule;
use App\Models\Journal;

/**
 * Covers configurable statutory rules, proration, straight-time overtime,
 * deterministic batch calculation, frozen payslips, and the accounting bridge.
 */
class HrPayrollTest extends HrTestCase
{
    public function test_statutory_rules_default_to_zero_and_verification_required(): void
    {
        $this->actingAsUser($this->admin);
        $rule = $this->postJson('/api/hr/statutory-rules', [
            'code' => 'ETH_INCOME_TAX',
            'name' => 'Employee income tax (unverified)',
            'kind' => 'deduction',
            'basis' => 'gross',
        ]);
        $rule->assertCreated()
            ->assertJsonPath('data.requires_verification', true);
        $this->assertEquals(0, (float) $rule->json('data.rate_percent'));

        // Non-payroll roles cannot create or edit statutory rules.
        $this->actingAsUser($this->makeUser('staff@xobiya.test', 'employee'))
            ->getJson('/api/hr/statutory-rules')
            ->assertForbidden();
    }

    public function test_batch_calculation_prorates_unpaid_leave_and_pays_approved_overtime(): void
    {
        $this->actingAsUser($this->admin);
        $schedule = HrWorkSchedule::create([
            'company_id' => $this->company->id,
            'name' => 'Standard',
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'hours_per_day' => 8,
            'working_days' => [1, 2, 3, 4, 5],
            'is_default' => true,
        ]);
        $employee = $this->makeEmployee(null, ['schedule_id' => $schedule->id]);
        HrEmploymentContract::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'code' => 'CNTR-DEC',
            'date_start' => '2026-12-01',
            'wage' => 12000,
            'currency_code' => 'ETB',
            'status' => 'active',
        ]);

        $structureId = $this->postJson('/api/hr/salary-structures', [
            'code' => 'STAFF',
            'name' => 'Staff Structure',
            'is_default' => true,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/hr/salary-components', [
            'structure_id' => $structureId,
            'code' => 'ALLOW',
            'name' => 'Fixed Allowance',
            'kind' => 'earning',
            'computation_type' => 'fixed',
            'amount' => 1000,
        ])->assertCreated();
        $this->postJson('/api/hr/salary-components', [
            'structure_id' => $structureId,
            'code' => 'UNION',
            'name' => 'Union Fee',
            'kind' => 'deduction',
            'computation_type' => 'fixed',
            'amount' => 200,
        ])->assertCreated();
        $this->postJson('/api/hr/statutory-rules', [
            'code' => 'ETH_TAX',
            'name' => 'Unverified tax placeholder',
            'kind' => 'deduction',
            'basis' => 'gross',
        ])->assertCreated();

        // Approved unpaid leave: 3 calendar days in a 31-day period.
        $leaveType = HrLeaveType::create([
            'company_id' => $this->company->id,
            'code' => 'UNPAID',
            'name' => 'Unpaid Leave',
            'is_paid' => false,
            'requires_allocation' => false,
            'allow_negative' => true,
            'approval_levels' => 1,
        ]);
        $leave = HrLeaveRequest::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'leave_type_id' => $leaveType->id,
            'date_from' => '2026-12-14',
            'date_to' => '2026-12-16',
            'duration_days' => 3,
            'status' => 'approved',
            'reason' => 'Personal matters',
        ]);
        $this->assertEquals(3, $leave->duration_days);

        // Only approved overtime with include_in_payroll is paid, at straight-time rate.
        HrOvertimeRecord::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'work_date' => '2026-12-10',
            'minutes' => 120,
            'status' => 'approved',
            'include_in_payroll' => true,
        ]);
        HrOvertimeRecord::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'work_date' => '2026-12-11',
            'minutes' => 180,
            'status' => 'pending',
            'include_in_payroll' => false,
        ]);

        $periodId = $this->postJson('/api/hr/payroll-periods', [
            'name' => 'December 2026',
            'date_start' => '2026-12-01',
            'date_end' => '2026-12-31',
        ])->assertCreated()->json('data.id');
        $batchId = $this->postJson('/api/hr/payroll-batches', [
            'period_id' => $periodId,
            'structure_id' => $structureId,
            'name' => 'December Staff',
        ])->assertCreated()->json('data.id');

        $calc = $this->postJson('/api/hr/payroll-batches/'.$batchId.'/calculate', []);
        $calc->assertOk()
            ->assertJsonPath('data.result.payslips_calculated', 1);
        $payslip = $calc->json('data.payslips.0');
        $this->assertEquals(3, (float) $payslip['unpaid_leave_days']);
        $this->assertEquals(28, (float) $payslip['worked_days']);
        $this->assertEquals(2, (float) $payslip['overtime_hours']);
        $this->assertEquals(12000, (float) $payslip['basic_wage']);
        $this->assertEquals(round(12000 * 28 / 31, 2) + 1000 + 130.43, (float) $payslip['gross_pay']);
        $this->assertEquals(200, (float) $payslip['total_deductions']);
        $this->assertEquals(round(12000 * 28 / 31, 2) + 1000 + 130.43 - 200, (float) $payslip['net_pay']);

        $lines = collect($payslip['lines'])->keyBy('code');
        $this->assertEquals(10838.71, (float) $lines['BASIC']['amount']);
        $this->assertEquals(130.43, (float) $lines['OVERTIME']['amount']);
        $this->assertEquals(1000, (float) $lines['ALLOW']['amount']);
        $this->assertEquals(200, (float) $lines['UNION']['amount']);
        $this->assertEquals(0, (float) $lines['ETH_TAX']['amount']);
        $this->assertEquals(1, HrPayslipLine::where('payslip_id', $payslip['id'])->where('code', 'ETH_TAX')->count());

        // Employee can read only their own payslip.
        $employeeUser = $this->makeUser('payslip@xobiya.test', 'employee');
        $otherEmployee = $this->makeEmployee($employeeUser);
        HrEmploymentContract::create([
            'company_id' => $this->company->id,
            'employee_id' => $otherEmployee->id,
            'code' => 'CNTR-SELF',
            'date_start' => '2026-12-01',
            'wage' => 8000,
            'status' => 'active',
        ]);
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/payslips', ['employee_id' => $otherEmployee->id, 'period_id' => $periodId])
            ->assertCreated();
        $this->actingAsUser($employeeUser)->getJson('/api/hr/payslips/'.$payslip['id'])->assertForbidden();
        $this->actingAsUser($employeeUser)
            ->getJson('/api/hr/payslips')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_payslip_lifecycle_freezes_after_validation_and_requires_accounting_setup(): void
    {
        $employee = $this->makeEmployee();
        HrEmploymentContract::create([
            'company_id' => $this->company->id,
            'employee_id' => $employee->id,
            'code' => 'CNTR-STD',
            'date_start' => '2026-12-01',
            'wage' => 10000,
            'status' => 'active',
        ]);
        $this->actingAsUser($this->admin);
        $periodId = $this->postJson('/api/hr/payroll-periods', [
            'name' => 'December 2026',
            'date_start' => '2026-12-01',
            'date_end' => '2026-12-31',
        ])->assertCreated()->json('data.id');
        $payslipId = $this->postJson('/api/hr/payslips', [
            'employee_id' => $employee->id,
            'period_id' => $periodId,
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/hr/payslips/'.$payslipId.'/action', ['target' => 'validated'])
            ->assertOk()->assertJsonPath('data.status', 'validated');
        $this->postJson('/api/hr/payslips/'.$payslipId.'/recalculate', [])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson('/api/hr/payslips/'.$payslipId.'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        // Accounting bridge refuses to silently post without configured accounts.
        $this->postJson('/api/hr/payslips/'.$payslipId.'/action', ['target' => 'posted'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Journal::create([
            'company_id' => $this->company->id,
            'code' => 'GEN-HR',
            'name' => 'General HR Journal',
            'type' => 'general',
            'is_active' => true,
        ]);
        Account::create([
            'company_id' => $this->company->id,
            'code' => '5100',
            'name' => 'Salary Expense',
            'account_type' => 'expense',
            'is_active' => true,
        ]);
        Account::create([
            'company_id' => $this->company->id,
            'code' => '2100',
            'name' => 'Salaries Payable',
            'account_type' => 'payable',
            'is_active' => true,
        ]);

        $this->postJson('/api/hr/payslips/'.$payslipId.'/action', ['target' => 'posted'])
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $payslip = HrPayslip::findOrFail($payslipId);
        $this->assertNotNull($payslip->accounting_move_id);
        $this->assertDatabaseHas('account_move', [
            'id' => $payslip->accounting_move_id,
            'state' => 'draft',
            'amount_total' => 10000,
        ]);
        $this->assertEquals(2, \App\Models\AccountMoveLine::where('move_id', $payslip->accounting_move_id)->count());

        // Period can then be opened, locked and posted with all payslips finalized.
        $this->postJson('/api/hr/payroll-periods/'.$periodId.'/action', ['target' => 'open'])->assertOk();
        $this->postJson('/api/hr/payroll-periods/'.$periodId.'/action', ['target' => 'locked'])->assertOk();
        $this->postJson('/api/hr/payroll-periods/'.$periodId.'/action', ['target' => 'posted'])
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $this->postJson('/api/hr/payslips/'.$payslipId.'/recalculate', [])
            ->assertStatus(422);
    }
}
