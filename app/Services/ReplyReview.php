<?php

namespace App\Services;

use App\Enums\DraftStatus;
use App\Enums\LeadStatus;
use App\Exceptions\InvalidTransition;
use App\Jobs\SendReply;
use App\Models\Lead;
use App\Models\ReplyDraft;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReplyReview
{
    public function approve(ReplyDraft $draft, User $reviewer, string $subject, string $body): void
    {
        $draft = DB::transaction(function () use ($draft, $reviewer, $subject, $body) {
            $draft = $this->lock($draft, DraftStatus::Pending);
            $edited = $subject !== $draft->subject || $body !== $draft->body;

            $draft->update([
                'subject' => $subject,
                'body' => $body,
                'status' => DraftStatus::Approved,
                'was_edited' => $edited,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);
            $draft->lead->update(['status' => LeadStatus::Approved]);
            $draft->lead->record('reply_approved', ['by' => $reviewer->name, 'edited' => $edited]);

            return $draft;
        });

        SendReply::dispatch($draft);
    }

    public function reject(ReplyDraft $draft, User $reviewer): void
    {
        DB::transaction(function () use ($draft, $reviewer) {
            $draft = $this->lock($draft, DraftStatus::Pending);
            $draft->update([
                'status' => DraftStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);
            $this->close($draft->lead, $reviewer);
        });
    }

    /** Settle a reply whose delivery failed or could not be confirmed. */
    public function resolveDelivery(ReplyDraft $draft, User $reviewer, bool $resend): void
    {
        $draft = DB::transaction(function () use ($draft, $reviewer, $resend) {
            $draft = $this->lock($draft, DraftStatus::Failed, DraftStatus::Unconfirmed);
            $draft->update($resend
                ? ['status' => DraftStatus::Approved]
                : ['status' => DraftStatus::Sent, 'sent_at' => now()]);
            $draft->lead->update(['status' => $resend ? LeadStatus::Approved : LeadStatus::Replied]);
            $draft->lead->record($resend ? 'reply_resent' : 'delivery_confirmed', ['by' => $reviewer->name]);

            return $draft;
        });

        if ($resend) {
            SendReply::dispatch($draft);
        }
    }

    public function close(Lead $lead, User $reviewer): void
    {
        $lead->update(['status' => LeadStatus::Closed]);
        $lead->record('closed', ['by' => $reviewer->name]);
    }

    private function lock(ReplyDraft $draft, DraftStatus ...$expected): ReplyDraft
    {
        $draft = ReplyDraft::with('lead')->lockForUpdate()->findOrFail($draft->id);

        if (! in_array($draft->status, $expected, true)) {
            throw new InvalidTransition('Someone else already handled this reply.');
        }

        return $draft;
    }
}
