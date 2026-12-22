<?php

namespace App\Jobs;

use App\Contracts\ReplySender;
use App\Enums\DraftStatus;
use App\Enums\LeadStatus;
use App\Exceptions\DeliveryUnconfirmed;
use App\Models\ReplyDraft;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class SendReply implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    public int $uniqueFor = 1800;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public ReplyDraft $draft) {}

    public function uniqueId(): string
    {
        return $this->draft->id;
    }

    public function handle(ReplySender $sender): void
    {
        if ($this->draft->status !== DraftStatus::Approved) {
            return;
        }

        try {
            $sender->send($this->draft);
        } catch (DeliveryUnconfirmed $e) {
            // It may already be in their inbox. Emailing a customer twice is worse than asking staff to check.
            $this->draft->update(['status' => DraftStatus::Unconfirmed]);
            $this->draft->lead->update(['status' => LeadStatus::DeliveryIssue]);
            $this->draft->lead->record('reply_unconfirmed', ['reason' => $e->getMessage()]);

            return;
        }

        $this->draft->update(['status' => DraftStatus::Sent, 'sent_at' => now()]);
        $this->draft->lead->update(['status' => LeadStatus::Replied]);
        $this->draft->lead->record('reply_sent');
    }

    public function failed(?Throwable $e): void
    {
        $this->draft->update(['status' => DraftStatus::Failed]);
        $this->draft->lead->update(['status' => LeadStatus::DeliveryIssue]);
        $this->draft->lead->record('reply_failed', ['reason' => Str::limit((string) $e?->getMessage(), 200)]);
    }
}
