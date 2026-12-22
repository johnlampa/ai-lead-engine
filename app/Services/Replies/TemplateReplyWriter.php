<?php

namespace App\Services\Replies;

use App\Contracts\ReplyWriter;
use App\Data\ReplyContent;
use App\Enums\Intent;
use App\Models\Lead;
use App\Models\Listing;
use Illuminate\Support\Collection;

class TemplateReplyWriter implements ReplyWriter
{
    public function write(Lead $lead, Collection $listings): ReplyContent
    {
        [$subject, $body] = match (true) {
            $lead->intent === Intent::Owner => [
                'Managing your property',
                "Thanks for getting in touch about your property. We'd be glad to talk through how we work and what we charge.\n\nCould you share the address, the number of units, and two or three times that suit you for a short call?",
            ],
            $lead->intent === Intent::Maintenance && $lead->urgent => [
                'Your urgent maintenance request',
                "If anyone is in danger, please call emergency services first.\n\nWe have received your report and flagged it as urgent for our maintenance team. Please reply with your unit number and the best phone number to reach you on right now.",
            ],
            $lead->intent === Intent::Maintenance => [
                'Your maintenance request',
                "Thanks for letting us know. We have passed this to our maintenance team.\n\nSo we can arrange a visit, please reply with your unit number, a photo if you have one, and two or three times that suit you.",
            ],
            $listings->isEmpty() => [
                'Your rental search',
                "Thanks for reaching out. Nothing available matches what you described right now, but we'd be happy to keep looking.\n\nCould you confirm your budget, preferred area, number of bedrooms, and when you'd like to move?",
            ],
            default => [
                'Homes that match your search',
                "Thanks for reaching out. Here is what we have that fits your search:\n\n"
                .$listings->map(fn (Listing $l) => sprintf('- %s, %s: $%s per month (ref %s)', $l->title, $l->city, number_format($l->rent), $l->reference))->implode("\n")
                ."\n\nIf you'd like a viewing, send us two or three times that suit you and we'll confirm.",
            ],
        };

        return new ReplyContent(
            $subject,
            "Hi {$lead->firstName()},\n\n{$body}\n\nBest regards,\n".config('leads.company'),
            'template',
        );
    }
}
