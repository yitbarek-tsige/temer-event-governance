<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class DashboardController extends Controller {
  public function index(Request $r) {
    $u = $r->user(); $ev = DB::table('events');
    $d = ['upcoming' => DB::table('events')->where('status', 'Approved')->whereBetween('event_date', [now()->toDateString(), now()->addDays(60)->toDateString()])->orderBy('event_date')->limit(8)->get(),
      'byLevel' => (clone $ev)->selectRaw('level l, count(*) n')->groupBy('level')->pluck('n', 'l'), 'byStatus' => (clone $ev)->selectRaw('status s, count(*) n')->groupBy('status')->pluck('n', 's'),
      'spend' => DB::table('events as e')->leftJoin('reports as r', 'r.event_id', '=', 'e.id')->selectRaw('sum(e.total_cost) budget, sum(r.actual_cost) actual')->first(),
      'waiting' => DB::table('approvals')->where('status', 'Pending')->whereNotNull('due_at')->whereIn('role', $u->roles)->count(),
      'overdue' => DB::table('approvals')->where('status', 'Pending')->where('due_at', '<', now())->count(),
      'mine' => DB::table('events')->where('owner_id', $u->id)->orderByDesc('id')->limit(5)->get()];
    return view('dashboard', $d);
  }
}
