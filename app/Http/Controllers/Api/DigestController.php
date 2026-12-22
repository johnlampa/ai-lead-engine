<?php

namespace App\Http\Controllers\Api;

use App\Enums\LeadStatus;
use App\Enums\Priority;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\WorkflowError;
use App\Services\Metrics;
use Illuminate\Http\JsonResponse;

class DigestController extends Controller
{
    public function __invoke(Metrics $metrics): JsonResponse
    {
        $since = now()->subDay();

        return response()->json([
            'since' => $since->toIso8601String(),
            'metrics' => $metrics->since($since),
            'workflow_errors' => WorkflowError::where('created_at', '>=', $since)->count(),
            // Not limited to the last day: anything still waiting belongs in today's email.
            'needs_attention' => Lead::whereIn('status', LeadStatus::actionable())
                ->whereIn('priority', [Priority::Urgent, Priority::Hot])
                ->mostPressingFirst()
                ->oldest()
                ->limit(20)
                ->get()
                ->map(fn (Lead $lead) => [
                    'name' => $lead->name,
                    'priority' => $lead->priority?->value,
                    'team' => $lead->intent?->team(),
                    'summary' => $lead->summary,
                    'waiting_since' => $lead->created_at->toIso8601String(),
                    // n8n calls us by an internal hostname that staff cannot open.
                    'url' => rtrim(config('app.url'), '/').route('leads.show', $lead, false),
                ]),
        ]);
    }
}
