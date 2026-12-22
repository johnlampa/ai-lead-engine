<?php

namespace App\Services;

use App\Data\Score;
use App\Enums\Intent;
use App\Enums\Priority;
use App\Enums\Timeframe;
use App\Models\Lead;

/**
 * Scoring is plain arithmetic on purpose. Staff can see why a lead ranked where it did,
 * and the model never gets to decide who is worth calling back.
 */
class LeadScorer
{
    public function score(Lead $lead, int $matchCount): Score
    {
        $reasons = array_filter(match ($lead->intent) {
            Intent::Tenant => $this->tenant($lead, $matchCount),
            Intent::Owner => $this->owner($lead),
            default => [],
        });

        $points = min(100, array_sum($reasons));

        return new Score($points, $this->priority($lead, $points), $reasons);
    }

    /** @return array<string, int> */
    private function tenant(Lead $lead, int $matchCount): array
    {
        return [
            'Moving soon' => match ($lead->timeframe) {
                Timeframe::Immediate, Timeframe::Within30Days => 30,
                Timeframe::Within90Days => 15,
                default => 0,
            },
            'Matches an available listing' => $matchCount > 0 ? 25 : 0,
            'Stated a budget' => $lead->budget !== null ? 20 : 0,
            'Stated bedrooms' => $lead->bedrooms !== null ? 10 : 0,
            'Left a phone number' => $lead->phone !== null ? 15 : 0,
        ];
    }

    /** @return array<string, int> */
    private function owner(Lead $lead): array
    {
        return [
            'Property owner' => 50,
            'Ready to start' => in_array($lead->timeframe, [Timeframe::Immediate, Timeframe::Within30Days], true) ? 25 : 0,
            'Left a phone number' => $lead->phone !== null ? 15 : 0,
            'Named a city' => $lead->city !== null ? 10 : 0,
        ];
    }

    private function priority(Lead $lead, int $points): Priority
    {
        return match (true) {
            $lead->urgent => Priority::Urgent,
            $points >= 70 => Priority::Hot,
            $points >= 40 => Priority::Warm,
            default => Priority::Cold,
        };
    }
}
