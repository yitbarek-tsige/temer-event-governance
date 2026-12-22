@extends('layout')@section('c')<h2>Events</h2>
@forelse($events as $e)
<a class="row-card" href="/events/{{ $e->id }}">
    <span class="row-card-main">
        <span class="row-card-title">{{ $e->title }}</span>
        <span class="row-card-meta">{{ number_format($e->total_cost) }} ETB · owner {{ $e->owner }}</span>
    </span>
    <span class="row-card-side">
        <span class="lvl l{{ $e->level }}">L{{ $e->level }}</span>
        <span class="row-card-status">{{ $e->status }}</span>
        <span class="row-card-meta">{{ $e->is_recurring ? $e->recurrence_start.' – '.$e->recurrence_end : $e->event_date }}</span>
        <span class="row-card-chevron" aria-hidden="true">›</span>
    </span>
</a>
@empty<p class="muted">No events yet.</p>@endforelse
@if($events->hasPages())
<div>
    @if($events->previousPageUrl())<a class="button-link" href="{{ $events->previousPageUrl() }}">Previous</a>@endif
    <span class="muted">Page {{ $events->currentPage() }} of {{ $events->lastPage() }}</span>
    @if($events->nextPageUrl())<a class="button-link" href="{{ $events->nextPageUrl() }}">Next</a>@endif
</div>
@endif @endsection
