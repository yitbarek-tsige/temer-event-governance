@extends('layout')
@section('c')
@php($event = $event ?? null)
<h2>{{ $event ? 'Edit Event Brief' : 'Event Brief' }}</h2>
<form method="post" action="{{ $event ? route('events.update', $event->id) : '/events' }}" id="brief" data-draft="{{ $event ? 'event-'.$event->id : 'brief' }}" data-submit-label="{{ $event ? 'Save changes' : 'Save brief' }}">
@csrf
@if($event) @method('PUT') @endif
<div class="fs on">
    <h3>1. Purpose</h3>
    <label>Title<input name="title" value="{{ old('title', $event->title ?? '') }}" required></label>
    <label>Objective<textarea name="objective" rows="2" required>{{ old('objective', $event->objective ?? '') }}</textarea></label>
    <label>Audience<input name="audience" value="{{ old('audience', $event->audience ?? '') }}" required></label>
    <label>Outcome measure (how you will check the result)<input name="outcome_measure" value="{{ old('outcome_measure', $event->outcome_measure ?? '') }}" required></label>
    <label>Budget Holder<input name="budget_holder" value="{{ old('budget_holder', $event->budget_holder ?? '') }}" required></label>
    <label>Event type<select name="event_type" required>
        <option value="learning" @selected(old('event_type', $event->event_type ?? 'learning') === 'learning')>Learning</option>
        <option value="culture" @selected(old('event_type', $event->event_type ?? '') === 'culture')>Culture &amp; Recognition</option>
        <option value="external" @selected(old('event_type', $event->event_type ?? '') === 'external')>External</option>
        <option value="business" @selected(old('event_type', $event->event_type ?? '') === 'business')>Business</option>
    </select></label>
    <label id="business-case-field" hidden>Business case<textarea name="business_case" rows="3">{{ old('business_case', $event->business_case ?? '') }}</textarea></label>
    <label>Date<input type="date" name="event_date" value="{{ old('event_date', $event->event_date ?? '') }}" required></label>
    <div class="row">
        <label>Start<input type="time" name="start_time" value="{{ old('start_time', substr($event->start_time ?? '', 0, 5)) }}"></label>
        <label>End<input type="time" name="end_time" value="{{ old('end_time', substr($event->end_time ?? '', 0, 5)) }}"></label>
    </div>
</div>
<div class="fs">
    <h3>2. Package</h3>
    <label>Duration<select name="duration">
        <option value="1h" @selected(old('duration', $event->duration ?? '') === '1h')>1 hour (no break)</option>
        <option value="2h" @selected(old('duration', $event->duration ?? '') === '2h')>2 hours (one 10-min break)</option>
        <option value="half" @selected(old('duration', $event->duration ?? 'half') === 'half')>Half day (up to 4 hrs)</option>
        <option value="full" @selected(old('duration', $event->duration ?? '') === 'full')>Full day (up to 8 hrs)</option>
    </select></label>
    <label>External provider<select name="trainer">
        <option value="internal" @selected(old('trainer', $event->trainer ?? 'internal') === 'internal')>Internal (no fee)</option>
        <option value="external" @selected(old('trainer', $event->trainer ?? '') === 'external')>External (quote and justification)</option>
    </select></label>
    <label>Venue<select name="venue">
        <option value="internal" @selected(old('venue', $event->venue ?? 'internal') === 'internal')>Internal (no hire fee)</option>
        <option value="external" @selected(old('venue', $event->venue ?? '') === 'external')>External (quote)</option>
    </select></label>
    <label>Venue or room name<input name="venue_name" value="{{ old('venue_name', $event->venue_name ?? '') }}"></label>
    <label>Participant tier<select name="tier" id="tier">
        <option value="A" @selected(old('tier', $event->tier ?? '') === 'A')>A Executive: boardroom, premium</option>
        <option value="B" @selected(old('tier', $event->tier ?? '') === 'B')>B Managers: hall, Standard+</option>
        <option value="C" @selected(old('tier', $event->tier ?? 'C') === 'C')>C Frontline: training room, Standard</option>
        <option value="D" @selected(old('tier', $event->tier ?? '') === 'D')>D Trainees: hall, Standard</option>
    </select></label>
    <label>Refreshments<select name="refreshment">
        <option value="drinks" @selected(old('refreshment', $event->refreshment ?? 'drinks') === 'drinks')>Water, tea, coffee</option>
        <option value="snacks" @selected(old('refreshment', $event->refreshment ?? '') === 'snacks')>Water, tea, coffee + snack</option>
        <option value="lunch" @selected(old('refreshment', $event->refreshment ?? '') === 'lunch')>Water, tea, coffee + snack + lunch</option>
        <option value="lunch_dinner" @selected(old('refreshment', $event->refreshment ?? '') === 'lunch_dinner')>Water, tea, coffee + snack + lunch + dinner</option>
    </select></label>
    <label class="chk" id="fasting-option-field" hidden><input type="checkbox" name="fasting_option" @checked(old('fasting_option', session()->hasOldInput() ? false : ($event->fasting_option ?? false)))> Fasting option</label>
    <label>Add-ons (PA, LED screen, photographer, banners, certificates)<input name="addons" value="{{ old('addons', $event->addons ?? '') }}"></label>
</div>
<div class="fs">
    <h3>3. Scope and cost</h3>
    <label>Estimated cost (ETB)<input type="number" name="total_cost" value="{{ old('total_cost', $event->total_cost ?? 0) }}" min="0"></label>
    <label>Cost per head (ETB)<input type="number" name="cost_per_head" value="{{ old('cost_per_head', $event->cost_per_head ?? '') }}" min="0" step="0.01"></label>
    <label>Departments involved<input type="number" name="departments" value="{{ old('departments', $event->departments ?? 1) }}" min="1"></label>
    @foreach(['company_wide' => 'Company-wide audience', 'senior_guests' => 'External guests or speakers', 'media_gov_guests' => 'Media or government guests', 'overnight' => 'Overnight travel'] as $key => $label)
    <label class="chk"><input type="checkbox" name="{{ $key }}" @checked(old($key, session()->hasOldInput() ? false : ($event->$key ?? false)))> {{ $label }}</label>
    @endforeach
    <label id="justification-field" hidden>Justification for external provider<textarea name="justification" rows="3">{{ old('justification', $event->justification ?? '') }}</textarea></label>
</div>
<div id="prev"></div>
<div class="row"><button type="button" class="alt" id="bk">Back</button><button type="button" id="nx">Next</button></div>
</form>
@if($event)<a class="back-link" href="{{ route('events.show', ['id' => $event->id]) }}">Cancel and view event</a>@endif
@endsection
