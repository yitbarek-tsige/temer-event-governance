@extends('layout')@section('c')<h2>Central Calendar</h2>@foreach($clash as $c)<div class="warn">{{ $c }}</div>@endforeach
@forelse($ev as $e)
<a class="row-card calendar-row" href="/events/{{ $e->id }}">
    <span class="row-card-main">
        <span class="row-card-title">{{ $e->title }}</span>
        <span class="row-card-meta">{{ $e->calendar_date }} {{ $e->start_time ? \Carbon\Carbon::parse($e->start_time)->format('g:i A') : 'Time not set' }}@if($e->end_time)–{{ \Carbon\Carbon::parse($e->end_time)->format('g:i A') }}@endif · {{ $e->venue_name ?: 'No room set' }}</span>
    </span>
    <span class="row-card-side">
        <span class="lvl l{{ $e->level }}">L{{ $e->level }}</span>
        <span class="row-card-status">{{ $e->cal_status }}</span>
        <span class="row-card-chevron" aria-hidden="true">›</span>
    </span>
</a>
@empty<p class="muted">No events scheduled.</p>@endforelse @endsection
