<?php

namespace App\Http\Controllers;

use App\Services\Policy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApprovalController extends Controller
{
    public function inbox(Request $r)
    {
        $u = $r->user();
        $currentRounds = DB::table('approvals')->select('event_id', DB::raw('MAX(round) as round'))->groupBy('event_id');
        $rows = DB::table('approvals as a')->joinSub($currentRounds, 'current_rounds', fn ($join) => $join->on('current_rounds.event_id', '=', 'a.event_id')->on('current_rounds.round', '=', 'a.round'))
            ->join('events as e', 'e.id', '=', 'a.event_id')->where('e.status', 'Pending')->where('a.status', 'Pending')->whereNotNull('a.due_at')->whereIn('a.role', $u->roles)->where('e.owner_id', '!=', $u->id)
            ->select('a.*', 'e.title', 'e.level', 'e.event_date', 'e.total_cost')->orderBy('a.due_at')->get();
        $esc = $u->hasAny(['pc_director']) ? DB::table('approvals as a')->joinSub($currentRounds, 'current_rounds', fn ($join) => $join->on('current_rounds.event_id', '=', 'a.event_id')->on('current_rounds.round', '=', 'a.round'))
            ->join('events as e', 'e.id', '=', 'a.event_id')->where('e.status', 'Pending')->where('a.status', 'Pending')->whereNotNull('a.escalated_at')->where('e.level', 3)->select('a.*', 'e.title')->get() : [];

        return view('inbox', compact('rows', 'esc'));
    }

    public function decide(Request $r, $id)
    {
        $a = DB::table('approvals')->find($id);
        abort_unless($a, 404);
        $e = DB::table('events')->find($a->event_id);
        abort_unless($e, 404);
        $currentRound = DB::table('approvals')->where('event_id', $e->id)->max('round');
        abort_unless($e->status === 'Pending' && $a->round == $currentRound && $a->status === 'Pending' && $a->due_at && $r->user()->hasAny([$a->role]) && $e->owner_id != $r->user()->id, 403, 'Not yours to decide');
        $data = $r->validate(
            ['approve' => 'required|boolean', 'note' => 'nullable|required_if:approve,0|string|max:2000'],
            ['note.required_if' => 'A rejection reason is required.'],
        );
        $ok = $r->boolean('approve');
        DB::table('approvals')->where('id', $id)->update(['status' => $ok ? 'Approved' : 'Rejected', 'decided_by' => $r->user()->id, 'decided_at' => now(), 'note' => $data['note'] ?? null]);
        if (! $ok) {
            DB::table('events')->where('id', $e->id)->update(['status' => 'Rejected']);
        } elseif (! DB::table('approvals')->where('event_id', $e->id)->where('round', $currentRound)->where('status', 'Pending')->exists()) {
            DB::table('events')->where('id', $e->id)->update(['status' => 'Approved', 'cal_status' => 'Approved', 'approved_at' => now()]);
        } else {
            Policy::activate($e->id);
        }

        return back();
    }
}
