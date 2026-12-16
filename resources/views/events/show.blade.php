@extends('layout')
@php($u = auth()->user())
@php($isOwner = $e->owner_id == $u->id)
@php($canEditReport = $isOwner && in_array($e->status, ['Approved', 'Completed']))
@section('c')
<h2>{{ $e->title }} <span class="lvl l{{ $e->level }}">Level {{ $e->level }}</span></h2>
<div class="muted">{{ $e->event_date }} · {{ $e->status }} · {{ number_format($e->total_cost) }} ETB</div>
@foreach($ev['issues'] as $i)<div class="warn">{{ $i }}</div>@endforeach
@foreach($ev['flags'] as $f)<div class="warn">Protected period: {{ $f }}. CCSO approval needed.</div>@endforeach

@if($isOwner && $rejection)
<div class="warn"><b>Rejected by {{ $rejection->decider_name ?? 'approver' }}:</b> {{ $rejection->note }}</div>
@endif

<div class="card">
    <b>Approval activity</b>
    <h3>Consulted</h3>
    @forelse($approvals->where('kind', 'consult') as $a)
    <div class="card">
        <b>@if($a->round < $currentRound)Earlier round {{ $a->round }}@else Current round {{ $a->round }}@endif · {{ $a->role_label }}</b>
        <div>Consulted person: {{ $a->assignee_name }}</div>
        <div>Status: {{ $a->status }}</div>
        <div>Responded by: {{ $a->decider_name ?? '—' }}</div>
        <div>Date and time: {{ $a->decided_at ? \Carbon\Carbon::parse($a->decided_at)->format('Y-m-d H:i') : '—' }}</div>
        <div>Comment: {{ $a->note ?: '—' }}</div>
        @if($a->round == $currentRound && $a->status == 'Pending' && $a->due_at)
        <span class="sla {{ $a->due_at < now() ? 'late' : '' }}">{{ $a->due_at < now() ? ' overdue' : ' due '.substr($a->due_at, 0, 10) }}</span>
        @endif
        @if($a->reminded_at)<span class="reminder-badge">Reminder from owner · {{ \Carbon\Carbon::parse($a->reminded_at)->format('Y-m-d') }}</span>@endif
    </div>
    @empty<p class="muted">No consultations required.</p>@endforelse

    <h3>Approver</h3>
    @forelse($approvals->where('kind', 'approve') as $a)
    <div class="card">
        <b>@if($a->round < $currentRound)Earlier round {{ $a->round }}@else Current round {{ $a->round }}@endif · {{ $a->role_label }} · Step {{ $a->seq }}</b>
        <div>Approver: {{ $a->assignee_name }}</div>
        <div>Status: {{ $a->status }}</div>
        <div>Decided by: {{ $a->decider_name ?? '—' }}</div>
        <div>Date and time: {{ $a->decided_at ? \Carbon\Carbon::parse($a->decided_at)->format('Y-m-d H:i') : '—' }}</div>
        <div>Comment: {{ $a->note ?: '—' }}</div>
        @if($a->round == $currentRound && $a->status == 'Pending' && $a->due_at)
        <span class="sla {{ $a->due_at < now() ? 'late' : '' }}">{{ $a->due_at < now() ? ' overdue' : ' due '.substr($a->due_at, 0, 10) }}</span>
        @endif
        @if($a->reminded_at)<span class="reminder-badge">Reminder from owner · {{ \Carbon\Carbon::parse($a->reminded_at)->format('Y-m-d') }}</span>@endif
    </div>
    @empty<p class="muted">No approval steps created yet.</p>@endforelse

    <h3>Informed</h3>
    <div class="card">
        <b>L&amp;D (Central Calendar)</b>
        <div>Status: {{ $e->submitted_at ? 'Informed' : 'Not yet informed' }}</div>
        <div>Date and time: {{ $e->submitted_at ? \Carbon\Carbon::parse($e->submitted_at)->format('Y-m-d H:i') : '—' }}</div>
        <div>Comment: {{ $e->submitted_at ? 'Event is listed on the Central Calendar as Proposed.' : 'The event will be listed on the Central Calendar after submission.' }}</div>
    </div>
    @if($canNotify)
    <form method="post" action="/events/{{ $e->id }}/notify">@csrf<button class="alt">Notify</button></form>
    @endif
</div>

<div class="card">
    @if($ev['quotes'] > 0)
    <b>Quotes: {{ count($quotes) }} of {{ $ev['quotes'] }} needed</b>
    @else
    <b>No quote required for this event</b>
    @endif
    @forelse($quotes as $q)
    <div class="row">
        <span>{{ $q->vendor }}: {{ number_format($q->amount) }} ETB</span>
        @if($q->file)<a href="{{ route('events.quotes.download', [$e->id, $q->id]) }}">Open quote file</a>@endif
        @if($isOwner && in_array($e->status, ['Draft', 'Rejected']))
        <form method="post" action="{{ route('events.quotes.destroy', [$e->id, $q->id]) }}">@csrf @method('DELETE')<button class="bad">Delete quote</button></form>
        @endif
    </div>
    @empty
    <p class="muted">No quotes have been added.</p>
    @endforelse
    @if($isOwner && in_array($e->status, ['Draft', 'Rejected']))
    <form method="post" action="/events/{{ $e->id }}/quote" enctype="multipart/form-data">@csrf
        <label>Vendor<input name="vendor" required></label>
        <label>Amount<input name="amount" type="number" min="0" step="0.01" required></label>
        <label>Quote file (optional)<input type="file" name="file"></label>
        <button class="alt">Add quote</button>
    </form>
    <form method="post" action="/events/{{ $e->id }}/submit">@csrf
        @if($ev['exception'])<label>Exception reason (lead time not met)<textarea name="exception_reason" required></textarea></label>@endif
        <button>Submit for approval</button>
    </form>
    @endif
</div>

<div class="card">
    <b>Post-event report</b>
    @if($report)
    <div>Attendance: {{ $report->attendance }}</div>
    <div>No-shows: {{ $report->no_shows }}</div>
    <div>Feedback summary: {{ $report->feedback_summary ?: '—' }}</div>
    <div>Estimated cost: {{ number_format($e->total_cost, 2) }} ETB</div>
    <div>Actual cost: {{ $report->actual_cost !== null ? number_format($report->actual_cost, 2).' ETB' : '—' }}</div>
    @if($report->actual_cost !== null && $report->actual_cost > $e->total_cost)
    <div class="warn"><b>Over budget</b> by {{ number_format($report->actual_cost - $e->total_cost, 2) }} ETB.</div>
    @endif
    <div>Cost per participant: {{ $report->attendance > 0 && $report->actual_cost !== null ? number_format($report->actual_cost / $report->attendance, 2).' ETB' : '—' }}</div>
    <div>Outcome measure: {{ $report->outcome_measure ?: '—' }}</div>
    <div>Outcome result: {{ $report->outcome_result ?: '—' }}</div>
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
@endsection
