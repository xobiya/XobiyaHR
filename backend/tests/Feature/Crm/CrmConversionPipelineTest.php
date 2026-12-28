<?php

namespace Tests\Feature\Crm;

use App\Models\CrmLeadConversion;
use App\Models\CrmQuotationLink;
use App\Models\CrmStageHistory;
use App\Models\ResPartner;

/** Phases 5 & 8: conversion, stage history, won/lost/reopen, quotation links. */
class CrmConversionPipelineTest extends CrmTestCase
{
    public function test_conversion_is_in_place_idempotent_and_deduplicates_partners(): void
    {
        $sales = $this->makeUser('conv@xobiya.test', 'salesperson');
        $existingPartner = ResPartner::withoutGlobalScopes()->create([
            'company_id' => $this->company->id,
            'name' => 'Acme Ltd',
            'email' => 'hello@acme.test',
            'is_company' => true,
            'contact_type' => 'company',
        ]);

        $lead = $this->makeLead([
            'name' => 'Acme Deal',
            'partner_name' => 'Acme Ltd',
            'email' => 'hello@acme.test',
            'contact_name' => 'Alice Manager',
            'expected_revenue' => 30000,
            'user_id' => $sales->id,
        ], $sales);

        $first = $this->actingAsUser($sales)
            ->postJson('/api/crm/leads/'.$lead->id.'/convert', ['notes' => 'Qualified call'])
            ->assertOk()->json('data');

        $this->assertFalse($first['idempotent']);
        $this->assertEquals('opportunity', $first['lead']['type']);
        $this->assertEquals('qualified', $first['lead']['status']);
        $this->assertNotNull($first['lead']['date_conversion']);
        $this->assertEquals($existingPartner->id, $first['lead']['partner_id']);
        $this->assertEquals(1, ResPartner::withoutGlobalScopes()
            ->where('company_id', $this->company->id)
            ->where('email_normalized', 'hello@acme.test')
            ->where('is_company', true)->count());
        $this->assertNotNull($first['conversion']);

        // Contact created under the existing company partner.
        $this->assertDatabaseHas('res_partners', [
            'company_id' => $this->company->id,
            'parent_id' => $existingPartner->id,
            'name' => 'Alice Manager',
            'is_company' => 0,
        ]);

        // Repeated conversion must be idempotent and must not create another opportunity.
        $second = $this->actingAsUser($sales)
            ->postJson('/api/crm/leads/'.$lead->id.'/convert', [])
            ->assertOk()->json('data');
        $this->assertTrue($second['idempotent']);
        $this->assertEquals(1, CrmLeadConversion::withoutGlobalScopes()->where('source_lead_id', $lead->id)->count());
        $this->assertEquals(1, \App\Models\CrmLead::withoutGlobalScopes()
            ->where('company_id', $this->company->id)->where('name', 'Acme Deal')->count());
    }

    public function test_conversion_creates_company_and_contact_when_none_exist(): void
    {
        $lead = $this->makeLead([
            'name' => 'Brand New Opportunity',
            'partner_name' => 'NewCo Ethiopia',
            'email' => 'info@newco.et',
            'phone' => '+251 911 000 222',
            'contact_name' => 'Biruk Tesfaye',
            'expected_revenue' => 15000,
        ]);

        $data = $this->actingAsUser($this->admin)
            ->postJson('/api/crm/leads/'.$lead->id.'/convert', [])
            ->assertOk()->json('data');

        $partnerId = $data['lead']['partner_id'];
        $this->assertNotNull($partnerId);
        $this->assertDatabaseHas('res_partners', [
            'id' => $partnerId,
            'name' => 'NewCo Ethiopia',
            'is_company' => 1,
        ]);
        $this->assertDatabaseHas('res_partners', [
            'name' => 'Biruk Tesfaye',
            'parent_id' => $partnerId,
            'is_company' => 0,
        ]);
        $this->assertEquals(10, (float) $data['lead']['probability']); // First active non-won stage ("New")
        $this->assertEquals(1500, (float) $data['lead']['weighted_revenue']);
    }

    public function test_stage_transition_persists_history_and_updates_weighted_revenue(): void
    {
        $opportunity = $this->makeLead([
            'type' => 'opportunity',
            'status' => 'qualified',
            'stage_id' => $this->stage('New')->id,
            'expected_revenue' => 40000,
            'probability' => 10,
            'weighted_revenue' => 4000,
        ]);

        $response = $this->actingAsUser($this->admin)
            ->postJson('/api/crm/opportunities/'.$opportunity->id.'/stage', [
                'stage_id' => $this->stage('Negotiation')->id,
                'reason' => 'Contract review',
            ])->assertOk()->json('data');

        $this->assertEquals(75, (float) $response['probability']);
        $this->assertEquals(30000, (float) $response['weighted_revenue']);
        $this->assertEquals(1, CrmStageHistory::withoutGlobalScopes()->where('lead_id', $opportunity->id)->count());
        $this->assertDatabaseHas('crm_stage_histories', [
            'lead_id' => $opportunity->id,
            'to_stage_id' => $this->stage('Negotiation')->id,
            'reason' => 'Contract review',
        ]);
    }

    public function test_won_lost_reopen_and_quotation_link(): void
    {
        $opportunity = $this->makeLead([
            'type' => 'opportunity',
            'status' => 'qualified',
            'stage_id' => $this->stage('Proposition')->id,
            'expected_revenue' => 50000,
            'probability' => 50,
            'weighted_revenue' => 25000,
        ]);

        // Mark won -> Won stage + 100% + history + notification.
        $this->actingAsUser($this->admin)
            ->postJson('/api/crm/leads/'.$opportunity->id.'/mark-won')
            ->assertOk()->assertJsonPath('data.won_status', 'won');
        $this->assertEquals(100, (float) $opportunity->fresh()->probability);
        $this->assertEquals(50000, (float) $opportunity->fresh()->weighted_revenue);

        // Link a quotation to the won opportunity (integration-ready).
        $this->actingAsUser($this->admin)
            ->postJson('/api/crm/opportunities/'.$opportunity->id.'/quotation', [
                'quotation_number' => 'QT-2026-001',
                'amount' => 50000,
            ])->assertCreated();
        $this->assertEquals(1, CrmQuotationLink::withoutGlobalScopes()->where('opportunity_id', $opportunity->id)->count());

        // Mark lost requires a valid lost reason and archives the record.
        $this->actingAsUser($this->admin)
            ->postJson('/api/crm/leads/'.$opportunity->id.'/mark-lost', [
                'lost_reason_id' => $this->lostReason()->id,
                'feedback' => 'Budget frozen',
            ])->assertOk()->assertJsonPath('data.won_status', 'lost');
        $this->assertEquals(0, (int) $opportunity->fresh()->active);
        $this->assertEquals(0, (float) $opportunity->fresh()->probability);

        // Reopen restores active state and drops the lost reason.
        $this->actingAsUser($this->admin)
            ->postJson('/api/crm/leads/'.$opportunity->id.'/restore')
            ->assertOk()->assertJsonPath('data.active', true);
        $this->assertNull($opportunity->fresh()->lost_reason_id);
        $this->assertGreaterThan(2, CrmStageHistory::withoutGlobalScopes()->where('lead_id', $opportunity->id)->count());
    }

    public function test_lost_or_archived_lead_cannot_be_converted(): void
    {
        $lead = $this->makeLead(['status' => 'lost', 'active' => false, 'won_status' => 'lost']);
        $this->actingAsUser($this->admin)
            ->postJson('/api/crm/leads/'.$lead->id.'/convert', [])
            ->assertStatus(422)->assertJsonValidationErrors(['lead']);
    }
}
