<?php

namespace App\Services\Qualification;

use App\Contracts\LeadQualifier;
use App\Data\Qualification;
use App\Enums\Intent;
use App\Enums\Timeframe;
use App\Models\Lead;
use App\Models\Listing;
use App\Services\UrgencyDetector;
use Illuminate\Support\Str;

class RuleBasedQualifier implements LeadQualifier
{
    private const KEYWORDS = [
        'maintenance' => [
            'leak' => 2, 'repair' => 2, 'broken' => 2, 'not working' => 2, 'stopped working' => 2, 'maintenance' => 2,
            'my unit' => 1, 'my apartment' => 1, 'plumber' => 2, 'clogged' => 2, 'mold' => 2, 'fix' => 1,
        ],
        'owner' => [
            'i own' => 3, 'my property' => 2, 'my rental' => 2, 'my rental property' => 2, 'management fee' => 3, 'manage my' => 3,
            'property management' => 2, 'landlord' => 2, 'list my' => 3, 'find tenants' => 3, 'rent out' => 3,
        ],
        'tenant' => [
            'looking for' => 1, 'for rent' => 1, 'bedroom' => 1, 'move in' => 2, 'moving' => 1, 'viewing' => 2, 'tour' => 2,
            'available' => 1, 'budget' => 1, 'lease' => 1, 'apartment' => 1, 'pet' => 1, 'studio' => 1, 'to rent' => 2,
        ],
        'other' => [
            'seo' => 3, 'backlinks' => 3, 'our services' => 2, 'partnership' => 2, 'invoice' => 2, 'job opening' => 3,
            'hiring' => 2, 'unsubscribe' => 2, 'rank your' => 3, 'crypto' => 3,
        ],
    ];

    private const NUMBER_WORDS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5];

    public function __construct(private UrgencyDetector $urgency) {}

    public function qualify(Lead $lead): Qualification
    {
        $text = Str::lower($lead->message);
        $urgent = $this->urgency->isUrgent($text);
        [$intent, $confidence] = $this->classify($text, $urgent);

        return new Qualification(
            intent: $intent,
            confidence: $confidence,
            summary: Str::limit(Str::squish($lead->message), 160),
            budget: $intent === Intent::Tenant ? $this->budget($text) : null,
            bedrooms: $this->bedrooms($text),
            city: $this->city($text),
            timeframe: $this->timeframe($text),
            urgent: $urgent,
        );
    }

    /** @return array{Intent, float} */
    private function classify(string $text, bool $urgent): array
    {
        $scores = array_map(
            fn (array $words) => array_sum(array_filter($words, fn (int $w, string $word) => str_contains($text, $word), ARRAY_FILTER_USE_BOTH)),
            self::KEYWORDS,
        );

        if ($urgent) {
            $scores['maintenance'] += 3;
        }

        arsort($scores);
        [$best, $runnerUp] = array_values(array_slice($scores, 0, 2));

        if ($best === 0) {
            return [Intent::Other, 0.3];
        }

        // Confidence grows with the lead over the second-best intent, and stays below what a person would claim.
        $confidence = min(0.9, 0.5 + 0.1 * ($best - $runnerUp));

        return [Intent::from((string) array_key_first($scores)), $confidence];
    }

    private function budget(string $text): ?int
    {
        $amount = '\$?\s?(\d{1,3}(?:,\d{3})+|\d+(?:\.\d+)?)\s?(k)?\b';
        $patterns = [
            '/\$\s?\d[\d,.]*k?\s?(?:-|to)\s?'.$amount.'/',
            '/(?:budget|up to|under|max(?:imum)?|around|spend)\D{0,20}'.$amount.'/',
            '/\$\s?(\d{1,3}(?:,\d{3})+|\d+(?:\.\d+)?)\s?(k)?\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $value = (float) str_replace(',', '', $m[1]) * (empty($m[2]) ? 1 : 1000);

                if ($value >= 200 && $value <= 20000) {
                    return (int) round($value);
                }
            }
        }

        return null;
    }

    private function bedrooms(string $text): ?int
    {
        if (preg_match('/\bstudio\b/', $text)) {
            return 0;
        }

        $words = implode('|', array_keys(self::NUMBER_WORDS));

        if (preg_match("/\b(\d|$words)[\s-]*(?:bed(?:room)?s?|br|bd)\b/", $text, $m)) {
            return self::NUMBER_WORDS[$m[1]] ?? (int) $m[1];
        }

        return null;
    }

    private function city(string $text): ?string
    {
        return Listing::query()->distinct()->pluck('city')
            ->first(fn (string $city) => preg_match('/\b'.preg_quote(Str::lower($city), '/').'\b/', $text) === 1);
    }

    private function timeframe(string $text): Timeframe
    {
        return match (true) {
            (bool) preg_match('/\b(asap|immediately|right away|this week|today)\b/', $text) => Timeframe::Immediate,
            (bool) preg_match('/\b(this month|next month|(two|three|2|3|couple of) weeks|within a month|30 days)\b/', $text) => Timeframe::Within30Days,
            (bool) preg_match('/\b((two|three|2|3|couple of) months|60 days|90 days)\b/', $text) => Timeframe::Within90Days,
            (bool) preg_match('/\b(next year|(six|6) months|no rush|just browsing)\b/', $text) => Timeframe::Later,
            default => Timeframe::Unknown,
        };
    }
}
