<?php

namespace App\Http\Controllers;

use App\Enums\CrmStatus;
use App\Enums\Intent;
use App\Enums\LeadStatus;
use App\Jobs\ProcessLead;
use App\Jobs\SyncLeadToCrm;
use App\Models\Lead;
use App\Models\WorkflowError;
use App\Services\LeadPipeline;
use App\Services\Metrics;
use App\Services\ReplyReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request, Metrics $metrics): View
    {
        $view = in_array($request->query('view'), ['all', 'waiting'], true) ? $request->query('view') : 'waiting';

        $leads = Lead::query()
            ->when($view === 'waiting', fn ($q) => $q->whereIn('status', LeadStatus::actionable()))
            ->mostPressingFirst()
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('leads.index', [
            'leads' => $leads,
            'view' => $view,
            'metrics' => $metrics->since(now()->subDays(7)),
            'workflowErrors' => WorkflowError::where('created_at', '>=', now()->subDay())->latest()->limit(5)->get(),
        ]);
    }

    public function show(Lead $lead): View
    {
        return view('leads.show', [
            'lead' => $lead->load(['events', 'listings', 'latestDraft.reviewer', 'aiRuns', 'original']),
            'followUps' => Lead::where('duplicate_of_id', $lead->id)->oldest()->get(),
            'intents' => [Intent::Tenant, Intent::Owner, Intent::Maintenance],
        ]);
    }

    public function reclassify(Request $request, Lead $lead, LeadPipeline $pipeline): RedirectResponse
    {
        $data = $request->validate([
            'intent' => ['required', Rule::enum(Intent::class)->except([Intent::Other])],
        ]);

        // Claim the lead in one statement so a double click cannot produce two drafts.
        $claimed = Lead::whereKey($lead->id)
            ->where('status', LeadStatus::NeedsReview)
            ->update(['status' => LeadStatus::Received]);
        abort_unless($claimed === 1, 409, 'This lead is no longer waiting for review.');

        $lead->refresh();
        $lead->record('reclassified', ['by' => $request->user()?->name, 'from' => $lead->intent?->value, 'to' => $data['intent']]);
        $pipeline->reclassify($lead, Intent::from($data['intent']));

        return back()->with('status', 'Lead classified. A reply is ready to review.');
    }

    public function close(Request $request, Lead $lead, ReplyReview $review): RedirectResponse
    {
        abort_unless(in_array($lead->status, [LeadStatus::NeedsReview, LeadStatus::Failed], true), 409);

        $review->close($lead, $request->user());

        return redirect()->route('leads.index')->with('status', 'Lead closed.');
    }

    public function retry(Lead $lead): RedirectResponse
    {
        if ($lead->status === LeadStatus::Failed) {
            $lead->update(['status' => LeadStatus::Received]);
            $lead->record('retried', ['step' => 'processing']);
            ProcessLead::dispatch($lead);
        } elseif ($lead->crm_status === CrmStatus::Failed) {
            $lead->update(['crm_status' => CrmStatus::Pending]);
            $lead->record('retried', ['step' => 'crm']);
            SyncLeadToCrm::dispatch($lead);
        }

        return back()->with('status', 'Queued for another attempt.');
    }
}
