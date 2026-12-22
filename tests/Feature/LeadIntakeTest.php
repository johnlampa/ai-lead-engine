<?php

namespace Tests\Feature;

use App\Enums\CrmStatus;
use App\Enums\Intent;
use App\Enums\LeadStatus;
use App\Enums\Priority;
use App\Models\Lead;
use App\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadIntakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tenant_lead_is_qualified_matched_and_drafted(): void
    {
        $match = Listing::factory()->create(['rent' => 1795, 'reference' => 'NG-2001']);
        Listing::factory()->create(['rent' => 2600]);

        $this->submitLead()->assertStatus(202);

        $lead = $this->onlyLead();
        $this->assertSame(LeadStatus::AwaitingApproval, $lead->status);
        $this->assertSame(Intent::Tenant, $lead->intent);
        $this->assertSame(1800, $lead->budget);
        $this->assertSame('+15125550142', $lead->phone);
        $this->assertSame(Priority::Hot, $lead->priority);
        $this->assertSame([$match->id], $lead->listings->pluck('id')->all());
        $this->assertStringContainsString('NG-2001', $lead->latestDraft->body);
        $this->assertSame(CrmStatus::Synced, $lead->crm_status);
    }

    public function test_the_same_submission_is_only_stored_once(): void
    {
        $first = $this->submitLead()->assertStatus(202);
        $second = $this->submitLead()->assertStatus(200);

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame(1, Lead::count());
        $this->assertSame(1, $this->onlyLead()->drafts()->count());
    }

    public function test_requests_without_a_valid_token_are_rejected(): void
    {
        $this->postJson('/api/leads', [])->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/leads', [])->assertUnauthorized();
    }

    public function test_an_unset_token_locks_the_api(): void
    {
        config(['leads.intake_token' => null]);

        $this->withToken('')->postJson('/api/leads', [])->assertUnauthorized();
    }

    public function test_invalid_input_is_reported(): void
    {
        $this->submitLead(['email' => 'nope', 'message' => ''])->assertJsonValidationErrors(['email', 'message']);
        $this->submitLead([], '')->assertJsonValidationErrors(['idempotency_key']);
    }

    public function test_a_second_message_is_attached_to_the_open_lead(): void
    {
        $this->submitLead();
        $this->submitLead(['email' => 'sam.other@example.com', 'message' => 'Any update on the apartment?'], 'key-2');

        $original = Lead::where('idempotency_key', 'key-1')->sole();
        $followUp = Lead::where('idempotency_key', 'key-2')->sole();

        $this->assertSame(LeadStatus::Duplicate, $followUp->status);
        $this->assertSame($original->id, $followUp->duplicate_of_id);
        $this->assertSame(0, $followUp->drafts()->count());
        $this->assertTrue($original->events()->where('type', 'follow_up_received')->exists());
    }

    public function test_an_emergency_in_a_follow_up_escalates_the_open_lead(): void
    {
        $this->submitLead(['message' => 'The kitchen sink in my unit is leaking, can you repair it?']);
        $this->assertNotSame(Priority::Urgent, $this->onlyLead()->priority);

        $this->submitLead(['message' => 'Now the pipe has burst and the hallway is flooding!'], 'key-2');

        $this->assertSame(Priority::Urgent, Lead::where('idempotency_key', 'key-1')->sole()->priority);
    }

    public function test_a_message_after_we_replied_starts_a_new_lead(): void
    {
        $this->submitLead();
        $this->onlyLead()->update(['status' => LeadStatus::Replied]);

        $this->submitLead(['message' => 'Looking for a 3 bedroom apartment instead.'], 'key-2');

        $this->assertSame(LeadStatus::AwaitingApproval, Lead::where('idempotency_key', 'key-2')->sole()->status);
    }

    public function test_unclear_messages_go_to_a_person_and_stay_out_of_the_crm(): void
    {
        $this->submitLead(['message' => 'hello']);

        $lead = $this->onlyLead();
        $this->assertSame(LeadStatus::NeedsReview, $lead->status);
        $this->assertSame(CrmStatus::NotRequired, $lead->crm_status);
        $this->assertNull($lead->latestDraft);
    }

    public function test_personal_characteristics_do_not_change_the_score(): void
    {
        $base = 'Looking for a 2 bedroom apartment in Austin next month, budget $1,800.';
        $this->submitLead(['message' => $base]);
        $this->submitLead([
            'email' => 'other@example.com',
            'phone' => '(512) 555-0199',
            'message' => $base.' We are a Catholic family with two children and I use a wheelchair.',
        ], 'key-2');

        [$first, $second] = Lead::orderBy('id')->get()->all();
        $this->assertSame($first->score, $second->score);
        $this->assertSame($first->score_reasons, $second->score_reasons);
    }
}
