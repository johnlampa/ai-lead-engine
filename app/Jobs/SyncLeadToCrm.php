<?php

namespace App\Jobs;

use App\Contracts\CrmGateway;
use App\Enums\CrmStatus;
use App\Exceptions\CrmRejected;
use App\Models\Lead;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class SyncLeadToCrm implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public Lead $lead) {}

    public function uniqueId(): string
    {
        return $this->lead->id;
    }

    public function handle(CrmGateway $crm): void
    {
        if ($this->lead->crm_status === CrmStatus::Synced) {
            return;
        }

        try {
            $result = $crm->sync($this->lead);
        } catch (CrmRejected $e) {
            // The CRM understood us and said no, so trying again would get the same answer.
            $this->fail($e);

            return;
        }

        $this->lead->update([
            'crm_status' => CrmStatus::Synced,
            'crm_contact_id' => $result->contactId,
            'crm_deal_id' => $result->dealId,
        ]);
        $this->lead->record('crm_synced', ['contact' => $result->contactId, 'deal' => $result->dealId]);
    }

    public function failed(?Throwable $e): void
    {
        $this->lead->update(['crm_status' => CrmStatus::Failed]);
        $this->lead->record('crm_failed', ['reason' => Str::limit((string) $e?->getMessage(), 200)]);
    }
}
