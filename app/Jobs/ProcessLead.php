<?php

namespace App\Jobs;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Services\LeadPipeline;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class ProcessLead implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 150;

    public int $uniqueFor = 600;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public Lead $lead) {}

    public function uniqueId(): string
    {
        return $this->lead->id;
    }

    public function handle(LeadPipeline $pipeline): void
    {
        $pipeline->process($this->lead);
    }

    public function failed(?Throwable $e): void
    {
        $this->lead->update(['status' => LeadStatus::Failed]);
        $this->lead->record('processing_failed', ['reason' => Str::limit((string) $e?->getMessage(), 200)]);
    }
}
