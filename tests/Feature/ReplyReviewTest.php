<?php

namespace Tests\Feature;

use App\Enums\DraftStatus;
use App\Enums\LeadStatus;
use App\Jobs\SendReply;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReplyReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->submitLead();
        $this->actingAs(User::factory()->create());
    }

    /** @param array<string, string> $overrides */
    private function approve(array $overrides = []): TestResponse
    {
        $draft = $this->onlyLead()->latestDraft;

        return $this->post(route('replies.approve', $draft), ['subject' => $draft->subject, 'body' => $draft->body, ...$overrides]);
    }

    public function test_nothing_is_sent_before_approval(): void
    {
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
        $this->assertSame(DraftStatus::Pending, $this->onlyLead()->latestDraft->status);
    }

    public function test_an_approved_reply_is_sent_as_edited(): void
    {
        $this->approve(['body' => "Hi Sam,\r\nCome by on Friday."])->assertRedirect(route('leads.index'));

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Come by on Friday.', $messages[0]->getOriginalMessage()->getTextBody());

        $draft = $this->onlyLead()->latestDraft;
        $this->assertTrue($draft->was_edited);
        $this->assertSame(DraftStatus::Sent, $draft->status);
        $this->assertSame(LeadStatus::Replied, $this->onlyLead()->status);
    }

    public function test_browser_line_endings_do_not_count_as_an_edit(): void
    {
        $this->approve(['body' => str_replace("\n", "\r\n", $this->onlyLead()->latestDraft->body)]);

        $this->assertFalse($this->onlyLead()->latestDraft->was_edited);
    }

    public function test_a_reply_cannot_be_approved_twice(): void
    {
        Queue::fake();
        $this->approve();
        $this->approve()->assertSessionHas('error');

        Queue::assertPushed(SendReply::class, 1);
    }

    public function test_rejecting_closes_the_lead(): void
    {
        $this->post(route('replies.reject', $this->onlyLead()->latestDraft));

        $this->assertSame(LeadStatus::Closed, $this->onlyLead()->status);
    }

    public function test_n8n_receives_the_reply_with_its_token(): void
    {
        config(['leads.replies.driver' => 'n8n', 'leads.replies.n8n' => ['url' => 'https://n8n.test/hook', 'token' => 'abc']]);
        Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);

        $this->approve();

        Http::assertSent(fn ($r) => $r->hasHeader('X-Webhook-Token', 'abc') && $r['to'] === 'sam@example.com');
        $this->assertSame(LeadStatus::Replied, $this->onlyLead()->status);
    }

    public function test_a_timeout_asks_a_person_instead_of_sending_twice(): void
    {
        config(['leads.replies.driver' => 'n8n', 'leads.replies.n8n' => ['url' => 'https://n8n.test/hook', 'token' => 'abc']]);
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->approve();

        $draft = $this->onlyLead()->latestDraft;
        $this->assertSame(DraftStatus::Unconfirmed, $draft->status);
        $this->assertSame(LeadStatus::DeliveryIssue, $this->onlyLead()->status);

        $this->post(route('replies.resolve', $draft), ['action' => 'confirm']);
        $this->assertSame(LeadStatus::Replied, $this->onlyLead()->status);
    }

    public function test_staff_can_classify_an_unclear_lead(): void
    {
        Lead::query()->delete();
        $this->submitLead(['message' => 'hello'], 'key-2');
        $lead = $this->onlyLead();

        $this->post(route('leads.reclassify', $lead), ['intent' => 'owner'])->assertRedirect();

        $lead->refresh();
        $this->assertSame(LeadStatus::AwaitingApproval, $lead->status);
        $this->assertSame('staff', $lead->qualified_by);
        $this->assertNotNull($lead->latestDraft);

        $this->post(route('leads.reclassify', $lead), ['intent' => 'tenant'])->assertStatus(409);
        $this->assertSame(1, $lead->drafts()->count());
    }
}
