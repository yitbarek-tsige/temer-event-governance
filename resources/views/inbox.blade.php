@extends('layout')@section('c')<h2>Approvals</h2>
<h3>Briefs waiting for budget review</h3>
@forelse($briefRows as $x)
<div class="approval-item">
    <a class="row-card" href="/events/{{ $x->event_id }}">
        <span class="row-card-main">
            <span class="row-card-title">{{ $x->title }}</span>
            <span class="row-card-meta">{{ $x->event_date }} · Initial brief and budget review</span>
        </span>
        <span class="row-card-side">
            <span class="lvl l{{ $x->level }}">L{{ $x->level }}</span>
            <span class="row-card-status">Pending</span>
            <span class="row-card-chevron" aria-hidden="true">›</span>
        </span>
    </a>
    <div class="card approval-decision">
        <form method="post" action="/approvals/{{ $x->id }}">@csrf
            <label>Budget holder<input name="budget_holder" value="{{ old('budget_holder', $x->budget_holder) }}" maxlength="255"></label>
            <label>Estimated total cost (ETB)<input type="number" name="total_cost" value="{{ old('total_cost', $x->total_cost) }}" min="0" step="0.01"></label>
            <label>Cost per head (ETB)<input type="number" name="cost_per_head" value="{{ old('cost_per_head', $x->cost_per_head) }}" min="0" step="0.01"></label>
            <label>Decision note (required to reject)<textarea name="note" maxlength="2000">{{ old('note') }}</textarea></label>
            <div class="row">
                <button name="approve" value="1">Approve and continue</button>
                <button class="bad" name="approve" value="0">Reject</button>
            </div>
        </form>
    </div>
</div>
@empty<p class="muted">No briefs waiting for L&D budget review.</p>@endforelse
@if($briefRows->hasPages())
<div>
    @if($briefRows->previousPageUrl())<a class="button-link" href="{{ $briefRows->previousPageUrl() }}">Previous briefs</a>@endif
    <span class="muted">Page {{ $briefRows->currentPage() }} of {{ $briefRows->lastPage() }}</span>
    @if($briefRows->nextPageUrl())<a class="button-link" href="{{ $briefRows->nextPageUrl() }}">More briefs</a>@endif
</div>
@endif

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
        <form method="post" action="/approvals/{{ $x->id }}/respond">@csrf
            <label>Comment<textarea name="comment" required maxlength="2000"></textarea></label>
            <button>Send comment</button>
        </form>
    </div>
</div>
@empty<p class="muted">No consultations waiting for your input.</p>@endforelse
@if($consultRows->hasPages())
<div>
    @if($consultRows->previousPageUrl())<a class="button-link" href="{{ $consultRows->previousPageUrl() }}">Previous consultations</a>@endif
    <span class="muted">Page {{ $consultRows->currentPage() }} of {{ $consultRows->lastPage() }}</span>
    @if($consultRows->nextPageUrl())<a class="button-link" href="{{ $consultRows->nextPageUrl() }}">More consultations</a>@endif
</div>
@endif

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
@if($approvalRows->hasPages())
<div>
    @if($approvalRows->previousPageUrl())<a class="button-link" href="{{ $approvalRows->previousPageUrl() }}">Previous decisions</a>@endif
    <span class="muted">Page {{ $approvalRows->currentPage() }} of {{ $approvalRows->lastPage() }}</span>
    @if($approvalRows->nextPageUrl())<a class="button-link" href="{{ $approvalRows->nextPageUrl() }}">More decisions</a>@endif
</div>
@endif
@endsection
