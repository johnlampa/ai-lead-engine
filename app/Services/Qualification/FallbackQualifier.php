<?php

namespace App\Services\Qualification;

use App\Contracts\LeadQualifier;
use App\Data\Qualification;
use App\Models\Lead;
use Illuminate\Support\Str;
use Throwable;

class FallbackQualifier implements LeadQualifier
{
    public function __construct(
        private AiQualifier $ai,
        private RuleBasedQualifier $rules,
    ) {}

    public function qualify(Lead $lead): Qualification
    {
        try {
            return $this->ai->qualify($lead);
        } catch (Throwable $e) {
            report($e);
            $lead->record('ai_fallback', ['task' => 'qualify', 'reason' => Str::limit($e->getMessage(), 200)]);

            return $this->rules->qualify($lead);
        }
    }
}
