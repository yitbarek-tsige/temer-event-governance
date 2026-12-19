@extends('layout')@section('c')
@if($eventRole)
<h2>Event requests</h2>
<p class="muted">All event briefs and their requested details.</p>
@php
    $eventTypeLabels = ['learning' => 'Learning', 'culture' => 'Culture & Recognition', 'external' => 'External', 'business' => 'Business'];
    $refreshmentLabels = ['drinks' => 'Water, tea, coffee', 'snacks' => 'Water, tea, coffee + snack', 'lunch' => 'Water, tea, coffee + snack + lunch', 'lunch_dinner' => 'Water, tea, coffee + snack + lunch + dinner'];
    $durationLabels = ['1h' => '1 hour', '2h' => '2 hours', 'half' => 'Half day', 'full' => 'Full day'];
@endphp
@forelse($eventRequests as $e)
<div class="card">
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
    <div class="report-details">
        <div><b>Event type</b><p>{{ $eventTypeLabels[$e->event_type] ?? ucfirst($e->event_type) }}</p></div>
        <div><b>Purpose</b><p>{{ $e->objective ?: 'Not specified' }}</p></div>
        <div><b>Audience</b><p>{{ $e->audience ?: 'Not specified' }}</p></div>
        <div><b>Schedule</b><p>{{ $durationLabels[$e->duration] ?? $e->duration }} · {{ $e->start_time ? substr($e->start_time, 0, 5) : 'Start time not set' }}@if($e->end_time)–{{ substr($e->end_time, 0, 5) }}@endif</p></div>
        <div><b>Venue</b><p>{{ $e->venue === 'external' ? 'External' : 'Internal' }}{{ $e->venue_name ? ' · '.$e->venue_name : '' }}</p></div>
        <div><b>Provider</b><p>{{ $e->trainer === 'external' ? 'External provider' : 'Internal provider' }}</p></div>
        <div><b>Refreshments</b><p>{{ $refreshmentLabels[$e->refreshment] ?? ucfirst($e->refreshment) }}{{ $e->fasting_option ? ' · Fasting option' : '' }}</p></div>
        <div><b>Scope</b><p>{{ $e->company_wide ? 'Company-wide' : $e->departments.' department'.($e->departments == 1 ? '' : 's') }}</p></div>
        <div><b>Add-ons</b><p>{{ $e->addons ?: 'None specified' }}</p></div>
        <div><b>Budget holder / estimated cost</b><p>{{ $e->budget_holder }} · {{ number_format($e->total_cost, 2) }} ETB</p></div>
        <div><b>Cost per head</b><p>{{ $e->cost_per_head !== null ? number_format($e->cost_per_head, 2).' ETB' : 'Not provided' }}</p></div>
        <div><b>Outcome measure</b><p>{{ $e->outcome_measure ?: 'Not specified' }}</p></div>
        @php
            $additionalRequirements = array_filter([
                $e->senior_guests ? 'External guests or speakers' : null,
                $e->media_gov_guests ? 'Media or government guests' : null,
                $e->overnight ? 'Overnight travel' : null,
                $e->off_hours ? 'Outside working hours' : null,
            ]);
        @endphp
        <div><b>Additional requirements</b><p>{{ $additionalRequirements ? implode(' · ', $additionalRequirements) : 'None specified' }}</p></div>
        @if($e->business_case)<div><b>Business case</b><p>{{ $e->business_case }}</p></div>@endif
        @if($e->justification)<div><b>Provider justification</b><p>{{ $e->justification }}</p></div>@endif
    </div>
</div>
@empty
<div class="card"><p class="muted">No event briefs yet.</p></div>
@endforelse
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
