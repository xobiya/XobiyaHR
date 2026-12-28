<?php

namespace Tests\Feature\Crm;

use App\Models\CrmAssignmentHistory;
use App\Models\CrmLead;
use Illuminate\Http\UploadedFile;

/** Phase 4 lead lifecycle, weighted revenue, duplicates, bulk actions and CSV. */
class CrmLeadLifecycleTest extends CrmTestCase
{
    public function test_create_and_update_recalculate_weighted_revenue_and_reference(): void
    {
        $stage = $this->stage('Proposition'); // 50%
        $sales = $this->makeUser('rep1@xobiya.test', 'salesperson');

        $created = $this->actingAsUser($sales)->postJson('/api/crm/leads', [
            'name' => 'Acme Expansion',
            'partner_name' => 'Acme Corporation',
            'contact_name' => 'Jane Doe',
            'email' => 'jane@acme.test',
            'phone' => '+251 911 234 567',
            'phone_state' => 'normal',
            'email_state' => 'warning',
            'stage_id' => $stage->id,
            'expected_revenue' => 25000,
            'currency_code' => 'ETB',
            'user_id' => $sales->id,
            'priority' => 'high',
        ])->assertCreated()->json('data');

        $this->assertMatchesRegularExpression('/^CRM-\d{4}-\d{4}$/', $created['reference']);
        $this->assertEquals(50, (float) $created['probability']);
        $this->assertEquals(12500, (float) $created['weighted_revenue']);
        $this->assertEquals('warning', $created['email_state']);

        $updated = $this->actingAsUser($sales)->putJson('/api/crm/leads/'.$created['id'], [
            'expected_revenue' => 40000,
            'probability' => 75,
        ])->assertOk()->json('data');
        $this->assertEquals(30000, (float) $updated['weighted_revenue']);
        $this->assertEquals(1, (int) $updated['probability_manual']);

        $this->assertDatabaseHas('crm_audit_logs', [
            'company_id' => $this->company->id,
            'entity_type' => 'crm_lead',
            'entity_id' => $created['id'],
            'action' => 'lead_created',
        ]);
    }

    public function test_duplicate_detection_matches_email_phone_and_company_name(): void
    {
        $this->makeLead([
            'name' => 'Existing Deal',
            'partner_name' => 'Acme Corp',
            'email' => 'contact@acme.test',
            'phone' => '+251911111111',
        ]);

        $byEmail = $this->actingAsUser($this->admin)
            ->getJson('/api/crm/leads/duplicates?email=CONTACT@acme.test')
            ->assertOk()->json('data');
        $this->assertCount(1, $byEmail);
        $this->assertEquals('Existing Deal', $byEmail[0]['name']);

        $byName = $this->actingAsUser($this->admin)
            ->getJson('/api/crm/leads/duplicates?partner_name=acme%20corp')
            ->assertOk()->json('data');
        $this->assertCount(1, $byName);
    }

    public function test_bulk_assign_and_bulk_archive_and_restore_respect_scope(): void
    {
        $sales = $this->makeUser('rep2@xobiya.test', 'salesperson');
        $manager = $this->makeUser('manager@xobiya.test', 'sales_manager');
        $a = $this->makeLead(['name' => 'Bulk A']);
        $b = $this->makeLead(['name' => 'Bulk B']);
        $foreign = $this->makeLead(['company_id' => $this->otherCompany->id, 'name' => 'Foreign']);

        $this->actingAsUser($sales)->postJson('/api/crm/leads/bulk', [
            'action' => 'assign', 'lead_ids' => [$a->id], 'user_id' => $sales->id,
        ])->assertForbidden();

        $this->actingAsUser($manager)->postJson('/api/crm/leads/bulk', [
            'action' => 'assign', 'lead_ids' => [$a->id, $b->id, $foreign->id], 'user_id' => $sales->id,
        ])->assertOk()->assertJsonPath('data.updated', 2);
        $this->assertEquals($sales->id, (int) $a->fresh()->user_id);
        $this->assertEquals(2, CrmAssignmentHistory::withoutGlobalScopes()->whereIn('lead_id', [$a->id, $b->id])->count());
        $this->assertNull($foreign->fresh()->user_id);

        $this->actingAsUser($manager)->postJson('/api/crm/leads/bulk', [
            'action' => 'archive', 'lead_ids' => [$a->id],
        ])->assertOk();
        $this->assertEquals(0, (int) $a->fresh()->active);

        $this->actingAsUser($manager)->postJson('/api/crm/leads/bulk', [
            'action' => 'restore', 'lead_ids' => [$a->id],
        ])->assertOk();
        $this->assertEquals(1, (int) $a->fresh()->active);
    }

    public function test_csv_export_and_import(): void
    {
        $this->makeLead(['name' => 'CSV Existing']);

        $export = $this->actingAsUser($this->admin)->get('/api/crm/leads/export')->assertOk();
        $this->assertStringContainsString('Reference,Name,Type,Status', $export->getContent());
        $this->assertStringContainsString('CSV Existing', $export->getContent());

        $csv = "name,email,expected_revenue,source\nImported Lead 1,imp1@test.com,12000,website\nImported Lead 2,imp2@test.com,8000,referral\n";
        $file = UploadedFile::fake()->createWithContent('leads.csv', $csv);

        $result = $this->actingAsUser($this->admin)
            ->postJson('/api/crm/leads/import', ['file' => $file])
            ->assertOk()->json('data');
        $this->assertEquals(2, $result['created']);
        $this->assertEquals(0, $result['skipped']);
        $this->assertEquals(1, CrmLead::withoutGlobalScopes()->where('name', 'Imported Lead 1')->count());
    }

    public function test_soft_delete_hides_lead_and_writes_audit(): void
    {
        $lead = $this->makeLead(['name' => 'To Delete']);
        $this->actingAsUser($this->admin)->deleteJson('/api/crm/leads/'.$lead->id)->assertOk();
        $this->assertSoftDeleted('crm_leads', ['id' => $lead->id]);
        $this->assertDatabaseHas('crm_audit_logs', ['entity_id' => $lead->id, 'action' => 'lead_deleted']);
    }
}
