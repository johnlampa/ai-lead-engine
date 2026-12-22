<?php

namespace App\Services;

use App\Contracts\LeadQualifier;
use App\Contracts\ReplyWriter;
use App\Data\Qualification;
use App\Enums\CrmStatus;
use App\Enums\DraftStatus;
use App\Enums\Intent;
use App\Enums\LeadStatus;
use App\Enums\Priority;
use App\Enums\Timeframe;
use App\Jobs\SyncLeadToCrm;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class LeadPipeline
{
    public function __construct(
        private DuplicateFinder $duplicates,
        private UrgencyDetector $urgency,
        private LeadQualifier $qualifier,
        private ListingMatcher $matcher,
        private LeadScorer $scorer,
        private ReplyWriter $writer,
    ) {}

    public function process(Lead $lead): void
    {
        if ($lead->processed_at !== null) {
            return;
        }

        if ($original = $this->duplicates->find($lead)) {
            $this->attachToOriginal($lead, $original);

            return;
        }

        $this->advance($lead, $this->qualifier->qualify($lead));
    }

    /** Continue from a person's decision instead of the qualifier's. */
    public function reclassify(Lead $lead, Intent $intent): void
    {
        $this->advance($lead, new Qualification(
            intent: $intent,
            confidence: 1.0,
            summary: (string) $lead->summary,
            budget: $lead->budget,
            bedrooms: $lead->bedrooms,
            city: $lead->city,
            timeframe: $lead->timeframe ?? Timeframe::Unknown,
            urgent: $lead->urgent,
            source: 'staff',
        ));
    }

    private function advance(Lead $lead, Qualification $qualification): void
    {
        $lead->applyQualification($qualification);

        $listings = $this->matcher->match($lead);
        $score = $this->scorer->score($lead, $listings->count());
        $needsReview = $qualification->confidence < config('leads.review_threshold')
            || $qualification->intent === Intent::Other;
        $reply = $needsReview ? null : $this->writer->write($lead, $listings);

        DB::transaction(function () use ($lead, $listings, $score, $needsReview, $reply) {
            // A follow-up may have escalated this lead while the model was still working.
            $escalated = (bool) Lead::whereKey($lead->id)->lockForUpdate()->value('urgent');

            $lead->fill([
                'urgent' => $lead->urgent || $escalated,
                'score' => $score->points,
                'priority' => $escalated ? Priority::Urgent : $score->priority,
                'score_reasons' => $score->reasons,
                'status' => $needsReview ? LeadStatus::NeedsReview : LeadStatus::AwaitingApproval,
                'crm_status' => ! $needsReview && $lead->intent?->belongsInCrm() ? CrmStatus::Pending : CrmStatus::NotRequired,
                'processed_at' => now(),
            ])->save();

            $lead->listings()->sync(
                $listings->mapWithKeys(fn ($listing, int $i) => [$listing->id => ['rank' => $i + 1]])->all()
            );

            $lead->record('qualified', [
                'intent' => $lead->intent?->value,
                'confidence' => $lead->confidence,
                'by' => $lead->qualified_by,
                'score' => $score->points,
            ]);

            if ($reply) {
                $lead->drafts()->create([
                    'subject' => $reply->subject,
                    'body' => $reply->body,
                    'source' => $reply->source,
                    'status' => DraftStatus::Pending,
                ]);
                $lead->record('reply_drafted', ['by' => $reply->source, 'listings' => $listings->count()]);
            }
        });

        if ($lead->crm_status === CrmStatus::Pending) {
            SyncLeadToCrm::dispatch($lead);
        }
    }

    private function attachToOriginal(Lead $lead, Lead $original): void
    {
        DB::transaction(function () use ($lead, $original) {
            $urgent = $this->urgency->isUrgent($lead->message);

            $lead->update([
                'status' => LeadStatus::Duplicate,
                'duplicate_of_id' => $original->id,
                'urgent' => $urgent,
                'processed_at' => now(),
            ]);
            $lead->record('marked_duplicate', ['original' => $original->id]);
            $original->record('follow_up_received', ['lead' => $lead->id, 'urgent' => $urgent]);

            if ($urgent && ! $original->urgent) {
                $original->update(['urgent' => true, 'priority' => Priority::Urgent]);
                $original->record('escalated', ['reason' => 'Follow-up message describes an emergency']);
            }
        });
    }
}
