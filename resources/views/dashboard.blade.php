@extends('layout')@section('c')
@if($eventRole)
<h2>Events</h2>
<p class="muted">Select an event to view its requirements.</p>
<div class="card summary-list-card">
    <b>Upcoming events (next 60 days)</b>
    <a class="button-link" href="/calendar">Open central calendar</a>
    @forelse($upcoming as $e)
    <a class="row-card" href="/events/{{ $e->id }}">
        <span class="row-card-main">
            <span class="row-card-title">{{ $e->title }}</span>
            <span class="row-card-meta">{{ $e->display_date }}{{ $e->start_time ? ' · '.\Carbon\Carbon::parse($e->start_time)->format('g:i A') : '' }}</span>
        </span>
        <span class="row-card-side">
            <span class="lvl l{{ $e->level }}">L{{ $e->level }}</span>
            <span class="row-card-status">{{ $e->status }}</span>
            <span class="row-card-chevron" aria-hidden="true">›</span>
        </span>
    </a>
    @empty<p class="muted">No approved events in the next 60 days.</p>@endforelse
</div>
<div class="card summary-list-card">
    <b>All events</b>
@forelse($eventRequests as $e)
<a class="row-card" href="/events/{{ $e->id }}">
    <span class="row-card-main">
        <span class="row-card-title">{{ $e->title }}</span>
        <span class="row-card-meta">{{ $e->is_recurring ? $e->recurrence_start.' – '.$e->recurrence_end : $e->event_date }} · {{ $e->owner }}</span>
    </span>
    <span class="row-card-side">
        <span class="lvl l{{ $e->level }}">L{{ $e->level }}</span>
        <span class="row-card-status">{{ $e->status }}</span>
        <span class="row-card-chevron" aria-hidden="true">›</span>
    </span>
</a>
@empty
<p class="muted">No events yet.</p>
@endforelse
@if($eventRequests->hasPages())
<div>
    @if($eventRequests->previousPageUrl())<a class="button-link" href="{{ $eventRequests->previousPageUrl() }}">Previous events</a>@endif
    <span class="muted">Page {{ $eventRequests->currentPage() }} of {{ $eventRequests->lastPage() }}</span>
    @if($eventRequests->nextPageUrl())<a class="button-link" href="{{ $eventRequests->nextPageUrl() }}">More events</a>@endif
</div>
@endif
</div>
@else
<h2>Dashboard</h2>
@if($eventNotifications->isNotEmpty())
<div class="card">
    <b>New event notifications</b>
    @foreach($eventNotifications as $notification)
    <div class="row-card">
        <span class="row-card-main">
            <span class="row-card-title">{{ $notification->data['event_title'] }}</span>
            <span class="row-card-meta">{{ $notification->data['event_date'] }} · Submitted by {{ $notification->data['owner_name'] }}</span>
        </span>
        <form method="post" action="{{ route('notifications.open', ['id' => $notification->id]) }}">@csrf<button class="alt">Open event</button></form>
    </div>
    @endforeach
</div>
@endif
<div class="dashboard-summary @if($employeeRole) dashboard-summary--employee @endif">
    @if(! $employeeRole)
    <div class="card summary-card summary-list-card">
        <a class="summary-link" href="/inbox"><b>{{ $waiting }}</b><span>waiting for your input or decision</span></a>
        @foreach($waitingItems as $item)
        <a class="summary-item" href="/events/{{ $item->id }}">
            <span>{{ $item->title }}</span>
            <span class="lvl l{{ $item->level }}">L{{ $item->level }}</span>
        </a>
        @endforeach
    </div>
    @endif
    <div class="card summary-list-card">
        <b>Upcoming events (next 60 days)</b>
        @forelse($upcoming as $e)
        <a class="row-card" href="/events/{{ $e->id }}">
            <span class="row-card-main"><span class="row-card-title">{{ $e->title }}</span><span class="row-card-meta">{{ $e->display_date }}</span></span>
            <span class="row-card-side"><span class="lvl l{{ $e->level }}">L{{ $e->level }}</span><span class="row-card-status">{{ $e->status }}</span><span class="row-card-chevron" aria-hidden="true">›</span></span>
        </a>
        @empty<p class="muted">No approved events in the next 60 days.</p>@endforelse
    </div>
</div>
@if(! $employeeRole)
<div class="card"><b>Events by level</b><br><canvas data-chart="donut" data-labels='@json($byLevel->keys()->map(fn($k)=>"Level $k"))' data-values='@json($byLevel->values())'></canvas></div>
<div class="card"><b>Events by status</b><br><canvas data-chart="bar" data-labels='@json($byStatus->keys())' data-values='@json($byStatus->values())'></canvas></div>
@endif
<div class="card"><b>Your events</b>
@forelse($mine as $e)
<a class="row-card" href="/events/{{ $e->id }}">
    <span class="row-card-main"><span class="row-card-title">{{ $e->title }}</span><span class="row-card-meta">{{ $e->is_recurring ? $e->recurrence_start.' – '.$e->recurrence_end : $e->event_date }}</span></span>
    <span class="row-card-side"><span class="lvl l{{ $e->level }}">L{{ $e->level }}</span><span class="row-card-status">{{ $e->status }}</span><span class="row-card-chevron" aria-hidden="true">›</span></span>
</a>
@empty<p class="muted">You have no events yet.</p>@endforelse
</div>
@endif
@endsection
