<?php

namespace App\Services\Crm;

use App\Contracts\CrmGateway;
use App\Data\CrmResult;
use App\Models\Lead;
use Illuminate\Support\Facades\Log;

/** Stands in for a real CRM so the project runs without an account. */
class SandboxCrm implements CrmGateway
{
    public function sync(Lead $lead): CrmResult
    {
        Log::info('Sandbox CRM sync', ['lead' => $lead->id, 'intent' => $lead->intent?->value]);

        return new CrmResult(
            contactId: 'sandbox-contact-'.substr(sha1($lead->email), 0, 8),
            dealId: 'sandbox-deal-'.substr(sha1($lead->id), 0, 8),
        );
    }
}
