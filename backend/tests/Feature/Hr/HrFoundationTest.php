<?php

namespace Tests\Feature\Hr;

use App\Models\Company;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrEmployee;
use App\Models\User;

/**
 * Covers migrations, auth payload, RBAC and tenant isolation.
 */
class HrFoundationTest extends HrTestCase
{
    public function test_migrations_create_all_hr_tables(): void
    {
        foreach ([
            'companies', 'hr_audit_logs', 'hr_notifications', 'hr_attachments',
            'hr_departments', 'hr_job_positions', 'hr_work_schedules', 'hr_public_holidays',
            'hr_employees', 'hr_employee_history', 'hr_skills', 'hr_employee_skills', 'hr_certifications',
            'hr_recruitment_stages', 'hr_requisitions', 'hr_applicants', 'hr_interviews', 'hr_offers',
            'hr_attendance_policies', 'hr_attendances', 'hr_attendance_corrections',
            'hr_overtime_records', 'hr_attendance_devices',
            'hr_leave_types', 'hr_leave_allocations', 'hr_leave_requests', 'hr_leave_ledger',
            'hr_contract_types', 'hr_employment_contracts', 'hr_payroll_periods', 'hr_payroll_batches', 'hr_payslips',
            'hr_salary_structures', 'hr_salary_components', 'hr_payslip_lines', 'hr_statutory_rules',
            'hr_expense_categories', 'hr_expenses', 'hr_appraisal_templates', 'hr_appraisal_criteria',
            'hr_appraisal_cycles', 'hr_appraisals', 'hr_performance_goals',
            'hr_training_programs', 'hr_training_enrollments',
        ] as $table) {
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable($table), "Missing table {$table}");
        }
    }

    public function test_register_returns_hr_permissions_and_company(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'New Hire',
            'email' => 'newhire@xobiya.test',
            'password' => 'password123',
        ]);

        $response->assertCreated()->assertJsonPath('user.role', 'employee')
            ->assertJsonPath('user.companyId', $this->company->id)
            ->assertJsonPath('user.permissions.0', 'employee.self');
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_rbac_denies_employee_from_management_endpoints(): void
    {
        $employeeUser = $this->makeUser('basic@xobiya.test', 'employee');
        $this->actingAsUser($employeeUser)->getJson('/api/hr/departments')->assertForbidden();
        $this->actingAsUser($employeeUser)->getJson('/api/hr/employees')->assertOk();
    }

    public function test_tenant_isolation_hides_other_company_employees(): void
    {
        $other = Company::create(['name' => 'Other Co', 'code' => 'OTHER', 'currency_code' => 'ETB']);
        $otherUser = $this->makeUser('other@xobiya.test', 'admin', $other->id, false);
        $this->makeEmployee(null, ['first_name' => 'Foreign'], $other->id);
        $this->makeEmployee(null, ['first_name' => 'Local']);

        $response = $this->actingAsUser($this->admin)->getJson('/api/hr/employees');
        $response->assertOk();
        $names = collect($response->json('data.data'))->pluck('first_name')->all();
        $this->assertContains('Local', $names);
        $this->assertNotContains('Foreign', $names);

        $foreign = HrEmployee::withoutGlobalScopes()->where('company_id', $other->id)->first();
        $this->actingAsUser($this->admin)->getJson('/api/hr/employees/'.$foreign->id)->assertNotFound();
        $this->actingAsUser($otherUser)->getJson('/api/hr/employees/'.$foreign->id)->assertOk();
    }

    public function test_super_admin_can_query_any_company_via_company_id(): void
    {
        $other = Company::create(['name' => 'Other Co', 'code' => 'OTHER2', 'currency_code' => 'ETB']);
        $this->makeEmployee(null, ['first_name' => 'Foreign'], $other->id);

        $this->actingAsUser($this->admin)
            ->getJson('/api/hr/employees?company_id='.$other->id)
            ->assertOk()
            ->assertJsonFragment(['first_name' => 'Foreign']);
    }

    public function test_department_tree_rejects_cycle(): void
    {
        $a = HrDepartment::create(['company_id' => $this->company->id, 'name' => 'Alpha', 'code' => 'ALPHA']);
        $b = HrDepartment::create(['company_id' => $this->company->id, 'name' => 'Beta', 'code' => 'BETA', 'parent_id' => $a->id]);

        $this->actingAsUser($this->admin)
            ->putJson('/api/hr/departments/'.$a->id, ['parent_id' => $b->id])
            ->assertStatus(422);
    }
}
