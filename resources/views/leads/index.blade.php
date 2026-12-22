<x-layout title="Leads">
    <div class="heading">
        <h1>Leads</h1>
        <nav class="tabs" aria-label="Filter leads">
            <a href="{{ route('leads.index') }}" @if ($view === 'waiting') aria-current="page" @endif>Waiting on us</a>
            <a href="{{ route('leads.index', ['view' => 'all']) }}" @if ($view === 'all') aria-current="page" @endif>All</a>
        </nav>
    </div>

    <dl class="stats">
        <div><dt>Leads, last 7 days</dt><dd>{{ $metrics['leads'] }}</dd></div>
        <div><dt>Waiting on us</dt><dd>{{ $metrics['waiting'] }}</dd></div>
        <div><dt>Median time to draft</dt><dd>{{ $metrics['median_processing_seconds'] === null ? 'n/a' : $metrics['median_processing_seconds'].'s' }}</dd></div>
        <div><dt>Replies sent unedited</dt><dd>{{ $metrics['approved_unedited_rate'] === null ? 'n/a' : round($metrics['approved_unedited_rate'] * 100).'%' }}</dd></div>
        <div><dt>AI cost</dt><dd>${{ number_format($metrics['ai_cost'], 2) }}</dd></div>
    </dl>

    @if ($workflowErrors->isNotEmpty())
        <section class="notice bad">
            <strong>Workflow errors in the last 24 hours</strong>
            <ul>
                @foreach ($workflowErrors as $error)
                    <li>{{ $error->workflow }}{{ $error->node ? ' / '.$error->node : '' }}: {{ $error->message }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($leads->isEmpty())
        <p class="panel empty">{{ $view === 'waiting' ? 'Nothing is waiting on you.' : 'No leads yet. Send one through the intake form to get started.' }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Lead</th><th>Priority</th><th>Team</th><th>Status</th><th>CRM</th><th>Received</th></tr></thead>
                <tbody>
                    @foreach ($leads as $lead)
                        <tr>
                            <td class="lead">
                                <a href="{{ route('leads.show', $lead) }}">{{ $lead->name }}</a>
                                <span class="muted">{{ $lead->summary ?? Str::limit($lead->message, 110) }}</span>
                            </td>
                            <td>@if ($lead->priority)<span class="tag {{ $lead->priority->value }}">{{ ucfirst($lead->priority->value) }}</span>@if ($lead->score) <span class="muted">{{ $lead->score }}</span>@endif @endif</td>
                            <td>{{ $lead->intent?->team() }}</td>
                            <td>{{ $lead->status->label() }}</td>
                            <td>{{ $lead->crm_status->value === 'not_required' ? '' : ucfirst($lead->crm_status->value) }}</td>
                            <td class="nowrap">{{ $lead->created_at->diffForHumans(short: true) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pager :page="$leads" />
    @endif
</x-layout>
