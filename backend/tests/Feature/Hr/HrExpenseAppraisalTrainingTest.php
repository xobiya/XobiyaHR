<?php

namespace Tests\Feature\Hr;

use App\Models\Account;
use App\Models\Hr\HrAttachment;
use App\Models\Hr\HrExpense;
use App\Models\Hr\HrExpenseCategory;
use App\Models\Hr\HrPerformanceGoal;
use App\Models\Hr\HrTrainingEnrollment;
use App\Models\Journal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Covers expense controls and accounting posting, appraisal weighted scoring,
 * performance goals, skills/certifications and training enrollment rules.
 */
class HrExpenseAppraisalTrainingTest extends HrTestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/hr/'.$this->company->id));
        parent::tearDown();
    }

    private function configureExpenseAccounting(): void
    {
        Journal::create([
            'company_id' => $this->company->id,
            'code' => 'GEN-EXP',
            'name' => 'General Expense Journal',
            'type' => 'general',
            'is_active' => true,
        ]);
        Account::create([
            'company_id' => $this->company->id,
            'code' => '6100',
            'name' => 'Travel Expense',
            'account_type' => 'expense',
            'is_active' => true,
        ]);
        Account::create([
            'company_id' => $this->company->id,
            'code' => '2200',
            'name' => 'Expenses Payable',
            'account_type' => 'payable',
            'is_active' => true,
        ]);
    }

    public function test_expense_category_controls_private_receipts_and_reimbursement_workflow(): void
    {
        $employeeUser = $this->makeUser('expense-owner@xobiya.test', 'employee');
        $employee = $this->makeEmployee($employeeUser);
        $otherUser = $this->makeUser('expense-other@xobiya.test', 'employee');
        $this->makeEmployee($otherUser);

        $this->actingAsUser($this->admin);
        $categoryId = $this->postJson('/api/hr/expense-categories', [
            'code' => 'TRAVEL',
            'name' => 'Travel',
            'account_code' => '6100',
            'requires_receipt' => true,
            'max_amount' => 500,
        ])->assertCreated()->json('data.id');

        $payload = [
            'category_id' => $categoryId,
            'description' => 'Client visit transport',
            'amount' => 200,
            'expense_date' => '2026-12-10',
        ];
        $this->actingAsUser($employeeUser)
            ->postJson('/api/hr/expenses', array_merge($payload, ['amount' => 600]))
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->postJson('/api/hr/expenses', $payload)
            ->assertStatus(422)
            ->assertJsonPath('message', 'A receipt is required for this expense category.');

        $created = $this->postJson('/api/hr/expenses', array_merge($payload, [
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 12, 'application/pdf'),
        ]))->assertCreated()->json('data');
        $this->assertEquals('draft', $created['status']);
        $attachmentId = $created['receipt_attachment_id'];
        $this->assertNotNull($attachmentId);
        $attachment = HrAttachment::findOrFail($attachmentId);
        $this->assertTrue(File::exists($this->app->make(\App\Services\Hr\HrAttachmentService::class)->path($attachment)));

        // Private downloads require ownership or reviewer permission.
        $this->actingAsUser($employeeUser)
            ->get('/api/hr/attachments/'.$attachmentId.'/download')
            ->assertOk();
        $this->actingAsUser($otherUser)
            ->get('/api/hr/attachments/'.$attachmentId.'/download')
            ->assertForbidden();

        $expenseId = $created['id'];
        $this->actingAsUser($employeeUser)
            ->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'submitted'])
            ->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'approved'])
            ->assertForbidden();

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        // Posting must fail with an actionable error before accounting is configured.
        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'posted'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->configureExpenseAccounting();
        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'posted'])
            ->assertOk()->assertJsonPath('data.status', 'posted');
        $expense = HrExpense::findOrFail($expenseId);
        $this->assertNotNull($expense->accounting_move_id);
        $this->assertDatabaseHas('account_move', ['id' => $expense->accounting_move_id, 'state' => 'draft']);

        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'reimbursed'])
            ->assertOk()->assertJsonPath('data.status', 'reimbursed');

        $report = $this->getJson('/api/hr/expenses-report?date_from=2026-12-01&date_to=2026-12-31')
            ->assertOk()->json('data');
        $this->assertEquals(1, $report['totals']['claims']);
        $this->assertEquals(200, (float) $report['totals']['amount']);
        $this->assertEquals(200, (float) $report['totals']['posted_amount']);
        $this->assertEquals(0, (float) $report['totals']['pending_amount']);
    }

    public function test_expense_refusal_requires_reason_and_rejects_invalid_transitions(): void
    {
        $employeeUser = $this->makeUser('expense-refuse@xobiya.test', 'employee');
        $employee = $this->makeEmployee($employeeUser);
        $this->actingAsUser($this->admin);
        $categoryId = HrExpenseCategory::create([
            'company_id' => $this->company->id,
            'code' => 'MEALS',
            'name' => 'Meals',
            'requires_receipt' => false,
            'active' => true,
        ])->id;
        $this->actingAsUser($employeeUser);
        $expenseId = $this->postJson('/api/hr/expenses', [
            'category_id' => $categoryId,
            'description' => 'Team lunch',
            'amount' => 80,
            'expense_date' => '2026-12-11',
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'approved'])
            ->assertForbidden();
        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'submitted'])
            ->assertOk();
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'refused'])
            ->assertStatus(422)->assertJsonPath('message', 'A refusal reason is required.');
        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', [
            'target' => 'refused',
            'refusal_reason' => 'Outside policy limits',
        ])->assertOk()->assertJsonPath('data.status', 'refused');
        $this->postJson('/api/hr/expenses/'.$expenseId.'/action', ['target' => 'approved'])
            ->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_appraisal_weighted_scoring_and_finalization(): void
    {
        $employeeUser = $this->makeUser('appraisal-emp@xobiya.test', 'employee');
        $managerUser = $this->makeUser('appraisal-mgr@xobiya.test', 'department_manager');
        $manager = $this->makeEmployee($managerUser);
        $employee = $this->makeEmployee($employeeUser, ['manager_id' => $manager->id]);

        $this->actingAsUser($this->admin);
        $this->postJson('/api/hr/appraisal-templates', [
            'name' => 'Invalid Template',
            'criteria' => [
                ['name' => 'Delivery', 'weight' => 60],
                ['name' => 'Teamwork', 'weight' => 30],
            ],
        ])->assertStatus(422)->assertJsonPath('success', false);

        $template = $this->postJson('/api/hr/appraisal-templates', [
            'name' => 'Annual Review',
            'criteria' => [
                ['name' => 'Delivery', 'weight' => 60],
                ['name' => 'Teamwork', 'weight' => 40],
            ],
        ])->assertCreated()->json('data');
        $criteria = collect($template['criteria'])->keyBy('name');

        $cycleId = $this->postJson('/api/hr/appraisal-cycles', [
            'name' => '2026 H2',
            'date_start' => '2026-07-01',
            'date_end' => '2026-12-31',
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/hr/appraisal-cycles/'.$cycleId.'/action', ['target' => 'active'])
            ->assertOk();

        $appraisalId = $this->postJson('/api/hr/appraisals', [
            'cycle_id' => $cycleId,
            'employee_id' => $employee->id,
            'manager_id' => $manager->id,
            'template_id' => $template['id'],
        ])->assertCreated()->json('data.id');

        $selfScores = [
            (string) $criteria['Delivery']['id'] => 80,
            (string) $criteria['Teamwork']['id'] => 50,
        ];
        $this->actingAsUser($managerUser)
            ->postJson('/api/hr/appraisals/'.$appraisalId.'/self-review', ['scores' => $selfScores])
            ->assertForbidden();
        $this->actingAsUser($employeeUser)
            ->postJson('/api/hr/appraisals/'.$appraisalId.'/self-review', ['scores' => $selfScores])
            ->assertOk()
            ->assertJsonPath('data.status', 'manager_review');
        $self = \App\Models\Hr\HrAppraisal::findOrFail($appraisalId);
        $this->assertEquals(68, (float) $self->self_score);

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/appraisals/'.$appraisalId.'/finalize')
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->actingAsUser($employeeUser)
            ->postJson('/api/hr/appraisals/'.$appraisalId.'/manager-review', ['scores' => $selfScores])
            ->assertForbidden();

        $managerScores = [
            (string) $criteria['Delivery']['id'] => 90,
            (string) $criteria['Teamwork']['id'] => 80,
        ];
        $this->actingAsUser($managerUser)
            ->postJson('/api/hr/appraisals/'.$appraisalId.'/manager-review', [
                'scores' => array_merge($managerScores, [(string) $criteria['Teamwork']['id'] => 120]),
            ])->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson('/api/hr/appraisals/'.$appraisalId.'/manager-review', [
                'scores' => $managerScores,
                'manager_feedback' => 'Strong delivery and collaboration.',
            ])->assertOk();
        \App\Models\Hr\HrAppraisal::findOrFail($appraisalId)->refresh();
        $this->assertEquals(86, (float) \App\Models\Hr\HrAppraisal::findOrFail($appraisalId)->manager_score);

        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/appraisals/'.$appraisalId.'/finalize')
            ->assertOk()
            ->assertJsonPath('data.status', 'finalized');
        $this->assertEquals(86, (float) \App\Models\Hr\HrAppraisal::findOrFail($appraisalId)->final_score);

        // Performance goals follow their own workflow and lock on achievement.
        $goalId = $this->actingAsUser($employeeUser)
            ->postJson('/api/hr/goals', ['cycle_id' => $cycleId, 'title' => 'Ship HR module', 'weight' => 30])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/hr/goals/'.$goalId.'/action', ['target' => 'in_progress', 'progress_percent' => 45])
            ->assertOk();
        $this->assertEquals(100, (float) $this->postJson('/api/hr/goals/'.$goalId.'/action', ['target' => 'achieved'])
            ->assertOk()->json('data.progress_percent'));
        $this->actingAsUser($this->admin)
            ->deleteJson('/api/hr/goals/'.$goalId)
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->assertEquals(1, HrPerformanceGoal::where('id', $goalId)->count());
    }

    public function test_training_capacity_self_enrollment_and_enrollment_permissions(): void
    {
        $userA = $this->makeUser('train-a@xobiya.test', 'employee');
        $employeeA = $this->makeEmployee($userA);
        $userB = $this->makeUser('train-b@xobiya.test', 'employee');
        $employeeB = $this->makeEmployee($userB);

        $this->actingAsUser($this->admin);
        $programId = $this->postJson('/api/hr/training-programs', [
            'code' => 'SAFETY-101',
            'title' => 'Workplace Safety',
            'capacity' => 1,
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/hr/training-programs/'.$programId.'/action', ['target' => 'open'])
            ->assertOk();

        $this->actingAsUser($userA)
            ->postJson('/api/hr/training-enrollments', ['program_id' => $programId])
            ->assertCreated()->assertJsonPath('data.status', 'enrolled');
        $this->actingAsUser($userB)
            ->postJson('/api/hr/training-enrollments', ['program_id' => $programId])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Training program is full.');

        $enrollmentA = HrTrainingEnrollment::where('program_id', $programId)->where('employee_id', $employeeA->id)->firstOrFail();
        $this->actingAsUser($userA)
            ->postJson('/api/hr/training-enrollments/'.$enrollmentA->id.'/action', ['target' => 'completed'])
            ->assertForbidden();
        $this->actingAsUser($userB)
            ->postJson('/api/hr/training-enrollments/'.$enrollmentA->id.'/action', ['target' => 'cancelled'])
            ->assertForbidden();
        $this->actingAsUser($userA)
            ->postJson('/api/hr/training-enrollments/'.$enrollmentA->id.'/action', ['target' => 'cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        // Cancelling frees capacity, and re-enrolling reactivates the original row.
        $this->actingAsUser($userB)
            ->postJson('/api/hr/training-enrollments', ['program_id' => $programId])
            ->assertCreated();
        $this->assertEquals(1, HrTrainingEnrollment::where('program_id', $programId)->where('status', '!=', 'cancelled')->count());

        $this->actingAsUser($this->admin)
            ->putJson('/api/hr/training-programs/'.$programId, ['capacity' => 2])
            ->assertOk();
        $this->postJson('/api/hr/training-programs/'.$programId.'/action', ['target' => 'ongoing'])
            ->assertOk();
        $this->actingAsUser($userA)
            ->postJson('/api/hr/training-enrollments', ['program_id' => $programId])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Training program is not open for enrollment.');
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/training-enrollments', ['program_id' => $programId, 'employee_id' => $employeeA->id])
            ->assertCreated()->assertJsonPath('data.status', 'enrolled');
        $this->assertEquals($enrollmentA->id, HrTrainingEnrollment::where('program_id', $programId)
            ->where('employee_id', $employeeA->id)->value('id'));
        $this->actingAsUser($this->admin)
            ->postJson('/api/hr/training-enrollments/'.$enrollmentA->id.'/action', ['target' => 'completed', 'score' => 92])
            ->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_skills_certifications_and_confidential_document_access(): void
    {
        $employeeUser = $this->makeUser('skills-emp@xobiya.test', 'employee');
        $employee = $this->makeEmployee($employeeUser);
        $otherUser = $this->makeUser('skills-other@xobiya.test', 'employee');
        $this->makeEmployee($otherUser);

        $this->actingAsUser($this->admin);
        $skillId = $this->postJson('/api/hr/skills', ['name' => 'First Aid', 'category' => 'Safety'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/hr/employee-skills', [
            'employee_id' => $employee->id,
            'skill_id' => $skillId,
            'proficiency_level' => 4,
            'validated_years' => 3,
        ])->assertCreated()->assertJsonPath('data.proficiency_level', 4);
        $this->postJson('/api/hr/employee-skills', [
            'employee_id' => $employee->id,
            'skill_id' => $skillId,
        ])->assertStatus(422)->assertJsonPath('success', false);

        $cert = $this->postJson('/api/hr/certifications', [
            'employee_id' => $employee->id,
            'skill_id' => $skillId,
            'name' => 'First Aid Level 2',
            'issuing_body' => 'Red Cross',
            'issued_on' => '2026-01-15',
            'expires_on' => '2028-01-15',
            'attachment' => UploadedFile::fake()->create('certificate.pdf', 10, 'application/pdf'),
        ])->assertCreated()->json('data');
        $this->assertNotNull($cert['attachment_id']);

        $this->postJson('/api/hr/certifications', [
            'employee_id' => $employee->id,
            'name' => 'Invalid file type',
            'attachment' => UploadedFile::fake()->create('malware.exe', 10, 'application/octet-stream'),
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->actingAsUser($employeeUser)
            ->get('/api/hr/attachments/'.$cert['attachment_id'].'/download')
            ->assertOk();
        $this->actingAsUser($otherUser)
            ->get('/api/hr/attachments/'.$cert['attachment_id'].'/download')
            ->assertForbidden();
        $this->actingAsUser($this->admin)
            ->getJson('/api/hr/certifications')
            ->assertOk()
            ->assertJsonPath('data.data.0.name', 'First Aid Level 2');
    }
}
