@extends('layout')@section('c')<h2>Dashboard</h2>
<div class="row"><div class="card"><b>{{ $waiting }}</b><div class="muted">waiting for your decision</div></div><div class="card"><b>{{ $overdue }}</b><div class="muted">approvals past the 3-day SLA</div></div></div>
<div class="card"><b>Upcoming events (60 days)</b>@forelse($upcoming as $e)<div><a href="/events/{{ $e->id }}">{{ $e->title }}</a> <span class="lvl l{{ $e->level }}">L{{ $e->level }}</span> <span class="muted">{{ $e->event_date }}</span></div>@empty<p class="muted">No approved events in the next 60 days.</p>@endforelse</div>
<div class="card"><b>Events by level</b><br><canvas data-chart="donut" data-labels='@json($byLevel->keys()->map(fn($k)=>"Level $k"))' data-values='@json($byLevel->values())'></canvas></div>
<div class="card"><b>Events by status</b><br><canvas data-chart="bar" data-labels='@json($byStatus->keys())' data-values='@json($byStatus->values())'></canvas></div>
<div class="card"><b>Budget vs actual (ETB)</b><br><canvas data-chart="bar" data-labels='["Budget","Actual"]' data-values='@json([(float)$spend->budget,(float)$spend->actual])'></canvas></div>
<div class="card"><b>Your events</b>@foreach($mine as $e)<div><a href="/events/{{ $e->id }}">{{ $e->title }}</a> <span class="muted">{{ $e->status }}</span></div>@endforeach<a href="/events/new"><button>Start an Event Brief</button></a></div>@endsection
