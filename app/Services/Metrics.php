<?php

namespace App\Services;

use App\Enums\DraftStatus;
use App\Enums\LeadStatus;
use App\Models\AiRun;
use App\Models\Lead;
use App\Models\ReplyDraft;
use Carbon\CarbonInterface;

class Metrics
{
    /** @return array<string, int|float|null> */
    public function since(CarbonInterface $from): array
    {
        $leads = Lead::where('created_at', '>=', $from)->get(['id', 'status', 'priority', 'created_at', 'processed_at']);
        $reviewed = ReplyDraft::where('created_at', '>=', $from)
            ->whereNotNull('reviewed_at')
            ->get(['status', 'was_edited']);
        $sentAsIs = $reviewed->filter(fn (ReplyDraft $d) => $d->status !== DraftStatus::Rejected && ! $d->was_edited);
        $runs = AiRun::where('created_at', '>=', $from);

        $processing = $leads->whereNotNull('processed_at')
            ->map(fn (Lead $lead) => $lead->created_at->diffInSeconds($lead->processed_at));

        return [
            'leads' => $leads->count(),
            'duplicates' => $leads->where('status', LeadStatus::Duplicate)->count(),
            'waiting' => $leads->whereIn('status', LeadStatus::actionable())->count(),
            'replied' => $leads->where('status', LeadStatus::Replied)->count(),
            'median_processing_seconds' => $processing->isEmpty() ? null : round((float) $processing->median(), 1),
            'approved_unedited_rate' => $reviewed->isEmpty() ? null : round($sentAsIs->count() / $reviewed->count(), 2),
            'ai_calls' => (clone $runs)->count(),
            'ai_failures' => (clone $runs)->whereNotNull('error')->count(),
            'ai_cost' => round((float) (clone $runs)->sum('cost'), 4),
        ];
    }
}
