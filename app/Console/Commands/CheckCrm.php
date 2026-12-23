<?php

namespace App\Console\Commands;

use App\Contracts\CrmGateway;
use App\Enums\Intent;
use App\Enums\Priority;
use App\Models\Lead;
use App\Services\Crm\HttpCrm;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class CheckCrm extends Command
{
    protected $signature = 'crm:check {--sync : Also create a sample contact and deal, twice, to prove retries are safe}';

    protected $description = 'Test the CRM connection and list its pipeline stages';

    public function handle(CrmGateway $crm): int
    {
        if (! $crm instanceof HttpCrm) {
            $this->info('The sandbox CRM is active, so there is nothing to connect to.');

            return self::SUCCESS;
        }

        try {
            $this->table(['Pipeline', 'Pipeline ID', 'Stage', 'Stage ID'], $crm->stages());

            if ($this->option('sync')) {
                $lead = $this->sampleLead();
                $first = $crm->sync($lead);
                $this->line("Contact {$first->contactId}, deal {$first->dealId}");

                // CRM search takes a moment to see new records. Real retries wait at least this long.
                sleep(10);
                $second = $crm->sync($lead);

                if ($second->dealId !== $first->dealId) {
                    $this->error("The second sync created another deal: {$second->dealId}");

                    return self::FAILURE;
                }
                $this->info('Second sync reused the same deal.');
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function sampleLead(): Lead
    {
        return (new Lead)->forceFill([
            'id' => (string) Str::ulid(),
            'source' => 'crm-check',
            'name' => 'Sample Lead',
            'email' => 'sample.lead@example.com',
            'phone' => '+15125550142',
            'intent' => Intent::Tenant,
            'summary' => 'Created by crm:check. Safe to delete.',
            'budget' => 1800,
            'score' => 85,
            'priority' => Priority::Hot,
        ]);
    }
}
