<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EventSchedule;
use App\Services\Policy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApprovalController extends Controller
{
    public function inbox(Request $r)
    {
        $u = $r->user();
        $currentRounds = DB::table('approvals')->select('event_id', DB::raw('MAX(round) as round'))->groupBy('event_id');
        $baseQuery = fn () => DB::table('approvals as a')->joinSub($currentRounds, 'current_rounds', fn ($join) => $join->on('current_rounds.event_id', '=', 'a.event_id')->on('current_rounds.round', '=', 'a.round'))
            ->join('events as e', 'e.id', '=', 'a.event_id')->where('e.status', 'Pending')->where('a.status', 'Pending')->whereIn('a.role', $u->roles)->where('e.owner_id', '!=', $u->id)
            ->select('a.*', 'e.title', 'e.level', 'e.event_date', 'e.total_cost', 'e.budget_holder', 'e.cost_per_head')
            ->orderBy('e.event_date')
            ->orderBy('e.id');
        $briefRows = $baseQuery()->where('a.kind', 'brief')->get();
        $consultRows = $baseQuery()->where('a.kind', 'consult')->get();
        $approvalRows = $baseQuery()->where('a.kind', 'approve')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('approvals as pending_consults')
                    ->whereColumn('pending_consults.event_id', 'a.event_id')
                    ->whereColumn('pending_consults.round', 'a.round')
                    ->where('pending_consults.kind', 'consult')
                    ->where('pending_consults.status', 'Pending');
            })
            ->get();

        return view('inbox', compact('briefRows', 'consultRows', 'approvalRows'));
    }

    public function respond(Request $r, $id)
    {
        $approval = DB::table('approvals')->find($id);
        abort_unless($approval, 404);
        $event = DB::table('events')->find($approval->event_id);
        abort_unless($event, 404);
        $currentRound = DB::table('approvals')->where('event_id', $event->id)->max('round');
        abort_unless($event->status === 'Pending' && $approval->round == $currentRound && $approval->kind === 'consult' && $approval->status === 'Pending' && $r->user()->hasAny([$approval->role]) && $event->owner_id != $r->user()->id, 403, 'Not your consultation to respond to.');

        $data = $r->validate(['comment' => 'required|string|max:2000']);
        DB::table('approvals')->where('id', $approval->id)->update([
            'status' => 'Responded',
            'decided_by' => $r->user()->id,
            'decided_at' => now(),
            'note' => $data['comment'],
        ]);

        return back()->with('ok', 'Comment sent.');
    }

    public function decide(Request $r, $id)
    {
        $approval = DB::table('approvals')->find($id);
        abort_unless($approval, 404);
        $event = DB::table('events')->find($approval->event_id);
        abort_unless($event, 404);
        $currentRound = DB::table('approvals')->where('event_id', $event->id)->max('round');
        $hasPendingConsultations = DB::table('approvals')
            ->where('event_id', $event->id)
            ->where('round', $approval->round)
            ->where('kind', 'consult')
            ->where('status', 'Pending')
            ->exists();
        abort_unless(
            $event->status === 'Pending'
                && $approval->round == $currentRound
                && in_array($approval->kind, ['approve', 'brief'], true)
                && $approval->status === 'Pending'
                && ($approval->kind === 'brief' || ! $hasPendingConsultations)
                && $r->user()->hasAny([$approval->role])
                && $event->owner_id != $r->user()->id,
            403,
            'Not yours to decide.'
        );

        $rules = [
            'approve' => 'required|boolean',
            'note' => 'nullable|required_if:approve,0|string|max:2000',
        ];
        if ($approval->kind === 'brief') {
            $rules += [
                'budget_holder' => 'nullable|required_if:approve,1|string|max:255',
                'total_cost' => 'nullable|required_if:approve,1|numeric|min:0',
                'cost_per_head' => 'nullable|numeric|min:0',
            ];
        }
        $data = $r->validate(
            $rules,
            ['note.required_if' => 'A rejection reason is required.'],
        );
        $approved = $r->boolean('approve');
        if ($approved && $approval->kind === 'brief') {
            return $this->approveBriefReview($r, $event, $approval, $data, $currentRound);
        }

        DB::table('approvals')->where('id', $id)->update([
            'status' => $approved ? 'Approved' : 'Rejected',
            'decided_by' => $r->user()->id,
            'decided_at' => now(),
            'note' => $data['note'] ?? null,
        ]);
        if (! $approved) {
            DB::table('events')->where('id', $event->id)->update(['status' => 'Rejected']);
        } elseif (! DB::table('approvals')->where('event_id', $event->id)->where('round', $currentRound)->where('kind', 'approve')->where('status', '!=', 'Approved')->exists()) {
            DB::table('events')->where('id', $event->id)->update(['status' => 'Approved', 'cal_status' => 'Approved', 'approved_at' => now()]);
        }

        return back();
    }

    private function approveBriefReview(Request $request, object $event, object $approval, array $data, int $currentRound): RedirectResponse
    {
        $budget = [
            'budget_holder' => $data['budget_holder'],
            'total_cost' => $data['total_cost'],
            'cost_per_head' => $data['cost_per_head'] ?? null,
            'cost_per_event' => null,
        ];
        if ($event->is_recurring) {
            $occurrenceCount = count(EventSchedule::occurrences(
                $event->recurrence_start,
                $event->recurrence_end,
                $event->recurrence_frequency
            ));
            $budget['cost_per_event'] = $occurrenceCount > 0
                ? round((float) $data['total_cost'] / $occurrenceCount, 2)
                : 0;
        }

        $eventData = array_merge((array) $event, $budget);
        $evaluation = Policy::evaluate($eventData);
        $eventUpdates = $budget + [
            'level' => $evaluation['level'],
            'off_hours' => $evaluation['off_hours'],
            'updated_at' => now(),
        ];
        $quoteCount = DB::table('quotes')->where('event_id', $event->id)->count();
        $requiredQuotes = $evaluation['quotes'];
        if ($event->refreshment !== 'drinks') {
            $requiredQuotes = max(1, $requiredQuotes);
        }
        if ($quoteCount < $requiredQuotes) {
            DB::table('events')->where('id', $event->id)->update($eventUpdates);

            return back()->withErrors([
                'total_cost' => "Upload at least {$requiredQuotes} written quote(s) before L&D can approve this budget; {$quoteCount} are attached.",
            ]);
        }

        $owner = User::findOrFail($event->owner_id);
        $chain = Policy::chain($eventData, $evaluation, $owner->roles ?? []);
        if (! collect($chain)->contains(fn ($step) => $step[2] === 'approve')) {
            DB::table('events')->where('id', $event->id)->update($eventUpdates);

            return back()->withErrors(['No eligible approver is available for this event owner.']);
        }

        DB::transaction(function () use ($request, $event, $approval, $eventUpdates, $chain, $currentRound): void {
            DB::table('approvals')->where('id', $approval->id)->update([
                'status' => 'Approved',
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'note' => $request->input('note'),
            ]);
            foreach ($chain as [$seq, $role, $kind, $why]) {
                DB::table('approvals')->insert([
                    'event_id' => $event->id,
                    'round' => $currentRound + 1,
                    'seq' => $seq,
                    'role' => $role,
                    'kind' => $kind,
                    'status' => $kind === 'inform' ? 'Informed' : 'Pending',
                    'why' => $why,
                ]);
            }
            DB::table('events')->where('id', $event->id)->update($eventUpdates + [
                'status' => 'Pending',
                'cal_status' => 'Proposed',
                'updated_at' => now(),
            ]);
        });

        return back()->with('ok', "Budget saved. The brief is now in the Level {$evaluation['level']} approval workflow.");
    }
}
