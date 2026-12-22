<?php

namespace App\Services\Qualification;

use App\Ai\Agents\LeadQualificationAgent;
use App\Contracts\LeadQualifier;
use App\Data\Qualification;
use App\Enums\Intent;
use App\Models\Lead;
use App\Services\AiRunner;
use App\Services\UrgencyDetector;
use Illuminate\Support\Str;

class AiQualifier implements LeadQualifier
{
    public function __construct(
        private AiRunner $ai,
        private UrgencyDetector $urgency,
    ) {}

    public function qualify(Lead $lead): Qualification
    {
        $output = $this->ai->run(
            LeadQualificationAgent::make(),
            AiRunner::quote($lead->message),
            'qualify',
            $lead,
        );

        $qualification = Qualification::fromArray($output, 'ai');

        return $this->discardUngroundedFacts($qualification, $lead->message)->with([
            // A missed emergency costs far more than a false alarm, so either signal is enough.
            'urgent' => $qualification->urgent || $this->urgency->isUrgent($lead->message),
        ]);
    }

    /**
     * Budget and city drive matching and scoring, so they only count if the sender actually wrote them.
     */
    private function discardUngroundedFacts(Qualification $qualification, string $message): Qualification
    {
        $text = Str::lower($message);
        $changes = [];

        if ($qualification->budget !== null
            && ($qualification->intent !== Intent::Tenant || ! $this->mentionsAmount($text, $qualification->budget))) {
            $changes['budget'] = null;
        }

        if ($qualification->city !== null && ! str_contains($text, Str::lower($qualification->city))) {
            $changes['city'] = null;
        }

        return $qualification->with($changes);
    }

    private function mentionsAmount(string $text, int $amount): bool
    {
        preg_match_all('/(\d[\d,]*(?:\.\d+)?)\s?(k\b)?/', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $value = (float) str_replace(',', '', $match[1]) * (empty($match[2]) ? 1 : 1000);

            if ((int) round($value) === $amount) {
                return true;
            }
        }

        return false;
    }
}
