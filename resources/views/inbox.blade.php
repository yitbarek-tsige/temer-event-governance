@extends('layout')@section('c')<h2>Approvals</h2>
@forelse($rows as $x)
<div class="approval-item">
    <a class="row-card" href="/events/{{ $x->event_id }}">
        <span class="row-card-main">
            <span class="row-card-title">{{ $x->title }}</span>
            <span class="row-card-meta">{{ $x->event_date }} · {{ number_format($x->total_cost) }} ETB · {{ $x->kind }}: {{ $x->why }}</span>
        </span>
        <span class="row-card-side">
            <span class="lvl l{{ $x->level }}">L{{ $x->level }}</span>
            <span class="row-card-status">Pending</span>
            <span class="row-card-chevron" aria-hidden="true">›</span>
        </span>
    </a>
    <div class="card approval-decision">
        <div class="sla {{ $x->due_at<now()?'late':'' }}">{{ $x->due_at<now()?'Overdue':'Due '.substr($x->due_at,0,10) }} (3 working day SLA)</div>
        <form method="post" action="/approvals/{{ $x->id }}">@csrf<label>Decision note (required to reject)<textarea name="note"></textarea></label><div class="row"><button name="approve" value="1">{{ $x->kind=='endorse'?'Endorse':'Approve' }}</button><button class="bad" name="approve" value="0">Reject</button></div></form>
    </div>
</div>
@empty<p class="muted">Nothing waiting for you. Steps appear once earlier steps are done.</p>@endforelse
@if(count($esc))<h2>Level 3 follow-up with the CEO's office</h2>@foreach($esc as $x)<div class="warn">{{ $x->title }}: waiting on {{ $x->role }}</div>@endforeach @endif @endsection
