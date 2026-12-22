<?php

namespace App\Services;

use App\Enums\LeadStatus;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;

class DuplicateFinder
{
    /**
     * Only open leads count. Someone writing again after we replied is starting a new
     * conversation, and hiding that message as a duplicate would lose it.
     */
    private const OPEN = [
        LeadStatus::Received,
        LeadStatus::NeedsReview,
        LeadStatus::AwaitingApproval,
        LeadStatus::Approved,
        LeadStatus::DeliveryIssue,
    ];

    public function find(Lead $lead): ?Lead
    {
        return Lead::query()
            ->where('id', '<', $lead->id)
            ->where('created_at', '>=', now()->subDays(config('leads.duplicate_window_days')))
            ->whereIn('status', self::OPEN)
            ->where(function (Builder $query) use ($lead) {
                $query->where('email', $lead->email)
                    ->when($lead->phone, fn (Builder $q) => $q->orWhere('phone', $lead->phone));
            })
            ->orderBy('id')
            ->first();
    }
}
