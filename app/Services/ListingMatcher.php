<?php

namespace App\Services;

use App\Enums\Intent;
use App\Models\Lead;
use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ListingMatcher
{
    /** @return Collection<int, Listing> */
    public function match(Lead $lead, int $limit = 3): Collection
    {
        $hasCriteria = $lead->budget !== null || $lead->bedrooms !== null || $lead->city !== null;

        if ($lead->intent !== Intent::Tenant || ! $hasCriteria) {
            return new Collection;
        }

        $ceiling = $lead->budget === null
            ? null
            : (int) floor($lead->budget * (1 + config('leads.budget_tolerance')));

        return Listing::query()
            ->where('is_available', true)
            ->when($lead->city, fn (Builder $q) => $q->whereRaw('lower(city) = ?', [mb_strtolower((string) $lead->city)]))
            ->when($lead->bedrooms !== null, fn (Builder $q) => $q->where('bedrooms', '>=', $lead->bedrooms))
            ->when($ceiling, fn (Builder $q) => $q->where('rent', '<=', $ceiling))
            ->get()
            ->sortBy([
                fn (Listing $a, Listing $b) => $a->bedrooms <=> $b->bedrooms,
                fn (Listing $a, Listing $b) => $this->distance($a, $lead) <=> $this->distance($b, $lead),
            ])
            ->take($limit)
            ->values();
    }

    private function distance(Listing $listing, Lead $lead): int
    {
        return $lead->budget === null ? $listing->rent : abs($listing->rent - $lead->budget);
    }
}
