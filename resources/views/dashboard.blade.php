@extends('layout')@section('c')<h2>Dashboard</h2>
<div class="dashboard-summary">
    <div class="card summary-card summary-list-card">
        <a class="summary-link" href="/inbox"><b>{{ $waiting }}</b><span>waiting for your input or decision</span></a>
        @foreach($waitingItems as $item)
        <a class="summary-item" href="/events/{{ $item->id }}">
            <span>{{ $item->title }}</span>
            <span class="lvl l{{ $item->level }}">L{{ $item->level }}</span>
        </a>
        @endforeach
    </div>
    <a class="card summary-card summary-link" href="/inbox"><b>{{ $overdue }}</b><span>approvals past the 2-day SLA</span></a>
</div>
<div class="card"><b>Upcoming events (60 me days)</b>
@forelse($upcoming as $e)
<a class="row-card" href="/events/{{ $e->id }}">
    <span class="row-card-main"><span class="row-card-title">{{ $e->title }}</span><span class="row-card-meta">{{ $e->event_date }}</span></span>
    <span class="row-card-side"><span class="lvl l{{ $e->level }}">L{{ $e->level }}</span><span class="row-card-status">{{ $e->status }}</span><span class="row-card-chevron" aria-hidden="true">›</span></span>
</a>
@empty<p class="muted">No approved events in the next 60 days.</p>@endforelse</div>
<div class="card"><b>Events by level</b><br><canvas data-chart="donut" data-labels='@json($byLevel->keys()->map(fn($k)=>"Level $k"))' data-values='@json($byLevel->values())'></canvas></div>
<div class="card"><b>Events by status</b><br><canvas data-chart="bar" data-labels='@json($byStatus->keys())' data-values='@json($byStatus->values())'></canvas></div>
<div class="card"><b>Budget vs actual (ETB)</b><br><canvas data-chart="bar" data-labels='["Budget","Actual"]' data-values='@json([(float)$spend->budget,(float)$spend->actual])'></canvas></div>
<div class="card"><b>Your events</b>
@forelse($mine as $e)
<a class="row-card" href="/events/{{ $e->id }}">
    <span class="row-card-main"><span class="row-card-title">{{ $e->title }}</span><span class="row-card-meta">{{ $e->event_date }}</span></span>
    <span class="row-card-side"><span class="lvl l{{ $e->level }}">L{{ $e->level }}</span><span class="row-card-status">{{ $e->status }}</span><span class="row-card-chevron" aria-hidden="true">›</span></span>
</a>
@empty<p class="muted">You have no events yet.</p>@endforelse
<a class="button-link" href="/events/new">Start an Event Brief</a></div>@endsection
