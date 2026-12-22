@php($draft = $lead->latestDraft)
<x-layout :title="$lead->name">
    <p><a href="{{ route('leads.index') }}">Back to leads</a></p>
    <div class="heading">
        <h1>{{ $lead->name }}</h1>
        <p>
            @if ($lead->priority)<span class="tag {{ $lead->priority->value }}">{{ ucfirst($lead->priority->value) }}</span>@endif
            {{ $lead->status->label() }}
        </p>
    </div>

    <div class="columns">
        <div>
            <section class="panel">
                <h2>Message</h2>
                <p class="message">{{ $lead->message }}</p>
                <p class="muted">{{ $lead->email }}{{ $lead->phone ? ', '.$lead->phone : '' }}. Sent from {{ $lead->source }}, {{ $lead->created_at->format('M j, H:i') }}.</p>
                @foreach ($followUps as $followUp)
                    <h3>Follow-up, {{ $followUp->created_at->format('M j, H:i') }}</h3>
                    <p class="message">{{ $followUp->message }}</p>
                @endforeach
                @if ($lead->original)
                    <p>This is a follow-up to <a href="{{ route('leads.show', $lead->original) }}">an earlier message</a>.</p>
                @endif
            </section>

            @if ($lead->status->value === 'needs_review')
                <section class="panel">
                    <h2>What is this about?</h2>
                    <p>We could not tell with enough confidence. Choose the right team and a reply will be drafted.</p>
                    <form class="actions" method="post" action="{{ route('leads.reclassify', $lead) }}">
                        @csrf
                        @foreach ($intents as $intent)
                            <button name="intent" value="{{ $intent->value }}">{{ $intent->team() }}</button>
                        @endforeach
                    </form>
                    <form method="post" action="{{ route('leads.close', $lead) }}">@csrf<button class="link">Close without replying</button></form>
                </section>
            @endif

            @if ($lead->status->value === 'failed')
                <section class="panel">
                    <h2>Processing failed</h2>
                    <form class="actions" method="post" action="{{ route('leads.retry', $lead) }}">@csrf<button class="primary">Try again</button></form>
                    <form method="post" action="{{ route('leads.close', $lead) }}">@csrf<button class="link">Close without replying</button></form>
                </section>
            @endif

            @if ($draft)
                <section class="panel">
                    <h2>Reply</h2>
                    @if ($draft->status->value === 'pending')
                        <form method="post" action="{{ route('replies.approve', $draft) }}">
                            @csrf
                            @if ($errors->any())<p class="notice bad" role="alert">{{ $errors->first() }}</p>@endif
                            <label>Subject <input name="subject" value="{{ old('subject', $draft->subject) }}" required maxlength="200"></label>
                            <label>Body <textarea name="body" rows="14" required maxlength="5000">{{ old('body', $draft->body) }}</textarea></label>
                            <div class="actions">
                                <button class="primary">Approve and send</button>
                                <button class="link" formaction="{{ route('replies.reject', $draft) }}" formnovalidate>Reject and close</button>
                            </div>
                        </form>
                    @else
                        <p><strong>{{ $draft->subject }}</strong></p>
                        <p class="message">{{ $draft->body }}</p>
                        <p class="muted">{{ ucfirst($draft->status->value) }}{{ $draft->reviewer ? ', reviewed by '.$draft->reviewer->name : '' }}{{ $draft->was_edited ? ' with edits' : '' }}.</p>
                    @endif
                    @if (in_array($draft->status->value, ['failed', 'unconfirmed'], true))
                        <p>{{ $draft->status->value === 'failed' ? 'This reply was not delivered.' : 'We could not confirm delivery. Check the sent folder before sending again.' }}</p>
                        <form class="actions" method="post" action="{{ route('replies.resolve', $draft) }}">
                            @csrf
                            <button name="action" value="resend">Send again</button>
                            <button name="action" value="confirm">It was delivered</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <aside>
            <section class="panel">
                <h2>Details</h2>
                <dl class="facts">
                    <dt>Team</dt><dd>{{ $lead->intent?->team() ?? 'Not set' }}</dd>
                    <dt>Budget</dt><dd>{{ $lead->budget ? '$'.number_format($lead->budget) : 'Not stated' }}</dd>
                    <dt>Bedrooms</dt><dd>{{ $lead->bedrooms === null ? 'Not stated' : ($lead->bedrooms === 0 ? 'Studio' : $lead->bedrooms) }}</dd>
                    <dt>City</dt><dd>{{ $lead->city ?? 'Not stated' }}</dd>
                    <dt>Timing</dt><dd>{{ $lead->timeframe ? ucfirst(str_replace('_', ' ', $lead->timeframe->value)) : 'Not stated' }}</dd>
                    @if ($lead->qualified_by)<dt>Read by</dt><dd>{{ $lead->qualified_by }}, {{ round($lead->confidence * 100) }}% sure</dd>@endif
                </dl>
            </section>

            @if ($lead->score_reasons)
                <section class="panel">
                    <h2>Score {{ $lead->score }}</h2>
                    <dl class="facts">
                        @foreach ($lead->score_reasons as $reason => $points)<dt>{{ $reason }}</dt><dd>+{{ $points }}</dd>@endforeach
                    </dl>
                </section>
            @endif

            @if ($lead->listings->isNotEmpty())
                <section class="panel">
                    <h2>Matching homes</h2>
                    <ul class="plain">
                        @foreach ($lead->listings as $listing)
                            <li><strong>{{ $listing->title }}</strong><br><span class="muted">{{ $listing->reference }}, {{ $listing->city }}, ${{ number_format($listing->rent) }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($lead->crm_status->value !== 'not_required')
                <section class="panel">
                    <h2>CRM</h2>
                    <p>{{ ucfirst($lead->crm_status->value) }}{{ $lead->crm_deal_id ? ', deal '.$lead->crm_deal_id : '' }}</p>
                    @if ($lead->crm_status->value === 'failed')
                        <form method="post" action="{{ route('leads.retry', $lead) }}">@csrf<button>Try again</button></form>
                    @endif
                </section>
            @endif

            <section class="panel">
                <h2>History</h2>
                <ol class="plain">
                    @foreach ($lead->events as $event)
                        <li>
                            {{ ucfirst(str_replace(['_', 'crm', 'ai '], [' ', 'CRM', 'AI '], $event->type)) }}
                            <span class="muted">{{ $event->created_at->format('M j, H:i:s') }}</span>
                            @isset($event->context['reason'])<br><span class="muted">{{ $event->context['reason'] }}</span>@endisset
                        </li>
                    @endforeach
                </ol>
            </section>

            @if ($lead->aiRuns->isNotEmpty())
                <section class="panel">
                    <h2>AI calls</h2>
                    <ul class="plain">
                        @foreach ($lead->aiRuns as $run)
                            <li>{{ ucfirst($run->task) }}: {{ $run->error ? 'failed' : 'ok' }}<br><span class="muted">{{ $run->model ?? $run->provider }}, {{ number_format($run->input_tokens + $run->output_tokens) }} tokens, {{ number_format($run->latency_ms / 1000, 1) }}s</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-layout>
