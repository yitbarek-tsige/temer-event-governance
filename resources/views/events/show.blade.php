@extends('layout')
@php($u = auth()->user())
@php($eventRole = $u->hasAny(['event']))
@php($isOwner = $e->owner_id == $u->id && ! $eventRole)
@php($canEditReport = $isOwner && $reportAvailable)
@php($showApprovalActivity = $approvals->isNotEmpty() && ! $eventRole)
@section('c')
<a class="back-link" href="/events" aria-label="Back to events">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
</a>
<h2>{{ $e->title }} <span class="lvl l{{ $e->level }}">Level {{ $e->level }}</span> @if($eventRole)<span class="row-card-status">{{ $e->status }}</span>@endif</h2>
<div class="muted">{{ $e->is_recurring ? $e->recurrence_start.' – '.$e->recurrence_end : $e->event_date }} · {{ $e->status }} · {{ $briefReviewPending && ! $e->budget_holder ? 'Awaiting L&D budget review' : number_format($e->total_cost).' ETB' }}</div>
@foreach($ev['issues'] as $i)<div class="warn">{{ $i }}</div>@endforeach

@if($isOwner && $rejection)
<div class="warn"><b>Rejected by {{ $rejection->decider_name ?? 'approver' }}:</b> {{ $rejection->note }}</div>
@endif

<div class="event-tabs" role="tablist" aria-label="Event information">
    @if($showApprovalActivity)
    <button type="button" role="tab" id="event-activity-tab" aria-controls="event-activity" aria-selected="true" data-event-tab="event-activity">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>Approval activity</span>
    </button>
    @endif
    <button type="button" role="tab" id="event-details-tab" aria-controls="event-details" aria-selected="{{ $showApprovalActivity ? 'false' : 'true' }}" @if($showApprovalActivity) tabindex="-1" @endif data-event-tab="event-details">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3h7l4 4v14H7z"/><path d="M14 3v5h5m-9 4h5m-5 4h5"/></svg><span>Details</span>
    </button>
</div>
<section id="event-details" class="event-tab-panel" role="tabpanel" aria-labelledby="event-details-tab" @if($showApprovalActivity) hidden @endif>
    <div class="card">
        <b>Event details</b>
        <div class="report-details">
            <div><b>Objective</b><p>{{ $e->objective ?: 'Not specified' }}</p></div>
            <div><b>Audience</b><p>{{ $e->audience ?: 'Not specified' }}</p></div>
            <div><b>Budget holder</b><p>{{ $e->budget_holder ?: ($briefReviewPending ? 'Awaiting L&D budget review' : 'Not specified') }}</p></div>
            <div><b>Event type</b><p>{{ match($e->event_type) {
                'learning' => 'Learning',
                'culture' => 'Culture & Recognition',
                'external' => 'External',
                'business' => 'Business',
                default => ucfirst($e->event_type),
            } }}</p></div>
            @if($e->business_case)<div><b>Business case</b><p>{{ $e->business_case }}</p></div>@endif
            <div><b>Schedule</b><p>@if($e->is_recurring)Recurring · {{ ucfirst($e->recurrence_frequency) }} · {{ $e->recurrence_start }} to {{ $e->recurrence_end }}@else{{ $e->event_date }}@endif · {{ match($e->duration) {
                '1h' => '1 hour',
                '2h' => '2 hours',
                'half' => 'Half day',
                'full' => 'Full day',
                default => $e->duration,
            } }} · {{ $e->start_time ? \Carbon\Carbon::parse($e->start_time)->format('g:i A') : 'Start time not set' }}@if($e->end_time)–{{ \Carbon\Carbon::parse($e->end_time)->format('g:i A') }}@endif</p>
            @if($e->is_recurring)
            <small>Occurrence dates ({{ count($occurrenceDates) }}): {{ implode(', ', $occurrenceDates) }}</small>
            <p>Cost per event: {{ $briefReviewPending && ! $e->budget_holder ? 'Awaiting L&D budget review' : number_format($e->cost_per_event, 2).' ETB' }}</p>
            @endif
            </div>
            <div><b>Venue</b><p>{{ $e->venue === 'external' ? 'External' : 'Internal' }}{{ $e->venue_name ? ' · '.$e->venue_name : '' }}</p></div>
            <div><b>Provider</b><p>{{ $e->trainer === 'external' ? 'External provider' : 'Internal provider' }}</p></div>
            <div><b>Participant tier</b><p>{{ $e->tier }}</p></div>
            <div><b>Refreshments</b><p>{{ match($e->refreshment) {
                'drinks' => 'Water, tea, coffee',
                'snacks' => 'Water, tea, coffee + snack',
                'lunch' => 'Water, tea, coffee + snack + lunch',
                'lunch_dinner' => 'Water, tea, coffee + snack + lunch + dinner',
                default => ucfirst((string) $e->refreshment),
            } }}</p></div>
            <div><b>Departments involved</b><p>{{ $e->departments }}</p></div>
            <div><b>Add-ons</b><p>{{ $e->addons ?: 'None specified' }}</p></div>
            <div><b>Estimated cost</b><p>{{ $briefReviewPending && ! $e->budget_holder ? 'Awaiting L&D budget review' : number_format($e->total_cost, 2).' ETB' }}</p></div>
            <div><b>Cost per head</b><p>{{ $e->cost_per_head !== null ? number_format($e->cost_per_head, 2).' ETB' : ($briefReviewPending ? 'Awaiting L&D budget review' : 'Not provided') }}</p></div>
            <div><b>Outcome measure</b><p>{{ $e->outcome_measure ?: 'Not specified' }}</p></div>
            <div><b>Additional requirements</b><p>{{ implode(' · ', array_filter([
                $e->company_wide ? 'Company-wide audience' : null,
                $e->senior_guests ? 'External guests or speakers' : null,
                $e->media_gov_guests ? 'Media or government guests' : null,
                $e->overnight ? 'Overnight travel' : null,
                $e->off_hours ? 'Outside working hours' : null,
                $e->fasting_option ? 'Fasting option' : null,
            ])) ?: 'None specified' }}</p></div>
            @if($e->justification)<div><b>Provider justification</b><p>{{ $e->justification }}</p></div>@endif
        </div>
    </div>
</section>
@if($showApprovalActivity)
<section id="event-activity" class="event-tab-panel" role="tabpanel" aria-labelledby="event-activity-tab">
    <div class="card">
        <b>Approval activity</b>
        @if($approvals->where('kind', 'brief')->isNotEmpty())
        <h3>Brief and budget review</h3>
        @foreach($approvals->where('kind', 'brief') as $a)
        <div class="approval-step approval-step--{{ strtolower($a->status) }}">
            <div class="approval-step-header">
                <b>@if($a->round < $currentRound)<span class="approval-round">Previous submission</span>@endif {{ $a->role_label }}</b>
                <span class="approval-status approval-status--{{ strtolower($a->status) }}">{{ $a->status }}</span>
            </div>
            <div class="approval-step-details">
                <span class="approval-person">{{ $a->assignee_name }}</span>
                @if($a->decider_name && $a->decider_name !== $a->assignee_name)<span>Actioned by {{ $a->decider_name }}</span>@endif
                @if($a->decided_at_display)<span>{{ $a->decided_at_display }}</span>@endif
            </div>
            @if($a->note)<div class="approval-step-note">Decision note: {{ $a->note }}</div>@endif
            @if($a->can_review_brief)
            <div class="approval-decision">
                <form method="post" action="/approvals/{{ $a->id }}">@csrf
                    <label>Budget holder<input name="budget_holder" value="{{ old('budget_holder', $e->budget_holder) }}" maxlength="255"></label>
                    <label>Estimated total cost (ETB)<input type="number" name="total_cost" value="{{ old('total_cost', $e->total_cost) }}" min="0" step="0.01"></label>
                    <label>Cost per head (ETB)<input type="number" name="cost_per_head" value="{{ old('cost_per_head', $e->cost_per_head) }}" min="0" step="0.01"></label>
                    <label>Decision note (required to reject)<textarea name="note" maxlength="2000">{{ old('note') }}</textarea></label>
                    <div class="row">
                        <button name="approve" value="1">Approve and continue</button>
                        <button class="bad" name="approve" value="0">Reject</button>
                    </div>
                </form>
            </div>
            @endif
        </div>
        @endforeach
        @endif
        @if($approvals->where('kind', 'inform')->isNotEmpty())
        <h3>Informed</h3>
        @foreach($approvals->where('kind', 'inform') as $a)
        <div class="approval-step approval-step--responded">
            <div class="approval-step-header">
                <b>@if($a->round < $currentRound)<span class="approval-round">Previous submission</span>@endif {{ $a->role_label }}</b>
                <span class="approval-status approval-status--responded">Informed</span>
            </div>
            <div class="approval-step-details"><span>{{ $a->why }}</span></div>
        </div>
        @endforeach
        @endif
        <h3>Consulted</h3>
        @forelse($approvals->where('kind', 'consult') as $a)
        <div class="approval-step approval-step--{{ strtolower($a->status) }}">
            <div class="approval-step-header">
                <b>@if($a->round < $currentRound)<span class="approval-round">Previous submission</span>@endif {{ $a->role_label }}</b>
                <span class="approval-status approval-status--{{ strtolower($a->status) }}">{{ $a->status }}</span>
            </div>
            <div class="approval-step-details">
                <span class="approval-person">{{ $a->assignee_name }}</span>
                @if($a->decider_name && $a->decider_name !== $a->assignee_name)<span>Responded by {{ $a->decider_name }}</span>@endif
                @if($a->decided_at_display)<span>{{ $a->decided_at_display }}</span>@endif
            </div>
            @if($a->note)<div class="approval-step-note">Comment: {{ $a->note }}</div>@endif
            @if($a->can_respond)
            <div class="approval-decision">
                <form method="post" action="/approvals/{{ $a->id }}/respond">@csrf
                    <label>Comment<textarea name="comment" maxlength="2000" required>{{ old('comment') }}</textarea></label>
                    <button>Send comment</button>
                </form>
            </div>
            @endif
        </div>
        @empty<p class="muted">No consultations required.</p>@endforelse

        <h3>Approver</h3>
        @forelse($approvals->where('kind', 'approve') as $a)
        <div class="approval-step approval-step--{{ strtolower($a->status) }}">
            <div class="approval-step-header">
                <b>@if($a->round < $currentRound)<span class="approval-round">Previous submission</span>@endif {{ $a->role_label }}</b>
                <span class="approval-status approval-status--{{ strtolower($a->status) }}">{{ $a->status }}</span>
            </div>
            <div class="approval-step-details">
                <span class="approval-person">{{ $a->assignee_name }}</span>
                @if($a->decider_name && $a->decider_name !== $a->assignee_name)<span>Actioned by {{ $a->decider_name }}</span>@endif
                @if($a->decided_at_display)<span>{{ $a->decided_at_display }}</span>@endif
            </div>
            @if($a->note)<div class="approval-step-note">Decision note: {{ $a->note }}</div>@endif
            @if($a->can_decide)
            <div class="approval-decision">
                <form method="post" action="/approvals/{{ $a->id }}">@csrf
                    <label>Decision note (required to reject)<textarea name="note" maxlength="2000">{{ old('note') }}</textarea></label>
                    <div class="row">
                        <button name="approve" value="1">Approve</button>
                        <button class="bad" name="approve" value="0">Reject</button>
                    </div>
                </form>
            </div>
            @endif
        </div>
        @empty<p class="muted">No approval steps created yet.</p>@endforelse
    </div>
</section>
@endif

@if(($canManageQuotes && ($requiredQuoteCount > 0 || $briefReviewPending)) || $quotes->isNotEmpty())
<div class="card">
    <b>Quote</b>
    @if($canManageQuotes && $requiredQuoteCount > $quotes->count())
    <div class="warn">Upload at least {{ $requiredQuoteCount }} written quote(s) to support this estimated cost.</div>
    @endif
    @forelse($quotes as $q)
    <div class="row">
        <span>{{ $q->vendor }}: {{ number_format($q->amount) }} ETB</span>
        @if($q->file)<a href="{{ route('events.quotes.download', [$e->id, $q->id]) }}">Open quote file</a>@endif
        @if($canManageQuotes)
        <form method="post" action="{{ route('events.quotes.destroy', [$e->id, $q->id]) }}">@csrf @method('DELETE')<button class="bad">Delete quote</button></form>
        @endif
    </div>
    @empty
    <p class="muted">No quotes have been added.</p>
    @endforelse
    @if($canManageQuotes)
    <form method="post" action="/events/{{ $e->id }}/quote" enctype="multipart/form-data">@csrf
        <label>Vendor<input name="vendor" required></label>
        <label>Amount<input name="amount" type="number" min="0" step="0.01" required></label>
        <label>Quote file (optional)<input type="file" name="file"></label>
        <button class="alt">Add quote</button>
    </form>
    @endif
</div>
@endif

@if($isOwner && in_array($e->status, ['Draft', 'Rejected']))
<div class="card">
    @if($e->status === 'Draft')
    <a class="button-link" href="{{ route('events.edit', ['id' => $e->id]) }}">Edit draft</a>
    @endif
    <form method="post" action="/events/{{ $e->id }}/submit">@csrf
        <button>Submit for approval</button>
    </form>
</div>
@endif

@if($reportAvailable && ! $eventRole)
<div class="card">
    <b>Post-event report</b>
    @if($report)
    <div class="report-metrics">
        <div class="report-metric"><span>Attendance</span><b>{{ number_format($report->attendance) }}</b></div>
        <div class="report-metric"><span>No-shows</span><b>{{ number_format($report->no_shows) }}</b></div>
        <div class="report-metric"><span>Estimated cost</span><b>{{ number_format($e->total_cost, 2) }} ETB</b></div>
        <div class="report-metric"><span>Actual cost</span><b>{{ $report->actual_cost !== null ? number_format($report->actual_cost, 2).' ETB' : '—' }}</b></div>
        <div class="report-metric"><span>Cost per participant</span><b>{{ $report->attendance > 0 && $report->actual_cost !== null ? number_format($report->actual_cost / $report->attendance, 2).' ETB' : '—' }}</b></div>
    </div>
    @if($report->actual_cost !== null && $report->actual_cost > $e->total_cost)
    <div class="warn"><b>Over budget</b> by {{ number_format($report->actual_cost - $e->total_cost, 2) }} ETB.</div>
    @endif
    <div class="report-details">
        <div><b>Feedback</b><p>{{ $report->feedback_summary ?: 'No feedback summary provided.' }}</p></div>
        <div><b>Outcome measure</b><p>{{ $report->outcome_measure ?: '—' }}</p></div>
        <div><b>Outcome result</b><p>{{ $report->outcome_result ?: '—' }}</p></div>
    </div>
    @if($canEditReport && ! $reportEditing)
    <a href="{{ route('events.show', ['id' => $e->id, 'edit_report' => 1]) }}"><button class="alt">Edit report</button></a>
    @endif
    @else
    <p class="muted">No report has been submitted.</p>
    @endif

    @if($canEditReport && (! $report || $reportEditing))
    <form method="post" action="/events/{{ $e->id }}/report">@csrf
        <label>Attendance<input name="attendance" type="number" min="0" value="{{ old('attendance', $report->attendance ?? '') }}" required></label>
        <label>No-shows<input name="no_shows" type="number" min="0" value="{{ old('no_shows', $report->no_shows ?? '') }}" required></label>
        <label>Feedback summary<textarea name="feedback_summary">{{ old('feedback_summary', $report->feedback_summary ?? '') }}</textarea></label>
        <label>Actual cost (ETB)<input name="actual_cost" type="number" min="0" step="0.01" value="{{ old('actual_cost', $report->actual_cost ?? '') }}" required></label>
        <label>Outcome measure<input name="outcome_measure" value="{{ old('outcome_measure', $report->outcome_measure ?? $e->outcome_measure) }}" required></label>
        <label>Outcome result<textarea name="outcome_result">{{ old('outcome_result', $report->outcome_result ?? '') }}</textarea></label>
        <button>{{ $report ? 'Update report' : 'Save report' }}</button>
    </form>
    @endif
</div>
@endif
@endsection
