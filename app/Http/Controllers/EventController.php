<?php

namespace App\Http\Controllers;

use App\Services\Policy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EventController extends Controller
{
    const F = ['title', 'objective', 'audience', 'outcome_measure', 'budget_holder', 'event_type', 'business_case', 'event_date', 'start_time', 'end_time', 'duration', 'trainer', 'venue', 'venue_name', 'tier', 'refreshment', 'departments', 'addons', 'justification', 'total_cost'];

    const B = ['company_wide', 'senior_guests', 'media_gov_guests', 'overnight', 'fasting_meal'];

    public function own($id, $r)
    {
        $e = DB::table('events')->find($id);
        abort_unless($e && $e->owner_id == $r->user()->id, 403, 'Only the Event Owner can do this');

        return $e;
    }

    public function data(Request $r): array
    {
        $d = $r->only(self::F);
        $d['business_case'] = ($d['event_type'] ?? null) === 'external' ? ($d['business_case'] ?? null) : null;
        foreach (self::B as $b) {
            $d[$b] = $r->boolean($b);
        }
        if (! in_array($d['refreshment'] ?? null, ['snacks', 'lunch', 'dinner', 'lunch_dinner'], true)) {
            $d['fasting_meal'] = false;
        }

        return $d;
    }

    public function index(Request $r)
    {
        $u = $r->user();
        $q = DB::table('events as e')->join('users as o', 'o.id', '=', 'e.owner_id')->select('e.*', 'o.name as owner')->orderBy('event_date');
        if (! $u->hasAny(['dept_head', 'ld_manager', 'pc_director', 'csco', 'coo', 'ceo', 'event'])) {
            $q->where(fn ($w) => $w->where('e.owner_id', $u->id)->orWhere('e.status', 'Approved'));
        }

        return view('events.index', ['events' => $q->get()]);
    }

    public function create()
    {
        return view('events.form');
    }

    public function preview(Request $r)
    {
        return response()->json(Policy::evaluate($this->data($r)));
    }

    public function store(Request $r)
    {
        $r->validate([
            'title' => 'required',
            'event_date' => 'required|date',
            'objective' => 'required',
            'audience' => 'required',
            'outcome_measure' => 'required',
            'budget_holder' => 'required|string',
            'event_type' => 'required|in:learning,culture,external,business',
            'business_case' => 'nullable|required_if:event_type,external|string',
            'duration' => 'required',
            'trainer' => 'required|in:internal,external',
            'venue' => 'required|in:internal,external',
            'refreshment' => 'sometimes|in:drinks,snacks,lunch,dinner,lunch_dinner',
            'departments' => 'sometimes|integer|min:1',
            'total_cost' => 'sometimes|numeric|min:0',
            'tier' => 'required',
            'justification' => 'nullable|required_if:trainer,external|string',
        ]);
        $d = $this->data($r);
        $ev = Policy::evaluate($d);
        $id = DB::table('events')->insertGetId($d + ['owner_id' => $r->user()->id, 'level' => $ev['level'], 'flags' => json_encode($ev['flags']), 'off_hours' => $ev['off_hours'], 'created_at' => now(), 'updated_at' => now()]);

        $message = "Saved as Level {$ev['level']}.";
        $message .= $ev['quotes'] > 0
            ? ' Add required quotes, then submit for approval.'
            : ' Your brief is ready to submit for approval.';

        return redirect("/events/$id")->with('ok', $message);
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
            'ceo' => 'CEO',
        ];
        $roleOwners = [];
        foreach (DB::table('users')->get(['name', 'roles']) as $user) {
            foreach (json_decode($user->roles, true) ?? [] as $role) {
                $roleOwners[$role] ??= $user->name;
            }
        }
        $approvals->each(function ($approval) use ($roleLabels, $roleOwners) {
            $approval->role_label = $roleLabels[$approval->role] ?? $approval->role;
            $approval->assignee_name = $roleOwners[$approval->role] ?? 'Unassigned';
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
        $isOwner = $e->owner_id == auth()->id();
        $reportEditing = $isOwner && request()->boolean('edit_report') && $report;
        $canNotify = $isOwner && $e->status === 'Pending' && DB::table('approvals')
            ->where('event_id', $id)
            ->where('round', $currentRound)
            ->whereIn('kind', ['consult', 'approve'])
            ->where('status', 'Pending')
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->exists();

        return view('events.show', [
            'e' => $e,
            'ev' => Policy::evaluate((array) $e),
            'approvals' => $approvals,
            'currentRound' => $currentRound,
            'rejection' => $rejection,
            'canNotify' => $canNotify,
            'quotes' => DB::table('quotes')->where('event_id', $id)->get(),
            'report' => $report,
            'reportEditing' => $reportEditing,
        ]);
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
        $event = $this->own($eventId, $r);
        abort_unless(in_array($event->status, ['Draft', 'Rejected'], true), 403, 'Quotes can only be deleted while the event is a draft or rejected.');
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
        $u = $r->user();
        $e = DB::table('events')->find($id);
        abort_unless($e, 404);
        switch ($action) {
            case 'quote': $event = $this->own($id, $r);
                abort_unless(in_array($event->status, ['Draft', 'Rejected'], true), 403, 'Quotes can only be added while the event is a draft or rejected.');
                $r->validate(['vendor' => 'required', 'amount' => 'required|numeric', 'file' => 'nullable|file|max:10240']);
                $quote = ['event_id' => $id, 'vendor' => $r->vendor, 'amount' => $r->amount];
                if ($r->hasFile('file')) {
                    $quote['file'] = $r->file('file')->store('quotes');
                }
                DB::table('quotes')->insert($quote);

                return back()->with('ok', 'Quote added successfully. Submit the brief when all required quotes are ready.');
            case 'submit': $this->own($id, $r);
                abort_unless(in_array($e->status, ['Draft', 'Rejected'], true), 403, 'Only draft or rejected events can be submitted.');
                $ev = Policy::evaluate((array) $e);
                $n = DB::table('quotes')->where('event_id', $id)->count();
                $block = [];
                if ($n < $ev['quotes']) {
                    $block[] = "Upload at least {$ev['quotes']} written quote(s); you have $n.";
                }
                if ($ev['exception'] && ! trim($r->exception_reason ?? '')) {
                    $block[] = 'Lead time not met: write an exception reason.';
                }
                if (in_array('An external provider needs a written justification.', $ev['issues'], true)) {
                    $block[] = 'An external provider needs a written justification.';
                }
                if ($block) {
                    return back()->withErrors($block);
                }
                $round = (DB::table('approvals')->where('event_id', $id)->max('round') ?? 0) + 1;
                foreach (Policy::chain((array) $e, $ev, $u->roles) as [$seq, $role, $kind, $why]) {
                    DB::table('approvals')->insert(['event_id' => $id, 'round' => $round, 'seq' => $seq, 'role' => $role, 'kind' => $kind, 'why' => $why]);
                }
                DB::table('events')->where('id', $id)->update(['status' => 'Pending', 'cal_status' => 'Proposed', 'submitted_at' => now(), 'exception_reason' => $r->exception_reason, 'level' => $ev['level'], 'flags' => json_encode($ev['flags'])]);
                Policy::activate($id);
                break;
            case 'notify': $event = $this->own($id, $r);
                abort_unless($event->status === 'Pending', 403, 'Only pending events have active approval steps.');
                $round = DB::table('approvals')->where('event_id', $id)->max('round');
                $reminded = DB::table('approvals')->where('event_id', $id)->where('round', $round)->whereIn('kind', ['consult', 'approve'])->where('status', 'Pending')->whereNotNull('due_at')->where('due_at', '<', now())->update(['reminded_at' => now()]);
                abort_unless($reminded > 0, 403, 'There are no overdue active steps to notify.');

                return back()->with('ok', 'Reminder sent to overdue participants.');
            case 'report': $this->own($id, $r);
                abort_unless(in_array($e->status, ['Approved', 'Completed'], true), 403, 'Reports can only be saved for approved events.');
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

    public function calendar()
    {
        $ev = DB::table('events')->whereNotIn('status', ['Draft'])->orderBy('event_date')->orderBy('start_time')->get();
        $clash = [];
        foreach ($ev as $i => $a) {
            foreach ($ev->slice($i + 1) as $b) {
                if ($a->event_date == $b->event_date && $a->venue_name && $a->venue_name == $b->venue_name && ($a->start_time ?? '') < ($b->end_time ?? '24') && ($b->start_time ?? '') < ($a->end_time ?? '24')) {
                    $clash[] = "{$a->title} and {$b->title} overlap at {$a->venue_name}. The first-approved event keeps the slot; L&D tells the later owner within 2 working days.";
                }
            }
        }

        return view('calendar', compact('ev', 'clash'));
    }
}
