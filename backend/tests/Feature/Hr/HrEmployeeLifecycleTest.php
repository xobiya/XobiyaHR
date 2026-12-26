<?php

namespace Tests\Feature\Hr;

use App\Models\Hr\HrAuditLog;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrEmploymentContract;
use App\Models\Hr\HrEmployeeHistory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Covers employee CRUD, lifecycle transitions, reporting hierarchy,
 * contract activation coupling, and private document access.
 */
class HrEmployeeLifecycleTest extends HrTestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/hr/'.$this->company->id));
        parent::tearDown();
    }

    public function test_create_update_and_history_are_audited(): void
    {
        $dept = HrDepartment::create(['company_id' => $this->company->id, 'name' => 'Engineering', 'code' => 'ENG']);
        $this->actingAsUser($this->admin);

        $create = $this->postJson('/api/hr/employees', [
            'first_name' => 'Abebe',
            'last_name' => 'Bekalu',
            'department_id' => $dept->id,
            'work_email' => 'abebe@xobiya.test',
        ]);
        $create->assertCreated()->assertJsonPath('data.employment_status', 'onboarding');
        $employeeId = $create->json('data.id');

        $this->putJson('/api/hr/employees/'.$employeeId, ['phone' => '+251911000000'])
            ->assertOk()
            ->assertJsonPath('data.phone', '+251911000000');

        $this->assertDatabaseHas('hr_employee_history', [
            'company_id' => $this->company->id,
            'employee_id' => $employeeId,
            'field_name' => 'phone',
            'new_value' => '+251911000000',
        ]);
        $this->assertDatabaseHas('hr_audit_logs', [
            'company_id' => $this->company->id,
            'action' => 'employee_created',
            'entity_type' => 'employee',
            'entity_id' => $employeeId,
        ]);
    }

    public function test_activation_requires_active_contract_and_contract_activation_updates_employee(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAsUser($this->admin);

        $this->postJson('/api/hr/employees/'.$employee->id.'/transition', ['target_status' => 'active'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $contract = $this->postJson('/api/hr/contracts', [
            'employee_id' => $employee->id,
            'date_start' => now()->toDateString(),
            'wage' => 12000,
            'status' => 'draft',
        ]);
        $contract->assertCreated();
        $contractId = $contract->json('data.id');

        $this->postJson('/api/hr/contracts/'.$contractId.'/action', ['target' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('hr_employees', ['id' => $employee->id, 'employment_status' => 'active']);
        $this->assertDatabaseHas('hr_employee_history', [
            'employee_id' => $employee->id,
            'change_type' => 'status_change',
            'old_value' => 'onboarding',
            'new_value' => 'active',
        ]);

        // Invalid lifecycle jump is rejected by the central state rules.
        $this->postJson('/api/hr/employees/'.$employee->id.'/transition', ['target_status' => 'terminated'])
            ->assertOk();
        $this->postJson('/api/hr/employees/'.$employee->id.'/transition', ['target_status' => 'on_leave'])
            ->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_contract_overlap_and_renewal(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAsUser($this->admin);

        $first = $this->postJson('/api/hr/contracts', [
            'employee_id' => $employee->id,
            'date_start' => now()->subMonths(2)->toDateString(),
            'date_end' => now()->addDays(5)->toDateString(),
            'wage' => 10000,
            'status' => 'active',
        ]);
        $first->assertCreated();

        $this->postJson('/api/hr/contracts', [
            'employee_id' => $employee->id,
            'date_start' => now()->toDateString(),
            'wage' => 11000,
            'status' => 'active',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->postJson('/api/hr/contracts/'.$first->json('data.id').'/renew', [
            'date_start' => now()->addDays(6)->toDateString(),
            'wage' => 12500,
        ])->assertCreated()->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('hr_employment_contracts', [
            'employee_id' => $employee->id,
            'status' => 'renewed',
        ]);
    }

    public function test_reporting_hierarchy_rejects_self_and_cycles(): void
    {
        $a = $this->makeEmployee();
        $b = $this->makeEmployee();
        $c = $this->makeEmployee();
        $this->actingAsUser($this->admin);

        $this->putJson('/api/hr/employees/'.$a->id, ['reports_to_id' => $a->id])
            ->assertStatus(422);

        $this->putJson('/api/hr/employees/'.$b->id, ['reports_to_id' => $a->id])->assertOk();
        $this->putJson('/api/hr/employees/'.$c->id, ['reports_to_id' => $b->id])->assertOk();
        $this->putJson('/api/hr/employees/'.$a->id, ['reports_to_id' => $c->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Reporting hierarchy cycle detected.');
    }

    public function test_private_document_upload_download_and_confidential_access(): void
    {
        $employeeUser = $this->makeUser('worker@xobiya.test', 'employee');
        $employee = $this->makeEmployee($employeeUser);
        $otherUser = $this->makeUser('otherworker@xobiya.test', 'employee');
        $this->makeEmployee($otherUser);

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/employees/'.$employee->id.'/documents', [
                'file' => UploadedFile::fake()->create('contract.txt', 10, 'text/plain'),
                'category' => 'contract',
                'is_confidential' => true,
            ])
            ->assertCreated();
        $attachmentId = \App\Models\Hr\HrAttachment::where('company_id', $this->company->id)->latest('id')->value('id');
        $this->assertNotNull($attachmentId);

        $this->actingAsUser($otherUser)
            ->get('/api/hr/attachments/'.$attachmentId.'/download')
            ->assertForbidden();

        $this->actingAsUser($employeeUser)
            ->get('/api/hr/attachments/'.$attachmentId.'/download')
            ->assertOk();

        $this->assertDatabaseHas('hr_audit_logs', [
            'action' => 'document_downloaded',
            'entity_id' => $attachmentId,
        ]);
        $this->assertDatabaseHas('hr_audit_logs', [
            'action' => 'document_access_denied',
            'entity_id' => $attachmentId,
        ]);
    }
}
