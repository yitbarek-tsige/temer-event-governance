@extends('layout')
@section('c')
<h2>Completed event reports</h2>
@forelse($reports as $report)
<article class="card report-card">
    <div class="report-card-header">
        <div><h3 class="report-title">{{ $report->title }}</h3><span class="muted">{{ $report->event_date }}</span></div>
        <span class="report-complete">Completed</span>
    </div>
    <div class="report-metrics">
        <div class="report-metric"><span>Attendance</span><b>{{ number_format($report->attendance) }}</b></div>
        <div class="report-metric"><span>No-shows</span><b>{{ number_format($report->no_shows) }}</b></div>
        <div class="report-metric"><span>Estimated cost</span><b>{{ number_format($report->estimated_cost, 2) }} ETB</b></div>
        <div class="report-metric"><span>Actual cost</span><b>{{ $report->actual_cost !== null ? number_format($report->actual_cost, 2).' ETB' : '—' }}</b></div>
        <div class="report-metric"><span>Cost per participant</span><b>{{ $report->cost_per_participant !== null ? number_format($report->cost_per_participant, 2).' ETB' : '—' }}</b></div>
    </div>
    <div class="report-details">
        <div><b>Feedback</b><p>{{ $report->feedback_summary ?: 'No feedback summary provided.' }}</p></div>
        <div><b>Outcome measure</b><p>{{ $report->outcome_measure ?: '—' }}</p></div>
        <div><b>Outcome result</b><p>{{ $report->outcome_result ?: '—' }}</p></div>
    </div>
</div>
@empty
<p class="muted">No completed event reports yet.</p>
@endforelse
@if($reports->hasPages())
<div>
    @if($reports->previousPageUrl())<a class="button-link" href="{{ $reports->previousPageUrl() }}">Previous reports</a>@endif
    <span class="muted">Page {{ $reports->currentPage() }} of {{ $reports->lastPage() }}</span>
    @if($reports->nextPageUrl())<a class="button-link" href="{{ $reports->nextPageUrl() }}">More reports</a>@endif
</div>
@endif
@endsection
