<?php

namespace App\Http\Controllers;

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
            ->select('a.*', 'e.title', 'e.level', 'e.event_date', 'e.total_cost')
            ->orderBy('e.event_date')
            ->orderBy('e.id');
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

        return view('inbox', compact('consultRows', 'approvalRows'));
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
                && $approval->kind === 'approve'
                && $approval->status === 'Pending'
                && ! $hasPendingConsultations
                && $r->user()->hasAny([$approval->role])
                && $event->owner_id != $r->user()->id,
            403,
            'Not yours to decide.'
        );

        $data = $r->validate(
            ['approve' => 'required|boolean', 'note' => 'nullable|required_if:approve,0|string|max:2000'],
            ['note.required_if' => 'A rejection reason is required.'],
        );
        $approved = $r->boolean('approve');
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
}
