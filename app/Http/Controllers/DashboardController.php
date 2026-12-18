<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        if ($u->hasAny(['event'])) {
            return view('dashboard', [
                'eventRole' => true,
                'eventRequests' => DB::table('events as e')
                    ->join('users as o', 'o.id', '=', 'e.owner_id')
                    ->select('e.*', 'o.name as owner')
                    ->orderBy('e.event_date')
                    ->orderBy('e.id')
                    ->get(),
            ]);
        }

        $ev = DB::table('events');
        $currentRoundQuery = fn () => DB::table('approvals as a')
            ->joinSub(DB::table('approvals')->select('event_id', DB::raw('MAX(round) as round'))->groupBy('event_id'), 'current_rounds',
                fn ($join) => $join->on('current_rounds.event_id', '=', 'a.event_id')->on('current_rounds.round', '=', 'a.round'))
            ->join('events as e', 'e.id', '=', 'a.event_id')->where('e.status', 'Pending')->where('a.status', 'Pending');
        $waitingItems = (clone $currentRoundQuery())
            ->whereNotNull('a.due_at')
            ->whereIn('a.role', $u->roles)
            ->where('e.owner_id', '!=', $u->id)
            ->select('e.id', 'e.title', 'e.level', 'e.event_date', 'e.status', 'a.role', 'a.kind', 'a.why')
            ->orderBy('a.due_at')
            ->limit(3)
            ->get();
        $d = ['upcoming' => DB::table('events')->where('status', 'Approved')->whereBetween('event_date', [now()->toDateString(), now()->addDays(60)->toDateString()])->orderBy('event_date')->limit(8)->get(),
            'byLevel' => (clone $ev)->selectRaw('level l, count(*) n')->groupBy('level')->pluck('n', 'l'), 'byStatus' => (clone $ev)->selectRaw('status s, count(*) n')->groupBy('status')->pluck('n', 's'),
            'spend' => DB::table('events as e')->leftJoin('reports as r', 'r.event_id', '=', 'e.id')->selectRaw('sum(e.total_cost) budget, sum(r.actual_cost) actual')->first(),
            'waiting' => $currentRoundQuery()->whereNotNull('a.due_at')->whereIn('a.role', $u->roles)->where('e.owner_id', '!=', $u->id)->count(),
            'waitingItems' => $waitingItems,
            'overdue' => $currentRoundQuery()->where('a.due_at', '<', now())->count(),
            'mine' => DB::table('events')->where('owner_id', $u->id)->orderByDesc('id')->limit(5)->get()];

        return view('dashboard', ['eventRole' => false] + $d);
    }
}
