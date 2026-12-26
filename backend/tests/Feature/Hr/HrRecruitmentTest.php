<?php

namespace Tests\Feature\Hr;

use App\Models\Hr\HrApplicant;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrJobPosition;
use App\Models\Hr\HrRecruitmentStage;
use App\Models\Hr\HrRequisition;
use Illuminate\Support\Facades\File;

/**
 * Covers recruitment stages, requisitions, interviews, offers, and
 * conversion of a hired applicant into an employee + active contract.
 */
class HrRecruitmentTest extends HrTestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/hr/'.$this->company->id));
        parent::tearDown();
    }

    public function test_requisition_workflow_and_single_hired_stage(): void
    {
        $this->actingAsUser($this->admin);

        $hired = $this->postJson('/api/hr/stages', ['name' => 'Hired', 'sequence' => 5, 'is_hired' => true]);
        $hired->assertCreated();
        $this->postJson('/api/hr/stages', ['name' => 'Also Hired', 'sequence' => 6, 'is_hired' => true])
            ->assertStatus(422)->assertJsonPath('success', false);

        $req = $this->postJson('/api/hr/requisitions', ['title' => 'Senior Accountant', 'headcount' => 2]);
        $req->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $req->json('data.id');

        $this->postJson('/api/hr/requisitions/'.$id.'/action', ['target' => 'published'])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson('/api/hr/requisitions/'.$id.'/action', ['target' => 'submitted'])
            ->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->postJson('/api/hr/requisitions/'.$id.'/action', ['target' => 'approved'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson('/api/hr/requisitions/'.$id.'/action', ['target' => 'published'])
            ->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_applicant_conversion_requires_hired_stage_or_accepted_offer_and_blocks_duplicates(): void
    {
        $dept = HrDepartment::create(['company_id' => $this->company->id, 'name' => 'Finance', 'code' => 'FIN']);
        $position = HrJobPosition::create(['company_id' => $this->company->id, 'code' => 'ACC', 'title' => 'Accountant', 'department_id' => $dept->id]);
        $stage = HrRecruitmentStage::create(['company_id' => $this->company->id, 'name' => 'Screening', 'sequence' => 1]);
        $hired = HrRecruitmentStage::create(['company_id' => $this->company->id, 'name' => 'Hired', 'sequence' => 9, 'is_hired' => true]);
        $req = HrRequisition::create(['company_id' => $this->company->id, 'code' => 'REQ-1', 'title' => 'Accountant', 'department_id' => $dept->id, 'job_position_id' => $position->id, 'status' => 'published']);

        $this->actingAsUser($this->admin);
        $applicant = $this->postJson('/api/hr/applicants', [
            'requisition_id' => $req->id,
            'job_position_id' => $position->id,
            'stage_id' => $stage->id,
            'partner_name' => 'Selam Tesfaye',
            'email' => 'selam@xobiya.test',
        ]);
        $applicant->assertCreated();
        $applicantId = $applicant->json('data.id');

        $this->postJson('/api/hr/applicants/'.$applicantId.'/convert', [])
            ->assertStatus(422)->assertJsonPath('success', false);

        $interview = $this->postJson('/api/hr/interviews', [
            'applicant_id' => $applicantId,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
            'mode' => 'video',
        ]);
        $interview->assertCreated();
        $this->putJson('/api/hr/interviews/'.$interview->json('data.id'), ['score' => 5, 'recommendation' => 'hire'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $offer = $this->postJson('/api/hr/offers', [
            'applicant_id' => $applicantId,
            'offered_wage' => 15000,
            'proposed_start_date' => now()->toDateString(),
        ]);
        $offer->assertCreated();
        $offerId = $offer->json('data.id');
        $this->postJson('/api/hr/offers/'.$offerId.'/action', ['target' => 'accepted'])
            ->assertStatus(422);
        $this->postJson('/api/hr/offers/'.$offerId.'/action', ['target' => 'sent'])->assertOk();
        $this->postJson('/api/hr/offers/'.$offerId.'/action', ['target' => 'accepted'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $convert = $this->postJson('/api/hr/applicants/'.$applicantId.'/convert', []);
        $convert->assertCreated()->assertJsonPath('data.employee.employment_status', 'active');
        $employeeId = $convert->json('data.employee.id');
        $this->assertEquals(15000, (float) $convert->json('data.contract.wage'));
        $this->assertEquals('active', $convert->json('data.contract.status'));

        $this->assertDatabaseHas('hr_applicants', ['id' => $applicantId, 'employee_id' => $employeeId]);
        $this->postJson('/api/hr/applicants/'.$applicantId.'/convert', [])
            ->assertStatus(422)->assertJsonPath('success', false);

        // A second applicant in the hired stage can convert without an offer.
        $other = HrApplicant::create([
            'company_id' => $this->company->id,
            'stage_id' => $hired->id,
            'partner_name' => 'Dawit Alemu',
            'email' => 'dawit@xobiya.test',
        ]);
        $this->postJson('/api/hr/applicants/'.$other->id.'/convert', ['wage' => 11000])
            ->assertCreated()->assertJsonPath('data.employee.employment_status', 'active');
    }
}
