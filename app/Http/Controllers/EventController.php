<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\EventBriefSubmittedForReview;
use App\Services\EventSchedule;
use App\Services\Policy;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class EventController extends Controller
{
    const F = ['title', 'objective', 'audience', 'outcome_measure', 'budget_holder', 'event_type', 'business_case', 'event_date', 'is_recurring', 'recurrence_frequency', 'recurrence_start', 'recurrence_end', 'start_time', 'end_time', 'duration', 'trainer', 'venue', 'venue_name', 'tier', 'refreshment', 'departments', 'addons', 'justification', 'total_cost', 'cost_per_event', 'cost_per_head'];

    const B = ['company_wide', 'senior_guests', 'media_gov_guests', 'overnight', 'fasting_option'];

    public function own($id, $r)
    {
        $e = DB::table('events')->find($id);
        abort_unless($e && $e->owner_id == $r->user()->id, 403, 'Only the Event Owner can do this');

        return $e;
    }

    public function data(Request $r): array
    {
        $d = $r->only(self::F);
        $d['is_recurring'] = $r->boolean('is_recurring');
        $d['business_case'] = ($d['event_type'] ?? null) === 'external' ? ($d['business_case'] ?? null) : null;
        foreach (self::B as $b) {
            $d[$b] = $r->boolean($b);
        }
        if (! in_array($d['refreshment'] ?? null, ['snacks', 'lunch', 'lunch_dinner'], true)) {
            $d['fasting_option'] = false;
        }
        if ($d['is_recurring']) {
            $d['event_date'] = $d['recurrence_start'] ?? null;
            $occurrences = isset($d['recurrence_start'], $d['recurrence_end'], $d['recurrence_frequency'])
                ? EventSchedule::occurrences($d['recurrence_start'], $d['recurrence_end'], $d['recurrence_frequency'])
                : [];
            $d['total_cost'] = round((float) ($d['cost_per_event'] ?? 0) * count($occurrences), 2);
        } else {
            $d['recurrence_frequency'] = null;
            $d['recurrence_start'] = null;
            $d['recurrence_end'] = null;
            $d['cost_per_event'] = null;
        }
        if ($r->user()->isRegularEmployee()) {
            $d['budget_holder'] = '';
            $d['total_cost'] = 0;
            $d['cost_per_event'] = null;
            $d['cost_per_head'] = null;
        }

        return $d;
    }

    public function index(Request $r)
    {
        $u = $r->user();
        $q = DB::table('events as e')->join('users as o', 'o.id', '=', 'e.owner_id')->select('e.*', 'o.name as owner')->orderBy('event_date');
        if (! $u->hasAny(['dept_head', 'ld_manager', 'pc_director', 'csco', 'coo', 'event'])) {
            $q->where(fn ($w) => $w->where('e.owner_id', $u->id)->orWhere('e.status', 'Approved'));
        }

        return view('events.index', ['events' => $q->get()]);
    }

    public function create(Request $r)
    {
        $this->authorizeBriefManagement($r);

        return view('events.form', [
            'budgetReviewRequired' => $r->user()->isRegularEmployee(),
        ]);
    }

    public function preview(Request $r)
    {
        return response()->json(Policy::evaluate($this->data($r)));
    }

    public function store(Request $r)
    {
        $this->authorizeBriefManagement($r);
        $this->validateEventRequest($r);
        $d = $this->data($r);
        $ev = Policy::evaluate($d);
        $id = DB::table('events')->insertGetId($d + ['owner_id' => $r->user()->id, 'level' => $ev['level'], 'off_hours' => $ev['off_hours'], 'created_at' => now(), 'updated_at' => now()]);

        $message = "Saved as Level {$ev['level']}.";
        $message .= $ev['quotes'] > 0
            ? ' Add required quotes, then submit for approval.'
            : ' Your brief is ready to submit for approval.';

        return redirect("/events/$id")->with('ok', $message);
    }

    public function edit(Request $r, int $id)
    {
        $this->authorizeBriefManagement($r);
        $event = $this->own($id, $r);
        abort_unless($event->status === 'Draft', 403, 'Only draft events can be edited.');

        return view('events.form', [
            'event' => $event,
            'budgetReviewRequired' => $r->user()->isRegularEmployee(),
        ]);
    }

    public function update(Request $r, int $id)
    {
        $this->authorizeBriefManagement($r);
        $event = $this->own($id, $r);
        abort_unless($event->status === 'Draft', 403, 'Only draft events can be edited.');
        $this->validateEventRequest($r);

        $data = $this->data($r);
        $evaluation = Policy::evaluate($data);
        DB::table('events')->where('id', $id)->update($data + [
            'level' => $evaluation['level'],
            'off_hours' => $evaluation['off_hours'],
            'updated_at' => now(),
        ]);

        return redirect()->route('events.show', ['id' => $id])
            ->with('ok', "Brief updated as Level {$evaluation['level']}. It is ready to submit for approval.");
    }

    private function eventValidationRules(bool $budgetReviewRequired): array
    {
        $rules = [
            'title' => 'required',
            'event_date' => 'required_unless:is_recurring,1|nullable|date',
            'is_recurring' => 'nullable|boolean',
            'recurrence_frequency' => 'required_if:is_recurring,1|nullable|in:daily,weekly,biweekly,monthly',
            'recurrence_start' => 'required_if:is_recurring,1|nullable|date',
            'recurrence_end' => 'required_if:is_recurring,1|nullable|date|after_or_equal:recurrence_start',
            'objective' => 'required',
            'audience' => 'required',
            'outcome_measure' => 'required',
            'budget_holder' => $budgetReviewRequired ? 'nullable|string' : 'required|string',
            'event_type' => 'required|in:learning,culture,external,business',
            'business_case' => 'nullable|required_if:event_type,external|string',
            'duration' => 'required',
            'trainer' => 'required|in:internal,external',
            'venue' => 'required|in:internal,external',
            'refreshment' => 'sometimes|in:drinks,snacks,lunch,lunch_dinner',
            'departments' => 'sometimes|integer|min:1',
            'total_cost' => 'sometimes|numeric|min:0',
            'cost_per_event' => 'required_if:is_recurring,1|nullable|numeric|min:0',
            'cost_per_head' => 'nullable|numeric|min:0',
            'tier' => 'required',
            'justification' => 'nullable|required_if:trainer,external|string',
        ];
        if ($budgetReviewRequired) {
            unset($rules['total_cost'], $rules['cost_per_event'], $rules['cost_per_head']);
        }

        return $rules;
    }

    private function validateEventRequest(Request $request): void
    {
        $validator = Validator::make(
            $request->all(),
            $this->eventValidationRules($request->user()->isRegularEmployee())
        );
        $validator->after(function ($validator) use ($request): void {
            if (! $request->boolean('is_recurring')
                || $validator->errors()->hasAny(['recurrence_start', 'recurrence_end'])) {
                return;
            }

            if (! EventSchedule::isWithinMaximumRange(
                $request->string('recurrence_start')->toString(),
                $request->string('recurrence_end')->toString()
            )) {
                $validator->errors()->add('recurrence_end', 'Recurring events can span a maximum of three months.');
            }
        });
        $validator->validate();
    }

    public function show($id)
    {
        $e = DB::table('events')->find($id);
        abort_unless($e, 404);
        $currentRound = DB::table('approvals')->where('event_id', $id)->max('round') ?? 0;
        $approvals = DB::table('approvals as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.decided_by')
            ->where('a.event_id', $id)
            ->select('a.*', 'u.name as decider_name')
            ->orderByDesc('a.round')
            ->orderBy('a.seq')
            ->get();
        $roleLabels = [
            'dept_head' => 'Department Head',
            'ld_manager' => 'L&D Manager',
            'pc_director' => 'P&C Director',
            'csco' => 'CCSO',
            'coo' => 'COO',
        ];
        $roleOwners = [];
        foreach (DB::table('users')->get(['name', 'roles']) as $user) {
            foreach (json_decode($user->roles, true) ?? [] as $role) {
                $roleOwners[$role] ??= $user->name;
            }
        }
        $user = auth()->user();
        $hasPendingConsultations = $approvals->contains(fn ($approval) => $approval->round == $currentRound
            && $approval->kind === 'consult'
            && $approval->status === 'Pending');
        $briefReviewPending = $approvals->contains(fn ($approval) => $approval->round == $currentRound
            && $approval->kind === 'brief'
            && $approval->status === 'Pending');
        $approvals->each(function ($approval) use ($roleLabels, $roleOwners, $user, $e, $currentRound, $hasPendingConsultations, $briefReviewPending) {
            $approval->role_label = $roleLabels[$approval->role] ?? $approval->role;
            $approval->assignee_name = $roleOwners[$approval->role] ?? 'Unassigned';
            $approval->decided_at_display = $approval->decided_at
                ? Carbon::parse($approval->decided_at, 'UTC')->timezone('Africa/Addis_Ababa')->format('Y-m-d H:i').' EAT'
                : null;
            $approval->can_review_brief = $e->status === 'Pending'
                && $briefReviewPending
                && $approval->round == $currentRound
                && $approval->kind === 'brief'
                && $approval->status === 'Pending'
                && $e->owner_id != $user->id
                && $user->hasAny([$approval->role]);
            $approval->can_respond = $e->status === 'Pending'
                && $approval->round == $currentRound
                && $approval->kind === 'consult'
                && $approval->status === 'Pending'
                && $e->owner_id != $user->id
                && $user->hasAny([$approval->role]);
            $approval->can_decide = $e->status === 'Pending'
                && $approval->round == $currentRound
                && $approval->kind === 'approve'
                && $approval->status === 'Pending'
                && ! $hasPendingConsultations
                && $e->owner_id != $user->id
                && $user->hasAny([$approval->role]);
        });
        $rejection = DB::table('approvals as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.decided_by')
            ->where('a.event_id', $id)
            ->where('a.status', 'Rejected')
            ->orderByDesc('a.round')
            ->orderByDesc('a.decided_at')
            ->select('a.*', 'u.name as decider_name')
            ->first();
        $report = DB::table('reports')->where('event_id', $id)->first();
        $isOwner = $e->owner_id == $user->id && ! $user->hasAny(['event']);
        $quotes = DB::table('quotes')->where('event_id', $id)->get();
        $evaluation = Policy::evaluate((array) $e);
        $requiredQuoteCount = $evaluation['quotes'];
        if ($briefReviewPending && $e->refreshment !== 'drinks') {
            $requiredQuoteCount = max(1, $requiredQuoteCount);
        }
        $canManageQuotes = (
            $isOwner
            && in_array($e->status, ['Draft', 'Rejected'], true)
            && ! $user->isRegularEmployee()
        ) || (
            $briefReviewPending
            && $e->status === 'Pending'
            && $e->owner_id != $user->id
            && $user->hasAny(['ld_manager'])
        );
        $reportAvailable = in_array($e->status, ['Approved', 'Completed'], true) && $this->eventHasEnded($e);
        $reportEditing = $reportAvailable && $isOwner && request()->boolean('edit_report') && $report;

        return view('events.show', [
            'e' => $e,
            'ev' => $evaluation,
            'occurrenceDates' => $e->is_recurring
                ? EventSchedule::occurrences($e->recurrence_start, $e->recurrence_end, $e->recurrence_frequency)
                : [],
            'approvals' => $approvals,
            'currentRound' => $currentRound,
            'briefReviewPending' => $briefReviewPending,
            'requiredQuoteCount' => $requiredQuoteCount,
            'canManageQuotes' => $canManageQuotes,
            'rejection' => $rejection,
            'quotes' => $quotes,
            'report' => $report,
            'reportAvailable' => $reportAvailable,
            'reportEditing' => $reportEditing,
        ]);
    }

    private function eventHasEnded(object $event): bool
    {
        $finalEventDate = $event->is_recurring ? $event->recurrence_end : $event->event_date;
        if ($event->end_time) {
            return Carbon::parse($finalEventDate.' '.$event->end_time, 'Africa/Addis_Ababa')->isPast();
        }

        if ($event->start_time) {
            return Carbon::parse($finalEventDate.' '.$event->start_time, 'Africa/Addis_Ababa')->isPast();
        }

        return Carbon::parse($finalEventDate, 'Africa/Addis_Ababa')->endOfDay()->isPast();
    }

    public function downloadQuote($eventId, $quoteId)
    {
        abort_unless(DB::table('events')->where('id', $eventId)->exists(), 404);
        $quote = DB::table('quotes')->where('event_id', $eventId)->where('id', $quoteId)->first();
        abort_unless($quote && $quote->file, 404);
        abort_unless(Storage::exists($quote->file), 404);

        return Storage::download($quote->file);
    }

    public function deleteQuote(Request $r, $eventId, $quoteId)
    {
        $event = DB::table('events')->find($eventId);
        abort_unless($event, 404);
        abort_unless($this->canManageQuotes($event, $r), 403, 'Only the Event Owner or L&D during budget review can change quotes.');
        $quote = DB::table('quotes')->where('event_id', $eventId)->where('id', $quoteId)->first();
        abort_unless($quote, 404);

        if ($quote->file) {
            Storage::delete($quote->file);
        }
        DB::table('quotes')->where('id', $quoteId)->delete();

        return back()->with('ok', 'Quote deleted.');
    }

    public function act(Request $r, $id, $action)
    {
        $this->authorizeBriefManagement($r);
        $u = $r->user();
        $e = DB::table('events')->find($id);
        abort_unless($e, 404);
        switch ($action) {
            case 'quote':
                abort_unless($this->canManageQuotes($e, $r), 403, 'Only the Event Owner or L&D during budget review can change quotes.');
                $r->validate(['vendor' => 'required', 'amount' => 'required|numeric', 'file' => 'nullable|file|max:10240']);
                $quote = ['event_id' => $id, 'vendor' => $r->vendor, 'amount' => $r->amount];
                if ($r->hasFile('file')) {
                    $quote['file'] = $r->file('file')->store('quotes');
                }
                DB::table('quotes')->insert($quote);

                $message = $e->status === 'Pending'
                    ? 'Quote added successfully. L&D can approve once all required quotes are attached.'
                    : 'Quote added successfully. Submit the brief when all required quotes are ready.';

                return back()->with('ok', $message);
            case 'submit': $this->own($id, $r);
                abort_unless(in_array($e->status, ['Draft', 'Rejected'], true), 403, 'Only draft or rejected events can be submitted.');
                $ev = Policy::evaluate((array) $e);
                $n = DB::table('quotes')->where('event_id', $id)->count();
                $block = [];
                if (! $u->isRegularEmployee() && $n < $ev['quotes']) {
                    $block[] = "Upload at least {$ev['quotes']} written quote(s); you have $n.";
                }
                if (in_array('An external provider needs a written justification.', $ev['issues'], true)) {
                    $block[] = 'An external provider needs a written justification.';
                }
                if ($u->isRegularEmployee()) {
                    $ldManagers = User::whereJsonContains('roles', 'ld_manager')->get();
                    if ($ldManagers->isEmpty()) {
                        $block[] = 'No L&D manager is available to review this brief.';
                    }
                    if ($block) {
                        return back()->withErrors($block);
                    }

                    $round = (DB::table('approvals')->where('event_id', $id)->max('round') ?? 0) + 1;
                    DB::transaction(function () use ($id, $round): void {
                        DB::table('approvals')->insert([
                            'event_id' => $id,
                            'round' => $round,
                            'seq' => 1,
                            'role' => 'ld_manager',
                            'kind' => 'brief',
                            'status' => 'Pending',
                            'why' => 'Initial brief and budget review',
                        ]);
                        DB::table('events')->where('id', $id)->update([
                            'status' => 'Pending',
                            'cal_status' => 'Proposed',
                            'submitted_at' => now(),
                            'updated_at' => now(),
                        ]);
                    });
                    Notification::send($ldManagers, new EventBriefSubmittedForReview(
                        $id,
                        $e->title,
                        $e->event_date,
                        $u->name,
                    ));

                    return back()->with('ok', 'Brief submitted to L&D for budget review.');
                }

                $chain = Policy::chain((array) $e, $ev, $u->roles);
                if (! collect($chain)->contains(fn ($step) => $step[2] === 'approve')) {
                    $block[] = 'No eligible approver is available for this event owner.';
                }
                if ($block) {
                    return back()->withErrors($block);
                }
                $round = (DB::table('approvals')->where('event_id', $id)->max('round') ?? 0) + 1;
                foreach ($chain as [$seq, $role, $kind, $why]) {
                    DB::table('approvals')->insert([
                        'event_id' => $id,
                        'round' => $round,
                        'seq' => $seq,
                        'role' => $role,
                        'kind' => $kind,
                        'status' => $kind === 'inform' ? 'Informed' : 'Pending',
                        'why' => $why,
                    ]);
                }
                DB::table('events')->where('id', $id)->update(['status' => 'Pending', 'cal_status' => 'Proposed', 'submitted_at' => now(), 'level' => $ev['level']]);
                break;
            case 'report': $this->own($id, $r);
                abort_unless(
                    in_array($e->status, ['Approved', 'Completed'], true) && $this->eventHasEnded($e),
                    403,
                    'Reports can only be saved after approved events have ended.'
                );
                $data = $r->validate([
                    'attendance' => 'required|integer|min:0',
                    'no_shows' => 'required|integer|min:0',
                    'feedback_summary' => 'nullable|string',
                    'actual_cost' => 'required|numeric|min:0',
                    'outcome_measure' => 'required|string',
                    'outcome_result' => 'nullable|string',
                ]);
                $existingReport = DB::table('reports')->where('event_id', $id)->exists();
                DB::table('reports')->updateOrInsert(
                    ['event_id' => $id],
                    $data + ['updated_at' => now()] + ($existingReport ? [] : ['created_at' => now()])
                );
                DB::table('events')->where('id', $id)->update(['status' => 'Completed', 'cal_status' => 'Completed']);

                return back()->with('ok', $existingReport ? 'Report updated.' : 'Report saved.');
            case 'cancel': $this->own($id, $r);
                DB::table('events')->where('id', $id)->update(['status' => 'Cancelled', 'cal_status' => 'Cancelled', 'cancel_cost' => $r->cancel_cost ?: 0]);
                break;
        }

        return back()->with('ok', 'Done');
    }

    private function hasPendingBriefReview(int $eventId): bool
    {
        $currentRound = DB::table('approvals')->where('event_id', $eventId)->max('round');

        return $currentRound !== null
            && DB::table('approvals')
                ->where('event_id', $eventId)
                ->where('round', $currentRound)
                ->where('kind', 'brief')
                ->where('status', 'Pending')
                ->exists();
    }

    private function canManageQuotes(object $event, Request $request): bool
    {
        $user = $request->user();
        if ($user->hasAny(['event'])) {
            return false;
        }

        if (in_array($event->status, ['Draft', 'Rejected'], true)) {
            return $event->owner_id == $user->id && ! $user->isRegularEmployee();
        }

        return $event->status === 'Pending'
            && $event->owner_id != $user->id
            && $user->hasAny(['ld_manager'])
            && $this->hasPendingBriefReview((int) $event->id);
    }

    private function authorizeBriefManagement(Request $request): void
    {
        abort_unless(! $request->user()->hasAny(['event']), 403, 'Event coordinators have read-only access.');
    }

    public function calendar(Request $r)
    {
        $eventsQuery = DB::table('events');
        if ($r->user()->hasAny(['event'])) {
            $eventsQuery->where('status', 'Approved');
        } else {
            $eventsQuery->whereNotIn('status', ['Draft']);
        }
        $events = $eventsQuery->orderBy('event_date')->orderBy('start_time')->get();
        $ev = collect();
        foreach ($events as $event) {
            $dates = $event->is_recurring
                ? EventSchedule::occurrences($event->recurrence_start, $event->recurrence_end, $event->recurrence_frequency)
                : [$event->event_date];
            foreach ($dates ?: [$event->event_date] as $date) {
                $occurrence = clone $event;
                $occurrence->calendar_date = $date;
                $ev->push($occurrence);
            }
        }
        $ev = $ev->sortBy(fn ($event) => $event->calendar_date.' '.$event->start_time)->values();
        $clash = [];
        foreach ($ev as $i => $a) {
            foreach ($ev->slice($i + 1) as $b) {
                if ($a->calendar_date == $b->calendar_date && $a->id != $b->id && $a->venue_name && $a->venue_name == $b->venue_name && ($a->start_time ?? '') < ($b->end_time ?? '24') && ($b->start_time ?? '') < ($a->end_time ?? '24')) {
                    $clash[] = "{$a->title} and {$b->title} overlap at {$a->venue_name}. The first-approved event keeps the slot; L&D will tell the later owner.";
                }
            }
        }

        return view('calendar', compact('ev', 'clash'));
    }
}
