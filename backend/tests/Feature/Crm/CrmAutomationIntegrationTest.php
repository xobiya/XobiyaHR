<?php

namespace Tests\Feature\Crm;

use App\Models\CrmActivity;
use App\Models\CrmAssignmentRule;
use App\Models\CrmLead;
use App\Models\CrmSetting;
use App\Models\CrmStage;
use App\Models\CrmTeamMember;
use App\Models\Hr\HrNotification;
use Illuminate\Support\Facades\DB;

/** Phase 10 hardening: legacy RBAC, scheduled commands, real quotation sync, config/team CRUD. */
class CrmAutomationIntegrationTest extends CrmTestCase
{
    public function test_legacy_configuration_routes_enforce_permissions_and_tenant_isolation(): void
    {
        $viewer = $this->makeUser('legacy-viewer@xobiya.test', 'crm_viewer');
        $foreignSetting = CrmSetting::withoutGlobalScopes()->create([
            'company_id' => $this->otherCompany->id,
            'key' => 'foreign_key',
            'value' => 'secret',
        ]);

        $this->actingAsUser($viewer)->getJson('/api/settings')->assertOk();
        $this->actingAsUser($viewer)->postJson('/api/settings', ['setting_key' => 'x', 'value' => 'y'])->assertForbidden();
        $this->actingAsUser($viewer)->postJson('/api/scoring-fields', ['field_name' => 'x'])->assertForbidden();

        // Even a super admin cannot create a setting for another company.
        $this->actingAsUser($this->admin)->postJson('/api/settings', [
            'company_id' => $this->otherCompany->id,
            'key' => 'owned_key',
            'value' => 'safe',
        ])->assertCreated();
        $this->assertDatabaseHas('crm_settings', [
            'company_id' => $this->company->id,
            'key' => 'owned_key',
        ]);
        $this->actingAsUser($this->admin)->getJson('/api/settings/'.$foreignSetting->id)->assertNotFound();
    }

    public function test_reminder_command_is_idempotent_and_covers_overdue_deadline_and_rotting_stages(): void
    {
        $sales = $this->makeUser('reminder-rep@xobiya.test', 'salesperson');
        $this->makeLead(['user_id' => $sales->id, 'name' => 'Overdue Activity Lead'], $sales);
        $activity = CrmActivity::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'lead_id' => \App\Models\CrmLead::withoutGlobalScopes()->where('name', 'Overdue Activity Lead')->first()->id,
            'activity_type' => 'call',
            'summary' => 'Follow up',
            'status' => 'planned',
            'due_at' => now()->subDay(),
            'user_id' => $sales->id,
        ]);
        $this->makeLead([
            'company_id' => $this->company->id,
            'user_id' => $sales->id,
            'name' => 'Closing Soon',
            'type' => 'opportunity',
            'status' => 'qualified',
            'won_status' => 'pending',
            'active' => true,
            'date_deadline' => today()->addDay()->toDateString(),
        ], $sales);

        $rottingStage = CrmStage::withoutGlobalScopes()->where('company_id', $this->company->id)
            ->where('name', 'Qualified')->first();
        $rottingStage->update(['rotting_threshold_days' => 2]);
        $this->makeLead([
            'company_id' => $this->company->id,
            'user_id' => $sales->id,
            'name' => 'Stale Deal',
            'type' => 'opportunity',
            'status' => 'qualified',
            'won_status' => 'pending',
            'active' => true,
            'stage_id' => $rottingStage->id,
            'date_last_stage_update' => now()->subDays(10),
        ], $sales);

        $this->artisan('crm:send-reminders', ['--company' => $this->company->id])
            ->assertExitCode(0)
            ->expectsOutputToContain('CRM reminders sent: 3');

        // Second run must not duplicate notifications for the same day.
        $this->artisan('crm:send-reminders', ['--company' => $this->company->id])
            ->assertExitCode(0)
            ->expectsOutputToContain('CRM reminders sent: 0');

        $this->assertEquals(3, HrNotification::withoutGlobalScopes()
            ->where('company_id', $this->company->id)->where('user_id', $sales->id)
            ->where('entity_type', 'like', 'crm_%')->count());
        $this->assertNotNull($activity->id);
    }

    public function test_auto_assign_command_assigns_unassigned_leads(): void
    {
        $manager = $this->makeUser('auto-mgr@xobiya.test', 'sales_manager');
        $member = $this->makeUser('auto-member@xobiya.test', 'salesperson');
        $team = $this->makeTeam();
        CrmTeamMember::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'team_id' => $team->id,
            'user_id' => $member->id,
            'assignment_max' => 10,
            'active' => true,
        ]);
        CrmAssignmentRule::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Default Territory',
            'team_id' => $team->id,
            'assignment_mode' => 'least_loaded',
            'max_leads_per_user' => 10,
            'active' => true,
        ]);
        $lead = $this->makeLead(['user_id' => null, 'team_id' => $team->id]);

        $this->artisan('crm:auto-assign', ['--company' => $this->company->id])
            ->assertExitCode(0)
            ->expectsOutputToContain('CRM leads auto-assigned: 1');

        $this->assertEquals($member->id, (int) $lead->fresh()->user_id);
        $this->assertDatabaseHas('crm_assignment_histories', ['lead_id' => $lead->id, 'assignment_type' => 'auto']);
    }

    public function test_won_opportunity_creates_real_sales_quotation_and_syncs_shared_customer(): void
    {
        $lead = $this->makeLead([
            'name' => 'Won Deal',
            'type' => 'lead',
            'status' => 'new',
            'won_status' => 'pending',
            'partner_name' => 'Shared Customer PLC',
            'email' => 'shared@customer.et',
            'contact_name' => 'Dawit Alemu',
            'expected_revenue' => 75000,
            'probability' => 50,
            'weighted_revenue' => 37500,
        ]);
        $this->actingAsUser($this->admin)->postJson('/api/crm/leads/'.$lead->id.'/convert', [])->assertOk();

        // Converting/creating the customer syncs to the shared contacts table.
        $this->assertDatabaseHas('contacts', ['email' => 'shared@customer.et', 'type' => 'customer']);

        $this->actingAsUser($this->admin)->postJson('/api/crm/leads/'.$lead->id.'/mark-won')->assertOk();
        $link = $this->actingAsUser($this->admin)
            ->postJson('/api/crm/opportunities/'.$lead->id.'/create-quotation', ['amount' => 75000, 'tax' => 0])
            ->assertCreated()->json('data');

        $this->assertNotNull($link['sales_order_id']);
        $this->assertMatchesRegularExpression('/^QT-\d{4}-\d{4}$/', $link['quotation_number']);
        $this->assertDatabaseHas('sales', [
            'id' => $link['sales_order_id'],
            'total' => 75000,
            'payment_status' => 'pending',
        ]);
        $this->assertDatabaseHas('crm_quotation_links', [
            'opportunity_id' => $lead->id,
            'sales_order_id' => $link['sales_order_id'],
        ]);

        // Related customer records now surface the real sales order.
        $related = $this->actingAsUser($this->admin)
            ->getJson('/api/crm/customers/'.$lead->fresh()->partner_id.'/related')
            ->assertOk()->json('data');
        $this->assertNotEmpty($related['sales_orders']);
    }

    public function test_team_member_and_configuration_crud_and_stage_team_restrictions(): void
    {
        $manager = $this->makeUser('config-mgr@xobiya.test', 'sales_manager');
        $member = $this->makeUser('config-member@xobiya.test', 'salesperson');
        $team = $this->actingAsUser($manager)->postJson('/api/crm/teams', ['name' => 'Config Team'])
            ->assertCreated()->json('data');

        $added = $this->actingAsUser($manager)->postJson('/api/crm/teams/'.$team['id'].'/members', [
            'user_id' => $member->id, 'assignment_max' => 25,
        ])->assertCreated()->json('data');
        $this->assertEquals(25, (int) $added['assignment_max']);
        $this->actingAsUser($manager)->putJson('/api/crm/teams/'.$team['id'].'/members/'.$added['id'], [
            'assignment_optout' => true,
        ])->assertOk()->assertJsonPath('data.assignment_optout', true);
        $this->actingAsUser($manager)->getJson('/api/crm/teams/'.$team['id'].'/members')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAsUser($manager)->deleteJson('/api/crm/teams/'.$team['id'].'/members/'.$added['id'])->assertOk();

        $source = $this->actingAsUser($manager)->postJson('/api/crm/sources', ['name' => 'Partner Event', 'code' => 'partner_event'])
            ->assertCreated()->json('data');
        $this->actingAsUser($manager)->putJson('/api/crm/sources/'.$source['id'], ['name' => 'Partner Events'])
            ->assertOk()->assertJsonPath('data.name', 'Partner Events');
        $this->actingAsUser($manager)->deleteJson('/api/crm/sources/'.$source['id'])->assertOk();

        $medium = $this->actingAsUser($manager)->postJson('/api/crm/mediums', ['name' => 'Webinar', 'code' => 'webinar'])->assertCreated()->json('data');
        $campaign = $this->actingAsUser($manager)->postJson('/api/crm/campaigns', ['name' => 'Q1 Push', 'code' => 'q1_push', 'medium_id' => $medium['id']])->assertCreated()->json('data');
        $this->actingAsUser($manager)->putJson('/api/crm/campaigns/'.$campaign['id'], ['budget' => 5000])->assertOk();
        $this->actingAsUser($manager)->deleteJson('/api/crm/campaigns/'.$campaign['id'])->assertOk();
        $this->actingAsUser($manager)->deleteJson('/api/crm/mediums/'.$medium['id'])->assertOk();

        $reason = $this->actingAsUser($manager)->postJson('/api/crm/lost-reasons', ['name' => 'Custom Reason'])->assertCreated()->json('data');
        $this->actingAsUser($manager)->putJson('/api/crm/lost-reasons/'.$reason['id'], ['name' => 'Updated Reason'])->assertOk();
        $this->actingAsUser($manager)->deleteJson('/api/crm/lost-reasons/'.$reason['id'])->assertOk();

        $stage = $this->stage('Proposition');
        $this->actingAsUser($manager)->postJson('/api/crm/stages/'.$stage->id.'/teams', ['team_id' => $team['id']])->assertCreated();
        $this->assertDatabaseHas('crm_stage_team', ['stage_id' => $stage->id, 'team_id' => $team['id']]);
        $this->actingAsUser($manager)->deleteJson('/api/crm/stages/'.$stage->id.'/teams/'.$team['id'])->assertOk();
        $this->assertDatabaseMissing('crm_stage_team', ['stage_id' => $stage->id, 'team_id' => $team['id']]);

        $rule = $this->actingAsUser($manager)->postJson('/api/crm/assignment-rules', [
            'name' => 'Rule A', 'team_id' => $team['id'],
        ])->assertCreated()->json('data');
        $this->actingAsUser($manager)->putJson('/api/crm/assignment-rules/'.$rule['id'], ['priority' => 5])->assertOk();
        $this->actingAsUser($manager)->deleteJson('/api/crm/assignment-rules/'.$rule['id'])->assertOk();
    }
}
