<?php

namespace App\Http\Controllers;

use App\Services\EventSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $r): View
    {
        $u = $r->user();
        $upcomingStart = now()->toDateString();
        $upcomingEnd = now()->addDays(60)->toDateString();
        $upcoming = DB::table('events')->where('status', 'Approved')
            ->where(function ($query) use ($upcomingStart, $upcomingEnd) {
                $query->whereBetween('event_date', [$upcomingStart, $upcomingEnd])
                    ->orWhere(function ($recurring) use ($upcomingStart, $upcomingEnd) {
                        $recurring->where('is_recurring', true)
                            ->whereDate('recurrence_start', '<=', $upcomingEnd)
                            ->whereDate('recurrence_end', '>=', $upcomingStart);
                    });
            })
            ->orderBy('event_date')
            ->get()
            ->map(function ($event) use ($upcomingStart, $upcomingEnd) {
                $dates = $event->is_recurring
                    ? EventSchedule::occurrences($event->recurrence_start, $event->recurrence_end, $event->recurrence_frequency)
                    : [$event->event_date];
                $event->display_date = collect($dates)->first(
                    fn (string $date) => $date >= $upcomingStart && $date <= $upcomingEnd
                );

                return $event->display_date ? $event : null;
            })
            ->filter()
            ->take(8)
            ->values();

        if ($u->hasAny(['event'])) {
            return view('dashboard', [
                'eventRole' => true,
                'upcoming' => $upcoming,
                'eventRequests' => DB::table('events as e')
                    ->join('users as o', 'o.id', '=', 'e.owner_id')
                    ->select('e.*', 'o.name as owner')
                    ->orderBy('e.event_date')
                    ->orderBy('e.id')
                    ->paginate(25),
            ]);
        }

        $employeeRole = $u->isRegularEmployee();
        $ev = DB::table('events');
        $currentRoundQuery = fn () => DB::table('approvals as a')
            ->joinSub(DB::table('approvals')->select('event_id', DB::raw('MAX(round) as round'))->groupBy('event_id'), 'current_rounds',
                fn ($join) => $join->on('current_rounds.event_id', '=', 'a.event_id')->on('current_rounds.round', '=', 'a.round'))
            ->join('events as e', 'e.id', '=', 'a.event_id')->where('e.status', 'Pending')->where('a.status', 'Pending');
        $waitingItems = (clone $currentRoundQuery())
            ->whereIn('a.role', $u->roles)
            ->where('e.owner_id', '!=', $u->id)
            ->whereIn('a.kind', ['consult', 'approve', 'brief'])
            ->where(function ($query) {
                $query->where('a.kind', 'consult')
                    ->orWhereNotExists(function ($pendingConsults) {
                        $pendingConsults->selectRaw('1')
                            ->from('approvals as pending_consults')
                            ->whereColumn('pending_consults.event_id', 'a.event_id')
                            ->whereColumn('pending_consults.round', 'a.round')
                            ->where('pending_consults.kind', 'consult')
                            ->where('pending_consults.status', 'Pending');
                    });
            })
            ->select('e.id', 'e.title', 'e.level', 'e.event_date', 'e.status', 'a.role', 'a.kind', 'a.why')
            ->orderBy('e.event_date')
            ->orderBy('e.id')
            ->limit(3)
            ->get();
        $d = ['upcoming' => $upcoming,
            'byLevel' => (clone $ev)->selectRaw('level l, count(*) n')->groupBy('level')->pluck('n', 'l'), 'byStatus' => (clone $ev)->selectRaw('status s, count(*) n')->groupBy('status')->pluck('n', 's'),
            'waiting' => $currentRoundQuery()->whereIn('a.role', $u->roles)->where('e.owner_id', '!=', $u->id)->whereIn('a.kind', ['consult', 'approve', 'brief'])->where(function ($query) {
                $query->where('a.kind', 'consult')
                    ->orWhereNotExists(function ($pendingConsults) {
                        $pendingConsults->selectRaw('1')
                            ->from('approvals as pending_consults')
                            ->whereColumn('pending_consults.event_id', 'a.event_id')
                            ->whereColumn('pending_consults.round', 'a.round')
                            ->where('pending_consults.kind', 'consult')
                            ->where('pending_consults.status', 'Pending');
                    });
            })->count(),
            'waitingItems' => $waitingItems,
            'eventNotifications' => $u->hasAny(['csco', 'ld_manager']) ? $u->unreadNotifications()->latest()->limit(10)->get() : collect(),
            'mine' => DB::table('events')->where('owner_id', $u->id)->orderByDesc('id')->limit(5)->get()];

        return view('dashboard', ['eventRole' => false, 'employeeRole' => $employeeRole] + $d);
    }
}
