<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeadRequest;
use App\Jobs\ProcessLead;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;

class LeadIntakeController extends Controller
{
    public function __invoke(StoreLeadRequest $request): JsonResponse
    {
        $lead = Lead::firstOrCreate(
            ['idempotency_key' => $request->validated('idempotency_key')],
            $request->leadAttributes(),
        );

        if ($lead->wasRecentlyCreated) {
            $lead->record('received', ['source' => $lead->source]);
            ProcessLead::dispatch($lead);
        }

        return response()->json(
            ['id' => $lead->id, 'status' => $lead->status->value],
            $lead->wasRecentlyCreated ? 202 : 200,
        );
    }
}
