<?php

namespace Tests\Feature;

use App\Enums\Intent;
use App\Exceptions\CrmRejected;
use App\Models\Lead;
use App\Services\Crm\GoHighLevelCrm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoHighLevelCrmTest extends TestCase
{
    use RefreshDatabase;

    private const CONFIG = [
        'token' => 'secret',
        'url' => 'https://services.leadconnectorhq.com',
        'location' => 'loc',
        'pipeline' => 'pipe',
        'stage' => 'stage',
    ];

    private function lead(): Lead
    {
        return Lead::factory()->create(['intent' => Intent::Owner, 'summary' => 'Owns a duplex.']);
    }

    public function test_it_creates_a_contact_note_and_opportunity(): void
    {
        Http::fake([
            '*/contacts/upsert' => Http::response(['new' => true, 'contact' => ['id' => 'c1']]),
            '*/contacts/c1/notes' => Http::response(['note' => ['id' => 'n1']], 201),
            '*/opportunities/search*' => Http::response(['opportunities' => []]),
            '*/opportunities/' => Http::response(['opportunity' => ['id' => 'o1']], 201),
        ]);

        $result = (new GoHighLevelCrm(self::CONFIG))->sync($this->lead());

        $this->assertSame(['c1', 'o1'], [$result->contactId, $result->dealId]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/opportunities/')
            && $r->hasHeader('Version', '2021-07-28')
            && $r['contactId'] === 'c1'
            && $r['pipelineStageId'] === 'stage');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/contacts/upsert') && ! isset($r['tags']));
    }

    public function test_a_retry_reuses_only_the_opportunity_for_this_lead(): void
    {
        $lead = $this->lead();
        Http::fake([
            '*/contacts/upsert' => Http::response(['contact' => ['id' => 'c1']]),
            '*/opportunities/search*' => Http::response(['opportunities' => [
                ['id' => 'older', 'name' => 'Same person - tenant - another-lead'],
                ['id' => 'o1', 'name' => "Same person - owner - {$lead->id}"],
            ]]),
        ]);

        $this->assertSame('o1', (new GoHighLevelCrm(self::CONFIG))->sync($lead)->dealId);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/opportunities/'));
    }

    public function test_validation_errors_are_readable(): void
    {
        Http::fake(['*' => Http::response(['message' => ['pipelineId must be a string', 'name is required']], 422)]);

        $this->expectException(CrmRejected::class);
        $this->expectExceptionMessage('GoHighLevel returned 422: pipelineId must be a string name is required');
        (new GoHighLevelCrm(self::CONFIG))->sync($this->lead());
    }

    public function test_the_check_command_lists_stages(): void
    {
        config(['leads.crm.driver' => 'gohighlevel', 'leads.crm.gohighlevel' => self::CONFIG]);
        Http::fake(['*/opportunities/pipelines*' => Http::response(['pipelines' => [
            ['id' => 'pipe', 'name' => 'Leasing', 'stages' => [['id' => 'stage', 'name' => 'New lead']]],
        ]])]);

        $this->artisan('crm:check')->expectsOutputToContain('New lead')->assertSuccessful();
    }
}
