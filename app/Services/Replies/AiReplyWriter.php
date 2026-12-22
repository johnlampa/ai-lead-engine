<?php

namespace App\Services\Replies;

use App\Ai\Agents\ReplyDraftAgent;
use App\Contracts\ReplyWriter;
use App\Data\ReplyContent;
use App\Models\Lead;
use App\Models\Listing;
use App\Services\AiRunner;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

class AiReplyWriter implements ReplyWriter
{
    public function __construct(
        private AiRunner $ai,
        private ReplyGuard $guard,
        private TemplateReplyWriter $templates,
    ) {}

    public function write(Lead $lead, Collection $listings): ReplyContent
    {
        try {
            $output = $this->ai->run(
                new ReplyDraftAgent(config('leads.company')),
                $this->prompt($lead, $listings),
                'draft',
                $lead,
            );

            $reply = new ReplyContent((string) ($output['subject'] ?? ''), (string) ($output['body'] ?? ''), 'ai');
            $this->guard->check($reply, $lead, $listings);

            return $reply;
        } catch (Throwable $e) {
            report($e);
            $lead->record('ai_fallback', ['task' => 'draft', 'reason' => Str::limit($e->getMessage(), 200)]);

            return $this->templates->write($lead, $listings);
        }
    }

    /** @param Collection<int, Listing> $listings */
    private function prompt(Lead $lead, Collection $listings): string
    {
        $facts = json_encode([
            'first_name' => $lead->firstName(),
            'intent' => $lead->intent?->value,
            'urgent' => $lead->urgent,
            'listings' => $listings->map(fn (Listing $l) => [
                'reference' => $l->reference,
                'title' => $l->title,
                'city' => $l->city,
                'bedrooms' => $l->bedrooms,
                'monthly_rent' => '$'.number_format($l->rent),
                'available_from' => $l->available_from->toDateString(),
            ])->all(),
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        return "Facts you may use:\n{$facts}\n\n".AiRunner::quote($lead->message);
    }
}
