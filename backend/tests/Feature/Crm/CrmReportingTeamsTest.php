<?php

namespace Tests\Feature\Crm;

use App\Models\CrmAssignmentHistory;
use App\Models\CrmTeamMember;
use App\Models\CrmTeamTarget;

/** Phases 7 & 9: dashboard 17 KPIs, reports, sales teams, targets and auto-assignment. */
class CrmReportingTeamsTest extends CrmTestCase
{
    public function test_dashboard_returns_all_17_real_sql_kpis_and_filters(): void
    {
        $sales = $this->makeUser('kpi-rep@xobiya.test', 'salesperson');
        $this->makeLead(['name' => 'KPI Lead', 'type' => 'lead', 'expected_revenue' => 10000, 'probability' => 10, 'weighted_revenue' => 1000, 'user_id' => $sales->id], $sales);
        $this->makeLead(['name' => 'KPI Open Opp', 'type' => 'opportunity', 'status' => 'qualified',
            'stage_id' => $this->stage('Proposition')->id, 'expected_revenue' => 40000, 'probability' => 50,
            'weighted_revenue' => 20000, 'user_id' => $sales->id], $sales);
        $this->makeLead(['name' => 'KPI Won Opp', 'type' => 'opportunity', 'won_status' => 'won',
            'expected_revenue' => 60000, 'probability' => 100, 'weighted_revenue' => 60000,
            'date_closed' => now()->toDateString(), 'date_open' => now()->subDays(10)->toDateString(),
            'user_id' => $sales->id], $sales);
        $this->makeLead(['name' => 'KPI Lost Opp', 'type' => 'opportunity', 'won_status' => 'lost',
            'expected_revenue' => 15000, 'probability' => 0, 'weighted_revenue' => 0,
            'date_closed' => now()->toDateString(), 'lost_reason_id' => $this->lostReason()->id,
            'user_id' => $sales->id], $sales);
        // Other company data must never leak into KPIs.
        $this->makeLead(['company_id' => $this->otherCompany->id, 'name' => 'Foreign KPI', 'expected_revenue' => 999999]);

        $data = $this->actingAsUser($this->admin)->getJson('/api/crm/dashboard')->assertOk()->json('data');
        $kpis = $data['kpis'];
        $this->assertCount(17, $kpis);
        $this->assertEquals(1, $kpis['total_leads']);
        $this->assertEquals(3, $kpis['total_opportunities']);
        $this->assertEquals(1, $kpis['open_opportunities']);
        $this->assertEquals(1, $kpis['won_opportunities']);
        $this->assertEquals(1, $kpis['lost_opportunities']);
        $this->assertEquals(40000, $kpis['pipeline_value']);
        $this->assertEquals(20000, $kpis['weighted_pipeline_value']);
        $this->assertEquals(60000, $kpis['won_revenue']);
        $this->assertEquals(15000, $kpis['lost_revenue']);
        $this->assertEquals(50, $kpis['win_rate']);
        $this->assertEquals(60000, $kpis['average_deal_size']);
        $this->assertArrayHasKey('average_sales_cycle_days', $kpis);
        $this->assertArrayHasKey('conversion_rate', $kpis);
        $this->assertArrayHasKey('active_customers', $kpis);
        $this->assertArrayHasKey('planned_activities', $kpis);
        $this->assertArrayHasKey('overdue_activities', $kpis);
        $this->assertArrayHasKey('completed_activities', $kpis);
        $this->assertNotEmpty($data['pipeline_by_stage']);
        $this->assertCount(2, $data['won_vs_lost']);

        $filtered = $this->actingAsUser($this->admin)
            ->getJson('/api/crm/dashboard?user_id='.$sales->id)
            ->assertOk()->json('data.kpis');
        $this->assertEquals($kpis['total_leads'], $filtered['total_leads']);

        $empty = $this->actingAsUser($this->admin)
            ->getJson('/api/crm/dashboard?user_id=999999')
            ->assertOk()->json('data.kpis');
        $this->assertEquals(0, $empty['total_leads']);
    }

    public function test_reports_aggregate_pipeline_sources_campaigns_teams_and_activities(): void
    {
        $this->makeLead(['name' => 'Report Lead', 'source' => 'Website', 'campaign' => 'Spring', 'expected_revenue' => 20000]);
        $this->makeLead(['name' => 'Report Opp', 'type' => 'opportunity', 'won_status' => 'won',
            'lost_reason_id' => null, 'expected_revenue' => 50000, 'date_closed' => now()->toDateString()]);

        $data = $this->actingAsUser($this->admin)->getJson('/api/crm/reports')->assertOk()->json('data');
        foreach (['dashboard', 'pipeline', 'lost_analysis', 'by_source', 'by_campaign', 'by_salesperson', 'by_team', 'activities'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
        $this->assertNotEmpty($data['by_source']);
        $this->assertNotEmpty($data['by_campaign']);
    }

    public function test_teams_targets_assignment_rules_and_auto_assignment(): void
    {
        $manager = $this->makeUser('sales-mgr@xobiya.test', 'sales_manager');
        $member = $this->makeUser('team-member@xobiya.test', 'salesperson');

        $team = $this->actingAsUser($manager)->postJson('/api/crm/teams', [
            'name' => 'Addis Ababa Territory',
            'leader_id' => $manager->id,
            'use_leads' => true,
            'use_opportunities' => true,
        ])->assertCreated()->json('data');

        $this->actingAsUser($manager)->postJson('/api/crm/teams/'.$team['id'].'/targets', [
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'revenue_target' => 500000,
            'leads_target' => 50,
            'won_target' => 10,
        ])->assertCreated();
        $this->assertEquals(1, CrmTeamTarget::withoutGlobalScopes()->where('team_id', $team['id'])->count());

        $this->actingAsUser($manager)->postJson('/api/crm/assignment-rules', [
            'name' => 'Territory Round Robin',
            'team_id' => $team['id'],
            'assignment_mode' => 'round_robin',
            'max_leads_per_user' => 30,
            'active' => true,
        ])->assertCreated();

        CrmTeamMember::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'team_id' => $team['id'],
            'user_id' => $member->id,
            'assignment_max' => 30,
            'active' => true,
        ]);

        $lead = $this->makeLead(['user_id' => null, 'team_id' => $team['id']]);
        $assigned = $this->actingAsUser($manager)
            ->postJson('/api/crm/leads/'.$lead->id.'/assign', ['auto' => true])
            ->assertOk()->json('data');
        $this->assertEquals($member->id, (int) $assigned['user_id']);
        $this->assertDatabaseHas('crm_assignment_histories', [
            'lead_id' => $lead->id,
            'assignment_type' => 'auto',
            'to_user_id' => $member->id,
        ]);
        $this->assertGreaterThanOrEqual(1, CrmAssignmentHistory::withoutGlobalScopes()->where('lead_id', $lead->id)->count());

        $performance = $this->actingAsUser($manager)->getJson('/api/crm/teams/'.$team['id'].'/performance')->assertOk();
        $this->assertTrue($performance->json('success'));
    }
}
