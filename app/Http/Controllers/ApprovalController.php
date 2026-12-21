<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EventSchedule;
use App\Services\Policy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function inbox(Request $r): View
    {
        $u = $r->user();
        $currentRounds = DB::table('approvals')->select('event_id', DB::raw('MAX(round) as round'))->groupBy('event_id');
        $baseQuery = fn () => DB::table('approvals as a')->joinSub($currentRounds, 'current_rounds', fn ($join) => $join->on('current_rounds.event_id', '=', 'a.event_id')->on('current_rounds.round', '=', 'a.round'))
            ->join('events as e', 'e.id', '=', 'a.event_id')->where('e.status', 'Pending')->where('a.status', 'Pending')->whereIn('a.role', $u->roles)->where('e.owner_id', '!=', $u->id)
            ->select('a.*', 'e.title', 'e.level', 'e.event_date', 'e.total_cost', 'e.budget_holder', 'e.cost_per_head')
            ->orderBy('e.event_date')
            ->orderBy('e.id');
        $inboxColumns = ['a.*', 'e.title', 'e.level', 'e.event_date', 'e.total_cost', 'e.budget_holder', 'e.cost_per_head'];
        $briefRows = $baseQuery()->where('a.kind', 'brief')->paginate(25, $inboxColumns, 'brief_page');
        $consultRows = $baseQuery()->where('a.kind', 'consult')->paginate(25, $inboxColumns, 'consult_page');
        $approvalRows = $baseQuery()->where('a.kind', 'approve')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('approvals as pending_consults')
                    ->whereColumn('pending_consults.event_id', 'a.event_id')
                    ->whereColumn('pending_consults.round', 'a.round')
                    ->where('pending_consults.kind', 'consult')
                    ->where('pending_consults.status', 'Pending');
            })
            ->paginate(25, $inboxColumns, 'approval_page');

        return view('inbox', compact('briefRows', 'consultRows', 'approvalRows'));
    }

    public function respond(Request $r, int $id): RedirectResponse
    {
        $approvalReference = DB::table('approvals')->find($id);
        abort_unless($approvalReference, 404);
        $data = $r->validate(['comment' => 'required|string|max:2000']);
        DB::transaction(function () use ($r, $id, $data, $approvalReference): void {
            $event = DB::table('events')->where('id', $approvalReference->event_id)->lockForUpdate()->first();
            abort_unless($event, 404);
            $approval = DB::table('approvals')->where('id', $id)->lockForUpdate()->first();
            abort_unless($approval, 404);
            $currentRound = DB::table('approvals')->where('event_id', $event->id)->max('round');
            abort_unless(
                $event->status === 'Pending'
                    && $approval->round == $currentRound
                    && $approval->kind === 'consult'
                    && $approval->status === 'Pending'
                    && $r->user()->hasAny([$approval->role])
                    && $event->owner_id != $r->user()->id,
                403,
                'Not your consultation to respond to.'
            );

            $decisionData = [
                'status' => 'Responded',
                'decided_by' => $r->user()->id,
                'decided_at' => now(),
                'note' => $data['comment'],
            ];
            $updated = DB::table('approvals')->where('id', $approval->id)->where('status', 'Pending')->update($decisionData);
            abort_unless($updated === 1, 403, 'This consultation has already been answered.');
        });

        return back()->with('ok', 'Comment sent.');
    }

    public function decide(Request $r, int $id): RedirectResponse
    {
        $approvalReference = DB::table('approvals')->find($id);
        abort_unless($approvalReference, 404);

        $rules = [
            'approve' => 'required|boolean',
            'note' => 'nullable|required_if:approve,0|string|max:2000',
        ];
        if ($approvalReference->kind === 'brief') {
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

        $eventId = (int) $approvalReference->event_id;
        $result = DB::transaction(function () use ($r, $id, $data, $eventId): ?array {
            $event = DB::table('events')->where('id', $eventId)->lockForUpdate()->first();
            abort_unless($event, 404);
            $approval = DB::table('approvals')->where('id', $id)->lockForUpdate()->first();
            abort_unless($approval, 404);
            $currentRound = (int) (DB::table('approvals')->where('event_id', $event->id)->max('round') ?? 0);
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

            $approved = $r->boolean('approve');
            if ($approved && $approval->kind === 'brief') {
                return $this->approveBriefReview($r, $event, $approval, $data, $currentRound);
            }

            $decisionData = [
                'status' => $approved ? 'Approved' : 'Rejected',
                'decided_by' => $r->user()->id,
                'decided_at' => now(),
                'note' => $data['note'] ?? null,
            ];
            $updated = DB::table('approvals')
                ->where('id', $approval->id)
                ->where('status', 'Pending')
                ->update($decisionData);
            abort_unless($updated === 1, 403, 'This approval has already been decided.');

            if (! $approved) {
                DB::table('events')->where('id', $event->id)->where('status', 'Pending')->update(['status' => 'Rejected']);
            } elseif (! DB::table('approvals')->where('event_id', $event->id)->where('round', $currentRound)->where('kind', 'approve')->where('status', '!=', 'Approved')->exists()) {
                DB::table('events')->where('id', $event->id)->where('status', 'Pending')->update([
                    'status' => 'Approved',
                    'cal_status' => 'Approved',
                    'approved_at' => now(),
                ]);
            }

            return null;
        });

        if (isset($result['error'])) {
            return back()->withErrors([$result['field'] => $result['error']]);
        }
        if (isset($result['ok'])) {
            return back()->with('ok', $result['ok']);
        }

        return back();
    }

    private function approveBriefReview(Request $request, object $event, object $approval, array $data, int $currentRound): array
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

            return [
                'field' => 'total_cost',
                'error' => "Upload at least {$requiredQuotes} written quote(s) before L&D can approve this budget; {$quoteCount} are attached.",
            ];
        }

        $owner = User::findOrFail($event->owner_id);
        $chain = Policy::chain($eventData, $evaluation, $owner->roles ?? []);
        if (! collect($chain)->contains(fn ($step) => $step[2] === 'approve')) {
            DB::table('events')->where('id', $event->id)->update($eventUpdates);

            return ['field' => 'approve', 'error' => 'No eligible approver is available for this event owner.'];
        }

        $approvalData = [
            'status' => 'Approved',
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'note' => $request->input('note'),
        ];
        $updated = DB::table('approvals')
            ->where('id', $approval->id)
            ->where('status', 'Pending')
            ->update($approvalData);
        abort_unless($updated === 1, 403, 'This brief review has already been decided.');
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
        DB::table('events')->where('id', $event->id)->where('status', 'Pending')->update($eventUpdates + [
            'status' => 'Pending',
            'cal_status' => 'Proposed',
            'updated_at' => now(),
        ]);

        return ['ok' => 'Budget saved. The brief is now in the Level '.$evaluation['level'].' approval workflow.'];
    }
}
