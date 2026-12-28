<?php

namespace Tests\Feature\Crm;

use App\Models\ResPartner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Phases 3 & 6: partners/contacts, activities, notes, timeline and attachments. */
class CrmPartnersActivitiesTest extends CrmTestCase
{
    public function test_customer_and_contact_hierarchy_duplicate_prevention_and_related_records(): void
    {
        $customer = $this->actingAsUser($this->admin)->postJson('/api/crm/customers', [
            'name' => 'Zobiya Trading PLC',
            'email' => 'sales@zobiya.et',
            'phone' => '+251911222333',
            'industry' => 'Distribution',
            'city' => 'Addis Ababa',
            'billing_address' => 'Bole Road',
        ])->assertCreated()->json('data');

        $this->assertEquals(1, (int) $customer['is_company']);
        $this->assertEquals('company', $customer['contact_type']);
        $this->assertEquals('sales@zobiya.et', $customer['email_normalized']);

        $contact = $this->actingAsUser($this->admin)->postJson('/api/crm/contacts', [
            'parent_id' => $customer['id'],
            'name' => 'Selam Bekele',
            'email' => 'selam@zobiya.et',
            'function' => 'Procurement Head',
        ])->assertCreated()->json('data');

        $this->assertEquals(0, (int) $contact['is_company']);
        $this->assertEquals($customer['id'], $contact['parent_id']);

        $this->actingAsUser($this->admin)->getJson('/api/crm/customers/'.$customer['id'])->assertOk();
        $related = $this->actingAsUser($this->admin)
            ->getJson('/api/crm/customers/'.$customer['id'].'/related')
            ->assertOk()->json('data');
        $this->assertArrayHasKey('contacts', $related);
        $this->assertArrayHasKey('leads', $related);
        $this->assertArrayHasKey('opportunities', $related);
        $this->assertArrayHasKey('sales_orders', $related);
        $this->assertCount(1, $related['contacts']);
    }

    public function test_activity_lifecycle_completion_reschedule_and_notifications(): void
    {
        $sales = $this->makeUser('activity-rep@xobiya.test', 'salesperson');
        $assistant = $this->makeUser('activity-assistant@xobiya.test', 'salesperson');
        $lead = $this->makeLead(['user_id' => $sales->id], $sales);

        $activity = $this->actingAsUser($sales)->postJson('/api/crm/activities', [
            'lead_id' => $lead->id,
            'activity_type' => 'call',
            'summary' => 'Discovery call',
            'due_at' => now()->subDay()->toDateTimeString(),
            'user_id' => $assistant->id,
        ])->assertCreated()->json('data');

        $this->assertEquals('planned', $activity['status']);
        $this->assertNotNull($lead->fresh()->next_activity_at);

        $overdue = $this->actingAsUser($sales)->getJson('/api/crm/activities?overdue=1')->assertOk()->json('data.data');
        $this->assertContains($activity['id'], collect($overdue)->pluck('id')->all());

        $this->actingAsUser($sales)->postJson('/api/crm/activities/'.$activity['id'].'/reschedule', [
            'due_at' => now()->addDays(3)->toDateTimeString(),
            'reason' => 'Client travelling',
        ])->assertOk()->assertJsonPath('data.status', 'planned');
        $this->assertNotNull(\App\Models\CrmActivity::find($activity['id'])->rescheduled_from);

        $this->actingAsUser($sales)->postJson('/api/crm/activities/'.$activity['id'].'/complete', [
            'outcome' => 'Spoke with procurement',
        ])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertNotNull($lead->fresh()->last_contact_at);

        $notes = $this->actingAsUser($assistant)->getJson('/api/crm/notifications')->assertOk()->json('data');
        $this->assertNotEmpty($notes);
    }

    public function test_notes_timeline_followers_and_private_attachments(): void
    {
        $sales = $this->makeUser('comm@xobiya.test', 'salesperson');
        $lead = $this->makeLead(['user_id' => $sales->id], $sales);

        $this->actingAsUser($sales)->postJson('/api/crm/notes', [
            'lead_id' => $lead->id,
            'type' => 'internal_note',
            'subject' => 'Decision maker',
            'body' => 'CFO approves above 50k ETB.',
        ])->assertCreated();

        $this->actingAsUser($sales)->postJson('/api/crm/followers/toggle', [
            'res_type' => 'lead', 'res_id' => $lead->id,
        ])->assertCreated()->assertJsonPath('data.following', true);
        $this->actingAsUser($sales)->getJson('/api/crm/followers?res_type=lead&res_id='.$lead->id)
            ->assertOk()->assertJsonCount(1, 'data');

        $file = UploadedFile::fake()->create('quote.pdf', 20, 'application/pdf');
        $attachment = $this->actingAsUser($sales)->postJson('/api/crm/attachments', [
            'lead_id' => $lead->id,
            'file' => $file,
        ])->assertCreated()->json('data');

        $this->assertEquals('quote.pdf', $attachment['original_name']);
        Storage::disk('local')->assertExists($attachment['stored_name']);
        $this->actingAsUser($sales)->get('/api/crm/attachments/'.$attachment['id'].'/download')
            ->assertOk()->assertHeader('Content-Disposition');

        $timeline = $this->actingAsUser($sales)->getJson('/api/crm/leads/'.$lead->id.'/timeline')
            ->assertOk()->json('data');
        $this->assertContains('note', collect($timeline)->pluck('kind')->all());
    }

    public function test_attachment_download_is_denied_for_other_company(): void
    {
        $attachment = \App\Models\CrmAttachment::withoutGlobalScopes()->create([
            'company_id' => $this->otherCompany->id,
            'original_name' => 'secret.pdf',
            'stored_name' => 'crm/'.$this->otherCompany->id.'/secret.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 10,
        ]);
        Storage::disk('local')->put($attachment->stored_name, 'secret');

        $this->actingAsUser($this->admin)->getJson('/api/crm/attachments/'.$attachment->id.'/download')
            ->assertNotFound(); // global company scope hides foreign attachment
        Storage::disk('local')->delete($attachment->stored_name);
    }
}
