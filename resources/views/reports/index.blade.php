@extends('layout')
@section('c')
<h2>Completed event reports</h2>
@forelse($reports as $report)
<div class="card">
    <b><a href="{{ route('events.show', $report->id) }}">{{ $report->title }}</a></b>
    <div class="muted">{{ $report->event_date }}</div>
    <div>Estimated cost: {{ number_format($report->estimated_cost, 2) }} ETB</div>
    <div>Actual cost: {{ $report->actual_cost !== null ? number_format($report->actual_cost, 2).' ETB' : '—' }}</div>
    <div>Cost per participant: {{ $report->cost_per_participant !== null ? number_format($report->cost_per_participant, 2).' ETB' : '—' }}</div>
    <div>Outcome: {{ $report->outcome_measure ?: '—' }}</div>
    <div>Result: {{ $report->outcome_result ?: '—' }}</div>
</div>
@empty
<p class="muted">No completed event reports yet.</p>
@endforelse
@endsection
