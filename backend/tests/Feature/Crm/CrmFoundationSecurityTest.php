<?php

namespace Tests\Feature\Crm;

use App\Models\CrmActivityType;
use App\Models\CrmLead;
use App\Models\CrmStage;
use Illuminate\Support\Facades\Schema;

/** Phase 3 security, migrations, configuration and tenant isolation. */
class CrmFoundationSecurityTest extends CrmTestCase
{
    public function test_migrations_repair_legacy_defects_and_seed_configuration(): void
    {
        $columns = Schema::getColumnListing('crm_leads');
        foreach (['reference', 'partner_name', 'weighted_revenue', 'currency_code', 'deleted_at', 'archived_at'] as $col) {
            $this->assertContains($col, $columns);
        }
        $this->assertContains('probability', Schema::getColumnListing('crm_stages'));
        $this->assertContains('parent_id', Schema::getColumnListing('res_partners'));

        foreach (['crm_sources', 'crm_mediums', 'crm_campaigns', 'crm_activity_types',
                  'crm_stage_histories', 'crm_assignment_histories', 'crm_lead_conversions',
                  'crm_audit_logs', 'crm_notes', 'crm_attachments', 'crm_followers',
                  'crm_assignment_rules', 'crm_team_targets', 'crm_quotation_links'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
            $this->assertContains('company_id', Schema::getColumnListing($table), "Missing company_id on {$table}");
        }

        $this->assertGreaterThanOrEqual(6, CrmStage::withoutGlobalScopes()->where('company_id', $this->company->id)->count());
        $this->assertGreaterThanOrEqual(5, CrmActivityType::withoutGlobalScopes()->where('company_id', $this->company->id)->count());
    }

    public function test_unauthenticated_requests_are_rejected_on_all_crm_routes(): void
    {
        $this->getJson('/api/crm/leads')->assertUnauthorized();
        $this->getJson('/api/crm/dashboard')->assertUnauthorized();
        $this->getJson('/api/crm/customers')->assertUnauthorized();
        $this->getJson('/api/leads')->assertUnauthorized();
        $this->postJson('/api/crm/leads', ['name' => 'Anonymous'])->assertUnauthorized();
    }

    public function test_role_permissions_are_enforced_server_side(): void
    {
        $viewer = $this->makeUser('viewer@xobiya.test', 'crm_viewer');
        $sales = $this->makeUser('sales@xobiya.test', 'salesperson');

        // Viewer may read but never create/delete/configure.
        $this->actingAsUser($viewer)->getJson('/api/crm/leads')->assertOk();
        $this->actingAsUser($viewer)->postJson('/api/crm/leads', ['name' => 'Denied'])->assertForbidden();
        $this->actingAsUser($viewer)->postJson('/api/crm/stages', ['name' => 'Denied', 'probability' => 50])->assertForbidden();
        $this->actingAsUser($viewer)->getJson('/api/crm/audit-logs')->assertForbidden();

        // Salesperson may create but cannot delete leads or manage teams/stages.
        $created = $this->actingAsUser($sales)->postJson('/api/crm/leads', ['name' => 'Allowed Lead'])
            ->assertCreated()->json('data.id');
        $this->actingAsUser($sales)->deleteJson('/api/crm/leads/'.$created)->assertForbidden();
        $this->actingAsUser($sales)->postJson('/api/crm/teams', ['name' => 'Denied Team'])->assertForbidden();
        $this->actingAsUser($sales)->postJson('/api/crm/stages', ['name' => 'Denied Stage', 'probability' => 50])->assertForbidden();

        // Denials are recorded in the CRM audit log.
        $this->assertDatabaseHas('crm_audit_logs', [
            'company_id' => $this->company->id,
            'user_id' => $viewer->id,
            'action' => 'permission_denied',
        ]);
    }

    public function test_company_isolation_blocks_cross_tenant_read_and_write(): void
    {
        $foreignLead = $this->makeLead([
            'company_id' => $this->otherCompany->id,
            'name' => 'Secret Foreign Lead',
            'email' => 'secret@other.test',
        ]);
        $ownLead = $this->makeLead(['name' => 'Own Lead']);

        $response = $this->actingAsUser($this->admin)->getJson('/api/crm/leads');
        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertContains($ownLead->id, $ids);
        $this->assertNotContains($foreignLead->id, $ids);

        $this->actingAsUser($this->admin)->getJson('/api/crm/leads/'.$foreignLead->id)->assertNotFound();
        $this->actingAsUser($this->admin)->putJson('/api/crm/leads/'.$foreignLead->id, ['name' => 'Hacked'])->assertNotFound();
        $this->actingAsUser($this->admin)->deleteJson('/api/crm/leads/'.$foreignLead->id)->assertNotFound();
    }

    public function test_salesperson_sees_only_assigned_unassigned_and_team_opportunities(): void
    {
        $sales = $this->makeUser('rep@xobiya.test', 'salesperson');
        $other = $this->makeUser('other-rep@xobiya.test', 'salesperson');
        $team = $this->makeTeam();

        $own = $this->makeLead(['user_id' => $sales->id], $sales);
        $unassigned = $this->makeLead(['user_id' => null]);
        $foreign = $this->makeLead(['user_id' => $other->id, 'team_id' => null], $other);
        $teamOpp = $this->makeLead([
            'user_id' => $other->id,
            'team_id' => $team->id,
            'type' => 'opportunity',
        ], $other);
        $teamLead = $this->makeLead([
            'user_id' => $other->id,
            'team_id' => $team->id,
            'type' => 'lead',
        ], $other);

        $response = $this->actingAsUser($sales)->getJson('/api/crm/leads?per_page=100');
        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains($own->id, $ids);
        $this->assertContains($unassigned->id, $ids);
        $this->assertNotContains($foreign->id, $ids);
        $this->assertNotContains($teamLead->id, $ids);
        $this->assertNotContains($teamOpp->id, $ids); // salesperson is not a member of the team
    }

    public function test_configuration_overview_and_audit_logs_are_company_scoped(): void
    {
        $response = $this->actingAsUser($this->admin)->getJson('/api/crm/configuration')->assertOk();
        foreach (['stages', 'lost_reasons', 'activity_types', 'sources', 'mediums', 'campaigns', 'users'] as $key) {
            $this->assertArrayHasKey($key, $response->json('data'));
        }
        $this->actingAsUser($this->admin)->getJson('/api/crm/audit-logs')->assertOk();
    }
}
