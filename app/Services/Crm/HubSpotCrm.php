<?php

namespace App\Services\Crm;

use App\Data\CrmResult;
use App\Models\Lead;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class HubSpotCrm extends HttpCrm
{
    private const DEAL_TO_CONTACT = 3;

    /** @param array{token: ?string, url: string, pipeline: string, stage: string} $config */
    public function __construct(private array $config) {}

    protected function name(): string
    {
        return 'HubSpot';
    }

    public function stages(): array
    {
        $pipelines = $this->check($this->http()->get('/crm/v3/pipelines/deals'))->collect('results');

        return $pipelines->flatMap(fn (array $pipeline) => array_map(fn (array $stage) => [
            'pipeline' => $pipeline['label'],
            'pipeline_id' => $pipeline['id'],
            'stage' => $stage['label'],
            'stage_id' => $stage['id'],
        ], $pipeline['stages'] ?? []))->values()->all();
    }

    public function sync(Lead $lead): CrmResult
    {
        $contactId = $this->upsertContact($lead);

        return new CrmResult($contactId, $this->findDeal($lead) ?? $this->createDeal($lead, $contactId));
    }

    private function upsertContact(Lead $lead): string
    {
        $names = explode(' ', trim($lead->name), 2);
        $properties = array_filter([
            'email' => $lead->email,
            'firstname' => $names[0],
            'lastname' => $names[1] ?? null,
            'phone' => $lead->phone,
        ]);

        $response = $this->http()->post('/crm/v3/objects/contacts', ['properties' => $properties]);

        if ($response->status() === 409) {
            $response = $this->http()->patch(
                '/crm/v3/objects/contacts/'.rawurlencode($lead->email).'?idProperty=email',
                ['properties' => $properties],
            );
        }

        return (string) $this->check($response)->json('id');
    }

    /** A retry after a lost response must not open a second deal. */
    private function findDeal(Lead $lead): ?string
    {
        $response = $this->http()->post('/crm/v3/objects/deals/search', [
            'filterGroups' => [['filters' => [
                ['propertyName' => 'dealname', 'operator' => 'EQ', 'value' => $this->dealName($lead)],
            ]]],
            'limit' => 1,
        ]);

        return $this->check($response)->json('results.0.id');
    }

    private function createDeal(Lead $lead, string $contactId): string
    {
        $response = $this->http()->post('/crm/v3/objects/deals', [
            'properties' => array_filter([
                'dealname' => $this->dealName($lead),
                'pipeline' => $this->config['pipeline'],
                'dealstage' => $this->config['stage'],
                'amount' => $lead->budget,
                'description' => "{$lead->summary}\n\nScore: {$lead->score} ({$lead->priority?->value})\nSource: {$lead->source}",
            ]),
            'associations' => [[
                'to' => ['id' => $contactId],
                'types' => [['associationCategory' => 'HUBSPOT_DEFINED', 'associationTypeId' => self::DEAL_TO_CONTACT]],
            ]],
        ]);

        return (string) $this->check($response)->json('id');
    }

    private function dealName(Lead $lead): string
    {
        return "{$lead->name} - {$lead->intent?->value} - {$lead->id}";
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->config['url'])
            ->withToken((string) $this->config['token'])
            ->acceptJson()
            ->timeout(15);
    }
}
