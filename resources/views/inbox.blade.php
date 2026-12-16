@extends('layout')@section('c')<h2>Approvals</h2>
<h3>Your input requested</h3>
@forelse($consultRows as $x)
<div class="approval-item">
    <a class="row-card" href="/events/{{ $x->event_id }}">
        <span class="row-card-main">
            <span class="row-card-title">{{ $x->title }}</span>
            <span class="row-card-meta">{{ $x->event_date }} · {{ number_format($x->total_cost) }} ETB · Consulted: {{ $x->why }}</span>
        </span>
        <span class="row-card-side">
            <span class="lvl l{{ $x->level }}">L{{ $x->level }}</span>
            <span class="row-card-status">Pending</span>
            <span class="row-card-chevron" aria-hidden="true">›</span>
        </span>
    </a>
    <div class="card approval-decision">
        @if($x->reminded_at)<span class="reminder-badge">Reminder from owner · {{ \Carbon\Carbon::parse($x->reminded_at)->format('Y-m-d') }}</span>@endif
        <div class="sla {{ $x->due_at<now()?'late':'' }}">{{ $x->due_at<now()?'Overdue':'Due '.substr($x->due_at,0,10) }} (2 working day SLA)</div>
        <form method="post" action="/approvals/{{ $x->id }}/respond">@csrf
            <label>Comment<textarea name="comment" required maxlength="2000"></textarea></label>
            <button>Send comment</button>
        </form>
    </div>
</div>
@empty<p class="muted">No consultations waiting for your input.</p>@endforelse

<h3>Needs your decision</h3>
@forelse($approvalRows as $x)
<div class="approval-item">
    <a class="row-card" href="/events/{{ $x->event_id }}">
        <span class="row-card-main">
            <span class="row-card-title">{{ $x->title }}</span>
            <span class="row-card-meta">{{ $x->event_date }} · {{ number_format($x->total_cost) }} ETB · {{ $x->why }}</span>
        </span>
        <span class="row-card-side">
            <span class="lvl l{{ $x->level }}">L{{ $x->level }}</span>
            <span class="row-card-status">Pending</span>
            <span class="row-card-chevron" aria-hidden="true">›</span>
        </span>
    </a>
    <div class="card approval-decision">
        @if($x->reminded_at)<span class="reminder-badge">Reminder from owner · {{ \Carbon\Carbon::parse($x->reminded_at)->format('Y-m-d') }}</span>@endif
        <div class="sla {{ $x->due_at<now()?'late':'' }}">{{ $x->due_at<now()?'Overdue':'Due '.substr($x->due_at,0,10) }} (2 working day SLA)</div>
        <form method="post" action="/approvals/{{ $x->id }}">@csrf
            <label>Decision note (required to reject)<textarea name="note"></textarea></label>
            <div class="row">
                <button name="approve" value="1">Approve</button>
                <button class="bad" name="approve" value="0">Reject</button>
            </div>
        </form>
    </div>
</div>
@empty<p class="muted">No active approval decisions are waiting for you.</p>@endforelse
@endsection
