<?php

namespace App\Services\Crm;

use App\Data\CrmResult;
use App\Models\Lead;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoHighLevelCrm extends HttpCrm
{
    private const API_VERSION = '2021-07-28';

    /** @param array{token: ?string, url: string, location: ?string, pipeline: ?string, stage: ?string} $config */
    public function __construct(private array $config) {}

    protected function name(): string
    {
        return 'GoHighLevel';
    }

    public function sync(Lead $lead): CrmResult
    {
        $contactId = $this->upsertContact($lead);

        return new CrmResult($contactId, $this->findOpportunity($lead, $contactId) ?? $this->createOpportunity($lead, $contactId));
    }

    public function stages(): array
    {
        $pipelines = $this->check($this->http()->get('/opportunities/pipelines', [
            'locationId' => $this->config['location'],
        ]))->collect('pipelines');

        return $pipelines->flatMap(fn (array $pipeline) => array_map(fn (array $stage) => [
            'pipeline' => $pipeline['name'],
            'pipeline_id' => $pipeline['id'],
            'stage' => $stage['name'],
            'stage_id' => $stage['id'],
        ], $pipeline['stages'] ?? []))->values()->all();
    }

    private function upsertContact(Lead $lead): string
    {
        $names = explode(' ', trim($lead->name), 2);

        // Tags are left out because an upsert replaces every tag already on the contact.
        $response = $this->http()->post('/contacts/upsert', array_filter([
            'locationId' => $this->config['location'],
            'firstName' => $names[0],
            'lastName' => $names[1] ?? null,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'source' => $lead->source,
        ]));

        return (string) $this->check($response)->json('contact.id');
    }

    private function findOpportunity(Lead $lead, string $contactId): ?string
    {
        $response = $this->http()->get('/opportunities/search', [
            'location_id' => $this->config['location'],
            'contact_id' => $contactId,
            'limit' => 100,
        ]);

        $match = $this->check($response)->collect('opportunities')
            ->first(fn (array $opportunity) => Str::endsWith($opportunity['name'] ?? '', $lead->id));

        return $match['id'] ?? null;
    }

    private function createOpportunity(Lead $lead, string $contactId): string
    {
        // Opportunities have no description field. The note goes first so a retry can repeat it but never lose it.
        $this->check($this->http()->post("/contacts/{$contactId}/notes", [
            'body' => "{$lead->summary}\n\nScore: {$lead->score} ({$lead->priority?->value})\nTeam: {$lead->intent?->team()}",
        ]));

        $response = $this->http()->post('/opportunities/', array_filter([
            'locationId' => $this->config['location'],
            'pipelineId' => $this->config['pipeline'],
            'pipelineStageId' => $this->config['stage'],
            'contactId' => $contactId,
            'name' => "{$lead->name} - {$lead->intent?->value} - {$lead->id}",
            'status' => 'open',
            'monetaryValue' => $lead->budget,
        ]));

        return (string) $this->check($response)->json('opportunity.id');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->config['url'])
            ->withToken((string) $this->config['token'])
            ->withHeaders(['Version' => self::API_VERSION])
            ->acceptJson()
            ->timeout(15);
    }
}
