<?php

namespace Tests\Feature;

use App\Enums\CrmStatus;
use App\Enums\Intent;
use App\Exceptions\CrmRejected;
use App\Jobs\SyncLeadToCrm;
use App\Models\Lead;
use App\Services\Crm\HubSpotCrm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HubSpotCrmTest extends TestCase
{
    use RefreshDatabase;

    private function crm(): HubSpotCrm
    {
        return new HubSpotCrm(['token' => 'secret', 'url' => 'https://api.hubapi.com', 'pipeline' => 'default', 'stage' => 'new']);
    }

    private function lead(): Lead
    {
        return Lead::factory()->create(['intent' => Intent::Tenant, 'crm_status' => CrmStatus::Pending]);
    }

    public function test_it_creates_a_contact_and_a_linked_deal(): void
    {
        Http::fake([
            '*/contacts' => Http::response(['id' => '11'], 201),
            '*/deals/search' => Http::response(['results' => []]),
            '*/deals' => Http::response(['id' => '22'], 201),
        ]);

        $result = $this->crm()->sync($this->lead());

        $this->assertSame(['11', '22'], [$result->contactId, $result->dealId]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/deals') && $r['associations'][0]['to']['id'] === '11');
    }

    public function test_an_existing_contact_is_updated(): void
    {
        Http::fake([
            '*/contacts' => Http::response(['message' => 'Contact already exists'], 409),
            '*/contacts/*' => Http::response(['id' => '11']),
            '*/deals/search' => Http::response(['results' => []]),
            '*/deals' => Http::response(['id' => '22'], 201),
        ]);

        $this->assertSame('11', $this->crm()->sync($this->lead())->contactId);
        Http::assertSent(fn (Request $r) => $r->method() === 'PATCH' && str_contains($r->url(), 'idProperty=email'));
    }

    public function test_a_retry_reuses_the_deal_from_the_first_attempt(): void
    {
        Http::fake([
            '*/contacts' => Http::response(['id' => '11'], 201),
            '*/deals/search' => Http::response(['results' => [['id' => '22']]]),
        ]);

        $this->assertSame('22', $this->crm()->sync($this->lead())->dealId);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/deals'));
    }

    public function test_rate_limits_are_retryable_and_bad_requests_are_not(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 429)->push(['message' => 'Bad property'], 400)]);

        try {
            $this->crm()->sync($this->lead());
            $this->fail('Expected a retryable exception.');
        } catch (RequestException $e) {
            $this->assertSame(429, $e->response->status());
        }

        $this->expectException(CrmRejected::class);
        $this->crm()->sync($this->lead());
    }

    public function test_a_rejected_sync_is_visible_and_leaves_the_draft_alone(): void
    {
        config(['leads.crm.driver' => 'hubspot']);
        Http::fake(['*' => Http::response(['message' => 'Bad property'], 400)]);
        $lead = $this->lead();

        try {
            SyncLeadToCrm::dispatch($lead);
        } catch (CrmRejected) {
            // The sync queue driver rethrows after calling failed().
        }

        $this->assertSame(CrmStatus::Failed, $lead->refresh()->crm_status);
        $this->assertTrue($lead->events()->where('type', 'crm_failed')->exists());
    }
}
